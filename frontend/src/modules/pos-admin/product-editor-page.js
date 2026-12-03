// @ts-check
/**
 * /pos-admin/products/new and /pos-admin/products/:id — the product editor (spec 08 §3.3).
 *
 * - Details: type (fixed once created), SKU, barcode, name, description, base price, bundle discount,
 *   discount eligibility and status. Saves with If-Match. "Archive" is the only removal (ADR 029 item 5).
 * - Image: JPEG, PNG or WebP up to 5 MB, stored as WebP 160 and 480 px (VAL-05).
 * - Modifier groups (items): name, min and max choices, options with price deltas.
 * - Components (bundles): active items and quantities.
 * - Custom values per profile (ADR 029 item 6): one block for each profile the product is placed on,
 *   with that profile's fields; saving writes the values to every placement in that profile.
 * Without `catalog.manage` everything shows read-only.
 */
import { announce } from '../../core/a11y.js';
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { confirm } from '../../components/app-confirm.js';
import '../../components/app-form-field.js';
import '../../components/app-money-input.js';
import { toast } from '../../components/app-toast.js';
import '../../styles/pos-admin.css';
import { goTo, posAdminDeps } from './deps.js';
import {
  activeTag,
  centavosOf,
  errorText,
  formAlert,
  formDialog,
  MANAGE,
  money,
  pageHead,
  parsePercent,
  percentText,
  productImageUrl,
  showAlert,
  valueOf,
} from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetPosAdminDeps} GetPosAdminDeps */
/** @typedef {import('./deps.js').PosAdminDeps} PosAdminDeps */

const MAX_IMAGE_BYTES = 5 * 1024 * 1024;

/** @param {any | null} p @param {boolean} manage */
function detailsForm(p, manage) {
  const creating = p === null;
  return html`<form class="stack" novalidate data-details>
    ${formAlert()}
    ${
      creating
        ? html`<fieldset class="stack">
            <legend class="field__label">Type</legend>
            <label class="check-line"
              ><input type="radio" name="type" value="item" checked /> Item: sold on its own, may have modifiers</label
            >
            <label class="check-line"
              ><input type="radio" name="type" value="bundle" /> Bundle: several items sold together at a
              discount</label
            >
          </fieldset>`
        : html`<p><strong>Type:</strong> ${p.type === 'bundle' ? 'Bundle' : 'Item'}</p>`
    }
    <div class="form-grid">
      <app-form-field label="SKU" hint="Capital letters, digits, . _ or -." required>
        <input
          class="input"
          name="sku"
          maxlength="40"
          autocomplete="off"
          autocapitalize="characters"
          spellcheck="false"
        />
      </app-form-field>
      <app-form-field label="Barcode"
        ><input class="input" name="barcode" maxlength="64" autocomplete="off" inputmode="numeric"
      /></app-form-field>
    </div>
    <app-form-field label="Name" required
      ><input class="input" name="name" maxlength="150" autocomplete="off"
    /></app-form-field>
    <app-form-field label="Description">
      <textarea class="textarea" name="description" maxlength="500" rows="2"></textarea>
    </app-form-field>
    <div class="form-grid">
      <app-form-field label="Base price" hint="Each profile may override it." required>
        <app-money-input name="base_price_centavos" min="1" max="1000000000"></app-money-input>
      </app-form-field>
      <app-form-field label="Bundle discount (%)" hint="Bundles only; shown on receipts." data-bundle-only>
        <input class="input" name="bundle_discount_ppm" inputmode="decimal" maxlength="8" autocomplete="off" />
      </app-form-field>
    </div>
    <label class="check-line"
      ><input type="checkbox" name="discount_eligible" /> Customer discounts (Senior, Employee…) may apply</label
    >
    <label class="check-line"><input type="checkbox" name="active" /> Active</label>
    ${
      creating
        ? html`<div class="field">
            <label class="field__label" for="product-new-image">Image (optional)</label>
            <input
              class="input"
              type="file"
              id="product-new-image"
              name="new_image"
              accept="image/jpeg,image/png,image/webp"
              aria-describedby="product-new-image-hint"
            />
            <span class="field__hint" id="product-new-image-hint"
              >JPEG, PNG or WebP, up to 5 MB. POS tiles show it; without one they show the initials.</span
            >
          </div>`
        : null
    }
    ${manage ? html`<div class="btn-row"><button type="submit" class="btn btn--primary">${creating ? 'Create product' : 'Save details'}</button></div>` : null}
  </form>`;
}

