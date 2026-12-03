// @ts-check
/**
 * /reports/access-reviews/:id — one access review (spec 11 §3.4, AC-07, ADR 035 items 16–18). Each account shows
 * its roles, last sign-in, linked employee and flags; the reviewer decides keep, change or disable (the last two
 * need a comment) and changes the account itself in User Accounts. A reviewer can't decide on their own account.
 * Sign-off needs every account decided and a fresh step-up (the API client asks for it); after that the review is
 * read-only.
 */
import { announce } from '../../core/a11y.js';
import { html } from '../../core/html.js';
import '../../components/app-form-field.js';
import { toast } from '../../components/app-toast.js';
import '../../styles/reports.css';
import { reportsDeps } from './deps.js';
import { openExportDialog } from './export-dialog.js';
import { errorText, formAlert, icon, manilaTime, num, pageHead, showAlert } from './shared.js';

/** The server takes at most this many decisions per call (AccessReview::MAX_DECISIONS_PER_CALL). */
const DECISIONS_PER_SAVE = 100;

/** @type {Record<string, string>} */
const FLAGS = {
  separated_employee: 'Employee has separated',
  missing_employee: 'Linked employee record is missing',
};

/** @type {Record<string, string>} */
export const DECISIONS = { keep: 'Keep as is', change: 'Change roles', disable: 'Disable account' };

/**
 * @param {import('./deps.js').GetReportsDeps} [getDeps]
 * @returns {import('../../core/router.js').Page}
 */
