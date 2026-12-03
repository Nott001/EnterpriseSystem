// @ts-check
/**
 * /reports/exports — My exports (spec 11 §3.5): my own exports, newest first, with their status. A ready CSV
 * downloads; a ready print export opens its print view. Polls every 5 seconds while any is queued or running.
 * Files expire 24 hours after they are ready.
 */
import { announce } from '../../core/a11y.js';
import { html } from '../../core/html.js';
import '../../components/app-data-table.js';
import '../../styles/reports.css';
import { downloadName, saveBlob } from '../people/download.js';
import { reportsDeps } from './deps.js';
import { POLL_MS } from './export-watch.js';
import { errorText, formAlert, manilaTime, num, pageHead, showAlert } from './shared.js';

/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */

/** @type {Record<string, [string, string]>} */
const STATUS = {
  queued: ['Queued', 'gray'],
  running: ['Building', 'blue'],
  ready: ['Ready', 'green'],
  failed: ['Failed', 'red'],
  expired: ['Expired', 'gray'],
};

/**
 * @param {import('./deps.js').GetReportsDeps} [getDeps]
 * @param {{ interval?: number }} [options]
 * @returns {import('../../core/router.js').Page}
 */
export function createExportsPage(getDeps = reportsDeps, { interval = POLL_MS } = {}) {
  /** @type {ReturnType<typeof setTimeout> | null} */
  let timer = null;
  return {
    title: 'My exports',
    async render(container) {
      const deps = getDeps();
      const fragment = html`${pageHead('My exports')}
        <p class="text-muted">Files are kept for 24 hours after they are ready. Only you can download your exports.</p>
        ${formAlert()}
        <app-data-table caption="My exports" caption-hidden></app-data-table>`;
      const table = /** @type {AppDataTable} */ (fragment.querySelector('app-data-table'));
      const alert = /** @type {HTMLElement} */ (fragment.querySelector('[data-form-alert]'));
      const state = { page: 1, size: 25 };

      /** @param {Record<string, any>} row */
      const action = (row) => {
        if (row.status !== 'ready') return '';
        if (row.format === 'pdf') {
          return html`<a
            class="btn btn--neutral btn--sm"
            href="/reports/exports/${row.id}/print"
            aria-label="Open print view of ${row.report}, requested ${manilaTime(row.created_at)}"
            >Open print view</a
          >`;
        }
        return html`<button
          type="button"
          class="btn btn--neutral btn--sm"
          data-download="${row.id}"
          aria-label="Download ${row.report}, requested ${manilaTime(row.created_at)}"
        >
          Download
        </button>`;
      };
      table.columns = [
        { key: 'report', label: 'Report', card: 'title' },
        {
          key: 'status',
          label: 'Status',
          card: 'tag',
          format: (s) => {
            const [label, tone] = STATUS[s] ?? [s, 'gray'];
            return html`<span class="tag tag--${tone}">${label}</span>`;
          },
        },
        { key: 'format', label: 'Format', format: (f) => (f === 'pdf' ? 'Print' : 'CSV') },
        { key: 'row_count', label: 'Rows', align: 'end', format: (n) => num(n) },
        { key: 'reason', label: 'Reason' },
        { key: 'created_at', label: 'Requested', format: (t) => manilaTime(t) },
        { key: 'expires_at', label: 'Expires', format: (t) => manilaTime(t) || '—' },
        { key: 'id', label: 'Action', format: (_id, row) => action(row) },
      ];
      container.replaceChildren(fragment);

      const load = async () => {
        if (timer !== null) clearTimeout(timer);
        timer = null;
        try {
          const result = await deps.api.get('/reports/exports', {
            query: { page: { number: state.page, size: state.size } },
          });
          table.rows = result.data ?? [];
          table.total = result.meta?.page?.total ?? table.rows.length;
          table.page = state.page;
          table.size = state.size;
          table.loading = false;
          // Poll while anything is pending and the page is still shown.
          if (table.rows.some((r) => r.status === 'queued' || r.status === 'running') && container.isConnected) {
            timer = setTimeout(() => void load(), interval);
          }
        } catch (error) {
          table.rows = [];
          table.loading = false;
          showAlert(alert, errorText(error));
        }
      };
      table.addEventListener('app-table-query', (event) => {
        const { page, size } = /** @type {CustomEvent<{ page: number, size: number }>} */ (event).detail;
        Object.assign(state, { page, size });
        void load();
      });
      table.addEventListener('click', async (event) => {
        const button = /** @type {HTMLElement} */ (event.target).closest('[data-download]');
        if (!button) return;
        const id = button.getAttribute('data-download');
        try {
          const { response } = await deps.api.get(`/reports/exports/${id}/download`, { raw: true, accept: 'text/csv' });
          if (!response) return;
          saveBlob(await response.blob(), downloadName(response.headers.get('Content-Disposition'), 'export.csv'));
          announce('The CSV file is downloading.');
        } catch (error) {
          showAlert(alert, errorText(error));
        }
      });
      table.loading = true;
      await load();
    },
  };
}

export default createExportsPage();
