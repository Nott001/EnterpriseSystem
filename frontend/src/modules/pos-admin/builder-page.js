// @ts-check
/**
 * /pos-admin/profiles/:id — the profile builder (spec 08 §3.2).
 *
 * - Pages and products: subpages (add, rename, delete, reorder, layout) and each subpage's placements
 *   (add from the library, reorder, price override, tile colour, custom values, remove). Reordering works by
 *   drag (Pointer Events), arrow keys on the handle and Move up/down buttons, each announced (ADR 029 item 18).
 * - A live preview with the same <pos-page-tabs> and <pos-tile-grid> the register uses.
 * - Settings: name, slug, theme colour (4.5:1 with white), logo, tax mode and VAT, payments, discount types,
 *   receipt text and custom fields (ADR 029 item 7).
 * - Versions: published history, view a snapshot, restore one as the draft (ADR 029 item 11).
 * - Validate shows path-specific problems; Publish needs re-auth and the current draft ETag (item 12).
 * Every draft edit changes the profile's ETag, which the page keeps from `meta.profile_etag`.
 * Without `catalog.manage` (Auditors) the builder is read-only.
 */
import { announce } from '../../core/a11y.js';
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { confirm } from '../../components/app-confirm.js';
import '../../components/app-form-field.js';
import '../../components/app-money-input.js';
import '../../components/app-modal.js';
import '../../components/app-tabs.js';
import { toast } from '../../components/app-toast.js';
import '../../components/pos/pos-page-tabs.js';
import '../../components/pos/pos-tile-grid.js';
import '../../styles/pos-admin.css';
import { goTo, posAdminDeps } from './deps.js';
import { attributeControl, fillAttributes, readAttributes } from './product-editor-page.js';
import { createReorderList } from './reorder.js';
import {
  centavosOf,
  errorText,
  FIELD_TYPES,
  formatDateTime,
  formDialog,
  MANAGE,
  money,
  pageHead,
  PAYMENT_METHODS,
  percentText,
  parsePercent,
  placementPrice,
  profileTags,
  showAlert,
  TAX_MODES,
  TEXT_FORMATS,
  tileFromPlacement,
  valueOf,
} from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetPosAdminDeps} GetPosAdminDeps */
/** @typedef {import('./deps.js').PosAdminDeps} PosAdminDeps */
/** @typedef {import('../../components/pos/pos-tile-grid.js').PosTileGrid} PosTileGrid */
/** @typedef {import('../../components/pos/pos-page-tabs.js').PosPageTabs} PosPageTabs */

const HEX = /^#[0-9A-Fa-f]{6}$/;

/**
 * WCAG contrast of white text on `hex` (the server checks the same 4.5:1, ADR 029 item 8).
 * @param {string} hex
 */
export function contrastWithWhite(hex) {
  if (!HEX.test(hex)) return 0;
  const channel = (/** @type {number} */ i) => {
    const c = parseInt(hex.slice(i, i + 2), 16) / 255;
    return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
  };
  const l = 0.2126 * channel(1) + 0.7152 * channel(3) + 0.0722 * channel(5);
  return 1.05 / (l + 0.05);
}

/**
 * A publish problem path in words, e.g. `pages.0.items.2.attributes.isbn` → "Meals, item 3 (Noli), ISBN".
 * @param {string} path
 * @param {any} profile
 */
export function describePath(path, profile) {
  const parts = path.split('.');
  /** @type {string[]} */
  const words = [];
  const schema = profile.attribute_schema ?? [];
  for (let i = 0; i < parts.length; i++) {
    const part = parts[i];
    const next = parts[i + 1];
    if (part === 'pages' && next !== undefined && /^\d+$/.test(next)) {
      const page = profile.pages?.[Number(next)];
      words.push(page ? `Subpage ${page.name}` : `Subpage ${Number(next) + 1}`);
      i++;
    } else if (part === 'items' && next !== undefined && /^\d+$/.test(next)) {
      const pageIndex = Number(parts[1]);
      const item = profile.pages?.[pageIndex]?.items?.[Number(next)];
      words.push(`item ${Number(next) + 1}${item ? ` (${item.product.name})` : ''}`);
      i++;
    } else if (part === 'attributes' && next !== undefined) {
      words.push(schema.find((/** @type {any} */ f) => f.key === next)?.label ?? next);
      i++;
    } else if (part === 'modifier_groups' && next !== undefined) {
      words.push(`modifier group ${Number(next) + 1}`);
      i++;
    } else if (part === 'discount_types' && next !== undefined) {
      words.push(`discount type ${Number(next) + 1}`);
      i++;
    } else if (part === 'pages') words.push('Subpages');
    else words.push(part.replace(/_/g, ' '));
  }
  return words.join(', ');
}

/** @param {any} layout */
function layoutText(layout) {
  return `${layout?.columns ?? 4} columns, size ${layout?.tile_size ?? 'M'}`;
}

/**
 * @param {GetPosAdminDeps} [getDeps]
 * @returns {Page}
 */
