// @ts-check
/**
 * /admin/settings/:group — system settings (spec 06 §2). Tabs for the company, regional,
 * security and privacy groups, the POS group (spec 09: variance limit, refund window, BIR permits) and the Payroll group (spec 10: other-deduction labels, weekend pay dates); each tab loads its group the first time it is shown and the
 * address bar follows the tab (`history.replaceState`, so the page is not rebuilt).
 *
 * - Fields come from `GET /settings/schema` (schema-form.js).
 * - Save sends only the changed keys, with `If-Match`. The api-client handles re-auth.
 *   422 errors land on their fields; 412 (or 428) shows "Someone else changed these
 *   settings" with Reload. Unsaved edits are guarded on leaving the page (core/forms.js).
 * - With `settings.read` only: every field is disabled, there is no Save, no logo upload and
 *   no notice editor, and a notice says so.
 */
import { ApiError } from '../../core/errors.js';
import { bindForm } from '../../core/forms.js';
import { html } from '../../core/html.js';
import '../../components/app-tabs.js';
import { toast } from '../../components/app-toast.js';
import { errorText, formAlert, showAlert } from '../account/shared.js';
import '../../styles/admin.css';
import { adminDeps } from './deps.js';
import { createLogoField } from './logo-field.js';
import { createNoticeEditor } from './privacy-notice-editor.js';
import { buildSchemaFields, changedValues, fillSchemaFields, readSchemaFields } from './schema-form.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').AdminDeps} AdminDeps */
/** @typedef {import('./deps.js').GetAdminDeps} GetAdminDeps */
/** @typedef {import('./schema-form.js').SchemaKey} SchemaKey */
/** @typedef {import('../../core/forms.js').FormBinding} FormBinding */

export const GROUPS = /** @type {const} */ ([
  { group: 'company', label: 'Company' },
  { group: 'regional', label: 'Regional' },
  { group: 'security', label: 'Security' },
  { group: 'privacy', label: 'Privacy' },
  { group: 'pos', label: 'POS' },
  { group: 'payroll', label: 'Payroll' },
]);

export const STALE_MESSAGE = 'Someone else changed these settings. Reload to see them.';
export const READ_ONLY_MESSAGE = 'You can view these settings but not change them.';

/** Groups whose values `/auth/me` reflects, so the session is reloaded after saving them. */
const SESSION_GROUPS = new Set(['regional', 'security']);

/**
 * Server field errors keyed by setting key: a `values.` prefix and a list index
 * (`mfa_extra_roles.0`) are dropped. Keys that name no setting are left out.
 * @param {ApiError} error
 * @param {SchemaKey[]} schema
 */
function keyedErrors(error, schema) {
  /** @type {Record<string, string[]>} */
  const out = {};
  for (const [raw, messages] of Object.entries(error.errors)) {
    const key = raw.replace(/^values\./, '').split('.')[0];
    if (!schema.some((d) => d.key === key && !d.read_only)) continue;
    out[key] = [...(out[key] ?? []), ...(Array.isArray(messages) ? messages : [String(messages)])];
  }
  return out;
}

/**
 * @param {GetAdminDeps} [getDeps]
 * @returns {Page}
 */
