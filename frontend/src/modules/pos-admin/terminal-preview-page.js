// @ts-check
/**
 * /pos-admin/terminals/:id/preview — a read-only preview of a terminal's published layouts.
 *
 * It reads the terminal and each assigned profile's published version with `catalog.read`, never the live POS
 * context, so it needs no shift, no cashier account and no POS permission. Tiles, tabs and a layout switch show
 * what cashiers see; the cart, payments and sales stay in the register.
 */
import { announce } from '../../core/a11y.js';
import { html } from '../../core/html.js';
import { toast } from '../../components/app-toast.js';
import '../../components/pos/pos-page-tabs.js';
import '../../components/pos/pos-tile-grid.js';
import '../../styles/pos-admin.css';
import { posAdminDeps } from './deps.js';
import { activeTag, attributeText, errorText, formatDateTime, pageHead, productImageUrl } from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetPosAdminDeps} GetPosAdminDeps */
/** @typedef {import('./deps.js').PosAdminDeps} PosAdminDeps */
/** @typedef {import('../../components/pos/pos-page-tabs.js').PosPageTabs} PosPageTabs */
/** @typedef {import('../../components/pos/pos-tile-grid.js').PosTileGrid} PosTileGrid */

const HEX = /^#[0-9A-Fa-f]{6}$/;

/** @param {any} item @param {any[]} schema */
function publishedTile(item, schema) {
  const captions = (schema ?? [])
    .filter((f) => f.show_on_tile)
    .map((f) => attributeText(f, item.attributes?.[f.key]))
    .filter(Boolean);
  return {
    id: item.product_id,
    name: item.name ?? '',
    priceCentavos: item.price_centavos ?? item.price_override_centavos ?? item.base_price_centavos ?? 0,
    color: item.tile_color ?? null,
    imageUrl: item.has_image ? productImageUrl(item.product_id) : null,
    captions,
    badge: item.type === 'bundle' ? 'Bundle' : null,
    disabled: item.active === false,
    note: item.active === false ? 'archived product' : null,
  };
}

/** @param {PosAdminDeps} deps @param {any} terminal */
async function loadPublishedLayouts(deps, terminal) {
  const assigned = (Array.isArray(terminal.profiles) ? terminal.profiles : []).filter(
    (/** @type {any} */ p) => p.status !== 'archived' && p.published_version !== null,
  );
  return Promise.all(
    assigned.map(async (/** @type {any} */ p) => {
      const { data } = await deps.api.get(
        `/catalog/profiles/${encodeURIComponent(p.id)}/versions/${Number(p.published_version)}`,
      );
      return {
        id: p.id,
        name: p.name,
        isDefault: Boolean(p.is_default),
        version: Number(p.published_version),
        publishedAt: data.published_at ?? null,
        snapshot: data.snapshot ?? {},
      };
    }),
  );
}

/**
 * @param {GetPosAdminDeps} [getDeps]
 * @returns {Page}
 */
