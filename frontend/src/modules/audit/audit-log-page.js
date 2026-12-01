// @ts-check
/**
 * /admin/audit — the audit log viewer (spec 06 §2). Read-only: there are no edit or delete
 * controls anywhere.
 *
 * - Filters (audit-filters.js) → `GET /audit-logs?filter[...]`, newest first, server paging,
 *   cards below 720px (ADR 010).
 * - The time in each row is a button that opens the entry in a side drawer.
 * - "Verify chain" opens a date-range dialog (verify-dialog.js).
 * - "Export CSV" posts the applied filters to `/audit-logs/export` and downloads the file
 *   through a Blob URL; a 422 (`EXPORT_TOO_LARGE`) shows its detail next to the button.
 */
import { announce } from '../../core/a11y.js';
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { DEFAULT_REGIONAL, formatDateTime } from '../../core/regional.js';
import '../../components/app-data-table.js';
import { errorText, showAlert } from '../account/shared.js';
import { adminDeps, timezoneOf } from '../settings/deps.js';
import '../../styles/admin.css';
import { createDetailDrawer, outcomeTag, subjectText } from './audit-detail-drawer.js';
import { createAuditFilters, emptyFilters, toApiFilters } from './audit-filters.js';
import { todayIn } from './date-range.js';
import { openVerifyDialog } from './verify-dialog.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('../settings/deps.js').GetAdminDeps} GetAdminDeps */
/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */
/** @typedef {import('../../components/app-data-table.js').Column} Column */

const DEFAULT_SORT = '-occurred_at';

/**
 * The file name from `Content-Disposition`, kept to safe characters.
 * @param {string | null} header
 * @param {string} fallback
 */
export function downloadName(header, fallback) {
  const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(header ?? '');
  let name = match ? match[1] : '';
  try {
    name = decodeURIComponent(name);
  } catch {
    // Keep the raw value.
  }
  name = name.replace(/[^\w.-]/g, '_');
  return /\.csv$/i.test(name) ? name : fallback;
}

/**
 * Starts a browser download of `blob`.
 * @param {Blob} blob
 * @param {string} name
 */
function saveBlob(blob, name) {
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = name;
  link.hidden = true;
  document.body.append(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(url), 0);
}

/**
 * @param {import('../../core/regional.js').Regional} regional
 * @returns {Column[]}
 */
function columns(regional) {
  return [
    {
      key: 'occurred_at',
      label: 'Time',
      sortable: true,
      card: 'title',
      format: (at, row) =>
        html`<button type="button" class="audit-open" data-audit-id="${row.id}">
          ${formatDateTime(at, regional)}<span class="visually-hidden">, ${row.action}. Show details</span>
        </button>`,
    },
    { key: 'action', label: 'Action', format: (action) => html`<span class="num">${action}</span>` },
    { key: 'actor', label: 'Actor', format: (actor) => actor?.name ?? 'System' },
    { key: 'subject_type', label: 'Subject', format: (_, row) => subjectText(row) },
    { key: 'outcome', label: 'Outcome', card: 'tag', format: (outcome) => outcomeTag(outcome) },
    { key: 'ip', label: 'IP address', format: (ip) => ip || '—' },
  ];
}

/**
 * @param {GetAdminDeps} [getDeps]
 * @returns {Page}
 */