export function createSettingsPage(getDeps = adminDeps) {
  /** @type {FormBinding[]} */
  let bindings = [];

  return {
    title: 'Settings',
    permission: 'settings.read',
    async render(container, params) {
      const deps = getDeps();
      const canManage = deps.session.can('settings.manage');
      const requested = params.group ?? 'company';
      const index = GROUPS.findIndex((g) => g.group === requested);

      if (index < 0) {
        container.replaceChildren(
          html`<div class="page-head"><h1 class="page-head__title">Settings not found</h1></div>
            <p>There is no settings group called "${requested}".</p>
            <p><a class="btn btn--neutral" href="/admin/settings/company">Go to company settings</a></p>`,
        );
        return;
      }

      const fragment = html`<div class="page-head">
          <div class="page-head__text">
            <h1 class="page-head__title">Settings</h1>
            <p class="page-head__sub">
              Company details, regional formats, security policy, privacy, the POS and payroll.
            </p>
          </div>
        </div>
        ${
          canManage
            ? null
            : html`<p class="alert alert--info">
                <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-info"></use></svg>
                <span>${READ_ONLY_MESSAGE}</span>
              </p>`
        }
        <app-tabs label="Settings groups" selected="${index}">
          ${GROUPS.map(
            (g) =>
              html`<section data-tab="${g.label}">
                <div class="settings-group stack" data-settings-group="${g.group}">
                  <p class="text-muted" data-loading>Loading…</p>
                </div>
              </section>`,
          )}
        </app-tabs>`;
      const tabs = /** @type {HTMLElement} */ (fragment.querySelector('app-tabs'));
      container.replaceChildren(fragment);

      /** @type {Promise<Array<{ group: string, keys: SchemaKey[] }>> | null} */
      let schemaPromise = null;
      /** @param {string} group */
      const keysFor = async (group) => {
        schemaPromise ??= deps.api.get('/settings/schema').then((r) => r.data?.groups ?? []);
        const groups = await schemaPromise;
        return groups.find((g) => g.group === group)?.keys ?? null;
      };
      /** @type {Promise<any[]> | null} */
      let rolesPromise = null;
      const roles = () => {
        rolesPromise ??= deps.api
          .get('/roles')
          .then((r) => (Array.isArray(r.data) ? r.data : []))
          .catch(() => []);
        return rolesPromise;
      };

      /** @type {Map<string, Promise<void>>} */
      const loaded = new Map();
      /** @param {number} i */
      const ensure = (i) => {
        const { group, label } = GROUPS[i];
        let promise = loaded.get(group);
        if (!promise) {
          const host = /** @type {HTMLElement} */ (container.querySelector(`[data-settings-group="${group}"]`));
          promise = renderGroup(deps, host, { group, label, canManage, keysFor, roles, bindings });
          loaded.set(group, promise);
        }
        return promise;
      };

      tabs.addEventListener('app-tab-change', (event) => {
        const { index: i } = /** @type {CustomEvent<{ index: number }>} */ (event).detail;
        history.replaceState(history.state, '', `/admin/settings/${GROUPS[i].group}`);
        void ensure(i);
      });

      await ensure(index);
    },
    destroy() {
      for (const binding of bindings) binding.destroy();
      bindings = [];
    },
  };
}

/**
 * @typedef {object} GroupContext
 * @property {string} group
 * @property {string} label
 * @property {boolean} canManage
 * @property {(group: string) => Promise<SchemaKey[] | null>} keysFor
 * @property {() => Promise<any[]>} roles
 * @property {FormBinding[]} bindings
 */

/**
 * Loads one group and renders its form.
 * @param {AdminDeps} deps
 * @param {HTMLElement} host
 * @param {GroupContext} ctx
 */