/**
 * @param {PosAdminDeps} deps
 * @param {any} product
 */
function modifiersDialog(deps, product) {
  /** @type {any[]} */
  const groups = structuredClone(product.modifier_groups ?? []);
  const fields = html`<p class="text-muted">
      For example Size with Small (+₱0), Medium (+₱80) and Large (+₱120). A group with a minimum of 1 must be answered
      at the sale.
    </p>
    <div class="stack" data-groups></div>
    <button type="button" class="btn btn--neutral" data-add-group>Add modifier group</button>`;
  const list = /** @type {HTMLElement} */ (fields.querySelector('[data-groups]'));
  const draw = () => {
    list.replaceChildren(
      ...groups.map((g, gi) => {
        const block = html`<fieldset class="field-row" data-group="${gi}">
          <legend class="field__label">${`Group ${gi + 1}`}</legend>
          <app-form-field label="Group name" required
            ><input class="input" name="${`groups.${gi}.name`}" maxlength="64"
          /></app-form-field>
          <div class="form-grid">
            <app-form-field label="Minimum choices"
              ><input class="input" type="number" min="0" max="20" name="${`groups.${gi}.min_select`}"
            /></app-form-field>
            <app-form-field label="Maximum choices"
              ><input class="input" type="number" min="1" max="20" name="${`groups.${gi}.max_select`}"
            /></app-form-field>
          </div>
          <div class="stack" data-options></div>
          <div class="btn-row">
            <button type="button" class="btn btn--ghost btn--sm" data-add-option="${gi}">Add option</button>
            <button type="button" class="btn btn--danger-ghost btn--sm" data-remove-group="${gi}">
              Remove group<span class="visually-hidden">${` ${g.name || gi + 1}`}</span>
            </button>
          </div>
        </fieldset>`;
        const options = /** @type {HTMLElement} */ (block.querySelector('[data-options]'));
        options.append(
          ...g.options.map((/** @type {any} */ o, /** @type {number} */ oi) => {
            const row = html`<div class="form-grid" data-option="${oi}">
              <app-form-field label="${`Option ${oi + 1}`}" required
                ><input class="input" name="${`groups.${gi}.options.${oi}.name`}" maxlength="64"
              /></app-form-field>
              <app-form-field label="Price change">
                <app-money-input
                  name="${`groups.${gi}.options.${oi}.price_delta_centavos`}"
                  min="0"
                  max="1000000000"
                ></app-money-input>
              </app-form-field>
              <button type="button" class="btn btn--ghost btn--sm" data-remove-option="${`${gi}.${oi}`}">
                Remove<span class="visually-hidden">${` option ${o.name || oi + 1}`}</span>
              </button>
            </div>`;
            const money = /** @type {HTMLElement} */ (row.querySelector('app-money-input'));
            money.setAttribute('value', String(o.price_delta_centavos ?? 0));
            return row;
          }),
        );
        return block;
      }),
    );
    groups.forEach((g, gi) => {
      /** @param {string} n @param {unknown} v */
      const set = (n, v) => {
        const el = /** @type {HTMLInputElement | null} */ (list.querySelector(`[name="${n}"]`));
        if (el) el.value = String(v ?? '');
      };
      set(`groups.${gi}.name`, g.name);
      set(`groups.${gi}.min_select`, g.min_select);
      set(`groups.${gi}.max_select`, g.max_select);
      g.options.forEach((/** @type {any} */ o, /** @type {number} */ oi) =>
        set(`groups.${gi}.options.${oi}.name`, o.name),
      );
    });
  };
  /** Copies what is typed back into `groups` before redrawing. @param {HTMLFormElement} form */
  const read = (form) => {
    groups.forEach((g, gi) => {
      g.name = valueOf(form, `groups.${gi}.name`);
      g.min_select = Number(valueOf(form, `groups.${gi}.min_select`) || 0);
      g.max_select = Number(valueOf(form, `groups.${gi}.max_select`) || 1);
      g.options.forEach((/** @type {any} */ o, /** @type {number} */ oi) => {
        o.name = valueOf(form, `groups.${gi}.options.${oi}.name`);
        o.price_delta_centavos = centavosOf(form, `groups.${gi}.options.${oi}.price_delta_centavos`) ?? 0;
      });
    });
  };
  draw();
  return formDialog({
    heading: `Modifiers of ${product.name}`,
    size: 'lg',
    fields,
    onOpen: (form) => {
      form.addEventListener('click', (event) => {
        const t = /** @type {HTMLElement} */ (event.target).closest('button');
        if (!t) return;
        read(form);
        if (t.hasAttribute('data-add-group')) groups.push({ name: '', min_select: 0, max_select: 1, options: [] });
        else if (t.dataset.addOption !== undefined)
          groups[Number(t.dataset.addOption)].options.push({ name: '', price_delta_centavos: 0 });
        else if (t.dataset.removeGroup !== undefined) groups.splice(Number(t.dataset.removeGroup), 1);
        else if (t.dataset.removeOption !== undefined) {
          const [gi, oi] = t.dataset.removeOption.split('.').map(Number);
          groups[gi].options.splice(oi, 1);
        } else return;
        draw();
        announce('Modifier list updated.');
      });
    },
    collect: (form) => {
      read(form);
      return {
        body: {
          groups: groups.map((g) => ({
            name: g.name,
            min_select: g.min_select,
            max_select: g.max_select,
            options: g.options.map((/** @type {any} */ o) => ({
              name: o.name,
              price_delta_centavos: o.price_delta_centavos,
            })),
          })),
        },
      };
    },
    save: async (body) =>
      (await deps.api.put(`/catalog/products/${product.id}/modifiers`, body, { ifMatch: product.etag })).data,
  });
}

