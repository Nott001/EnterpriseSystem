// @ts-check
/**
 * `/privacy/incidents/:id` — one incident (spec 12 §2.1.4, ADR 037 items 21–22): the NPC clock in
 * text, the facts, the timeline, and for `privacy.manage` the note, edit and close forms. Edits send
 * the ETag the server gave (`If-Match`). The Auditor sees the same page read-only.
 */
import '../../components/app-form-field.js';
import { toast } from '../../components/app-toast.js';
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { deadlineBadge } from './deadline-badge.js';
import {
  CATEGORIES,
  fillIncidentFields,
  fromLocalInput,
  incidentFields,
  readIncidentFields,
  showFieldErrors,
  toLocalInput,
} from './incident-form.js';
import { createPrivacyApi } from './services/privacy-api.js';
import {
  actionLabel,
  asArray,
  dateTimeText,
  errorText,
  incidentStatusTag,
  privacyDeps,
  severityTag,
  tag,
  text,
} from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */

const CLOSE_TEXT = [
  ['root_cause', 'Root cause'],
  ['corrective_actions', 'Corrective actions'],
  ['lessons_learned', 'Lessons learned'],
];

/** @param {string} label @param {unknown} value */
const fact = (label, value) =>
  html`<div class="dash-facts__row">
    <dt>${label}</dt>
    <dd>${value ?? '—'}</dd>
  </div>`;

/**
 * @param {import('./shared.js').GetPrivacyDeps} [getDeps]
 * @returns {Page}
 */
