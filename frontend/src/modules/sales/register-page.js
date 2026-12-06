// @ts-check
/**
 * /pos — the register (spec 09 §2 and §8, design system §17). Full-bleed: the admin shell hides while it shows.
 *
 * Flow: the terminal context (`GET /pos/context`) picks the terminal (or the cashier chooses one), then a
 * shift is opened with a float; with an open shift of their own a cashier sells from the published layout of
 * the terminal (`GET /pos/terminals/{id}/layout`): page tabs and tiles, or search / barcode scan.
 *
 * - The cart is a store with explicit actions (cart-store.js); every figure is derived from the calculator the
 *   server runs too, never accumulated in handlers. A copy without references survives a reload
 *   (sessionStorage, per terminal and profile version).
 * - Complete sends `POST /pos/sales` with the expected amount and one Idempotency-Key per attempt: pressing
 *   twice, or retrying after a network error, makes one sale. 409 `PRICE_CHANGED` or 422 `ITEM_NOT_IN_VERSION`
 *   reloads the layout, moves the cart onto the new version and tells the cashier what changed.
 * - Keyboard: F2 search, F4 payment, F8 complete, Esc clears the search or the cash typed.
 * - Offline: a banner says sales can't complete; the cart stays on this device.
 * - Supervisors (`pos.authorize`) see the terminal's shift for X-readings and closing an abandoned shift.
 */
import { announce } from '../../core/a11y.js';
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { newIdempotencyKey } from '../../core/idempotency.js';
import { formatCentavos } from '../../core/money.js';
import { toast } from '../../components/app-toast.js';
import '../../components/pos/pos-cart.js';
import '../../components/pos/pos-page-tabs.js';
import '../../components/pos/pos-payment-panel.js';
import '../../components/pos/pos-shift-open.js';
import '../../components/pos/pos-terminal-header.js';
import '../../components/pos/pos-tile-grid.js';
import { problemText } from '../../components/pos/pos-dialog.js';
import { pickDiscount } from '../../components/pos/pos-discount-picker.js';
import { pickModifiers } from '../../components/pos/pos-modifier-picker.js';
import { closeShiftDialog } from '../../components/pos/pos-shift-close.js';
import '../../styles/pos-register.css';
import {
  addItem,
  addPayment,
  applyDiscountToAll,
  cartTotals,
  emptyCart,
  removeLine,
  removePayment,
  reset,
  restoreCart,
  serializeCart,
  setDiscount,
  setPayments,
  setQty,
  toRequest,
} from './cart-store.js';
import { SaleRuleError } from './calc/sale-calculator.js';
import { registerDeps } from './deps.js';
import { REGISTER_PERMISSION } from './register.js';
import { findItems, repriceCart, tileItem, tilesForPage } from './register-model.js';
import { lookupSale, refundSale, voidSale } from './sales-lookup.js';
import { cashMovementDialog, receiptDialog, showReading } from './shift-dialogs.js';

/** @typedef {import('./deps.js').RegisterDeps} RegisterDeps */
/** @typedef {import('./deps.js').GetRegisterDeps} GetRegisterDeps */
/** @typedef {import('./cart-store.js').Cart} Cart */
/** @typedef {import('../../core/router.js').Page} Page */

const OFFLINE_TEXT =
  "You're offline. Sales can't be completed until the connection is back; the current sale stays on this device.";

/** @param {Element} root @param {string} selector */
const $ = (root, selector) => /** @type {HTMLElement} */ (root.querySelector(selector));

/**
 * @param {GetRegisterDeps} [getDeps]
 * @returns {Page}
 */
