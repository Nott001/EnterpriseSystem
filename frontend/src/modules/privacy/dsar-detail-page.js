// @ts-check
/**
 * `/privacy/dsars/:id` — one data subject request (spec 12 §2.1, ADR 037 items 5–12). The
 * available actions follow the status machine; export, erasure and close ask for step-up
 * through the api-client when the server answers `REAUTH_REQUIRED`. The outcome letter prints
 * in the browser.
 */
import '../../components/app-form-field.js';
import '../../components/app-modal.js';
import { confirm } from '../../components/app-confirm.js';
import { toast } from '../../components/app-toast.js';
import { html } from '../../core/html.js';
import { askReason, errorText, showSecrets } from '../account/shared.js';
import { deadlineBadge } from './deadline-badge.js';
import { dsarActions } from './dsar-actions.js';
import { renderOutcomeLetter } from './dsar-outcome-letter.js';
import { createPrivacyApi } from './services/privacy-api.js';
import {
  actionLabel,
  asArray,
  dateText,
  dateTimeText,
  dsarStatusTag,
  dsarTypeLabel,
  idOf,
  privacyDeps,
  shortRef,
  text,
} from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./shared.js').GetPrivacyDeps} GetPrivacyDeps */
/** @typedef {import('./shared.js').PrivacyDeps} PrivacyDeps */

/** @param {PrivacyDeps} deps */
const apiOf = (deps) => createPrivacyApi(deps.api);

/**
 * @param {GetPrivacyDeps} [getDeps]
 * @returns {Page}
 */