export function createAccessReviewPage(getDeps = reportsDeps) {
  return {
    title: 'Access review',
    permission: 'audit.read',
    async render(container, params = {}) {
      const deps = getDeps();
      const me = deps.session.me?.()?.user?.id ?? null;
      /** @type {{ data: any, etag: string | null }} */
      let current = { data: null, etag: null };
      let flaggedOnly = false;

      const draw = () => {
        const review = current.data;
        const locked = review.status === 'signed_off';
        const items = /** @type {any[]} */ (review.items).filter((i) => !flaggedOnly || i.flags.length > 0);
        const fragment = html`${pageHead(
            'Access review',
            html`<button type="button" class="btn btn--neutral" data-export>
              ${icon('i-download')}<span>Export CSV</span>
            </button>`,
          )}
          <dl class="review-summary">
            <div class="kpi">
              <dt class="kpi__label">Started</dt>
              <dd class="kpi__value">${manilaTime(review.started_at)}</dd>
            </div>
            <div class="kpi">
              <dt class="kpi__label">Accounts</dt>
              <dd class="kpi__value">${num(review.item_count)}</dd>
            </div>
            <div class="kpi">
              <dt class="kpi__label">Flagged</dt>
              <dd class="kpi__value">${num(review.flagged_count)}</dd>
            </div>
            <div class="kpi">
              <dt class="kpi__label">Undecided</dt>
              <dd class="kpi__value" data-pending-count>${num(review.pending_count)}</dd>
            </div>
          </dl>
          ${
            locked
              ? html`<div class="alert alert--success" role="status">
                  ${icon('i-check-circle')}<span
                    >Signed off on ${manilaTime(review.signed_off_at)}. This record can't change.</span
                  >
                </div>`
              : null
          }
          ${formAlert()}
          <label class="check"
            ><input type="checkbox" data-flagged-only /><span>Show flagged accounts only</span></label
          >
          <form class="stack" novalidate data-decisions>
            ${items.length === 0 ? html`<p class="text-muted">No accounts to show.</p>` : null}
            ${items.map((item) => {
              const s = item.snapshot ?? {};
              const own = item.user_id === me;
              const field = `decision-${item.user_id}`;
              return html`<fieldset class="card review-item" data-item="${item.user_id}">
                <legend class="field__label">${String(s.display_name ?? '')} (${String(s.username ?? '')})</legend>
                ${
                  item.flags.length > 0
                    ? html`<div class="review-flags">
                        ${item.flags.map(
                          (/** @type {string} */ f) =>
                            html`<span class="tag tag--red">${icon('i-alert')}${FLAGS[f] ?? f}</span>`,
                        )}
                      </div>`
                    : null
                }
                <p class="text-muted">
                  Status ${String(s.status ?? '')} · Roles ${(s.roles ?? []).join(', ') || 'none'} · Last sign-in
                  ${manilaTime(s.last_login_at) || 'never'} · Two-step ${s.mfa_enrolled ? 'on' : 'off'}
                  ${s.employee_ulid ? ` · Employee ${String(s.employee_status ?? 'unknown')}` : ' · No linked employee'}
                </p>
                ${own ? html`<p class="field__hint">You can't decide on your own account; another reviewer must.</p>` : null}
                <app-form-field label="Decision for ${String(s.display_name ?? s.username ?? '')}">
                  <select class="select" name="${field}" data-decision>
                    <option value="pending">Not decided</option>
                    ${Object.entries(DECISIONS).map(([v, l]) => html`<option value="${v}">${l}</option>`)}
                  </select>
                </app-form-field>
                <app-form-field
                  label="Comment for ${String(s.display_name ?? s.username ?? '')}"
                  hint="Needed for Change roles and Disable account."
                  data-comment-field
                >
                  <textarea class="textarea" name="comment-${item.user_id}" maxlength="500" data-comment></textarea>
                </app-form-field>
                <p data-admin-link hidden>
                  <a class="dash-link" href="/admin/users/${item.user_id}">Disable or change it in User Accounts</a>
                </p>
              </fieldset>`;
            })}
          </form>
          ${
            locked
              ? null
              : html`<div class="btn-row">
                  <button type="button" class="btn btn--neutral" data-save>Save decisions</button>
                  <button type="button" class="btn btn--primary" data-sign-off>Sign off review</button>
                </div>`
          }`;

        container.replaceChildren(fragment);
        for (const item of items) {
          const box = /** @type {HTMLElement} */ (container.querySelector(`[data-item="${item.user_id}"]`));
          const select = /** @type {HTMLSelectElement} */ (box.querySelector('[data-decision]'));
          const comment = /** @type {HTMLTextAreaElement} */ (box.querySelector('[data-comment]'));
          const link = /** @type {HTMLElement} */ (box.querySelector('[data-admin-link]'));
          select.value = item.decision;
          comment.value = item.comment ?? '';
          const disabled = locked || item.user_id === me;
          select.disabled = disabled;
          comment.disabled = disabled;
          const sync = () => {
            link.hidden = select.value !== 'change' && select.value !== 'disable';
          };
          select.addEventListener('change', sync);
          sync();
        }
        const flagged = /** @type {HTMLInputElement} */ (container.querySelector('[data-flagged-only]'));
        flagged.checked = flaggedOnly;
        flagged.addEventListener('change', () => {
          flaggedOnly = flagged.checked;
          draw();
        });
        container.querySelector('[data-save]')?.addEventListener('click', () => void save());
        container.querySelector('[data-sign-off]')?.addEventListener('click', () => void signOff());
        container.querySelector('[data-export]')?.addEventListener('click', () => {
          void openExportDialog({
            deps,
            report: 'access.review',
            title: 'Access review',
            format: 'csv',
            params: { review_id: review.id },
          });
        });
      };

      const alertEl = () => /** @type {HTMLElement} */ (container.querySelector('[data-form-alert]'));

      /** The decisions the user changed, or null when one is missing its comment (the field shows why). */
      const changed = () => {
        /** @type {Array<{ user_id: string, decision: string, comment: string | null }>} */
        const out = [];
        let ok = true;
        for (const item of current.data.items) {
          const box = container.querySelector(`[data-item="${item.user_id}"]`);
          if (!box) continue;
          const select = /** @type {HTMLSelectElement} */ (box.querySelector('[data-decision]'));
          const comment = /** @type {HTMLTextAreaElement} */ (box.querySelector('[data-comment]'));
          const field = /** @type {HTMLElement} */ (box.querySelector('[data-comment-field]'));
          if (select.disabled || select.value === 'pending') continue;
          const text = comment.value.trim();
          field.removeAttribute('error');
          if ((select.value === 'change' || select.value === 'disable') && !text) {
            field.setAttribute('error', 'Say what should change and why.');
            if (ok) comment.focus();
            ok = false;
            continue;
          }
          if (select.value !== item.decision || text !== (item.comment ?? '')) {
            out.push({ user_id: item.user_id, decision: select.value, comment: text || null });
          }
        }
        return ok ? out : null;
      };

      const save = async () => {
        const decisions = changed();
        if (decisions === null) {
          announce('Some decisions need a comment.', 'assertive');
          return false;
        }
        if (decisions.length === 0) return true;
        try {
          for (let i = 0; i < decisions.length; i += DECISIONS_PER_SAVE) {
            const result = await deps.api.patch(
              `/reports/access-reviews/${params.id}`,
              { items: decisions.slice(i, i + DECISIONS_PER_SAVE) },
              { ifMatch: current.etag ?? '' },
            );
            current = { data: result.data, etag: result.etag };
          }
          draw();
          toast.show({ message: 'Decisions saved.', tone: 'success' });
          announce('Decisions saved.');
          return true;
        } catch (error) {
          showAlert(alertEl(), errorText(error));
          return false;
        }
      };

      const signOff = async () => {
        if (!(await save())) return;
        try {
          const result = await deps.api.post(`/reports/access-reviews/${params.id}/sign-off`, undefined, {
            ifMatch: current.etag ?? '',
          });
          current = { data: result.data, etag: result.etag };
          draw();
          toast.show({ message: 'Access review signed off.', tone: 'success' });
          announce('Access review signed off.');
        } catch (error) {
          showAlert(alertEl(), errorText(error));
        }
      };

      try {
        const result = await deps.api.get(`/reports/access-reviews/${params.id}`);
        current = { data: result.data, etag: result.etag };
        draw();
      } catch (error) {
        container.replaceChildren(
          html`<div class="page-head"><h1 class="page-head__title">Access review</h1></div>
            <div class="alert alert--danger" role="alert">${errorText(error)}</div>`,
        );
      }
    },
  };
}

export default createAccessReviewPage();