export function createAuditLogPage(getDeps = adminDeps) {
  let generation = 0;
  /** @type {HTMLElement | null} */
  let drawerElement = null;

  return {
    title: 'Audit log',
    permission: 'audit.read',
    async render(container) {
      const deps = getDeps();
      const timeZone = timezoneOf(deps.session);
      const regional = { ...DEFAULT_REGIONAL, ...(deps.session.me?.()?.regional ?? {}) };
      const state = { filters: emptyFilters(), sort: DEFAULT_SORT, page: 1, size: 25 };

      const filters = createAuditFilters({
        onApply: (next) => {
          state.filters = next;
          state.page = 1;
          void load();
        },
      });
      const drawer = createDetailDrawer({ api: deps.api, regional });
      drawerElement = drawer.element;

      const fragment = html`<div class="page-head">
          <div class="page-head__text">
            <h1 class="page-head__title">Audit log</h1>
            <p class="page-head__sub">
              Security and administrative events, newest first. Entries cannot be changed or deleted.
            </p>
          </div>
          <div class="page-head__actions audit-actions">
            <button type="button" class="btn btn--neutral" data-verify>
              <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-shield"></use></svg>
              <span>Verify chain</span>
            </button>
            <button type="button" class="btn btn--neutral" data-export aria-describedby="audit-export-error">
              <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-download"></use></svg>
              <span>Export CSV</span>
            </button>
            <p class="alert alert--danger audit-actions__error" id="audit-export-error" data-export-error hidden></p>
          </div>
        </div>
        <div class="stack">
          ${filters.element}
          <div class="alert alert--danger" role="alert" tabindex="-1" data-form-alert hidden>
            <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-alert"></use></svg>
            <span data-form-alert-text></span>
          </div>
          <app-data-table caption="Audit log entries" caption-hidden layout="cards">
            <div slot="empty" class="empty">
              <div class="empty__icon">
                <svg class="i i--xl" aria-hidden="true" focusable="false"><use href="/icons.svg#i-shield"></use></svg>
              </div>
              <p class="empty__title">No entries match these filters</p>
            </div>
          </app-data-table>
        </div>`;
      const table = /** @type {AppDataTable} */ (fragment.querySelector('app-data-table'));
      const alert = /** @type {HTMLElement} */ (fragment.querySelector('[data-form-alert]'));
      const verifyButton = /** @type {HTMLButtonElement} */ (fragment.querySelector('[data-verify]'));
      const exportButton = /** @type {HTMLButtonElement} */ (fragment.querySelector('[data-export]'));
      const exportError = /** @type {HTMLElement} */ (fragment.querySelector('[data-export-error]'));
      table.columns = columns(regional);
      table.sort = state.sort;
      table.loading = true;
      container.replaceChildren(fragment);
      document.body.append(drawer.element);

      const load = async () => {
        const ticket = ++generation;
        table.loading = true;
        showAlert(alert, '');
        filters.clearErrors();
        try {
          const result = await deps.api.get('/audit-logs', {
            query: {
              filter: toApiFilters(state.filters, timeZone),
              sort: state.sort,
              page: { number: state.page, size: state.size },
            },
          });
          if (ticket !== generation) return;
          const page = result.meta?.page ?? {};
          const rows = Array.isArray(result.data) ? result.data : [];
          table.rows = rows;
          table.total = Number.isSafeInteger(page.total) ? page.total : rows.length;
          table.page = state.page;
          table.size = state.size;
          table.loading = false;
          announce(`${table.total} ${table.total === 1 ? 'entry' : 'entries'} found.`);
        } catch (error) {
          if (ticket !== generation) return;
          table.rows = [];
          table.loading = false;
          const rest =
            error instanceof ApiError && Object.keys(error.errors).length > 0 ? filters.setErrors(error.errors) : null;
          if (rest === null) showAlert(alert, errorText(error));
          else if (rest.length > 0) showAlert(alert, rest.join(' '));
        }
      };

      table.addEventListener('app-table-query', (event) => {
        const { page, size, sort } = /** @type {CustomEvent<{ page: number, size: number, sort: string }>} */ (event)
          .detail;
        Object.assign(state, { page, size, sort: sort || DEFAULT_SORT });
        void load();
      });
      table.addEventListener('click', (event) => {
        const button = event.target instanceof Element ? event.target.closest('[data-audit-id]') : null;
        if (button) void drawer.open(/** @type {string} */ (button.getAttribute('data-audit-id')));
      });

      verifyButton.addEventListener('click', () => void openVerifyDialog({ api: deps.api, timeZone }));

      exportButton.addEventListener('click', async () => {
        exportError.hidden = true;
        exportError.textContent = '';
        exportButton.disabled = true;
        exportButton.setAttribute('aria-busy', 'true');
        try {
          const response = await deps.raw('POST', '/audit-logs/export', {
            body: toApiFilters(state.filters, timeZone),
            accept: 'text/csv',
          });
          const blob = await response.blob();
          const name = downloadName(response.headers.get('Content-Disposition'), `audit-log-${todayIn(timeZone)}.csv`);
          saveBlob(blob, name);
          announce('The CSV file is downloading.');
        } catch (error) {
          const text = errorText(error);
          exportError.textContent = text;
          exportError.hidden = false;
          announce(text, 'assertive');
        } finally {
          exportButton.disabled = false;
          exportButton.removeAttribute('aria-busy');
        }
      });

      await load();
    },
    destroy() {
      generation++;
      drawerElement?.remove();
      drawerElement = null;
    },
  };
}

export default createAuditLogPage();