export function createIncidentDetailPage(getDeps = privacyDeps) {
  let generation = 0;
  /** @type {Page} */
  const page = {
    title: 'Incident',
    permission: 'privacy.incidents.read',
    async render(container, params = {}) {
      const ticket = ++generation;
      const deps = getDeps();
      const api = createPrivacyApi(deps.api);
      const id = params.id ?? '';
      const canManage = deps.session.can('privacy.manage');
      container.replaceChildren(html`<p class="text-muted" role="status">Loading incident…</p>`);
      /** @type {any} */
      let incident;
      /** @type {string | null} */
      let etag = null;
      try {
        const result = await api.getIncident(id);
        incident = result.data;
        etag = result.etag ?? null;
      } catch (error) {
        if (ticket !== generation) return;
        container.replaceChildren(
          html`<div class="page-head"><h1 class="page-head__title">Incident not found</h1></div>
            <p class="alert alert--danger" role="alert">${errorText(error)}</p>
            <p><a class="btn btn--neutral" href="/privacy/center?tab=incidents">Back to incidents</a></p>`,
        );
        return;
      }
      if (ticket !== generation) return;
      const closed = incident.status === 'closed';
      const breach = incident.is_personal_data_breach === true;
      const editable = canManage && !closed;
      const category = CATEGORIES.find(([value]) => value === incident.category)?.[1] ?? text(incident.category);
      const events = asArray(incident.events);

      const clock = !breach
        ? null
        : incident.npc_notified_at
          ? tag(`NPC notified ${dateTimeText(incident.npc_notified_at, deps.session)}`, 'green', 'i-check')
          : deadlineBadge(incident.npc_deadline_at, { kind: 'breach' });

      container.replaceChildren(
        html`<div class="page-head">
            <div class="page-head__text">
              <h1 class="page-head__title">${text(incident.title)}</h1>
              <p class="page-head__sub">
                ${category} · discovered ${dateTimeText(incident.discovered_at, deps.session)}
              </p>
            </div>
            <div class="page-head__actions">
              <a class="btn btn--neutral" href="/privacy/center?tab=incidents">Back to incidents</a>
            </div>
          </div>
          ${
            breach && !incident.npc_notified_at && !closed
              ? html`<div class="alert alert--warning" role="status" data-npc-clock>
                  <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-alert"></use></svg>
                  <span class="alert__text"
                    >Personal data breach. Notify the NPC by ${dateTimeText(incident.npc_deadline_at, deps.session)}.
                    ${clock}</span
                  >
                </div>`
              : null
          }
          <div class="alert alert--danger" role="alert" tabindex="-1" data-action-alert hidden></div>
          <div class="detail-grid detail-grid--two">
            <section class="card">
              <div class="card__head"><h2 class="card__title">Details</h2></div>
              <div class="card__body">
                <dl class="dash-facts">
                  ${fact('Status', incidentStatusTag(String(incident.status ?? '')))}
                  ${fact('Severity', severityTag(String(incident.severity ?? '')))}
                  ${fact('Personal data breach', breach ? 'Yes' : 'No')} ${breach ? fact('NPC deadline', clock) : null}
                  ${breach ? fact('Data subjects notified', incident.subjects_notified_at ? dateTimeText(incident.subjects_notified_at, deps.session) : 'Not yet') : null}
                  ${fact('Estimated people affected', incident.est_subjects === null ? '—' : String(incident.est_subjects))}
                  ${fact('Systems affected', text(incident.systems_affected))}
                  ${fact('Data affected', text(incident.data_affected))}
                  ${fact('Containment', text(incident.containment_actions))}
                  ${fact('Root cause', text(incident.root_cause))}
                  ${fact('Corrective actions', text(incident.corrective_actions))}
                  ${fact('Lessons learned', text(incident.lessons_learned))}
                  ${closed ? fact('Closed', dateTimeText(incident.closed_at, deps.session)) : null}
                </dl>
              </div>
            </section>
            <section class="card">
              <div class="card__head"><h2 class="card__title">Timeline</h2></div>
              <div class="card__body stack">
                ${
                  events.length === 0
                    ? html`<p class="text-muted">No entries yet.</p>`
                    : html`<ol class="dash-list" data-incident-timeline>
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
                ${
                  editable
                    ? html`<form class="stack" data-note-form novalidate>
                        <app-form-field label="Add a timeline note" required>
                          <textarea class="textarea" name="note" maxlength="5000"></textarea>
                        </app-form-field>
                        <div class="btn-row"><button type="submit" class="btn btn--neutral">Add note</button></div>
                      </form>`
                    : null
                }
              </div>
            </section>
          </div>
          ${
            editable
              ? html`<section class="card">
                    <div class="card__head"><h2 class="card__title">Update incident</h2></div>
                    <div class="card__body">
                      <form class="stack" data-edit-form novalidate>
                        ${incidentFields()}
                        <div class="form-grid">
                          <app-form-field label="Status">
                            <select class="select" name="status">
                              <option value="open">Open</option>
                              <option value="contained">Contained</option>
                            </select>
                          </app-form-field>
                          <app-form-field label="NPC notified" hint="Local time.">
                            <input class="input" type="datetime-local" name="npc_notified_at" />
                          </app-form-field>
                          <app-form-field label="Data subjects notified" hint="Local time.">
                            <input class="input" type="datetime-local" name="subjects_notified_at" />
                          </app-form-field>
                        </div>
                        <app-form-field label="Reason" hint="Needed when clearing the breach flag.">
                          <input class="input" name="reason" autocomplete="off" maxlength="500" />
                        </app-form-field>
                        <div class="btn-row"><button type="submit" class="btn btn--primary">Save changes</button></div>
                      </form>
                    </div>
                  </section>
                  <section class="card">
                    <div class="card__head">
                      <div>
                        <h2 class="card__title">Close incident</h2>
                        <p class="card__sub">
                          Needs the root cause, corrective actions and lessons
                          learned${breach ? ', and the NPC and data-subject notifications' : ''}.
                        </p>
                      </div>
                    </div>
                    <div class="card__body">
                      <form class="stack" data-close-form novalidate>
                        ${CLOSE_TEXT.map(
                          ([name, label]) =>
                            html`<app-form-field label="${label}" required>
                              <textarea class="textarea" name="${name}" maxlength="5000"></textarea>
                            </app-form-field>`,
                        )}
                        ${
                          breach
                            ? html`<div class="form-grid">
                                  <app-form-field label="NPC notified" required>
                                    <input class="input" type="datetime-local" name="npc_notified_at" />
                                  </app-form-field>
                                  <app-form-field label="Data subjects notified">
                                    <input class="input" type="datetime-local" name="subjects_notified_at" />
                                  </app-form-field>
                                </div>
                                <app-form-field
                                  label="Why data subjects were not notified"
                                  hint="Only if they were not."
                                >
                                  <input
                                    class="input"
                                    name="subjects_not_notified_reason"
                                    autocomplete="off"
                                    maxlength="500"
                                  />
                                </app-form-field>`
                            : null
                        }
                        <div class="btn-row">
                          <button type="submit" class="btn btn--primary">Close incident</button>
                        </div>
                      </form>
                    </div>
                  </section>`
              : null
          }`,
      );

      const alert = /** @type {HTMLElement} */ (container.querySelector('[data-action-alert]'));
      const rerender = () => page.render(container, params);
      /** @param {unknown} error @param {HTMLFormElement} [form] */
      const failed = (error, form) => {
        if (form && error instanceof ApiError) showFieldErrors(form, error.errors);
        alert.textContent = errorText(error);
        alert.hidden = false;
        if (!form || !(error instanceof ApiError) || Object.keys(error.errors).length === 0) alert.focus();
      };
      /** @param {HTMLFormElement} form @param {string} name */
      const value = (form, name) =>
        /** @type {HTMLInputElement | null} */ (form.elements.namedItem(name))?.value.trim() ?? '';
      /** @param {HTMLFormElement} form @param {string} name @param {string} v */
      const set = (form, name, v) => {
        const element = /** @type {HTMLInputElement | null} */ (form.elements.namedItem(name));
        if (element) element.value = v;
      };

      const noteForm = /** @type {HTMLFormElement | null} */ (container.querySelector('[data-note-form]'));
      noteForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        alert.hidden = true;
        const note = value(noteForm, 'note');
        if (!showFieldErrors(noteForm, note.length < 2 ? { note: 'Enter a note of at least 2 characters.' } : {}))
          return;
        try {
          await api.addIncidentEvent(id, { note });
          toast.show({ message: 'Note added.', tone: 'success' });
          await rerender();
        } catch (error) {
          failed(error, noteForm);
        }
      });

      const editForm = /** @type {HTMLFormElement | null} */ (container.querySelector('[data-edit-form]'));
      if (editForm) {
        fillIncidentFields(editForm, incident);
        set(editForm, 'status', String(incident.status ?? 'open'));
        set(editForm, 'npc_notified_at', toLocalInput(incident.npc_notified_at));
        set(editForm, 'subjects_notified_at', toLocalInput(incident.subjects_notified_at));
        editForm.addEventListener('submit', async (event) => {
          event.preventDefault();
          alert.hidden = true;
          const { body, problems } = readIncidentFields(editForm);
          if (breach && body.is_personal_data_breach === false && value(editForm, 'reason') === '') {
            problems.reason = 'Say why this is not a personal data breach.';
          }
          if (!showFieldErrors(editForm, problems)) return;
          body.status = value(editForm, 'status');
          body.npc_notified_at = fromLocalInput(value(editForm, 'npc_notified_at'));
          body.subjects_notified_at = fromLocalInput(value(editForm, 'subjects_notified_at'));
          if (value(editForm, 'reason')) body.reason = value(editForm, 'reason');
          try {
            await api.patchIncident(id, body, etag);
            toast.show({ message: 'Incident updated.', tone: 'success' });
            await rerender();
          } catch (error) {
            failed(error, editForm);
          }
        });
      }

      const closeForm = /** @type {HTMLFormElement | null} */ (container.querySelector('[data-close-form]'));
      if (closeForm) {
        for (const [name] of CLOSE_TEXT) set(closeForm, name, String(incident[name] ?? ''));
        set(closeForm, 'npc_notified_at', toLocalInput(incident.npc_notified_at));
        set(closeForm, 'subjects_notified_at', toLocalInput(incident.subjects_notified_at));
        closeForm.addEventListener('submit', async (event) => {
          event.preventDefault();
          alert.hidden = true;
          /** @type {Record<string, string>} */
          const problems = {};
          for (const [name] of CLOSE_TEXT) {
            if (value(closeForm, name) === '') problems[name] = 'Required to close an incident.';
          }
          if (breach && value(closeForm, 'npc_notified_at') === '')
            problems.npc_notified_at = 'Record when the NPC was notified.';
          if (
            breach &&
            value(closeForm, 'subjects_notified_at') === '' &&
            value(closeForm, 'subjects_not_notified_reason') === ''
          ) {
            problems.subjects_notified_at = 'Record when the data subjects were notified, or why they were not.';
          }
          if (!showFieldErrors(closeForm, problems)) return;
          /** @type {Record<string, unknown>} */
          const body = {};
          for (const [name] of CLOSE_TEXT) body[name] = value(closeForm, name);
          if (breach) {
            body.npc_notified_at = fromLocalInput(value(closeForm, 'npc_notified_at'));
            body.subjects_notified_at = fromLocalInput(value(closeForm, 'subjects_notified_at'));
            body.subjects_not_notified_reason = value(closeForm, 'subjects_not_notified_reason') || null;
          }
          try {
            await api.closeIncident(id, body);
            toast.show({ message: 'Incident closed.', tone: 'success' });
            await rerender();
          } catch (error) {
            failed(error, closeForm);
          }
        });
      }
    },
    destroy() {
      generation++;
    },
  };
  return page;
}

export default createIncidentDetailPage();