export function createBuilderPage(getDeps = posAdminDeps) {
  let alive = 0;
  return {
    title: 'Profile builder',
    permission: 'catalog.read',
    async render(container, params) {
      const ticket = ++alive;
      const deps = getDeps();
      const id = params.id ?? '';
      /** @type {any} */
      let profile;
      /** @type {any[]} */
      let discountTypes = [];
      try {
        [profile, discountTypes] = await Promise.all([
          deps.api.get(`/catalog/profiles/${id}`).then((r) => r.data),
          deps.api
            .get('/catalog/discount-types')
            .then((r) => r.data ?? [])
            .catch(() => []),
        ]);
      } catch (error) {
        container.replaceChildren(
          html`${pageHead('Profile builder')}
            <p class="alert alert--danger" role="alert">${errorText(error)}</p>`,
        );
        return;
      }
      if (ticket !== alive) return;
      const canManage = deps.session.can(MANAGE);
      const editable = () => canManage && profile.status === 'active';
      let selectedPageId = profile.pages[0]?.id ?? '';
      let previewPageId = selectedPageId;

      const fragment = html`<div data-head></div>
        <p><a class="btn btn--ghost btn--sm" href="/pos-admin">Back to profiles</a></p>
        <div class="alert alert--danger" role="alert" tabindex="-1" data-alert hidden>
          <span data-form-alert-text></span>
        </div>
        <section class="card" data-problems hidden>
          <div class="card__head">
            <h2 class="card__title">Fix these before publishing</h2>
          </div>
          <div class="card__body"><ul class="problem-list" data-problem-list></ul></div>
        </section>
        <app-tabs label="Profile builder sections">
          <section data-tab="Pages and products">
            <div class="builder">
              <div class="builder__pages">
                <section class="card">
                  <div class="card__head">
                    <h2 class="card__title">Subpages</h2>
                    <button type="button" class="btn btn--neutral btn--sm" data-add-page hidden>Add subpage</button>
                  </div>
                  <div class="card__body" data-pages></div>
                </section>
                <section class="card">
                  <div class="card__head">
                    <h2 class="card__title" data-page-title>Products</h2>
                    <div class="btn-row" data-page-actions></div>
                  </div>
                  <div class="card__body stack" data-items></div>
                </section>
              </div>
              <section class="card builder__preview">
                <div class="card__head"><h2 class="card__title">Preview</h2></div>
                <div class="card__body">
                  <div class="preview" data-preview>
                    <div class="preview__head" data-preview-head></div>
                    <pos-page-tabs label="Preview subpages"></pos-page-tabs>
                    <pos-tile-grid
                      aria-label="Preview products"
                      empty="No products on this subpage yet."
                    ></pos-tile-grid>
                  </div>
                  <p class="field__hint">Cashiers see this after you publish. Tiles of archived products are dimmed.</p>
                </div>
              </section>
            </div>
          </section>
          <section data-tab="Settings"><div data-settings></div></section>
          <section data-tab="Versions"><div data-versions></div></section>
        </app-tabs>`;
      container.replaceChildren(fragment);
      const alert = /** @type {HTMLElement} */ (container.querySelector('[data-alert]'));
      const preview = /** @type {HTMLElement} */ (container.querySelector('[data-preview]'));
      const tabs = /** @type {PosPageTabs} */ (container.querySelector('pos-page-tabs'));
      const grid = /** @type {PosTileGrid} */ (container.querySelector('pos-tile-grid'));

      const pagesList = createReorderList({
        label: 'Subpages',
        name: (/** @type {any} */ p) => p.name,
        key: (/** @type {any} */ p) => p.id,
        empty: 'No subpages yet. Add one, for example Meals or Drinks.',
        content: (/** @type {any} */ p) =>
          html`<button
              type="button"
              class="btn btn--ghost reorder__name"
              data-select-page="${p.id}"
              aria-pressed="${p.id === selectedPageId ? 'true' : 'false'}"
            >
              ${p.name}
            </button>
            <span class="reorder__meta">${`${p.items.length} ${p.items.length === 1 ? 'product' : 'products'}`}</span>`,
        onMove: async (order) => {
          try {
            const result = await deps.api.put(`/catalog/profiles/${profile.id}/pages/order`, {
              page_ids: order.map((p) => p.id),
            });
            profile = result.data;
            refresh();
          } catch (error) {
            fail(error);
          }
        },
      });
      /** @type {HTMLElement} */ (container.querySelector('[data-pages]')).append(pagesList.element);

      /** @type {ReturnType<typeof createReorderList> | null} */
      let itemsList = null;

      const selectedPage = () => profile.pages.find((/** @type {any} */ p) => p.id === selectedPageId) ?? null;

      /** @param {unknown} error */
      const fail = async (error) => {
        if (error instanceof ApiError && error.status === 412) {
          showAlert(
            alert,
            'Someone else changed this profile. The latest version has been loaded; make your change again.',
          );
          await reload();
          return;
        }
        showAlert(alert, errorText(error));
      };

      const reload = async () => {
        profile = (await deps.api.get(`/catalog/profiles/${profile.id}`)).data;
        refresh();
      };

      /** Applies a page response (data = page, meta.profile_etag). @param {any} result */
      const applyPage = (result) => {
        const page = result.data;
        const index = profile.pages.findIndex((/** @type {any} */ p) => p.id === page.id);
        if (index >= 0) profile.pages[index] = page;
        else profile.pages.push(page);
        if (result.meta?.profile_etag) profile.etag = result.meta.profile_etag;
        profile.has_unpublished_changes = true;
        refresh();
      };

      const drawHead = () => {
        const head = /** @type {HTMLElement} */ (container.querySelector('[data-head]'));
        head.replaceChildren(
          html`${pageHead(
              profile.name,
              canManage
                ? html`${profile.status === 'active' ? html`<button type="button" class="btn btn--neutral" data-validate>Validate</button>` : null}
                    ${profile.status === 'active' ? html`<button type="button" class="btn btn--primary" data-publish>Publish</button>` : null}
                    <button type="button" class="btn btn--ghost" data-duplicate>Duplicate</button>
                    ${
                      profile.status === 'active'
                        ? html`<button type="button" class="btn btn--danger-ghost" data-archive>Archive</button>`
                        : html`<button type="button" class="btn btn--neutral" data-unarchive>Unarchive</button>`
                    }`
                : null,
            )}
            <p class="tag-row">
              ${profileTags(profile)}${!canManage ? html`<span class="tag tag--gray">Read only</span>` : null}
            </p>`,
        );
      };

      const drawPages = () => {
        pagesList.update(profile.pages);
        for (const row of pagesList.element.querySelectorAll('.reorder__row')) {
          row.classList.toggle('is-selected', row.getAttribute('data-key') === selectedPageId);
        }
        /** @type {HTMLElement} */ (container.querySelector('[data-add-page]')).hidden = !editable();
      };

      const drawItems = () => {
        const page = selectedPage();
        const title = /** @type {HTMLElement} */ (container.querySelector('[data-page-title]'));
        const actions = /** @type {HTMLElement} */ (container.querySelector('[data-page-actions]'));
        const body = /** @type {HTMLElement} */ (container.querySelector('[data-items]'));
        title.textContent = page ? `Products on ${page.name}` : 'Products';
        actions.replaceChildren(
          page && editable()
            ? html`<button type="button" class="btn btn--neutral btn--sm" data-add-items>Add products</button>
                <button type="button" class="btn btn--ghost btn--sm" data-edit-page>Subpage settings</button>
                <button type="button" class="btn btn--danger-ghost btn--sm" data-delete-page>Delete subpage</button>`
            : html``,
        );
        if (!page) {
          body.replaceChildren(html`<p class="text-muted">Add a subpage first.</p>`);
          itemsList = null;
          return;
        }
        itemsList = createReorderList({
          label: `Products on ${page.name}`,
          disabled: !editable(),
          name: (/** @type {any} */ item) => item.product.name,
          key: (/** @type {any} */ item) => item.product.id,
          empty: 'No products on this subpage yet.',
          content: (/** @type {any} */ item, index) =>
            html`<span class="reorder__name">${item.product.name}</span>
              <span class="reorder__meta"
                >${placementPrice(item)}${item.product.active ? '' : ' · archived'}${item.tile_color ? ` · colour ${item.tile_color}` : ''}</span
              >
              ${
                editable()
                  ? html`<span class="reorder__actions">
                      <button type="button" class="btn btn--ghost btn--sm" data-edit-item="${String(index)}">
                        Edit<span class="visually-hidden">${` ${item.product.name}`}</span>
                      </button>
                      <button type="button" class="btn btn--danger-ghost btn--sm" data-remove-item="${String(index)}">
                        Remove<span class="visually-hidden">${` ${item.product.name}`}</span>
                      </button>
                    </span>`
                  : null
              }`,
          onMove: async (order) => {
            await saveItems(page, order);
          },
        });
        itemsList.update(page.items);
        body.replaceChildren(html`<p class="field__hint">${layoutText(page.layout)}.</p>`, itemsList.element);
      };

      const drawPreview = () => {
        preview.style.setProperty('--pos-theme', HEX.test(profile.theme_color) ? profile.theme_color : '#2261FA');
        const head = /** @type {HTMLElement} */ (container.querySelector('[data-preview-head]'));
        head.replaceChildren(
          html`${profile.has_logo ? html`<img class="preview__logo" src="${`/api/v1/catalog/profiles/${profile.id}/logo`}" alt="" width="32" height="32" />` : null}<span
              >${profile.name}</span
            >`,
        );
        if (!profile.pages.some((/** @type {any} */ p) => p.id === previewPageId))
          previewPageId = profile.pages[0]?.id ?? '';
        tabs.pages = profile.pages.map((/** @type {any} */ p) => ({ id: p.id, name: p.name }));
        tabs.selected = previewPageId;
        const page = profile.pages.find((/** @type {any} */ p) => p.id === previewPageId);
        grid.layout = page?.layout ?? {};
        grid.tiles = (page?.items ?? []).map((/** @type {any} */ item) =>
          tileFromPlacement(item, profile.attribute_schema),
        );
      };

      /**
       * Where focus is inside a reorder list, so a redraw after saving can put it back on the same control of
       * the same row (WCAG 2.4.3: a move must not drop focus to the page).
       */
      const focusMark = () => {
        const active = document.activeElement;
        if (!(active instanceof HTMLElement) || !container.contains(active)) return null;
        const row = active.closest('[data-key]');
        const list = active.closest('ul.reorder');
        const control = ['data-handle', 'data-up', 'data-down', 'data-select-page'].find((a) => active.hasAttribute(a));
        if (!row || !list || !control) return null;
        return { list: list.getAttribute('aria-label') ?? '', key: row.getAttribute('data-key') ?? '', control };
      };
      /** @param {ReturnType<typeof focusMark>} mark */
      const restoreFocus = (mark) => {
        if (!mark) return;
        const list = Array.from(container.querySelectorAll('ul.reorder')).find(
          (l) => l.getAttribute('aria-label') === mark.list,
        );
        const row = list?.querySelector(`[data-key="${CSS.escape(mark.key)}"]`);
        if (!row) return;
        const wanted = /** @type {HTMLButtonElement | null} */ (row.querySelector(`[${mark.control}]`));
        const fallback = /** @type {HTMLButtonElement | null} */ (row.querySelector('[data-handle]'));
        (wanted && !wanted.disabled ? wanted : fallback)?.focus();
      };

      const refresh = () => {
        const mark = focusMark();
        if (!profile.pages.some((/** @type {any} */ p) => p.id === selectedPageId))
          selectedPageId = profile.pages[0]?.id ?? '';
        drawHead();
        drawPages();
        drawItems();
        drawPreview();
        drawSettings();
        restoreFocus(mark);
      };

      /** @param {any} page @param {any[]} items */
      const saveItems = async (page, items) => {
        try {
          const body = {
            items: items.map((item) => ({
              product_id: item.product.id,
              price_override_centavos: item.price_override_centavos ?? null,
              tile_color: item.tile_color ?? null,
              attributes: item.attributes && Object.keys(item.attributes).length ? item.attributes : null,
            })),
          };
          applyPage(await deps.api.put(`/catalog/pages/${page.id}/items`, body, { ifMatch: page.etag }));
          return true;
        } catch (error) {
          if (error instanceof ApiError && Object.keys(error.errors).length) {
            showAlert(alert, Object.values(error.errors).flat().join(' '));
            await reload();
          } else await fail(error);
          return false;
        }
      };

      // ---- Subpages ----
      /** @param {any | null} page */
      const pageDialog = (page) =>
        formDialog({
          heading: page ? `Settings of ${page.name}` : 'Add subpage',
          size: 'sm',
          fields: html`<app-form-field label="Name" required
              ><input class="input" name="name" maxlength="64" autocomplete="off"
            /></app-form-field>
            <app-form-field label="Columns on large screens" hint="2 to 8. Phones show 2, tablets as many as fit.">
              <input class="input" type="number" name="layout.columns" min="2" max="8" />
            </app-form-field>
            <app-form-field label="Tile size">
              <select class="select" name="layout.tile_size">
                <option value="S">Small</option>
                <option value="M">Medium</option>
                <option value="L">Large</option>
              </select>
            </app-form-field>
            <label class="check-line"><input type="checkbox" name="layout.show_images" /> Show images</label>
            <label class="check-line"><input type="checkbox" name="layout.show_prices" /> Show prices</label>`,
          onOpen: (form) => {
            const layout = {
              columns: 4,
              tile_size: 'M',
              show_images: true,
              show_prices: true,
              ...(page?.layout ?? {}),
            };
            /** @type {HTMLInputElement} */ (form.elements.namedItem('name')).value = page?.name ?? '';
            /** @type {HTMLInputElement} */ (form.elements.namedItem('layout.columns')).value = String(layout.columns);
            /** @type {HTMLSelectElement} */ (form.elements.namedItem('layout.tile_size')).value = layout.tile_size;
            /** @type {HTMLInputElement} */ (form.elements.namedItem('layout.show_images')).checked =
              layout.show_images;
            /** @type {HTMLInputElement} */ (form.elements.namedItem('layout.show_prices')).checked =
              layout.show_prices;
          },
          collect: (form) => {
            const name = valueOf(form, 'name');
            const columns = Number(valueOf(form, 'layout.columns'));
            /** @type {Record<string, string>} */
            const errors = {};
            if (!name) errors.name = 'Enter a name.';
            if (!Number.isInteger(columns) || columns < 2 || columns > 8)
              errors['layout.columns'] = 'Enter a number from 2 to 8.';
            if (Object.keys(errors).length) return { errors };
            return {
              body: {
                name,
                layout: {
                  columns,
                  tile_size: valueOf(form, 'layout.tile_size'),
                  show_images: /** @type {HTMLInputElement} */ (form.elements.namedItem('layout.show_images')).checked,
                  show_prices: /** @type {HTMLInputElement} */ (form.elements.namedItem('layout.show_prices')).checked,
                },
              },
            };
          },
          save: (body) =>
            page
              ? deps.api.patch(`/catalog/pages/${page.id}`, body, { ifMatch: page.etag })
              : deps.api.post(`/catalog/profiles/${profile.id}/pages`, body),
        });

      // ---- Placements ----
      const pickProducts = () => {
        /** @type {Map<string, any>} */
        const chosen = new Map();
        return formDialog({
          heading: `Add products to ${selectedPage()?.name ?? 'subpage'}`,
          saveLabel: 'Add to subpage',
          fields: html`<app-form-field
              label="Search the library"
              hint="At least 2 letters of the name or SKU, then press Enter."
            >
              <input class="input" type="search" name="q" autocomplete="off" maxlength="100" />
            </app-form-field>
            <fieldset>
              <legend class="visually-hidden">Matching products</legend>
              <div class="plain-list picker-results" data-results></div>
            </fieldset>
            <p class="field__hint" data-count aria-live="polite">No products chosen.</p>`,
          onOpen: (form) => {
            const results = /** @type {HTMLElement} */ (form.querySelector('[data-results]'));
            const count = /** @type {HTMLElement} */ (form.querySelector('[data-count]'));
            const search = /** @type {HTMLInputElement} */ (form.elements.namedItem('q'));
            // Only the latest search may render: the first load can answer after a search the user typed,
            // and must not overwrite its results.
            let latest = 0;
            const run = async () => {
              const ticket = ++latest;
              const q = search.value.trim();
              const found =
                (
                  await deps.api.get('/catalog/products', {
                    query: { q: q.length >= 2 ? q : undefined, filter: { active: '1' }, page: { size: 25 } },
                  })
                ).data ?? [];
              if (ticket !== latest) return;
              results.replaceChildren(
                ...(found.length
                  ? found.map(
                      (/** @type {any} */ p) =>
                        html`<label class="check-line"
                          ><input type="checkbox" value="${p.id}" /> ${p.name}
                          <span class="text-muted"
                            >${p.sku} · ${money(p.base_price_centavos)}${p.type === 'bundle' ? ' · bundle' : ''}</span
                          ></label
                        >`,
                    )
                  : [html`<p class="text-muted">No products match.</p>`]),
              );
              for (const box of results.querySelectorAll('input[type="checkbox"]')) {
                const input = /** @type {HTMLInputElement} */ (box);
                input.checked = chosen.has(input.value);
                const product = found.find((/** @type {any} */ p) => p.id === input.value);
                input.addEventListener('change', () => {
                  if (input.checked) chosen.set(input.value, product);
                  else chosen.delete(input.value);
                  count.textContent = `${chosen.size} ${chosen.size === 1 ? 'product' : 'products'} chosen.`;
                });
              }
              announce(`${found.length} ${found.length === 1 ? 'product' : 'products'} found.`);
            };
            search.addEventListener('keydown', (event) => {
              if (event.key === 'Enter') {
                event.preventDefault();
                void run();
              }
            });
            void run();
          },
          collect: () => (chosen.size === 0 ? null : { body: { products: Array.from(chosen.values()) } }),
          save: async (body) => {
            const page = selectedPage();
            const added = /** @type {any[]} */ (body.products).map((p) => ({
              product: p,
              price_override_centavos: null,
              tile_color: null,
              attributes: {},
            }));
            const ok = await saveItems(page, [...page.items, ...added]);
            return ok ? added.length : null;
          },
        });
      };

      /** @param {number} index */
      const editItem = (index) => {
        const page = selectedPage();
        const item = page.items[index];
        const schema = profile.attribute_schema ?? [];
        return formDialog({
          heading: `Edit ${item.product.name} on ${page.name}`,
          fields: html`<app-form-field
              label="Price in this profile"
              hint="${`Leave empty to use the library price, ${money(item.product.base_price_centavos)}. Applies wherever this profile shows the product.`}"
            >
              <app-money-input name="price_override_centavos" min="1" max="1000000000"></app-money-input>
            </app-form-field>
            <app-form-field label="Tile colour" hint="Leave empty for the theme colour. White text must reach 4.5:1.">
              <span class="color-field">
                <input
                  class="input"
                  name="tile_color"
                  maxlength="7"
                  placeholder="#1F4E79"
                  autocomplete="off"
                  spellcheck="false"
                />
                <input type="color" aria-label="Pick a tile colour" data-color-picker />
              </span>
            </app-form-field>
            ${
              schema.length
                ? html`<fieldset class="stack">
                    <legend class="field__label">Custom values (shared by every placement in this profile)</legend>
                    ${schema.map((/** @type {any} */ f) => attributeControl(f, `attributes.${f.key}`))}
                  </fieldset>`
                : null
            }`,
          onOpen: (form) => {
            if (item.price_override_centavos !== null && item.price_override_centavos !== undefined) {
              form.querySelector('app-money-input')?.setAttribute('value', String(item.price_override_centavos));
            }
            const text = /** @type {HTMLInputElement} */ (form.elements.namedItem('tile_color'));
            const picker = /** @type {HTMLInputElement} */ (form.querySelector('[data-color-picker]'));
            text.value = item.tile_color ?? '';
            picker.value = item.tile_color ?? '#2261fa';
            picker.addEventListener('input', () => (text.value = picker.value.toUpperCase()));
            fillAttributes(form, schema, item.attributes ?? {}, (k) => `attributes.${k}`);
          },
          collect: (form) => {
            const colour = valueOf(form, 'tile_color').toUpperCase();
            if (colour && !HEX.test(colour)) return { errors: { tile_color: 'Use the form #RRGGBB.' } };
            if (colour && contrastWithWhite(colour) < 4.5)
              return {
                errors: { tile_color: 'Choose a darker colour: white text needs a contrast of at least 4.5:1.' },
              };
            return {
              body: {
                price_override_centavos: centavosOf(form, 'price_override_centavos'),
                tile_color: colour || null,
                attributes: readAttributes(form, schema, (k) => `attributes.${k}`),
              },
            };
          },
          save: async (body) => {
            // Price and custom values are per profile: copy them to the product's other placements on this page.
            const items = page.items.map((/** @type {any} */ it, /** @type {number} */ i) =>
              it.product.id === item.product.id
                ? {
                    ...it,
                    price_override_centavos: body.price_override_centavos,
                    attributes: body.attributes,
                    tile_color: i === index ? body.tile_color : it.tile_color,
                  }
                : it,
            );
            const body2 = {
              items: items.map((/** @type {any} */ it) => ({
                product_id: it.product.id,
                price_override_centavos: it.price_override_centavos ?? null,
                tile_color: it.tile_color ?? null,
                attributes: it.attributes && Object.keys(it.attributes).length ? it.attributes : null,
              })),
            };
            try {
              return await deps.api.put(`/catalog/pages/${page.id}/items`, body2, { ifMatch: page.etag });
            } catch (error) {
              if (error instanceof ApiError && Object.keys(error.errors).length) {
                /** @type {Record<string, string[]>} */
                const mapped = {};
                for (const [k, m] of Object.entries(error.errors)) {
                  const match = /^items\.\d+\.(.+)$/.exec(k);
                  mapped[match ? match[1] : k] = m;
                }
                throw new ApiError({
                  status: error.status,
                  code: error.code,
                  title: error.title,
                  detail: error.detail,
                  errors: mapped,
                });
              }
              throw error;
            }
          },
        });
      };

      // ---- Settings ----
      const drawSettings = () => {
        const host = /** @type {HTMLElement} */ (container.querySelector('[data-settings]'));
        if (host.dataset.dirty === '1') return;
        const schema = profile.attribute_schema ?? [];
        const allowed = new Set(profile.discount_type_ids ?? []);
        const form = html`<form class="stack" novalidate data-settings-form>
          <p class="alert alert--danger" role="alert" tabindex="-1" data-settings-alert hidden></p>
          <section class="card">
            <div class="card__head"><h2 class="card__title">Store</h2></div>
            <div class="card__body stack">
              <div class="form-grid">
                <app-form-field label="Name" required
                  ><input class="input" name="name" maxlength="100" autocomplete="off"
                /></app-form-field>
                <app-form-field label="Short name in links" hint="Lowercase letters, digits and -."
                  ><input class="input" name="slug" maxlength="64" autocomplete="off" spellcheck="false"
                /></app-form-field>
              </div>
              <app-form-field
                label="Theme colour"
                hint="Used for tiles and the header. White text must reach a contrast of 4.5:1."
              >
                <span class="color-field">
                  <input class="input" name="theme_color" maxlength="7" autocomplete="off" spellcheck="false" />
                  <input type="color" aria-label="Pick a theme colour" data-theme-picker />
                </span>
              </app-form-field>
              <div class="stack" data-logo></div>
            </div>
          </section>
          <section class="card">
            <div class="card__head"><h2 class="card__title">Tax, payments and discounts</h2></div>
            <div class="card__body stack">
              <div class="form-grid">
                <app-form-field label="Tax">
                  <select class="select" name="tax_mode">
                    ${Object.entries(TAX_MODES).map(([v, l]) => html`<option value="${v}">${l}</option>`)}
                  </select>
                </app-form-field>
                <app-form-field label="VAT rate (%)"
                  ><input class="input" name="vat_ppm" inputmode="decimal" maxlength="8" autocomplete="off"
                /></app-form-field>
              </div>
              <fieldset class="stack">
                <legend class="field__label">Payment methods</legend>
                <div class="check-grid">
                  ${Object.entries(PAYMENT_METHODS).map(([v, l]) => html`<label><input type="checkbox" name="payment_methods" value="${v}" /> ${l}</label>`)}
                </div>
              </fieldset>
              <fieldset class="stack">
                <legend class="field__label">Discounts cashiers may apply</legend>
                <div class="check-grid">
                  ${discountTypes.map(
                    (/** @type {any} */ d) =>
                      html`<label
                        ><input type="checkbox" name="discount_type_ids" value="${d.id}" /> ${d.name}
                        (${percentText(d.rate_ppm)})${d.active ? '' : ' · inactive'}</label
                      >`,
                  )}
                </div>
                <p class="field__hint">The statutory Senior/PWD discount needs "Prices include VAT".</p>
              </fieldset>
            </div>
          </section>
          <section class="card">
            <div class="card__head"><h2 class="card__title">Receipt</h2></div>
            <div class="card__body stack">
              <app-form-field label="Header">
                <textarea class="textarea" name="receipt_header" maxlength="500" rows="2"></textarea>
              </app-form-field>
              <app-form-field label="Footer">
                <textarea class="textarea" name="receipt_footer" maxlength="500" rows="2"></textarea>
              </app-form-field>
            </div>
          </section>
          <section class="card">
            <div class="card__head">
              <h2 class="card__title">Custom fields</h2>
              <button type="button" class="btn btn--neutral btn--sm" data-add-field>Add field</button>
            </div>
            <div class="card__body stack">
              <p class="field__hint">
                Extra details for products in this profile, for example Author and ISBN for books. Up to 20.
              </p>
              <div class="field-rows" data-fields></div>
            </div>
          </section>
          <div class="btn-row"><button type="submit" class="btn btn--primary">Save settings</button></div>
        </form>`;
        const formEl = /** @type {HTMLFormElement} */ (form.querySelector('form'));
        /** @type {any[]} */
        let fields = structuredClone(schema);
        const fieldsHost = /** @type {HTMLElement} */ (form.querySelector('[data-fields]'));
        const drawFields = () => {
          fieldsHost.replaceChildren(
            ...(fields.length === 0
              ? [html`<p class="text-muted">No custom fields.</p>`]
              : fields.map(
                  (f, i) =>
                    html`<fieldset class="field-row">
                      <legend class="field__label">${`Field ${i + 1}`}</legend>
                      <app-form-field label="Label" required
                        ><input class="input" name="${`attribute_schema.${i}.label`}" maxlength="64" autocomplete="off"
                      /></app-form-field>
                      <app-form-field
                        label="Key"
                        hint="Lowercase letters, digits and _; starts with a letter."
                        required
                      >
                        <input
                          class="input"
                          name="${`attribute_schema.${i}.key`}"
                          maxlength="32"
                          autocomplete="off"
                          spellcheck="false"
                        />
                      </app-form-field>
                      <app-form-field label="Type">
                        <select class="select" name="${`attribute_schema.${i}.type`}">
                          ${Object.entries(FIELD_TYPES).map(([v, l]) => html`<option value="${v}">${l}</option>`)}
                        </select>
                      </app-form-field>
                      <app-form-field label="Text format" hint="Text fields only.">
                        <select class="select" name="${`attribute_schema.${i}.format`}">
                          ${Object.entries(TEXT_FORMATS).map(([v, l]) => html`<option value="${v}">${l}</option>`)}
                        </select>
                      </app-form-field>
                      <app-form-field label="Maximum length" hint="Text fields only, 1 to 255.">
                        <input
                          class="input"
                          type="number"
                          min="1"
                          max="255"
                          name="${`attribute_schema.${i}.max_length`}"
                        />
                      </app-form-field>
                      <app-form-field label="Choices" hint="Choice lists only; separate with commas.">
                        <input
                          class="input"
                          name="${`attribute_schema.${i}.options`}"
                          maxlength="2000"
                          autocomplete="off"
                        />
                      </app-form-field>
                      <div class="check-grid">
                        <label
                          ><input type="checkbox" name="${`attribute_schema.${i}.required`}" /> Required to
                          publish</label
                        >
                        <label
                          ><input type="checkbox" name="${`attribute_schema.${i}.show_on_tile`}" /> Show on tile</label
                        >
                        <label
                          ><input type="checkbox" name="${`attribute_schema.${i}.show_on_receipt`}" /> Show on
                          receipt</label
                        >
                      </div>
                      <div class="btn-row">
                        <button type="button" class="btn btn--danger-ghost btn--sm" data-remove-field="${String(i)}">
                          Remove field<span class="visually-hidden">${` ${f.label || i + 1}`}</span>
                        </button>
                      </div>
                    </fieldset>`,
                )),
          );
          fields.forEach((f, i) => {
            /** @param {string} n @param {unknown} v */
            const set = (n, v) => {
              const el = /** @type {HTMLInputElement} */ (formEl.elements.namedItem(`attribute_schema.${i}.${n}`));
              if (el.type === 'checkbox') el.checked = Boolean(v);
              else el.value = v === null || v === undefined ? '' : String(v);
            };
            set('label', f.label);
            set('key', f.key);
            set('type', f.type ?? 'text');
            set('format', f.format ?? 'none');
            set('max_length', f.max_length);
            set('options', (f.options ?? []).join(', '));
            set('required', f.required);
            set('show_on_tile', f.show_on_tile);
            set('show_on_receipt', f.show_on_receipt);
          });
        };
        const readFields = () => {
          fields = fields.map((_f, i) => {
            const v = (/** @type {string} */ n) => valueOf(formEl, `attribute_schema.${i}.${n}`);
            const c = (/** @type {string} */ n) =>
              /** @type {HTMLInputElement} */ (formEl.elements.namedItem(`attribute_schema.${i}.${n}`)).checked;
            const type = v('type');
            /** @type {Record<string, unknown>} */
            const field = {
              key: v('key'),
              label: v('label'),
              type,
              required: c('required'),
              show_on_tile: c('show_on_tile'),
              show_on_receipt: c('show_on_receipt'),
            };
            if (type === 'text') {
              field.format = v('format');
              if (v('max_length')) field.max_length = Number(v('max_length'));
            }
            if (type === 'select')
              field.options = v('options')
                .split(',')
                .map((o) => o.trim())
                .filter(Boolean);
            return field;
          });
        };
        host.replaceChildren(form);
        drawFields();

        /** @param {string} n @param {string} v */
        const set = (n, v) => {
          const el = /** @type {HTMLInputElement} */ (formEl.elements.namedItem(n));
          el.value = v;
        };
        set('name', profile.name);
        set('slug', profile.slug);
        set('theme_color', profile.theme_color);
        set('tax_mode', profile.tax_mode);
        set('vat_ppm', percentText(profile.vat_ppm).replace('%', ''));
        set('receipt_header', profile.receipt_header ?? '');
        set('receipt_footer', profile.receipt_footer ?? '');
        const picker = /** @type {HTMLInputElement} */ (formEl.querySelector('[data-theme-picker]'));
        picker.value = HEX.test(profile.theme_color) ? profile.theme_color.toLowerCase() : '#2261fa';
        picker.addEventListener('input', () => set('theme_color', picker.value.toUpperCase()));
        for (const box of formEl.querySelectorAll('input[name="payment_methods"]')) {
          /** @type {HTMLInputElement} */ (box).checked = (profile.payment_methods ?? []).includes(
            /** @type {HTMLInputElement} */ (box).value,
          );
        }
        for (const box of formEl.querySelectorAll('input[name="discount_type_ids"]')) {
          /** @type {HTMLInputElement} */ (box).checked = allowed.has(/** @type {HTMLInputElement} */ (box).value);
        }
        drawLogo(/** @type {HTMLElement} */ (formEl.querySelector('[data-logo]')));

        const settingsAlert = /** @type {HTMLElement} */ (formEl.querySelector('[data-settings-alert]'));
        if (!editable()) {
          for (const el of formEl.querySelectorAll('input, select, textarea, button'))
            /** @type {HTMLInputElement} */ (el).disabled = true;
          for (const el of formEl.querySelectorAll('[data-add-field], [data-remove-field], button[type="submit"]'))
            /** @type {HTMLElement} */ (el).hidden = true;
          return;
        }
        formEl.addEventListener('input', () => (host.dataset.dirty = '1'));
        formEl.addEventListener('click', (event) => {
          const t = /** @type {HTMLElement} */ (event.target).closest('button');
          if (!t) return;
          if (t.hasAttribute('data-add-field')) {
            readFields();
            if (fields.length >= 20) return showAlert(settingsAlert, 'A profile has at most 20 custom fields.');
            fields.push({
              key: '',
              label: '',
              type: 'text',
              format: 'none',
              required: false,
              show_on_tile: false,
              show_on_receipt: false,
            });
            drawFields();
            /** @type {HTMLElement | null} */ (
              formEl.querySelector(`[name="attribute_schema.${fields.length - 1}.label"]`)
            )?.focus();
            host.dataset.dirty = '1';
          } else if (t.dataset.removeField !== undefined) {
            readFields();
            fields.splice(Number(t.dataset.removeField), 1);
            drawFields();
            announce(
              'Field removed. Save settings to apply; its values are removed from every product in this profile.',
            );
            host.dataset.dirty = '1';
          }
        });
        formEl.addEventListener('submit', async (event) => {
          event.preventDefault();
          for (const f of formEl.querySelectorAll('app-form-field[error]')) f.removeAttribute('error');
          showAlert(settingsAlert, '');
          readFields();
          const theme = valueOf(formEl, 'theme_color').toUpperCase();
          const vat = parsePercent(valueOf(formEl, 'vat_ppm'));
          /** @type {Record<string, string>} */
          const errors = {};
          if (!valueOf(formEl, 'name')) errors.name = 'Enter a name.';
          if (!HEX.test(theme)) errors.theme_color = 'Use the form #RRGGBB.';
          else if (contrastWithWhite(theme) < 4.5)
            errors.theme_color = 'Choose a darker colour: white text needs a contrast of at least 4.5:1.';
          if (vat === null) errors.vat_ppm = 'Enter a percentage from 0 to 100.';
          if (Object.keys(errors).length) return markErrors(formEl, settingsAlert, errors);
          const body = {
            name: valueOf(formEl, 'name'),
            slug: valueOf(formEl, 'slug'),
            theme_color: theme,
            tax_mode: valueOf(formEl, 'tax_mode'),
            vat_ppm: vat,
            payment_methods: Array.from(formEl.querySelectorAll('input[name="payment_methods"]:checked')).map(
              (b) => /** @type {HTMLInputElement} */ (b).value,
            ),
            discount_type_ids: Array.from(formEl.querySelectorAll('input[name="discount_type_ids"]:checked')).map(
              (b) => /** @type {HTMLInputElement} */ (b).value,
            ),
            receipt_header: valueOf(formEl, 'receipt_header') || null,
            receipt_footer: valueOf(formEl, 'receipt_footer') || null,
            attribute_schema: fields,
          };
          const removed = (profile.attribute_schema ?? []).filter(
            (/** @type {any} */ f) => !fields.some((n) => n.key === f.key),
          );
          if (
            removed.length &&
            !(await confirm({
              title: `Remove ${removed.map((/** @type {any} */ f) => f.label).join(', ')}?`,
              body: 'The values of removed fields are deleted from every product in this profile.',
              confirmLabel: 'Remove and save',
              danger: true,
            }))
          )
            return;
          try {
            profile = (await deps.api.patch(`/catalog/profiles/${profile.id}`, body, { ifMatch: profile.etag })).data;
            delete host.dataset.dirty;
            toast.show({ message: 'Settings saved.', tone: 'success' });
            refresh();
          } catch (error) {
            if (error instanceof ApiError && Object.keys(error.errors).length)
              markErrors(formEl, settingsAlert, error.errors);
            else if (error instanceof ApiError && error.status === 412) {
              delete host.dataset.dirty;
              await fail(error);
            } else showAlert(settingsAlert, errorText(error));
          }
        });
      };

      /** @param {HTMLElement} host */
      const drawLogo = (host) => {
        host.replaceChildren(
          html`<p class="field__label">Logo</p>
            ${profile.has_logo ? html`<img class="thumb" src="${`/api/v1/catalog/profiles/${profile.id}/logo`}" alt="${`${profile.name} logo`}" width="96" height="96" />` : html`<p class="text-muted">No logo.</p>`}
            ${
              editable()
                ? html`<div class="btn-row">
                    <label class="btn btn--neutral">
                      <span>${profile.has_logo ? 'Replace logo' : 'Upload logo'}</span>
                      <input
                        type="file"
                        class="visually-hidden"
                        accept="image/jpeg,image/png,image/webp"
                        data-logo-file
                      />
                    </label>
                    ${profile.has_logo ? html`<button type="button" class="btn btn--danger-ghost" data-logo-remove>Remove logo</button>` : null}
                  </div>`
                : null
            }`,
        );
        host.querySelector('[data-logo-file]')?.addEventListener('change', async (event) => {
          const file = /** @type {HTMLInputElement} */ (event.target).files?.[0];
          if (!file) return;
          if (file.size > 5 * 1024 * 1024) return showAlert(alert, 'Choose an image of 5 MB or less.');
          const body = new FormData();
          body.append('image', file);
          try {
            profile = (await deps.api.post(`/catalog/profiles/${profile.id}/logo`, body)).data;
            toast.show({ message: 'Logo saved.', tone: 'success' });
            const settings = /** @type {HTMLElement} */ (container.querySelector('[data-settings]'));
            drawLogo(/** @type {HTMLElement} */ (settings.querySelector('[data-logo]')));
            drawPreview();
          } catch (error) {
            showAlert(alert, errorText(error));
          }
        });
        host.querySelector('[data-logo-remove]')?.addEventListener('click', async () => {
          try {
            profile = (await deps.api.del(`/catalog/profiles/${profile.id}/logo`)).data;
            const settings = /** @type {HTMLElement} */ (container.querySelector('[data-settings]'));
            drawLogo(/** @type {HTMLElement} */ (settings.querySelector('[data-logo]')));
            drawPreview();
          } catch (error) {
            showAlert(alert, errorText(error));
          }
        });
      };

      // ---- Versions ----
      const drawVersions = async () => {
        const host = /** @type {HTMLElement} */ (container.querySelector('[data-versions]'));
        try {
          const versions = (await deps.api.get(`/catalog/profiles/${profile.id}/versions`)).data ?? [];
          host.replaceChildren(
            versions.length === 0
              ? html`<p class="text-muted">Not published yet.</p>`
              : html`<ul class="plain-list">
                  ${versions.map(
                    (/** @type {any} */ v) =>
                      html`<li class="reorder__row">
                        <div class="reorder__content">
                          <span class="reorder__name">Version ${v.version}</span>
                          <span class="reorder__meta"
                            >${formatDateTime(v.published_at)} ·
                            ${v.published_by?.display_name ?? 'System'}${v.note ? ` · ${v.note}` : ''}</span
                          >
                          <span class="reorder__actions">
                            <button type="button" class="btn btn--ghost btn--sm" data-view="${String(v.version)}">
                              View<span class="visually-hidden">${` version ${v.version}`}</span>
                            </button>
                            ${editable() ? html`<button type="button" class="btn btn--ghost btn--sm" data-restore="${String(v.version)}">Restore as draft<span class="visually-hidden">${` version ${v.version}`}</span></button>` : null}
                          </span>
                        </div>
                      </li>`,
                  )}
                </ul>`,
          );
        } catch (error) {
          host.replaceChildren(html`<p class="alert alert--danger" role="alert">${errorText(error)}</p>`);
        }
      };

      /** @param {number} number */
      const viewVersion = async (number) => {
        const v = (await deps.api.get(`/catalog/profiles/${profile.id}/versions/${number}`)).data;
        const snapshot = v.snapshot ?? {};
        const pages = snapshot.pages ?? [];
        const fragment = html`<app-modal size="lg" heading="${`Version ${v.version} of ${profile.name}`}">
          <p>${formatDateTime(v.published_at)}${v.note ? ` · ${v.note}` : ''}</p>
          <div class="preview">
            <pos-page-tabs label="Version subpages"></pos-page-tabs>
            <pos-tile-grid aria-label="Version products"></pos-tile-grid>
          </div>
        </app-modal>`;
        const modal = /** @type {import('../../components/app-modal.js').AppModal} */ (fragment.firstElementChild);
        const vTabs = /** @type {PosPageTabs} */ (modal.querySelector('pos-page-tabs'));
        const vGrid = /** @type {PosTileGrid} */ (modal.querySelector('pos-tile-grid'));
        /** @type {HTMLElement} */ (modal.querySelector('.preview')).style.setProperty(
          '--pos-theme',
          snapshot.profile?.theme_color ?? '#2261FA',
        );
        const show = (/** @type {number} */ i) => {
          const page = pages[i];
          vGrid.layout = page?.layout ?? {};
          vGrid.tiles = (page?.items ?? []).map((/** @type {any} */ it) => ({
            id: it.product_id,
            name: it.name,
            priceCentavos: it.price_centavos,
            color: it.tile_color,
            badge: it.type === 'bundle' ? 'Bundle' : null,
            captions: (snapshot.profile?.attribute_schema ?? [])
              .filter((/** @type {any} */ f) => f.show_on_tile)
              .map((/** @type {any} */ f) => String(it.attributes?.[f.key] ?? '')),
          }));
        };
        modal.addEventListener('pos-page-select', (event) => show(/** @type {CustomEvent} */ (event).detail.index));
        modal.addEventListener('app-modal-close', () => modal.remove(), { once: true });
        document.body.append(modal);
        vTabs.pages = pages.map((/** @type {any} */ p) => ({ id: p.id, name: p.name }));
        show(0);
        modal.open();
      };

      // ---- Publishing ----
      /** @param {Array<{ path: string, message: string }>} problems */
      const showProblems = (problems) => {
        const card = /** @type {HTMLElement} */ (container.querySelector('[data-problems]'));
        const list = /** @type {HTMLElement} */ (container.querySelector('[data-problem-list]'));
        card.hidden = problems.length === 0;
        list.replaceChildren(
          ...problems.map(
            (p) =>
              html`<li><strong>${describePath(p.path, profile)}</strong>: ${p.message} <code>${p.path}</code></li>`,
          ),
        );
        if (problems.length) {
          card.tabIndex = -1;
          card.focus();
          announce(
            `${problems.length} ${problems.length === 1 ? 'problem' : 'problems'} to fix before publishing.`,
            'assertive',
          );
        }
      };

      const validate = async () => {
        try {
          const result = (await deps.api.post(`/catalog/profiles/${profile.id}/validate`)).data;
          showProblems(result.problems ?? []);
          if (result.valid) {
            toast.show({ message: 'Ready to publish.', tone: 'success' });
            announce('No problems found. Ready to publish.');
          }
          return Boolean(result.valid);
        } catch (error) {
          await fail(error);
          return false;
        }
      };

      const publish = async () => {
        if (!(await validate())) return;
        const next = (profile.published_version ?? 0) + 1;
        const result = await formDialog({
          heading: `Publish version ${next}`,
          saveLabel: 'Publish',
          size: 'sm',
          fields: html`<p>
              Terminals that use ${profile.name} switch to this version the next time they load their layout.
            </p>
            <app-form-field label="Note" hint="Optional, for the version history."
              ><input class="input" name="note" maxlength="255" autocomplete="off"
            /></app-form-field>`,
          collect: (form) => ({ body: { note: valueOf(form, 'note') || null } }),
          save: async (body) => {
            try {
              return (await deps.api.post(`/catalog/profiles/${profile.id}/publish`, body, { ifMatch: profile.etag }))
                .data;
            } catch (error) {
              if (error instanceof ApiError && error.problems.length) {
                showProblems(error.problems);
                return { failed: true };
              }
              throw error;
            }
          },
        });
        if (!result || result.failed) return;
        toast.show({ message: `Version ${result.version} published.`, tone: 'success' });
        announce(`Version ${result.version} published.`);
        showProblems([]);
        await reload();
        await drawVersions();
      };

      // ---- Events ----
      container.addEventListener('click', async (event) => {
        const t = /** @type {HTMLElement} */ (event.target).closest('button');
        if (!t || !container.contains(t)) return;
        try {
          if (t.dataset.selectPage) {
            selectedPageId = t.dataset.selectPage;
            previewPageId = selectedPageId;
            drawPages();
            drawItems();
            drawPreview();
            announce(`${selectedPage()?.name} selected.`);
          } else if (t.hasAttribute('data-add-page')) {
            const result = await pageDialog(null);
            if (result) {
              selectedPageId = result.data.id;
              applyPage(result);
              announce(`${result.data.name} added.`);
            }
          } else if (t.hasAttribute('data-edit-page')) {
            const result = await pageDialog(selectedPage());
            if (result) applyPage(result);
          } else if (t.hasAttribute('data-delete-page')) {
            const page = selectedPage();
            if (
              await confirm({
                title: `Delete ${page.name}?`,
                body: 'Its placements are removed from the draft. Published versions keep it until you publish again.',
                confirmLabel: 'Delete subpage',
                danger: true,
              })
            ) {
              profile = (await deps.api.del(`/catalog/pages/${page.id}`, { ifMatch: page.etag })).data;
              refresh();
              announce(`${page.name} deleted.`);
            }
          } else if (t.hasAttribute('data-add-items')) {
            const added = await pickProducts();
            if (added) announce(`${added} ${added === 1 ? 'product' : 'products'} added.`);
          } else if (t.dataset.editItem !== undefined) {
            const result = await editItem(Number(t.dataset.editItem));
            if (result) {
              applyPage(result);
              await reload();
            }
          } else if (t.dataset.removeItem !== undefined) {
            const page = selectedPage();
            const index = Number(t.dataset.removeItem);
            const name = page.items[index].product.name;
            const items = page.items.filter((/** @type {any} */ _it, /** @type {number} */ i) => i !== index);
            if (await saveItems(page, items)) announce(`${name} removed from ${page.name}.`);
          } else if (t.hasAttribute('data-validate')) await validate();
          else if (t.hasAttribute('data-publish')) await publish();
          else if (t.hasAttribute('data-duplicate')) {
            const copy = (await deps.api.post(`/catalog/profiles/${profile.id}/duplicate`)).data;
            toast.show({ message: `${copy.name} created.`, tone: 'success' });
            goTo(deps, `/pos-admin/profiles/${copy.id}`);
          } else if (t.hasAttribute('data-archive')) {
            if (
              await confirm({
                title: `Archive ${profile.name}?`,
                body: 'Archived profiles cannot be edited or assigned. A profile a terminal uses cannot be archived. You can unarchive it later.',
                confirmLabel: 'Archive profile',
                danger: true,
              })
            ) {
              profile = (await deps.api.post(`/catalog/profiles/${profile.id}/archive`)).data;
              refresh();
              toast.show({ message: `${profile.name} archived.`, tone: 'success' });
            }
          } else if (t.hasAttribute('data-unarchive')) {
            profile = (await deps.api.post(`/catalog/profiles/${profile.id}/unarchive`)).data;
            refresh();
            toast.show({ message: `${profile.name} unarchived.`, tone: 'success' });
          } else if (t.dataset.view) await viewVersion(Number(t.dataset.view));
          else if (t.dataset.restore) {
            const number = Number(t.dataset.restore);
            if (
              await confirm({
                title: `Restore version ${number} as the draft?`,
                body: 'The draft settings, subpages and placements are replaced by this version. Products keep their current library data. Nothing changes on terminals until you publish.',
                confirmLabel: 'Restore as draft',
              })
            ) {
              profile = (
                await deps.api.post(
                  `/catalog/profiles/${profile.id}/versions/${number}/restore`,
                  {},
                  { ifMatch: profile.etag },
                )
              ).data;
              const settings = /** @type {HTMLElement} */ (container.querySelector('[data-settings]'));
              delete settings.dataset.dirty;
              refresh();
              toast.show({
                message: `Version ${number} restored as the draft. Publish to send it to terminals.`,
                tone: 'success',
              });
            }
          }
        } catch (error) {
          await fail(error);
        }
      });
      tabs.addEventListener('pos-page-select', (event) => {
        previewPageId = /** @type {CustomEvent} */ (event).detail.id;
        drawPreview();
      });

      refresh();
      await drawVersions();
    },
    destroy() {
      alive++;
    },
  };
}

/** @param {HTMLFormElement} form @param {HTMLElement} alert @param {Record<string, string | string[]>} errors */
function markErrors(form, alert, errors) {
  const unmatched = [];
  /** @type {HTMLElement | null} */
  let first = null;
  for (const [key, messages] of Object.entries(errors)) {
    const control = form.querySelector(`[name="${CSS.escape(key)}"]`);
    const field = control?.closest('app-form-field');
    const text = Array.isArray(messages) ? messages.join(' ') : messages;
    if (field) {
      field.setAttribute('error', text);
      first ??= /** @type {HTMLElement} */ (control);
    } else unmatched.push(text);
  }
  if (unmatched.length) showAlert(alert, unmatched.join(' '));
  else first?.focus();
}

export default createBuilderPage();