/**
 * @param {PosAdminDeps} deps
 * @param {any} bundle
 */
function componentsDialog(deps, bundle) {
  /** @type {Array<{ product_id: string, name: string, qty: number }>} */
  const rows = (bundle.components ?? []).map((/** @type {any} */ c) => ({
    product_id: c.product_id,
    name: c.name,
    qty: c.qty,
  }));
  const fields = html`<div class="stack" data-rows></div>
    <app-form-field label="Find an item to add" hint="Type at least 2 letters of the name or SKU, then press Enter.">
      <input class="input" type="search" name="component_search" autocomplete="off" maxlength="100" />
    </app-form-field>
    <ul class="plain-list picker-results" aria-label="Matching items" data-results></ul>`;
  const list = /** @type {HTMLElement} */ (fields.querySelector('[data-rows]'));
  const results = /** @type {HTMLElement} */ (fields.querySelector('[data-results]'));
  const draw = () => {
    list.replaceChildren(
      rows.length === 0
        ? html`<p class="text-muted">No components yet.</p>`
        : html`${rows.map(
            (r, i) =>
              html`<div class="form-grid">
                <app-form-field label="${r.name}"
                  ><input class="input" type="number" min="1" max="9999" name="${`components.${i}.qty`}"
                /></app-form-field>
                <button type="button" class="btn btn--ghost btn--sm" data-remove="${i}">
                  Remove<span class="visually-hidden">${` ${r.name}`}</span>
                </button>
              </div>`,
          )}`,
    );
    rows.forEach((r, i) => {
      /** @type {HTMLInputElement} */ (list.querySelector(`[name="components.${i}.qty"]`)).value = String(r.qty);
    });
  };
  const read = (/** @type {HTMLFormElement} */ form) =>
    rows.forEach((r, i) => (r.qty = Number(valueOf(form, `components.${i}.qty`) || 1)));
  draw();
  return formDialog({
    heading: `Components of ${bundle.name}`,
    size: 'lg',
    fields,
    onOpen: (form) => {
      const search = /** @type {HTMLInputElement} */ (form.elements.namedItem('component_search'));
      search.addEventListener('keydown', async (event) => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        const q = search.value.trim();
        if (q.length < 2) return;
        const found =
          (
            await deps.api.get('/catalog/products', {
              query: { q, filter: { type: 'item', active: '1' }, page: { size: 10 } },
            })
          ).data ?? [];
        results.replaceChildren(
          ...found.map(
            (/** @type {any} */ p) =>
              html`<li>
                <button type="button" class="btn btn--ghost" data-pick="${p.id}" data-name="${p.name}">
                  Add ${p.name} <span class="text-muted">${p.sku} · ${money(p.base_price_centavos)}</span>
                </button>
              </li>`,
          ),
        );
        announce(`${found.length} ${found.length === 1 ? 'item' : 'items'} found.`);
      });
      form.addEventListener('click', (event) => {
        const t = /** @type {HTMLElement} */ (event.target).closest('button');
        if (!t) return;
        read(form);
        if (t.dataset.pick) {
          if (!rows.some((r) => r.product_id === t.dataset.pick))
            rows.push({ product_id: t.dataset.pick, name: t.dataset.name ?? '', qty: 1 });
        } else if (t.dataset.remove !== undefined) rows.splice(Number(t.dataset.remove), 1);
        else return;
        draw();
        announce('Components updated.');
      });
    },
    collect: (form) => {
      read(form);
      return { body: { components: rows.map((r) => ({ product_id: r.product_id, qty: r.qty })) } };
    },
    save: async (body) =>
      (await deps.api.put(`/catalog/products/${bundle.id}/components`, body, { ifMatch: bundle.etag })).data,
  });
}

