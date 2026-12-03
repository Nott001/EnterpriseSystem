// @ts-check
/**
 * Retention schedules tab (spec 12 §2.1.2, ADR 036 items 13–17). Each active rule has a day
 * count and basis; the form refuses values below the statutory floor before the server does.
 * Saving writes a new version and needs re-authentication, which the api-client handles.
 */
import '../../components/app-form-field.js';
import { html } from '../../core/html.js';
import { toast } from '../../components/app-toast.js';
import { createPrivacyApi } from './services/privacy-api.js';
import { errorText, loadInto, text } from './shared.js';

/** @typedef {import('./shared.js').PrivacyDeps} PrivacyDeps */

/** @param {string} category */
const categoryLabel = (category) => text(category).replaceAll('.', ' · ').replaceAll('_', ' ');

/**
 * The problem with one entered day count, or an empty string when it is acceptable.
 * @param {{ floor_days?: number }} rule
 * @param {string} raw
 */
export function retentionValueProblem(rule, raw) {
  const value = String(raw ?? '').trim();
  if (value === '') return 'Enter the number of days.';
  if (!/^\d+$/.test(value)) return 'Enter whole days.';
  const days = Number(value);
  if (days > 36500) return 'Use at most 36,500 days.';
  const floor = Number(rule.floor_days ?? 0);
  if (days < floor) {
    const years = Math.round((floor / 365) * 10) / 10;
    return `At least ${floor.toLocaleString('en-US')} days (${years} years) is required by the retention floor.`;
  }
  return '';
}

/**
 * @param {HTMLElement} host
 * @param {PrivacyDeps} deps
 */