async function renderGroup(deps, host, { group, label, canManage, keysFor, roles, bindings }) {
  /** @type {SchemaKey[] | null} */
  let keys;
  /** @type {Record<string, unknown>} */
  let baseline;
  /** @type {string | null} */
  let etag;
  /** @type {any[]} */
  let roleList;
  try {
    const needsRoles = group === 'security';
    const [schemaKeys, result, list] = await Promise.all([
      keysFor(group),
      deps.api.get(`/settings/${group}`),
      needsRoles ? roles() : Promise.resolve([]),
    ]);
    keys = schemaKeys;
    baseline = { ...(result.data?.values ?? {}) };
    etag = result.etag;
    roleList = list;
  } catch (error) {
    host.replaceChildren(html`<p class="alert alert--danger" role="alert">${errorText(error)}</p>`);
    return;
  }
  if (!keys) {
    host.replaceChildren(html`<p class="alert alert--danger" role="alert">These settings are not available.</p>`);
    return;
  }
  const schema = keys;

  const fragment = html`${formAlert()}
    <div class="alert alert--warning settings-stale" role="alert" data-stale hidden>
      <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-alert"></use></svg>
      <span>${STALE_MESSAGE}</span>
      <button type="button" class="btn btn--neutral" data-reload>Reload</button>
    </div>
    <form class="settings-form" novalidate aria-label="${`${label} settings`}">
      <fieldset class="settings-fieldset" data-fields>
        <legend class="visually-hidden">${`${label} settings`}</legend>
        <div class="form-grid">${buildSchemaFields(schema, { roles: roleList })}</div>
      </fieldset>
      ${
        canManage
          ? html`<div class="btn-row settings-form__actions">
              <button type="submit" class="btn btn--primary">Save ${label.toLowerCase()} settings</button>
            </div>`
          : null
      }
    </form>`;
  const alert = /** @type {HTMLElement} */ (fragment.querySelector('[data-form-alert]'));
  const stale = /** @type {HTMLElement} */ (fragment.querySelector('[data-stale]'));
  const form = /** @type {HTMLFormElement} */ (fragment.querySelector('form'));
  const fieldset = /** @type {HTMLFieldSetElement} */ (fragment.querySelector('fieldset'));
  host.replaceChildren(fragment);
  fillSchemaFields(form, schema, baseline);
  if (!canManage) makeReadOnly(fieldset);

  /** @type {ReturnType<typeof createLogoField> | null} */
  let logo = null;
  if (group === 'company') {
    logo = createLogoField({
      raw: deps.raw,
      canManage,
      onUploaded: ({ values, etag: next }) => {
        baseline.logo_key = values.logo_key;
        if (next) etag = next;
      },
    });
    logo.setKey(baseline.logo_key);
    host.append(logo.element);
  }
  if (group === 'privacy') {
    const notice = createNoticeEditor({
      api: deps.api,
      canManage,
      renderHtml: deps.renderHtml,
      regional: deps.session.me?.()?.regional,
    });
    host.append(notice.element);
    await notice.load();
  }

  if (!canManage) return;

  const binding = bindForm(form, {
    onSubmit: async () => {
      showAlert(alert, '');
      const changes = changedValues(readSchemaFields(form, schema), baseline, schema);
      if (Object.keys(changes).length === 0) {
        toast.show({ message: 'There are no changes to save.', tone: 'info' });
        return;
      }
      try {
        const result = await deps.api.patch(`/settings/${group}`, { values: changes }, { ifMatch: etag ?? undefined });
        baseline = { ...(result.data?.values ?? { ...baseline, ...changes }) };
        etag = result.etag ?? etag;
        fillSchemaFields(form, schema, baseline);
        toast.show({ message: `${label} settings saved.`, tone: 'success' });
        if (SESSION_GROUPS.has(group)) void deps.session.load?.();
      } catch (error) {
        if (error instanceof ApiError && (error.status === 412 || error.status === 428)) {
          stale.hidden = false;
          /** @type {HTMLElement} */ (stale.querySelector('[data-reload]')).focus();
          keepDirty(form);
          return;
        }
        if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
          const errors = keyedErrors(error, schema);
          if (Object.keys(errors).length > 0) {
            throw new ApiError({ status: error.status, code: error.code, title: error.title, errors });
          }
        }
        showAlert(alert, errorText(error));
        keepDirty(form);
      }
    },
  });
  bindings.push(binding);

  stale.querySelector('[data-reload]')?.addEventListener('click', async () => {
    try {
      const result = await deps.api.get(`/settings/${group}`);
      baseline = { ...(result.data?.values ?? {}) };
      etag = result.etag;
      binding.clearErrors();
      fillSchemaFields(form, schema, baseline);
      logo?.setKey(baseline.logo_key);
      binding.markClean();
      stale.hidden = true;
      showAlert(alert, '');
      /** @type {HTMLElement | null} */ (form.querySelector('input, select, textarea'))?.focus();
    } catch (error) {
      showAlert(alert, errorText(error));
    }
  });
}

/**
 * bindForm marks the form clean once `onSubmit` resolves. When the save failed in a way shown
 * outside the fields (412, a network error), the edits are still unsaved: mark the form dirty
 * again right after, so leaving the page still asks first.
 * @param {HTMLFormElement} form
 */
function keepDirty(form) {
  setTimeout(() => form.dispatchEvent(new Event('change')), 0);
}

export default createSettingsPage();

/**
 * View-only mode (settings.read without settings.manage). Text and number fields become
 * `readonly`, so their values keep full contrast and stay reachable by Tab (WCAG 1.4.3, 2.1.1);
 * checkboxes and selects have no readonly state and are disabled.
 * @param {HTMLFieldSetElement} fieldset
 */
function makeReadOnly(fieldset) {
  for (const control of fieldset.querySelectorAll('input, textarea, select')) {
    const el = /** @type {HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement} */ (control);
    const typed = el instanceof HTMLInputElement && (el.type === 'checkbox' || el.type === 'radio');
    if (el instanceof HTMLSelectElement || typed) el.disabled = true;
    else /** @type {HTMLInputElement | HTMLTextAreaElement} */ (el).readOnly = true;
  }
}