export function createTerminalPreviewPage(getDeps = posAdminDeps) {
  return {
    title: 'Terminal preview',
    permission: 'catalog.read',

    async render(container, params) {
      const deps = getDeps();
      /** @type {any} */
      let terminal;
      /** @type {any[]} */
      let layouts;
      try {
        terminal = (await deps.api.get(`/catalog/terminals/${encodeURIComponent(params.id)}`)).data;
        layouts = await loadPublishedLayouts(deps, terminal);
      } catch (error) {
        container.replaceChildren(
          html`${pageHead('Terminal preview')}
            <p class="alert alert--danger" role="alert">${errorText(error)}</p>`,
        );
        return;
      }

      const back = html`<a class="btn btn--neutral" href="/pos-admin/terminals">Back to terminals</a>`;
      if (layouts.length === 0) {
        container.replaceChildren(
          html`${pageHead(`Preview ${terminal.code}`, back)}
            <section class="card">
              <div class="card__body stack">
                <h2 class="card__title">${terminal.code} · ${terminal.name}</h2>
                <p class="text-muted">
                  This terminal has no published layout yet. Assign an active layout and publish it before cashiers can
                  use the terminal.
                </p>
                <p><a class="btn btn--primary" href="/pos-admin/profiles">Manage layouts</a></p>
              </div>
            </section>`,
        );
        return;
      }

      let selected = layouts.find((p) => p.isDefault) ?? layouts[0];

      const fragment = html`${pageHead(`Preview ${terminal.code}`, back)}
        <p class="text-muted">
          This is the published layout cashiers see on this terminal. It is read-only; shifts, sales and payments start
          in the register.
        </p>
        <section class="card">
          <div class="card__body terminal-preview">
            <div class="terminal-preview__bar">
              <div class="terminal-preview__meta">
                <h2 class="card__title">${terminal.code} · ${terminal.name}</h2>
                <p class="text-muted">${terminal.location ?? 'No location'} ${activeTag(Boolean(terminal.active))}</p>
              </div>
              ${
                layouts.length > 1
                  ? html`<label class="terminal-preview__layout field">
                      <span class="field__label">Layout</span>
                      <select class="select" data-profile>
                        ${layouts.map((p) => html`<option value="${p.id}">${p.name}</option>`)}
                      </select>
                    </label>`
                  : null
              }
            </div>
            <div class="preview" data-preview>
              <div class="preview__head" data-preview-head></div>
              <pos-page-tabs label="Preview subpages"></pos-page-tabs>
              <pos-tile-grid aria-label="Preview products" empty="No products on this subpage yet."></pos-tile-grid>
            </div>
          </div>
        </section>`;
      container.replaceChildren(fragment);

      const preview = /** @type {HTMLElement} */ (container.querySelector('[data-preview]'));
      const head = /** @type {HTMLElement} */ (container.querySelector('[data-preview-head]'));
      const tabs = /** @type {PosPageTabs} */ (container.querySelector('pos-page-tabs'));
      const grid = /** @type {PosTileGrid} */ (container.querySelector('pos-tile-grid'));
      const select = /** @type {HTMLSelectElement | null} */ (container.querySelector('[data-profile]'));
      if (select) select.value = selected.id;

      const showPage = (/** @type {number} */ index) => {
        const pages = selected.snapshot.pages ?? [];
        const page = pages[index] ?? pages[0];
        tabs.selected = page?.id ?? '';
        grid.layout = page?.layout ?? {};
        grid.tiles = (page?.items ?? []).map((/** @type {any} */ item) =>
          publishedTile(item, selected.snapshot.profile?.attribute_schema ?? []),
        );
      };

      const renderLayout = () => {
        const snapshot = selected.snapshot;
        const theme = snapshot.profile?.theme_color;
        preview.style.setProperty('--pos-theme', HEX.test(theme) ? theme : '#2261FA');
        head.replaceChildren(
          html`${
              snapshot.profile?.has_logo
                ? html`<img
                    class="preview__logo"
                    src="${`/api/v1/catalog/profiles/${encodeURIComponent(selected.id)}/logo`}"
                    alt=""
                    width="32"
                    height="32"
                  />`
                : null
            }
            <span>${selected.name}</span>
            <span class="tag tag--blue">Version ${selected.version}</span>
            ${selected.publishedAt ? html`<span class="text-muted">${formatDateTime(selected.publishedAt)}</span>` : null}`,
        );
        const pages = snapshot.pages ?? [];
        tabs.pages = pages.map((/** @type {any} */ p) => ({ id: p.id, name: p.name }));
        tabs.hidden = pages.length < 2;
        showPage(0);
      };

      select?.addEventListener('change', () => {
        const next = layouts.find((p) => p.id === select.value);
        if (!next) return;
        selected = next;
        renderLayout();
      });
      tabs.addEventListener('pos-page-select', (/** @type {any} */ event) => showPage(event.detail.index));
      grid.addEventListener('pos-tile-select', () => {
        announce('Preview only. Sales are made in the register.');
        toast.show({ message: 'Preview only — sales are made in the register.', tone: 'info' });
      });

      renderLayout();
    },
  };
}

export default createTerminalPreviewPage();