/** One custom-field control. @param {any} f @param {string} name */
export function attributeControl(f, name) {
  if (f.type === 'boolean')
    return html`<label class="check-line"><input type="checkbox" name="${name}" /> ${f.label}</label>`;
  const control =
    f.type === 'select'
      ? html`<select class="select" name="${name}">
          <option value="">—</option>
          ${(f.options ?? []).map((/** @type {string} */ o) => html`<option value="${o}">${o}</option>`)}
        </select>`
      : html`<input
          class="input"
          name="${name}"
          inputmode="${f.type === 'number' || f.format === 'digits' ? 'numeric' : 'text'}"
          maxlength="${String(f.max_length ?? 255)}"
          autocomplete="off"
        />`;
  return html`<app-form-field label="${f.label}" hint="${f.format === 'isbn' ? 'ISBN-10 or ISBN-13.' : ''}"
    >${control}</app-form-field
  >`;
}

/**
 * Reads custom-field values from a form (empty values are left out).
 * @param {HTMLFormElement} form @param {any[]} schema @param {(key: string) => string} nameOf
 */
export function readAttributes(form, schema, nameOf) {
  /** @type {Record<string, unknown>} */
  const values = {};
  for (const f of schema) {
    const el = /** @type {HTMLInputElement | null} */ (form.elements.namedItem(nameOf(f.key)));
    if (!el) continue;
    if (f.type === 'boolean') {
      if (el.checked) values[f.key] = true;
    } else if (el.value.trim() !== '') {
      values[f.key] = f.type === 'number' ? Number(el.value.trim()) : el.value.trim();
    }
  }
  return values;
}

/**
 * Fills custom-field controls.
 * @param {HTMLElement} root @param {any[]} schema @param {Record<string, any>} values @param {(key: string) => string} nameOf
 */