export function createRegisterPage(getDeps = registerDeps) {
  /** @type {(() => void)[]} */
  let cleanups = [];

  return {
    title: 'Register',
    permission: REGISTER_PERMISSION,

    destroy() {
      for (const fn of cleanups) fn();
      cleanups = [];
      delete document.documentElement.dataset.layout;
    },

    async render(container) {
      const deps = getDeps();
      const { api } = deps;
      document.documentElement.dataset.layout = 'pos';
      cleanups.push(() => delete document.documentElement.dataset.layout);

      container.replaceChildren(
        html`<div class="pos-page">
          <pos-terminal-header></pos-terminal-header>
          <p class="alert alert--danger pos-banner" role="alert" data-offline hidden>${OFFLINE_TEXT}</p>
          <div class="alert alert--warning pos-banner" role="alert" tabindex="-1" data-page-alert hidden></div>
          <div data-body></div>
        </div>`,
      );
      const header = /** @type {import('../../components/pos/pos-terminal-header.js').PosTerminalHeader} */ (
        container.querySelector('pos-terminal-header')
      );
      const body = $(container, '[data-body]');
      const pageAlert = $(container, '[data-page-alert]');
      const offlineBanner = $(container, '[data-offline]');

      /** State of the page; only `render*` functions touch the DOM. */
      const state = {
        /** @type {any} */ context: null,
        /** @type {any} */ layout: null,
        /** @type {any} */ profile: null,
        pageId: '',
        /** @type {Cart | null} */ cart: null,
        pendingCash: 0,
        busy: false,
        online: deps.online(),
        /** @type {string | null} */ saleKey: null,
      };
      const user = () => {
        const u = deps.session.user();
        return u ? { id: u.id, name: u.display_name } : null;
      };
      // "View as a cashier" on a terminal opens /pos?terminal=<id>; bind it once before the first context load.
      let pendingTerminal = deps.search?.().get('terminal') ?? null;
      const canSell = deps.session.can('pos.sell');
      const ownShift = () => Boolean(state.context?.shift && state.context.shift.cashier?.id === user()?.id);

      /** @param {string | null} text */
      const showAlert = (text) => {
        pageAlert.textContent = text ?? '';
        pageAlert.hidden = !text;
        if (text) pageAlert.focus();
      };

      const setOnline = (/** @type {boolean} */ online) => {
        state.online = online;
        offlineBanner.hidden = online;
        renderHeader();
        renderSale();
      };
      const onOnline = () => setOnline(true);
      const onOffline = () => setOnline(false);
      window.addEventListener('online', onOnline);
      window.addEventListener('offline', onOffline);
      cleanups.push(() => {
        window.removeEventListener('online', onOnline);
        window.removeEventListener('offline', onOffline);
      });
      offlineBanner.hidden = state.online;

      /** Runs a request; a network failure flips the page to offline. @template T @param {() => Promise<T>} fn */
      const request = async (fn) => {
        try {
          const result = await fn();
          if (!state.online) setOnline(true);
          return result;
        } catch (error) {
          if (error instanceof ApiError && error.status === 0) setOnline(false);
          throw error;
        }
      };

      function renderHeader() {
        header.view = {
          terminal: state.context?.terminal ?? null,
          shift: state.context?.shift ?? null,
          user: user(),
          online: state.online,
          canSell,
          canSwitch: (state.context?.terminals?.length ?? 0) > 1,
        };
      }

      // ----- Loading -----

      async function loadContext() {
        const requested = pendingTerminal;
        pendingTerminal = null;
        const { data } = requested
          ? await request(() => api.post('/pos/context/terminal', { terminal_id: requested }))
          : await request(() => api.get('/pos/context'));
        state.context = data;
        renderHeader();
        if (!data.terminal) return renderTerminalPicker();
        if (!data.shift) return renderNoShift();
        if (!ownShift() || !canSell) return renderOtherShift();
        await loadLayout();
      }

      async function loadLayout() {
        const terminal = state.context.terminal;
        const { data } = await request(() => api.get(`/pos/terminals/${encodeURIComponent(terminal.id)}/layout`));
        state.layout = data;
        const profiles = Array.isArray(data.profiles) ? data.profiles : [];
        if (profiles.length === 0) {
          state.profile = null;
          return renderMessage(
            'No published layout',
            'This terminal has no published layout yet. Ask an administrator to publish one.',
          );
        }
        const keep = profiles.find((/** @type {any} */ p) => p.id === state.profile?.id);
        useProfile(keep ?? profiles.find((/** @type {any} */ p) => p.is_default) ?? profiles[0]);
        renderRegister();
      }

      /** @param {any} profile */
      function useProfile(profile) {
        state.profile = profile;
        const snapshot = profile.snapshot ?? {};
        const pages = snapshot.pages ?? [];
        if (!pages.some((/** @type {any} */ p) => p.id === state.pageId)) state.pageId = pages[0]?.id ?? '';
        const meta = {
          profileId: profile.id,
          profileVersion: profile.version,
          taxMode: snapshot.profile?.tax_mode ?? 'none',
          vatPpm: snapshot.profile?.vat_ppm ?? 0,
        };
        if (state.cart && state.cart.profileId === profile.id && state.cart.profileVersion !== profile.version) {
          const moved = repriceCart(state.cart, snapshot, profile.version);
          state.cart = moved.cart;
          if (moved.dropped.length) showAlert(`Removed from the sale (no longer sold): ${moved.dropped.join(', ')}.`);
        } else if (!state.cart || state.cart.profileId !== profile.id) {
          state.cart = restoreCart(deps.storage?.getItem(storageKey(profile.id)) ?? null, meta) ?? emptyCart(meta);
        }
        state.saleKey = null;
      }

      const storageKey = (/** @type {string} */ profileId) =>
        `pos.cart.${state.context?.terminal?.id ?? ''}.${profileId}`;

      // ----- Screens -----

      /** @param {string} title @param {string} text */
      function renderMessage(title, text) {
        body.replaceChildren(
          html`<div class="pos-center">
            <section class="card stack">
              <h2 class="card__title">${title}</h2>
              <p>${text}</p>
            </section>
          </div>`,
        );
      }

      function renderTerminalPicker() {
        const terminals = state.context.terminals ?? [];
        if (terminals.length === 0) {
          return renderMessage(
            'No terminal',
            'You are not assigned to any terminal. Ask an administrator to assign you.',
          );
        }
        body.replaceChildren(
          html`<div class="pos-center">
            <section class="card stack" aria-label="Choose a terminal">
              <h2 class="card__title" id="pos-pick-h">Choose a terminal</h2>
              <ul class="pos-terminal-list">
                ${terminals.map(
                  (/** @type {any} */ t) =>
                    html`<li>
                      <button type="button" class="btn btn--neutral btn--lg" data-terminal="${t.id}">
                        <strong>${t.code}</strong>&nbsp;${t.name}${t.location ? ` · ${t.location}` : ''}
                      </button>
                    </li>`,
                )}
              </ul>
            </section>
          </div>`,
        );
        body.querySelector('.pos-terminal-list')?.addEventListener('click', async (event) => {
          const button = /** @type {HTMLElement | null} */ (
            /** @type {HTMLElement} */ (event.target).closest('[data-terminal]')
          );
          if (!button) return;
          try {
            await request(() => api.post('/pos/context/terminal', { terminal_id: button.dataset.terminal }));
            await loadContext();
          } catch (error) {
            showAlert(problemText(error));
          }
        });
        /** @type {HTMLElement | null} */ (body.querySelector('[data-terminal]'))?.focus();
      }

      function renderNoShift() {
        if (!canSell) {
          return renderMessage('No open shift', 'There is no open shift on this terminal.');
        }
        body.replaceChildren(html`<div class="pos-center"><pos-shift-open></pos-shift-open></div>`);
        const form = /** @type {import('../../components/pos/pos-shift-open.js').PosShiftOpen} */ (
          body.querySelector('pos-shift-open')
        );
        form.addEventListener('pos-shift-open', async (event) => {
          form.busy = true;
          try {
            await request(() =>
              api.post('/pos/shifts', {
                opening_float_centavos: /** @type {CustomEvent} */ (event).detail.floatCentavos,
              }),
            );
            announce('Shift opened.');
            await loadContext();
          } catch (error) {
            form.error = problemText(error);
          } finally {
            form.busy = false;
          }
        });
        form.focus();
      }

      function renderOtherShift() {
        const shift = state.context.shift;
        renderMessage(
          'Shift in progress',
          `${shift.cashier?.display_name ?? 'Another cashier'} has the open shift on this terminal. ${
            deps.session.can('pos.authorize')
              ? 'You can take an X-reading or close it from the bar above.'
              : 'Only they can sell on it.'
          }`,
        );
      }

      function renderRegister() {
        const snapshot = state.profile.snapshot ?? {};
        const profiles = state.layout.profiles ?? [];
        body.replaceChildren(
          html`<div class="pos">
            <section class="pos__catalog" aria-label="Products">
              <div class="pos__search">
                <label class="visually-hidden" for="pos-search">Search product or scan barcode</label>
                <input
                  id="pos-search"
                  class="input"
                  type="search"
                  placeholder="Search or scan barcode (F2)"
                  autocomplete="off"
                  spellcheck="false"
                  aria-keyshortcuts="F2"
                  aria-controls="pos-results"
                  data-search
                />
                ${
                  profiles.length > 1
                    ? html`<label class="visually-hidden" for="pos-profile">Layout</label>
                        <select id="pos-profile" class="select" data-profile>
                          ${profiles.map((/** @type {any} */ p) => html`<option value="${p.id}">${p.name}</option>`)}
                        </select>`
                    : null
                }
              </div>
              <div id="pos-results" data-results hidden>
                <p class="visually-hidden" role="status" data-results-status></p>
                <ul class="pos-sales" aria-label="Search results" data-results-list></ul>
              </div>
              <pos-page-tabs aria-label="Pages"></pos-page-tabs>
              <pos-tile-grid></pos-tile-grid>
            </section>
            <aside class="pos__panel" aria-label="Current sale">
              <pos-cart></pos-cart>
              <pos-payment-panel></pos-payment-panel>
            </aside>
          </div>`,
        );
        const profileSelect = /** @type {HTMLSelectElement | null} */ (body.querySelector('[data-profile]'));
        if (profileSelect) {
          profileSelect.value = state.profile.id;
          profileSelect.addEventListener('change', () => {
            const next = profiles.find((/** @type {any} */ p) => p.id === profileSelect.value);
            if (!next) return;
            if (
              state.cart &&
              state.cart.lines.length > 0 &&
              !window.confirm('Switching the layout clears the current sale. Continue?')
            ) {
              profileSelect.value = state.profile.id;
              return;
            }
            if (state.cart) deps.storage?.removeItem(storageKey(state.cart.profileId));
            state.cart = null;
            useProfile(next);
            renderRegister();
          });
        }
        const tabs = /** @type {any} */ (body.querySelector('pos-page-tabs'));
        tabs.pages = (snapshot.pages ?? []).map((/** @type {any} */ p) => ({ id: p.id, name: p.name }));
        tabs.selected = state.pageId;
        tabs.hidden = (snapshot.pages ?? []).length < 2;
        tabs.addEventListener('pos-page-select', (/** @type {any} */ event) => {
          state.pageId = event.detail.id;
          tabs.selected = state.pageId;
          renderTiles();
        });
        renderTiles();
        body.querySelector('pos-tile-grid')?.addEventListener('pos-tile-select', (/** @type {any} */ event) => {
          const page = (snapshot.pages ?? []).find((/** @type {any} */ p) => p.id === state.pageId);
          const item = page?.items?.find((/** @type {any} */ i) => i.product_id === event.detail.id);
          if (item) void addProduct(item, page.id);
        });
        wireSearch();
        wireCart();
        renderSale();
      }

      function renderTiles() {
        const snapshot = state.profile.snapshot ?? {};
        const page = (snapshot.pages ?? []).find((/** @type {any} */ p) => p.id === state.pageId);
        const grid = /** @type {any} */ (body.querySelector('pos-tile-grid'));
        if (!grid) return;
        grid.setAttribute('aria-label', page ? `${page.name} products` : 'Products');
        grid.layout = page?.layout ?? null;
        grid.tiles = tilesForPage(page, snapshot.profile?.attribute_schema ?? []);
      }

      /** The sale's figures: totals from the cart alone, then with the payments and the cash typed. */
      function saleView() {
        const cart = /** @type {Cart} */ (state.cart);
        const base = cartTotals(cart);
        const payments = [
          ...cart.payments,
          ...(state.pendingCash > 0
            ? [{ method: /** @type {'CASH'} */ ('CASH'), amount_centavos: state.pendingCash }]
            : []),
        ];
        const paying =
          base.totals && payments.length > 0
            ? cartTotals(setPayments(cart, payments), true)
            : { totals: null, error: null };
        return { base, payments, paying };
      }

      function renderSale() {
        const cart = state.cart;
        if (!cart) return;
        const cartEl = /** @type {any} */ (body.querySelector('pos-cart'));
        const panel = /** @type {any} */ (body.querySelector('pos-payment-panel'));
        if (!cartEl || !panel) return;
        const { base, paying } = saleView();
        cartEl.view = { cart, totals: base.totals, error: base.error };
        const due = base.totals?.amount_due_centavos ?? null;
        // "Still to pay" already shows a short payment; other payment rules show as text.
        const payError = paying.error && paying.error.code !== 'PAYMENT_INSUFFICIENT' ? paying.error.message : null;
        panel.view = {
          due,
          methods: state.profile.snapshot?.profile?.payment_methods ?? ['CASH'],
          payments: cart.payments,
          summary: paying.totals?.payment ?? null,
          error: payError,
          busy: state.busy,
          canComplete: Boolean(base.totals && paying.totals?.payment) && state.online,
        };
        deps.storage?.setItem(storageKey(cart.profileId), serializeCart(cart));
      }

      /**
       * Applies a cart action; a broken rule leaves the cart as it was and is announced.
       * @param {(cart: Cart) => Cart} action
       */
      function change(action) {
        if (!state.cart) return false;
        try {
          state.cart = action(state.cart);
          state.saleKey = null; // A different sale: a new Idempotency-Key next time.
          renderSale();
          return true;
        } catch (error) {
          if (!(error instanceof SaleRuleError)) throw error;
          announce(error.message, 'assertive');
          toast.show({ message: error.message, tone: 'warning' });
          renderSale();
          return false;
        }
      }

      /** @param {any} item @param {string} pageId */
      async function addProduct(item, pageId) {
        if (item.active === false) return;
        /** @type {import('./cart-store.js').CartModifier[]} */
        let modifiers = [];
        if ((item.modifier_groups ?? []).length > 0 && item.type !== 'bundle') {
          const chosen = await pickModifiers(item);
          if (!chosen) return;
          modifiers = chosen;
        }
        if (change((cart) => addItem(cart, tileItem(item, pageId), modifiers))) {
          const total = cartTotals(/** @type {Cart} */ (state.cart)).totals?.amount_due_centavos;
          announce(`${item.name} added.${total === undefined ? '' : ` Total ${formatCentavos(total)}.`}`);
        }
      }

      function wireSearch() {
        const input = /** @type {HTMLInputElement} */ (body.querySelector('[data-search]'));
        const results = $(body, '[data-results]');
        const list = $(body, '[data-results-list]');
        const status = $(body, '[data-results-status]');
        const hide = () => {
          results.hidden = true;
          list.replaceChildren();
        };
        input.addEventListener('keydown', (event) => {
          if (event.key === 'Escape' && (input.value !== '' || !results.hidden)) {
            event.stopPropagation();
            input.value = '';
            hide();
          }
          if (event.key !== 'Enter') return;
          event.preventDefault();
          const found = findItems(state.profile.snapshot, input.value);
          if (found.length === 1) {
            void addProduct(found[0].item, found[0].pageId).then(() => input.focus());
            input.value = '';
            hide();
            return;
          }
          results.hidden = false;
          status.textContent = found.length === 0 ? 'No product matches.' : `${found.length} products match.`;
          list.replaceChildren(
            html`${
              found.length === 0
                ? html`<li class="text-muted">No product matches “${input.value.trim()}”.</li>`
                : found.map(
                    ({ item }, i) =>
                      html`<li>
                        <button type="button" class="btn btn--neutral" data-result="${String(i)}">
                          ${item.name} · ${formatCentavos(item.price_centavos)}
                        </button>
                        <span class="text-muted">${item.sku}</span>
                      </li>`,
                  )
            }`,
          );
          list.onclick = (e) => {
            const button = /** @type {HTMLElement | null} */ (
              /** @type {HTMLElement} */ (e.target).closest('[data-result]')
            );
            if (!button) return;
            const hit = found[Number(button.dataset.result)];
            input.value = '';
            hide();
            void addProduct(hit.item, hit.pageId).then(() => input.focus());
          };
          /** @type {HTMLElement | null} */ (list.querySelector('button'))?.focus();
        });
      }

      function wireCart() {
        const aside = $(body, '.pos__panel');
        aside.addEventListener('pos-line-qty', (/** @type {any} */ e) =>
          change((cart) => setQty(cart, e.detail.key, e.detail.qty)),
        );
        aside.addEventListener('pos-line-remove', (/** @type {any} */ e) => {
          change((cart) => removeLine(cart, e.detail.key));
          /** @type {HTMLElement | null} */ (body.querySelector('[data-search]'))?.focus();
        });
        aside.addEventListener('pos-cart-clear', () => {
          if (!state.cart?.lines.length || !window.confirm('Clear the whole sale?')) return;
          change((cart) => reset(cart));
          /** @type {any} */ (body.querySelector('pos-payment-panel'))?.resetEntry();
          state.pendingCash = 0;
          renderSale();
          announce('Sale cleared.');
          /** @type {HTMLElement | null} */ (body.querySelector('[data-search]'))?.focus();
        });
        aside.addEventListener('pos-line-discount', async (/** @type {any} */ e) => {
          const line = state.cart?.lines.find((l) => l.key === e.detail.key);
          if (!line) return;
          const choice = await pickDiscount({
            line,
            types: state.profile.snapshot?.discount_types ?? [],
            taxMode: state.cart?.taxMode ?? 'none',
          });
          if (!choice) return;
          const ok = change((cart) =>
            choice.all
              ? applyDiscountToAll(cart, choice.discount, choice.reference)
              : setDiscount(cart, line.key, choice.discount, choice.reference),
          );
          if (ok) announce(choice.discount ? `${choice.discount.code} applied.` : 'Discount removed.');
        });
        aside.addEventListener('pos-cash-change', (/** @type {any} */ e) => {
          state.pendingCash = e.detail.centavos;
          renderSale();
        });
        aside.addEventListener('pos-payment-add', (/** @type {any} */ e) => {
          if (change((cart) => addPayment(cart, e.detail.payment))) announce('Payment added.');
        });
        aside.addEventListener('pos-payment-remove', (/** @type {any} */ e) =>
          change((cart) => removePayment(cart, e.detail.index)),
        );
        aside.addEventListener('pos-complete', () => void complete());
      }

      // ----- Completing a sale -----

      async function complete() {
        const cart = state.cart;
        if (!cart || state.busy) return;
        const { base, payments, paying } = saleView();
        if (!base.totals || !paying.totals?.payment) {
          const message = base.error?.message ?? paying.error?.message ?? 'Enter the payment first.';
          announce(message, 'assertive');
          toast.show({ message, tone: 'warning' });
          return;
        }
        if (!state.online) {
          showAlert(OFFLINE_TEXT);
          return;
        }
        state.saleKey ??= newIdempotencyKey();
        state.busy = true;
        renderSale();
        try {
          const body_ = toRequest(setPayments(cart, payments), base.totals.amount_due_centavos);
          const key = state.saleKey;
          const { data: receipt } = await request(() => api.post('/pos/sales', body_, { idempotencyKey: key }));
          state.cart = reset(cart);
          state.saleKey = null;
          state.pendingCash = 0;
          /** @type {any} */ (body.querySelector('pos-payment-panel'))?.resetEntry();
          showAlert(null);
          state.busy = false;
          renderSale();
          announce(
            `Sale ${receipt.receipt_no} complete. Change ${formatCentavos(receipt.totals?.change_centavos ?? 0)}.`,
          );
          await receiptDialog(receipt);
          /** @type {HTMLElement | null} */ (body.querySelector('[data-search]'))?.focus();
        } catch (error) {
          state.busy = false;
          await completeFailed(error);
          renderSale();
        }
      }

      /** @param {unknown} error */
      async function completeFailed(error) {
        if (
          error instanceof ApiError &&
          (error.code === 'PRICE_CHANGED' ||
            error.code === 'ITEM_NOT_IN_VERSION' ||
            error.code === 'PROFILE_NOT_AVAILABLE')
        ) {
          state.saleKey = null;
          const quote = /** @type {any} */ (error.extensions.quote);
          try {
            await loadLayout();
          } catch (reload) {
            showAlert(problemText(reload));
            return;
          }
          const total = state.cart ? cartTotals(state.cart).totals?.amount_due_centavos : undefined;
          const amount = quote?.amount_due_centavos ?? total;
          showAlert(
            `The prices or items changed since this sale started.${amount === undefined ? '' : ` The new total is ${formatCentavos(amount)}.`} Check the sale and the payment, then complete it again.`,
          );
          return;
        }
        if (error instanceof ApiError && error.status === 0) {
          showAlert(`${OFFLINE_TEXT} Press Complete again when it is back: the sale will not be charged twice.`);
          return;
        }
        if (error instanceof ApiError && (error.code === 'NO_OPEN_SHIFT' || error.code === 'TERMINAL_NOT_SELECTED')) {
          showAlert(problemText(error));
          await loadContext().catch(() => undefined);
          return;
        }
        showAlert(problemText(error));
      }

      // ----- Header actions -----

      header.addEventListener('pos-header-action', async (/** @type {any} */ event) => {
        const action = event.detail.action;
        const shift = state.context?.shift;
        try {
          if (action === 'exit') {
            deps.navigate(deps.session.can('dashboard.view') ? '/' : '/account');
          } else if (action === 'switch') {
            state.cart = null;
            state.context = { ...state.context, terminal: null };
            renderHeader();
            renderTerminalPicker();
          } else if (action === 'x-reading' && shift) {
            const { data } = await request(() => api.post(`/pos/shifts/${encodeURIComponent(shift.id)}/x-reading`, {}));
            await showReading(data);
          } else if (action === 'cash' && shift) {
            if (await cashMovementDialog(api, shift)) {
              announce('Cash movement recorded.');
              await refreshShift();
            }
          } else if (action === 'close' && shift) {
            if (state.cart?.lines.length) {
              showAlert('Complete or clear the current sale before closing the shift.');
              return;
            }
            // The expected cash comes from the shift as it is now, not as it was when the page loaded.
            await refreshShift();
            const fresh = state.context?.shift ?? shift;
            const result = await closeShiftDialog(api, { shift: fresh, byOther: fresh.cashier?.id !== user()?.id });
            if (!result) return;
            if (state.cart) deps.storage?.removeItem(storageKey(state.cart.profileId));
            state.cart = null;
            await showReading(result.reading, result.shift);
            await loadContext();
          } else if (action === 'sales' && shift) {
            await salesAction(shift);
          }
        } catch (error) {
          showAlert(problemText(error));
        }
      });

      async function refreshShift() {
        const { data } = await request(() => api.get('/pos/shifts/current'));
        state.context = { ...state.context, shift: data };
        renderHeader();
      }

      /** @param {any} shift */
      async function salesAction(shift) {
        const choice = await lookupSale(api, { shiftId: shift.id });
        if (!choice) return;
        if (choice.type === 'reprint') {
          const { data } = await request(() =>
            api.get(`/pos/sales/${encodeURIComponent(choice.saleId)}/receipt`, { query: { reprint: 1 } }),
          );
          await receiptDialog(data, { heading: `Reprint ${data.receipt_no}` });
        } else if (choice.type === 'void') {
          const sale = await voidSale(api, choice.saleId);
          if (sale) {
            toast.show({ message: `Sale ${sale.receipt_no} voided.`, tone: 'success' });
            announce(`Sale ${sale.receipt_no} voided.`);
            await refreshShift();
          }
        } else if (choice.type === 'refund') {
          const refund = await refundSale(api, choice.saleId);
          if (refund) {
            const text = `Refund of ${formatCentavos(refund.amount_centavos)} recorded.`;
            toast.show({ message: text, tone: 'success' });
            announce(text);
            await refreshShift();
          }
        }
      }

      // ----- Keyboard -----

      /** @param {KeyboardEvent} event */
      const onKey = (event) => {
        if (document.querySelector('dialog[open]')) return;
        const panel = /** @type {any} */ (body.querySelector('pos-payment-panel'));
        if (event.key === 'F2') {
          const search = /** @type {HTMLElement | null} */ (body.querySelector('[data-search]'));
          if (search) {
            event.preventDefault();
            search.focus();
          }
        } else if (event.key === 'F4' && panel) {
          event.preventDefault();
          panel.focusTender();
        } else if (event.key === 'F8' && panel) {
          event.preventDefault();
          void complete();
        } else if (event.key === 'Escape' && panel && state.pendingCash > 0) {
          panel.resetEntry();
          state.pendingCash = 0;
          renderSale();
          announce('Cash entry cleared.');
        }
      };
      document.addEventListener('keydown', onKey);
      cleanups.push(() => document.removeEventListener('keydown', onKey));

      renderHeader();
      try {
        await loadContext();
      } catch (error) {
        renderMessage("The register couldn't load", problemText(error));
      }
    },
  };
}

export default createRegisterPage();
