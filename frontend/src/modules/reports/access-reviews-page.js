// @ts-check
/**
 * /reports/access-reviews — access reviews (spec 11 §3.4, ADR 035 items 16–18): past and current reviews, a banner
 * when one is due (none signed off in the interval), and Start review. One review can be in progress at a time.
 */
import { announce } from '../../core/a11y.js';
import { html } from '../../core/html.js';
import '../../components/app-data-table.js';
import '../../styles/reports.css';
import { goTo, reportsDeps } from './deps.js';
import { errorText, formAlert, icon, manilaTime, num, pageHead, showAlert } from './shared.js';

/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */

/**
 * @param {import('./deps.js').GetReportsDeps} [getDeps]
 * @returns {import('../../core/router.js').Page}
 */
export function createAccessReviewsPage(getDeps = reportsDeps) {
  return {
    title: 'Access reviews',
    permission: 'audit.read',
    async render(container) {
      const deps = getDeps();
      const fragment = html`${pageHead(
          'Access reviews',
          html`<button type="button" class="btn btn--primary" data-start>
            ${icon('i-plus')}<span>Start review</span>
          </button>`,
        )}
        <p class="text-muted">
          Check every account: who can sign in, with which roles, and whether the person still works here. Sign off when
          every account has a decision.
        </p>
        <div class="alert alert--warning" role="status" data-due hidden>
          ${icon('i-alert')}<span>An access review is due: none has been signed off in the last 90 days.</span>
        </div>
        <p class="text-muted" data-in-progress hidden>
          A review is in progress. Finish and sign it off before starting another.
        </p>
        ${formAlert()}
        <app-data-table
          caption="Access reviews"
          caption-hidden
          row-href="/reports/access-reviews/{id}"
        ></app-data-table>`;
      const table = /** @type {AppDataTable} */ (fragment.querySelector('app-data-table'));
      const alert = /** @type {HTMLElement} */ (fragment.querySelector('[data-form-alert]'));
      const due = /** @type {HTMLElement} */ (fragment.querySelector('[data-due]'));
      const start = /** @type {HTMLButtonElement} */ (fragment.querySelector('[data-start]'));
      table.columns = [
        { key: 'started_at', label: 'Started', card: 'title', format: manilaTime },
        {
          key: 'status',
          label: 'Status',
          card: 'tag',
          format: (s) =>
            s === 'signed_off'
              ? html`<span class="tag tag--green">Signed off</span>`
              : html`<span class="tag tag--amber">In progress</span>`,
        },
        { key: 'item_count', label: 'Accounts', align: 'end', format: num },
        { key: 'flagged_count', label: 'Flagged', align: 'end', format: num },
        { key: 'pending_count', label: 'Undecided', align: 'end', format: num },
        { key: 'signed_off_at', label: 'Signed off', format: (t) => manilaTime(t) || '—' },
      ];
      const state = { page: 1, size: 25 };
      container.replaceChildren(fragment);

      const load = async () => {
        table.loading = true;
        try {
          const result = await deps.api.get('/reports/access-reviews', {
            query: { page: { number: state.page, size: state.size } },
          });
          table.rows = result.data ?? [];
          table.total = result.meta?.page?.total ?? table.rows.length;
          table.page = state.page;
          table.size = state.size;
          due.hidden = result.meta?.due !== true;
          start.disabled = table.rows.some((r) => r.status === 'in_progress');
          /** @type {HTMLElement} */ (container.querySelector('[data-in-progress]')).hidden = !start.disabled;
        } catch (error) {
          table.rows = [];
          showAlert(alert, errorText(error));
        } finally {
          table.loading = false;
        }
      };
      table.addEventListener('app-table-query', (event) => {
        const { page, size } = /** @type {CustomEvent<{ page: number, size: number }>} */ (event).detail;
        Object.assign(state, { page, size });
        void load();
      });
      start.addEventListener('click', async () => {
        start.disabled = true;
        try {
          const { data } = await deps.api.post('/reports/access-reviews');
          announce('Access review started.');
          goTo(deps, `/reports/access-reviews/${data.id}`);
        } catch (error) {
          showAlert(alert, errorText(error));
          start.disabled = false;
        }
      });
      await load();
    },
  };
}

export default createAccessReviewsPage();