export function fillAttributes(root, schema, values, nameOf) {
  for (const f of schema) {
    const el = /** @type {HTMLInputElement | null} */ (root.querySelector(`[name="${CSS.escape(nameOf(f.key))}"]`));
    if (!el) continue;
    if (f.type === 'boolean') el.checked = Boolean(values?.[f.key]);
    else el.value = values?.[f.key] === undefined || values?.[f.key] === null ? '' : String(values[f.key]);
  }
}

/**
 * @param {GetPosAdminDeps} [getDeps]
 * @returns {Page}
 */
export function createProductEditorPage(getDeps = posAdminDeps) {
  return {
    title: 'Product',
    permission: 'catalog.read',
    async render(container, params) {
      const deps = getDeps();
      const manage = deps.session.can(MANAGE);
      const id = params.id ?? '';
      /** @type {any | null} */
      let product = null;
      if (id) {
        try {
          product = (await deps.api.get(`/catalog/products/${id}`)).data;
        } catch (error) {
          container.replaceChildren(
            html`${pageHead('Product')}
              <p class="alert alert--danger" role="alert">${errorText(error)}</p>`,
          );
          return;
        }
      }
      draw();

      function draw() {
        const p = product;
        const fragment = html`${pageHead(
            p ? p.name : 'New product',
            p && manage && p.active
              ? html`<button type="button" class="btn btn--danger-ghost" data-archive>Archive product</button>`
              : null,
          )}
          <p>
            <a class="btn btn--ghost btn--sm" href="/pos-admin/products">Back to products</a
            >${p ? html` · ${activeTag(Boolean(p.active))}` : null}
          </p>
          <div class="stack">
            <section class="card">
              <div class="card__head"><h2 class="card__title">Details</h2></div>
              <div class="card__body" data-details-body></div>
            </section>
            ${p ? sections(p) : null}
          </div>`;
        /** @type {HTMLElement} */ (fragment.querySelector('[data-details-body]')).append(detailsForm(p, manage));
        container.replaceChildren(fragment);
        fill();
        wire();
      }

      /** @param {any} p */
      function sections(p) {
        const usage = Array.isArray(p.usage) ? p.usage : [];
        return html`<section class="card">
            <div class="card__head"><h2 class="card__title">Image</h2></div>
            <div class="card__body stack">
              ${p.has_image ? html`<img class="thumb" src="${productImageUrl(p.id, 480)}" alt="${`Image of ${p.name}`}" width="96" height="96" />` : html`<p class="text-muted">No image. Tiles show the initials instead.</p>`}
              ${
                manage
                  ? html`<div class="btn-row">
                        <label class="btn btn--neutral">
                          <svg class="i" aria-hidden="true" focusable="false">
                            <use href="/icons.svg#i-upload"></use>
                          </svg>
                          <span>${p.has_image ? 'Replace image' : 'Upload image'}</span>
                          <input
                            type="file"
                            class="visually-hidden"
                            accept="image/jpeg,image/png,image/webp"
                            data-image
                          />
                        </label>
                        ${p.has_image ? html`<button type="button" class="btn btn--danger-ghost" data-remove-image>Remove image</button>` : null}
                      </div>
                      <p class="field__hint">JPEG, PNG or WebP, up to 5 MB.</p>`
                  : null
              }
            </div>
          </section>
          ${
            p.type === 'item'
              ? html`<section class="card">
                  <div class="card__head">
                    <h2 class="card__title">Modifiers</h2>
                    ${manage ? html`<button type="button" class="btn btn--neutral btn--sm" data-modifiers>Edit modifiers</button>` : null}
                  </div>
                  <div class="card__body">
                    ${
                      (p.modifier_groups ?? []).length === 0
                        ? html`<p class="text-muted">No modifiers.</p>`
                        : html`<ul class="plain-list">
                            ${p.modifier_groups.map(
                              (/** @type {any} */ g) =>
                                html`<li>
                                  <strong>${g.name}</strong>
                                  <span class="text-muted">(choose ${g.min_select}–${g.max_select})</span>:
                                  ${
                                    g.options
                                      .map((/** @type {any} */ o) => `${o.name} +${money(o.price_delta_centavos)}`)
                                      .join(', ') || 'no options'
                                  }
                                </li>`,
                            )}
                          </ul>`
                    }
                  </div>
                </section>`
              : html`<section class="card">
                  <div class="card__head">
                    <h2 class="card__title">Components</h2>
                    ${manage ? html`<button type="button" class="btn btn--neutral btn--sm" data-components>Edit components</button>` : null}
                  </div>
                  <div class="card__body">
                    ${
                      (p.components ?? []).length === 0
                        ? html`<p class="text-muted">No components yet. Add the items this bundle contains.</p>`
                        : html`<ul class="plain-list">
                            ${p.components.map((/** @type {any} */ c) => html`<li>${c.qty} × ${c.name}${c.active ? '' : ' (archived)'}</li>`)}
                          </ul>`
                    }
                  </div>
                </section>`
          }
          <section class="card">
            <div class="card__head"><h2 class="card__title">Custom values per profile</h2></div>
            <div class="card__body stack">
              ${
                usage.length === 0
                  ? html`<p class="text-muted">
                      This product is not placed on any profile yet. Place it in the builder.
                    </p>`
                  : usage.map(
                      (/** @type {any} */ u) =>
                        html`<form class="stack" novalidate data-usage="${u.profile_id}">
                          <h3 class="card__subtitle">${u.profile_name}</h3>
                          <p class="text-muted">
                            On ${u.pages.join(', ')}. Price
                            ${u.price_override_centavos === null ? `${money(p.base_price_centavos)} (library)` : money(u.price_override_centavos)}.
                            <a href="${`/pos-admin/profiles/${u.profile_id}`}">Open ${u.profile_name} in the builder</a>
                          </p>
                          ${
                            (u.attribute_schema ?? []).length === 0
                              ? html`<p class="text-muted">This profile has no custom fields.</p>`
                              : html`${u.attribute_schema.map((/** @type {any} */ f) => attributeControl(f, `attr.${f.key}`))}
                                ${manage ? html`<div class="btn-row"><button type="submit" class="btn btn--neutral">Save values for ${u.profile_name}</button></div>` : null}`
                          }
                          <p class="alert alert--danger" role="alert" tabindex="-1" data-usage-alert hidden></p>
                        </form>`,
                    )
              }
            </div>
          </section>`;
      }

      function fill() {
        const form = /** @type {HTMLFormElement} */ (container.querySelector('[data-details]'));
        const p = product;
        /** @param {string} n @param {string} v */
        const set = (n, v) => {
          const el = /** @type {HTMLInputElement | null} */ (form.elements.namedItem(n));
          if (el) el.value = v;
        };
        set('sku', p?.sku ?? '');
        set('barcode', p?.barcode ?? '');
        set('name', p?.name ?? '');
        set('description', p?.description ?? '');
        set(
          'bundle_discount_ppm',
          p?.bundle_discount_ppm === null || p?.bundle_discount_ppm === undefined
            ? ''
            : percentText(p.bundle_discount_ppm).replace('%', ''),
        );
        if (p) form.querySelector('app-money-input')?.setAttribute('value', String(p.base_price_centavos));
        /** @type {HTMLInputElement} */ (form.elements.namedItem('discount_eligible')).checked = p
          ? Boolean(p.discount_eligible)
          : true;
        /** @type {HTMLInputElement} */ (form.elements.namedItem('active')).checked = p ? Boolean(p.active) : true;
        const syncBundle = () => {
          const bundle = p
            ? p.type === 'bundle'
            : /** @type {HTMLInputElement | null} */ (form.querySelector('input[name="type"]:checked'))?.value ===
              'bundle';
          /** @type {HTMLElement} */ (form.querySelector('[data-bundle-only]')).hidden = !bundle;
        };
        syncBundle();
        form.addEventListener('change', (event) => {
          if (/** @type {HTMLInputElement} */ (event.target).name !== 'type') return;
          syncBundle();
          /** @type {HTMLInputElement} */ (form.elements.namedItem('discount_eligible')).checked =
            /** @type {HTMLInputElement} */ (event.target).value !== 'bundle';
        });
        if (!manage)
          for (const el of form.querySelectorAll('input, select, textarea'))
            /** @type {HTMLInputElement} */ (el).disabled = true;
        for (const u of product?.usage ?? []) {
          const f = /** @type {HTMLElement | null} */ (container.querySelector(`[data-usage="${u.profile_id}"]`));
          if (f) fillAttributes(f, u.attribute_schema ?? [], u.attributes ?? {}, (k) => `attr.${k}`);
          if (f && !manage)
            for (const el of f.querySelectorAll('input, select')) /** @type {HTMLInputElement} */ (el).disabled = true;
        }
      }

      async function reload() {
        product = (await deps.api.get(`/catalog/products/${product.id}`)).data;
        draw();
      }

      function wire() {
        const form = /** @type {HTMLFormElement} */ (container.querySelector('[data-details]'));
        const alert = /** @type {HTMLElement} */ (form.querySelector('[data-form-alert]'));
        form.addEventListener('submit', async (event) => {
          event.preventDefault();
          if (!manage) return;
          for (const f of form.querySelectorAll('app-form-field[error]')) f.removeAttribute('error');
          showAlert(alert, '');
          const type = product
            ? product.type
            : (/** @type {HTMLInputElement | null} */ (form.querySelector('input[name="type"]:checked'))?.value ??
              'item');
          const ppmText = valueOf(form, 'bundle_discount_ppm');
          const ppm = type === 'bundle' ? (ppmText === '' ? 0 : parsePercent(ppmText)) : null;
          /** @type {Record<string, unknown>} */
          const body = {
            sku: valueOf(form, 'sku').toUpperCase(),
            barcode: valueOf(form, 'barcode') || null,
            name: valueOf(form, 'name'),
            description: valueOf(form, 'description') || null,
            base_price_centavos: centavosOf(form, 'base_price_centavos'),
            discount_eligible: /** @type {HTMLInputElement} */ (form.elements.namedItem('discount_eligible')).checked,
            active: /** @type {HTMLInputElement} */ (form.elements.namedItem('active')).checked,
          };
          if (type === 'bundle') body.bundle_discount_ppm = ppm;
          /** @type {Record<string, string>} */
          const errors = {};
          if (!body.name) errors.name = 'Enter a name.';
          if (!body.sku) errors.sku = 'Enter a SKU.';
          if (body.base_price_centavos === null) errors.base_price_centavos = 'Enter a price.';
          if (type === 'bundle' && ppm === null) errors.bundle_discount_ppm = 'Enter a percentage from 0 to 100.';
          const newImage = /** @type {HTMLInputElement | null} */ (form.elements.namedItem('new_image'))?.files?.[0];
          if (newImage && newImage.size > MAX_IMAGE_BYTES) errors.new_image = 'Choose an image of 5 MB or less.';
          if (Object.keys(errors).length) return showFieldErrors(form, alert, errors);
          try {
            if (product) {
              await deps.api.patch(`/catalog/products/${product.id}`, body, { ifMatch: product.etag });
              toast.show({ message: 'Product saved.', tone: 'success' });
              await reload();
            } else {
              const created = (await deps.api.post('/catalog/products', { type, ...body })).data;
              let message = `${created.name} created.`;
              /** @type {'success' | 'warning'} */
              let tone = 'success';
              if (newImage) {
                // The product exists now; a failed upload only costs the image, which can be added on the next page.
                const upload = new FormData();
                upload.append('image', newImage);
                try {
                  await deps.api.post(`/catalog/products/${created.id}/image`, upload);
                  message = `${created.name} created with its image.`;
                } catch (error) {
                  message = `${created.name} created, but the image was not saved: ${errorText(error)}`;
                  tone = 'warning';
                }
              }
              toast.show({ message, tone });
              goTo(deps, `/pos-admin/products/${created.id}`);
            }
          } catch (error) {
            if (error instanceof ApiError && Object.keys(error.errors).length)
              showFieldErrors(form, alert, error.errors);
            else if (error instanceof ApiError && error.code === 'CATALOG_SKU_TAKEN')
              showFieldErrors(form, alert, { sku: error.detail ?? 'This SKU is taken.' });
            else showAlert(alert, errorText(error));
          }
        });
        if (!product) return;
        const p = product;
        const pageAlert = alert;
        container.querySelector('[data-archive]')?.addEventListener('click', async () => {
          const ok = await confirm({
            title: `Archive ${p.name}?`,
            body: 'It disappears from new layouts at the next publish. Sales history keeps it. A product inside an active bundle cannot be archived.',
            confirmLabel: 'Archive product',
            danger: true,
          });
          if (!ok) return;
          try {
            await deps.api.del(`/catalog/products/${p.id}`, { ifMatch: p.etag });
            toast.show({ message: `${p.name} archived.`, tone: 'success' });
            await reload();
          } catch (error) {
            showAlert(pageAlert, errorText(error));
          }
        });
        container.querySelector('[data-image]')?.addEventListener('change', async (event) => {
          const input = /** @type {HTMLInputElement} */ (event.target);
          const file = input.files?.[0];
          if (!file) return;
          if (file.size > MAX_IMAGE_BYTES) return showAlert(pageAlert, 'Choose an image of 5 MB or less.');
          const body = new FormData();
          body.append('image', file);
          try {
            await deps.api.post(`/catalog/products/${p.id}/image`, body);
            toast.show({ message: 'Image saved.', tone: 'success' });
            await reload();
          } catch (error) {
            showAlert(pageAlert, errorText(error));
          }
        });
        container.querySelector('[data-remove-image]')?.addEventListener('click', async () => {
          try {
            await deps.api.del(`/catalog/products/${p.id}/image`);
            toast.show({ message: 'Image removed.', tone: 'success' });
            await reload();
          } catch (error) {
            showAlert(pageAlert, errorText(error));
          }
        });
        container.querySelector('[data-modifiers]')?.addEventListener('click', async () => {
          if (await modifiersDialog(deps, p)) {
            toast.show({ message: 'Modifiers saved.', tone: 'success' });
            await reload();
          }
        });
        container.querySelector('[data-components]')?.addEventListener('click', async () => {
          if (await componentsDialog(deps, p)) {
            toast.show({ message: 'Components saved.', tone: 'success' });
            await reload();
          }
        });
        for (const usageForm of container.querySelectorAll('form[data-usage]')) {
          const f = /** @type {HTMLFormElement} */ (usageForm);
          const u = p.usage.find((/** @type {any} */ x) => x.profile_id === f.dataset.usage);
          const usageAlert = /** @type {HTMLElement} */ (f.querySelector('[data-usage-alert]'));
          f.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!manage) return;
            for (const el of f.querySelectorAll('app-form-field[error]')) el.removeAttribute('error');
            showAlert(usageAlert, '');
            const attributes = readAttributes(f, u.attribute_schema ?? [], (k) => `attr.${k}`);
            try {
              await deps.api.put(`/catalog/profiles/${u.profile_id}/products/${p.id}/attributes`, { attributes });
              toast.show({ message: `Values saved for ${u.profile_name}.`, tone: 'success' });
              announce(`Values saved for ${u.profile_name}.`);
            } catch (error) {
              if (error instanceof ApiError && Object.keys(error.errors).length) {
                /** @type {Record<string, string[]>} */
                const mapped = {};
                for (const [k, m] of Object.entries(error.errors)) mapped[k.replace(/^attributes\./, 'attr.')] = m;
                showFieldErrors(f, usageAlert, mapped);
              } else showAlert(usageAlert, errorText(error));
            }
          });
        }
      }
    },
  };
}

/**
 * @param {HTMLFormElement} form @param {HTMLElement} alert @param {Record<string, string | string[]>} errors
 */
function showFieldErrors(form, alert, errors) {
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

export default createProductEditorPage();