export async function renderRetentionTab(host, deps) {
  const api = createPrivacyApi(deps.api);
  await loadInto(
    host,
    async () => {
      const { data } = await api.listRetentionRules();
      const rules = (Array.isArray(data) ? data : []).map((/** @type {any} */ r) => ({
        ...r,
        floor_days: Number(r.floor_days ?? 0),
      }));

      const fragment = html`<section class="stack" data-retention-tab>
        <div class="card">
          <div class="card__head">
            <div>
              <h2 class="card__title">Retention schedules</h2>
              <p class="card__sub">
                Defaults need the DPO or counsel to confirm. A value below the floor is refused. Saving asks you to
                confirm your identity again.
              </p>
            </div>
          </div>
          <div class="card__body stack">
            <div class="alert alert--danger" role="alert" data-retention-alert hidden></div>
            <form class="stack" novalidate data-retention-form>
              ${rules.map(
                (/** @type {any} */ rule) => html`<div class="card card--flat" data-retention-rule="${rule.category}">
                  <div class="card__body stack">
                    <div>
                      <h3 class="card__title">${categoryLabel(rule.category)}</h3>
                      <p class="card__sub">
                        ${text(rule.action)} · version ${text(rule.version)} · floor ${rule.floor_days.toLocaleString(
                          'en-US',
                        )}
                        days
                      </p>
                    </div>
                    <div class="form-grid">
                      <app-form-field label="Retain (days)" required>
                        <input
                          class="input num"
                          type="text"
                          inputmode="numeric"
                          autocomplete="off"
                          data-retain-days="${rule.category}"
                          value="${String(rule.retain_days)}"
                        />
                      </app-form-field>
                      <app-form-field label="Basis note" required>
                        <input
                          class="input"
                          type="text"
                          autocomplete="off"
                          maxlength="500"
                          data-basis-note="${rule.category}"
                          value="${text(rule.basis_note, '')}"
                        />
                      </app-form-field>
                    </div>
                  </div>
                </div>`,
              )}
              <app-form-field label="Reason for the change" hint="Recorded in the audit log." required>
                <textarea class="textarea" maxlength="500" data-retention-reason></textarea>
              </app-form-field>
              <div class="btn-row">
                <button type="submit" class="btn btn--primary" data-retention-save>Save retention rules</button>
                <button type="button" class="btn btn--neutral" data-retention-dry-run>Preview disposal (dry run)</button>
              </div>
            </form>
            <div data-retention-dry-result></div>
          </div>
        </div>
      </section>`;

      const form = /** @type {HTMLFormElement} */ (fragment.querySelector('[data-retention-form]'));
      const alert = /** @type {HTMLElement} */ (fragment.querySelector('[data-retention-alert]'));
      const save = /** @type {HTMLButtonElement} */ (fragment.querySelector('[data-retention-save]'));
      const reason = /** @type {HTMLTextAreaElement} */ (fragment.querySelector('[data-retention-reason]'));
      const dry = /** @type {HTMLButtonElement} */ (fragment.querySelector('[data-retention-dry-run]'));
      const dryResult = /** @type {HTMLElement} */ (fragment.querySelector('[data-retention-dry-result]'));

      /** @param {string} message */
      const showAlert = (message) => {
        alert.textContent = message;
        alert.hidden = message === '';
      };

      /** @returns {boolean} */
      const validate = () => {
        let ok = true;
        for (const input of /** @type {NodeListOf<HTMLInputElement>} */ (
          form.querySelectorAll('[data-retain-days]')
        )) {
          const category = input.dataset.retainDays ?? '';
          const rule = rules.find((r) => r.category === category);
          if (!rule) continue;
          const problem = retentionValueProblem(rule, input.value);
          const field = /** @type {HTMLElement} */ (input.closest('app-form-field'));
          if (problem) {
            field.setAttribute('error', problem);
            ok = false;
          } else {
            field.removeAttribute('error');
          }
        }
        return ok;
      };

      form.addEventListener('input', () => {
        validate();
        if (!alert.hidden) showAlert('');
      });
      form.addEventListener('submit', async (event) => {
        event.preventDefault();
        showAlert('');
        if (!validate()) {
          showAlert('Fix the highlighted retention values before saving.');
          form.querySelector('[aria-invalid="true"]')?.focus();
          return;
        }
        if (!reason.value.trim()) {
          reason.closest('app-form-field')?.setAttribute('error', 'Enter a reason.');
          reason.focus();
          return;
        }
        reason.closest('app-form-field')?.removeAttribute('error');
        save.disabled = true;
        try {
          const payload = rules.map((/** @type {any} */ rule) => {
            const retain = /** @type {HTMLInputElement} */ (
              form.querySelector(`[data-retain-days="${CSS.escape(rule.category)}"]`)
            );
            const basis = /** @type {HTMLInputElement} */ (
              form.querySelector(`[data-basis-note="${CSS.escape(rule.category)}"]`)
            );
            return {
              category: rule.category,
              retain_days: Number(retain.value),
              basis_note: basis.value.trim(),
            };
          });
          await api.updateRetentionRules(payload, reason.value.trim());
          toast.show({ message: 'Retention rules saved.', tone: 'success' });
          await renderRetentionTab(host, deps);
        } catch (error) {
          showAlert(errorText(error));
        } finally {
          save.disabled = false;
        }
      });

      dry.addEventListener('click', async () => {
        dry.disabled = true;
        dryResult.replaceChildren(html`<p class="text-muted" role="status">Counting eligible records…</p>`);
        try {
          const { data } = await api.dryRunRetention();
          const categories = Array.isArray(data?.categories) ? data.categories : [];
          dryResult.replaceChildren(
            html`<div class="card card--flat" data-dry-run-result>
              <div class="card__head"><h3 class="card__title">Dry run: nothing was changed</h3></div>
              <div class="card__body">
                <div class="table-wrap" role="region" aria-label="Dry run counts" tabindex="0">
                  <table class="table">
                    <caption class="visually-hidden">Dry run counts</caption>
                    <thead>
                      <tr>
                        <th scope="col">Category</th>
                        <th scope="col">Action</th>
                        <th scope="col">Rule version</th>
                        <th scope="col" class="align-end">Records</th>
                      </tr>
                    </thead>
                    <tbody>
                      ${categories.map(
                        (/** @type {any} */ c) => html`<tr>
                          <td>${categoryLabel(String(c.category ?? ''))}</td>
                          <td>${text(c.action)}</td>
                          <td>${text(c.rule_version)}</td>
                          <td class="align-end num">${Number(c.count ?? 0).toLocaleString('en-US')}</td>
                        </tr>`,
                      )}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>`,
          );
        } catch (error) {
          dryResult.replaceChildren(
            html`<p class="alert alert--danger" role="alert">${errorText(error)}</p>`,
          );
        } finally {
          dry.disabled = false;
        }
      });

      return fragment;
    },
  );
}