export function createDsarDetailPage(getDeps = privacyDeps) {
  let generation = 0;

  /** @type {Page} */
  const page = {
    title: 'Data subject request',
    permission: 'privacy.manage',
    async render(container, params = {}) {
      const ticket = ++generation;
      const deps = getDeps();
      const api = apiOf(deps);
      const id = params.id ?? '';
      container.replaceChildren(html`<p class="text-muted" role="status">Loading request…</p>`);

      /** @type {any} */
      let dsar;
      /** @type {string | null} */
      let etag = null;
      try {
        const result = await api.getDsar(id);
        dsar = result.data;
        etag = result.etag ?? result.meta?.etag ?? null;
      } catch (error) {
        if (ticket !== generation) return;
        container.replaceChildren(
          html`<div class="page-head"><h1 class="page-head__title">Request not found</h1></div>
            <p class="alert alert--danger" role="alert">${errorText(error)}</p>
            <p><a class="btn btn--neutral" href="/privacy/center">Back to the Privacy Center</a></p>`,
        );
        return;
      }
      if (ticket !== generation) return;

      const reference = shortRef(idOf(dsar) || id);
      /** @type {HTMLElement | null} */
      let alert = null;
      const rerender = () => page.render(container, params);
      /** @param {unknown} error */
      const failed = (error) => {
        if (alert) {
          alert.textContent = errorText(error);
          alert.hidden = false;
          alert.focus();
        } else {
          toast.show({ message: errorText(error), tone: 'danger' });
        }
      };

      /** @param {string} code */
      const act = async (code) => {
        try {
          if (code === 'verify') {
            await api.verifyDsarIdentity(id);
            toast.show({ message: 'Identity verified.', tone: 'success' });
            await rerender();
          } else if (code === 'start') {
            await api.patchDsar(id, { status: 'in_progress' }, etag);
            toast.show({ message: 'Request moved to in progress.', tone: 'success' });
            await rerender();
          } else if (code === 'export') {
            const { data } = await api.exportDsar(id);
            await showSecrets({
              heading: 'Access bundle ready',
              intro:
                'Give the file and this passphrase to the requester on separate channels. The passphrase is shown only once.',
              secrets: [`Export: ${text(data?.export_id)}`, `Passphrase: ${text(data?.passphrase)}`],
            });
            await rerender();
          } else if (code === 'anonymize') {
            const ok = await confirm({
              title: 'Run erasure for this request?',
              body: 'Data not under retention or a legal hold will be anonymized. This cannot be undone.',
              confirmLabel: 'Run erasure',
              danger: true,
            });
            if (!ok) return;
            await api.anonymizeDsar(id);
            toast.show({ message: 'Erasure run. Review the outcome letter.', tone: 'success' });
            await rerender();
          } else if (code === 'close') {
            const ok = await confirm({
              title: 'Close this request?',
              body: 'Closing records the outcome and the time. You can still read it afterwards.',
              confirmLabel: 'Close request',
            });
            if (!ok) return;
            await api.closeDsar(id);
            toast.show({ message: 'Request closed.', tone: 'success' });
            await rerender();
          } else if (code === 'deny') {
            const reason = await askReason({
              title: 'Deny this request',
              body: 'Give the legal basis for refusing the request. It is recorded on the request and in the audit log.',
              confirmLabel: 'Deny request',
              danger: true,
            });
            if (reason === null) return;
            await api.patchDsar(id, { status: 'denied', legal_basis_note: reason }, etag);
            toast.show({ message: 'Request denied.', tone: 'success' });
            await rerender();
          } else if (code === 'letter') {
            const letter = /** @type {HTMLElement | null} */ (container.querySelector('[data-outcome-letter]'));
            letter?.scrollIntoView({ block: 'start' });
            letter?.querySelector('h2')?.focus();
          }
        } catch (error) {
          failed(error);
        }
      };

      const events = asArray(dsar.events);
      const attachments = asArray(dsar.attachments);
      const actions = dsarActions(dsar);
      const fragment = html`<div class="page-head">
          <div class="page-head__text">
            <h1 class="page-head__title">Request ${reference}</h1>
            <p class="page-head__sub">
              ${dsarTypeLabel(String(dsar.type ?? ''))} · logged ${dateText(dsar.created_at, deps.session)}
            </p>
          </div>
          <div class="page-head__actions">
            <a class="btn btn--neutral" href="/privacy/center">Back to Privacy Center</a>
          </div>
        </div>
        <div class="alert alert--danger" role="alert" tabindex="-1" data-action-alert hidden></div>
        <div class="detail-grid detail-grid--two">
          <section class="card">
            <div class="card__head"><h2 class="card__title">Request details</h2></div>
            <div class="card__body">
              <dl class="dash-facts">
                <div class="dash-facts__row">
                  <dt>Status</dt>
                  <dd>${dsarStatusTag(String(dsar.status ?? ''))}</dd>
                </div>
                <div class="dash-facts__row">
                  <dt>Received</dt>
                  <dd>${dateTimeText(dsar.received_at, deps.session)}</dd>
                </div>
                <div class="dash-facts__row">
                  <dt>Due</dt>
                  <dd>${deadlineBadge(dsar.due_at, { kind: 'dsar' })}</dd>
                </div>
                <div class="dash-facts__row">
                  <dt>Requester</dt>
                  <dd>${text(dsar.requester_name)}</dd>
                </div>
                <div class="dash-facts__row">
                  <dt>Contact</dt>
                  <dd>${text(dsar.requester_contact)}</dd>
                </div>
                <div class="dash-facts__row">
                  <dt>Subject</dt>
                  <dd>${text(dsar.subject?.display_name ?? dsar.subject_name)}</dd>
                </div>
                <div class="dash-facts__row">
                  <dt>Verified</dt>
                  <dd>${dsar.verified_at ? dateTimeText(dsar.verified_at, deps.session) : 'Not yet'}</dd>
                </div>
                <div class="dash-facts__row">
                  <dt>Closed</dt>
                  <dd>${dsar.closed_at ? dateTimeText(dsar.closed_at, deps.session) : '—'}</dd>
                </div>
              </dl>
              ${
                actions.length > 0
                  ? html`<div class="btn-row" data-dsar-actions>
                      ${actions.map(
                        (action) =>
                          html`<button
                            type="button"
                            class="btn btn--${action.tone ?? 'neutral'}"
                            data-dsar-action="${action.code}"
                          >
                            ${action.label}
                          </button>`,
                      )}
                    </div>`
                  : null
              }
            </div>
          </section>
          <section class="card">
            <div class="card__head"><h2 class="card__title">Timeline</h2></div>
            <div class="card__body">
              ${
                events.length === 0
                  ? html`<p class="text-muted">No events recorded yet.</p>`
                  : html`<ol class="dash-list">
                      ${events.map(
                        (/** @type {any} */ event) =>
                          html`<li>
                            <span>${actionLabel(String(event.action ?? ''))}</span>
                            <span class="dash-muted">${dateTimeText(event.occurred_at, deps.session)}</span>
                            ${event.note ? html`<p class="text-muted">${String(event.note)}</p>` : null}
                          </li>`,
                      )}
                    </ol>`
              }
            </div>
          </section>
        </div>
        <section class="card">
          <div class="card__head"><h2 class="card__title">Attachments</h2></div>
          <div class="card__body stack">
            ${
              attachments.length === 0
                ? html`<p class="text-muted">No attachments.</p>`
                : html`<ul class="dash-list">
                    ${attachments.map(
                      (/** @type {any} */ attachment) =>
                        html`<li>
                          <a
                            href="/api/v1/privacy/dsars/${encodeURIComponent(id)}/attachments/${encodeURIComponent(
                              idOf(attachment),
                            )}"
                            >${text(attachment.media_type)} ·
                            ${Math.max(1, Math.round(Number(attachment.byte_size ?? 0) / 1024))} KB</a
                          >
                          <span class="dash-muted">${dateTimeText(attachment.uploaded_at, deps.session)}</span>
                        </li>`,
                    )}
                  </ul>`
            }
            <form class="btn-row" data-attachment-form>
              <label class="field">
                <span class="field__label">Add identity proof or letter</span>
                <input
                  class="input"
                  type="file"
                  name="attachment"
                  accept="image/jpeg,image/png,image/webp,application/pdf"
                />
              </label>
              <button type="submit" class="btn btn--neutral">Upload</button>
            </form>
          </div>
        </section>
        ${
          dsar.outcome_summary || dsar.outcome || dsar.status === 'completed' || dsar.status === 'denied'
            ? renderOutcomeLetter(dsar, { regional: deps.session.me()?.regional })
            : null
        }
        ${
          dsar.legal_basis_note
            ? html`<section class="card">
                <div class="card__head"><h2 class="card__title">Legal basis</h2></div>
                <div class="card__body"><p>${String(dsar.legal_basis_note)}</p></div>
              </section>`
            : null
        }`;

      if (ticket !== generation) return;
      container.replaceChildren(fragment);
      alert = /** @type {HTMLElement} */ (container.querySelector('[data-action-alert]'));

      for (const button of /** @type {NodeListOf<HTMLButtonElement>} */ (
        container.querySelectorAll('[data-dsar-action]')
      )) {
        button.addEventListener('click', () => void act(button.dataset.dsarAction ?? ''));
      }
      container.querySelector('[data-print-letter]')?.addEventListener('click', () => window.print());
      const attachmentForm = /** @type {HTMLFormElement | null} */ (container.querySelector('[data-attachment-form]'));
      attachmentForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const input = /** @type {HTMLInputElement} */ (attachmentForm.querySelector('input[type="file"]'));
        const file = input.files?.[0];
        if (!file) {
          toast.show({ message: 'Choose a file to upload.', tone: 'danger' });
          return;
        }
        const body = new FormData();
        body.append('file', file);
        try {
          await api.addDsarAttachment(id, body);
          toast.show({ message: 'Attachment added.', tone: 'success' });
          await rerender();
        } catch (error) {
          failed(error);
        }
      });
    },
    destroy() {
      generation++;
    },
  };
  return page;
}

export default createDsarDetailPage();
