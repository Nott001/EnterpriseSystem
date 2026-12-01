// @ts-check
/**
 * /people/employees/:id — one employee (spec 07 §4).
 *
 * - Read view by group. Sensitive fields are masked ("Hidden" or `•••• 6789`); each revealable,
 *   set field has a Reveal button (re-auth is handled by the API client, ADR 028 item 2).
 * - Linked account card: the account, or "Create user account" with `users.manage`.
 * - With `employees.manage`: Edit, Archive (date and reason) or Reinstate (reason).
 * - The history (timeline) at the end.
 */
import { announce } from '../../core/a11y.js';
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { DEFAULT_REGIONAL, formatDate, formatDateTime, formatMoney } from '../../core/regional.js';
import { toast } from '../../components/app-toast.js';
import '../../styles/people.css';
import { askReason, tag } from '../account/shared.js';
import { askSeparation } from './archive-dialog.js';
import { peopleDeps } from './deps.js';
import { timelineList } from './employee-timeline.js';
import { revealField } from './reveal-field.js';
import {
  CIVIL_STATUS,
  employeeStatusTag,
  employmentLabel,
  errorText,
  formatHours,
  SENSITIVE_LABELS,
  SEX,
} from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetPeopleDeps} GetPeopleDeps */
/** @typedef {import('./deps.js').PeopleDeps} PeopleDeps */

/** Groups of the read view: [heading, rows], a row is [label, value or sensitive field key]. */
const SENSITIVE_GROUPS = {
  personal: ['birthdate', 'civil_status', 'dependents'],
  contact: ['mobile', 'personal_email', 'street', 'barangay'],
  ids: ['sss', 'tin', 'philhealth', 'pagibig'],
  emergency: ['emergency_name', 'emergency_relationship', 'emergency_phone'],
  education: ['education_attainment', 'education_school', 'education_year'],
};

/** @param {string} field @returns {(v: unknown) => string} */
function revealedFormat(field) {
  if (field === 'civil_status') return (v) => CIVIL_STATUS[String(v)] ?? String(v ?? '');
  return (v) => (v === null || v === undefined || v === '' ? 'Not set' : String(v));
}

/** Today in the company time zone, as YYYY-MM-DD. @param {string} timezone */
function todayIn(timezone) {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: timezone,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(new Date());
  return parts;
}

/**
 * @param {GetPeopleDeps} [getDeps]
 * @returns {Page}
 */
export function createEmployeeProfilePage(getDeps = peopleDeps) {
  return {
    title: 'Employee',
    permission: 'employees.read',
    async render(container, params) {
      const deps = getDeps();
      const id = params.id ?? '';
      const path = `/employees/${encodeURIComponent(id)}`;
      const regional = deps.session.me?.()?.regional ?? DEFAULT_REGIONAL;
      const canManage = deps.session.can('employees.manage');

      /** @type {any} */
      let employee;
      try {
        employee = (await deps.api.get(path)).data;
      } catch (error) {
        const notFound = error instanceof ApiError && error.status === 404;
        container.replaceChildren(
          html`<div class="page-head">
              <h1 class="page-head__title">${notFound ? 'Employee not found' : 'Employee'}</h1>
            </div>
            <p class="alert alert--danger" role="alert">
              ${notFound ? 'This employee does not exist.' : errorText(error)}
            </p>
            <p><a class="btn btn--neutral" href="/people/employees">Back to employees</a></p>`,
        );
        return;
      }

      const fragment = html`<div class="page-head">
          <div class="page-head__text">
            <h1 class="page-head__title" data-title></h1>
            <p class="page-head__sub"><span class="num" data-number></span> <span data-status></span></p>
          </div>
          <div class="page-head__actions" data-actions></div>
        </div>
        <div class="detail-grid detail-grid--two" data-body></div>
        <section class="card">
          <div class="card__head"><h2 class="card__title">History</h2></div>
          <div class="card__body" data-timeline><p class="text-muted">Loading history…</p></div>
        </section>`;
      const body = /** @type {HTMLElement} */ (fragment.querySelector('[data-body]'));
      const actions = /** @type {HTMLElement} */ (fragment.querySelector('[data-actions]'));
      const timeline = /** @type {HTMLElement} */ (fragment.querySelector('[data-timeline]'));
      container.replaceChildren(fragment);

      const revealable = new Set(Array.isArray(employee.revealable) ? employee.revealable : []);
      /** @param {string} field */
      const sensitiveRow = (field) =>
        html`<dt>${SENSITIVE_LABELS[field]}</dt>
          <dd>
            ${revealField({
              deps,
              employeeId: id,
              field,
              label: SENSITIVE_LABELS[field],
              masked: employee.sensitive?.[field],
              revealable: revealable.has(field),
              format: revealedFormat(field),
            })}
          </dd>`;
      /** @param {string} label @param {unknown} value */
      const plainRow = (label, value) =>
        html`<dt>${label}</dt>
          <dd>
            ${value === null || value === undefined || value === '' ? html`<span class="text-muted">Not set</span>` : /** @type {any} */ (value)}
          </dd>`;
      /** @param {string} heading @param {any[]} rows */
      const card = (heading, rows) =>
        html`<section class="card">
          <div class="card__head"><h2 class="card__title">${heading}</h2></div>
          <div class="card__body"><dl class="detail-list">${rows}</dl></div>
        </section>`;

      const draw = () => {
        const e = employee;
        /** @type {HTMLElement} */ (container.querySelector('[data-title]')).textContent = e.display_name;
        /** @type {HTMLElement} */ (container.querySelector('[data-number]')).textContent = e.employee_no;
        /** @type {HTMLElement} */ (container.querySelector('[data-status]')).replaceChildren(
          employeeStatusTag(e.status),
        );

        body.replaceChildren(html`
          ${card('Personal', [
            plainRow('First name', e.first_name),
            plainRow('Middle name', e.middle_name),
            plainRow('Surname', e.surname),
            plainRow('Suffix', e.suffix),
            plainRow('Sex', SEX[e.sex] ?? e.sex),
            ...SENSITIVE_GROUPS.personal.map(sensitiveRow),
          ])}
          ${card('Contact and address', [
            ...SENSITIVE_GROUPS.contact.map(sensitiveRow),
            plainRow('City', e.city),
            plainRow('Province', e.province),
            plainRow('ZIP code', e.zip_code),
          ])}
          ${card('Government IDs', SENSITIVE_GROUPS.ids.map(sensitiveRow))}
          ${card('Employment', [
            plainRow('Department', e.department?.name),
            plainRow('Position', e.position?.title),
            plainRow('Employment status', employmentLabel(e.employment_status)),
            plainRow('Date hired', formatDate(e.date_hired, regional)),
            ...(e.date_separated
              ? [
                  plainRow('Date separated', formatDate(e.date_separated, regional)),
                  plainRow('Separation reason', e.separation_reason),
                ]
              : []),
          ])}
          ${card('Pay defaults', [
            plainRow('Basic rate', `${formatMoney(e.pay.basic_rate_centavos, regional)} / h`),
            plainRow('Honorarium rate', `${formatMoney(e.pay.honorarium_rate_centavos, regional)} / h`),
            plainRow('Other rate', `${formatMoney(e.pay.other_rate_centavos, regional)} / h`),
            plainRow('Default basic hours per cut-off', formatHours(e.pay.default_basic_hours_x100)),
            plainRow('Payroll group', e.pay.payroll_group === 'SEMI_MONTHLY' ? 'Semi-monthly' : e.pay.payroll_group),
            plainRow('Bank', e.pay.bank_name),
            sensitiveRow('bank_account'),
          ])}
          ${card('Emergency contact', SENSITIVE_GROUPS.emergency.map(sensitiveRow))}
          ${card('Education', SENSITIVE_GROUPS.education.map(sensitiveRow))} ${photoCard(e, regional)}
          ${accountCard(e, deps)}
        `);

        actions.replaceChildren(
          html`<a class="btn btn--neutral" href="/people/employees">Back to employees</a>
            ${canManage ? html`<a class="btn btn--neutral" href="/people/employees/${e.id}/edit">Edit</a>` : null}
            ${
              canManage && e.status === 'active'
                ? html`<button type="button" class="btn btn--danger" data-archive>Archive</button>`
                : null
            }
            ${canManage && e.status === 'separated' ? html`<button type="button" class="btn btn--primary" data-reinstate>Reinstate</button>` : null}`,
        );

        actions.querySelector('[data-archive]')?.addEventListener('click', async () => {
          const answer = await askSeparation({
            today: todayIn(regional.timezone ?? 'Asia/Manila'),
            dateHired: e.date_hired,
          });
          if (!answer) return;
          try {
            employee = (await deps.api.post(`${path}/archive`, answer)).data;
            draw();
            toast.show({ message: 'Employee archived.', tone: 'success' });
            announce('Employee archived.');
            void loadTimeline();
          } catch (error) {
            toast.show({ message: errorText(error), tone: 'danger' });
          }
        });
        actions.querySelector('[data-reinstate]')?.addEventListener('click', async () => {
          const reason = await askReason({
            title: 'Reinstate this employee?',
            body: 'The employee becomes active again with the same number. A linked user account stays disabled until enabled.',
            confirmLabel: 'Reinstate employee',
          });
          if (reason === null) return;
          try {
            employee = (await deps.api.post(`${path}/reinstate`, { reason })).data;
            draw();
            toast.show({ message: 'Employee reinstated.', tone: 'success' });
            void loadTimeline();
          } catch (error) {
            toast.show({ message: errorText(error), tone: 'danger' });
          }
        });
      };

      const loadTimeline = async () => {
        try {
          const result = await deps.api.get(`${path}/timeline`);
          timeline.replaceChildren(timelineList(Array.isArray(result.data) ? result.data : [], regional));
        } catch (error) {
          timeline.replaceChildren(html`<p class="alert alert--danger" role="alert">${errorText(error)}</p>`);
        }
      };

      draw();
      await loadTimeline();
    },
  };
}

/**
 * @param {any} e
 * @param {import('../../core/regional.js').Regional} regional
 */
function photoCard(e, regional) {
  return html`<section class="card">
    <div class="card__head"><h2 class="card__title">Photo</h2></div>
    <div class="card__body">
      ${
        e.has_photo
          ? html`<img
                class="employee-photo"
                src="/api/v1/employees/${e.id}/photo"
                alt="${`Photo of ${e.display_name}`}"
                width="160"
                height="160"
              />
              <p class="text-muted">
                Consent recorded ${e.photo_consent_at ? formatDateTime(e.photo_consent_at, regional) : ''}.
              </p>`
          : html`<p class="text-muted">No photo on file.</p>`
      }
    </div>
  </section>`;
}

/**
 * @param {any} e
 * @param {PeopleDeps} deps
 */
function accountCard(e, deps) {
  const account = e.linked_account;
  /** @type {any} */
  let content;
  if (account) {
    const name = deps.session.can('users.read')
      ? html`<a href="/admin/users/${account.user_id}">${account.username}</a>`
      : account.username;
    content = html`<p>${name} ${account.active ? tag('Active', 'green') : tag('Disabled', 'gray')}</p>`;
  } else if (deps.session.can('users.manage') && e.status === 'active') {
    content = html`<p class="text-muted">No user account is linked.</p>
      <a class="btn btn--neutral" href="/admin/users/new?employee=${e.id}">Create user account</a>`;
  } else {
    content = html`<p class="text-muted">No user account is linked.</p>`;
  }
  return html`<section class="card" data-account>
    <div class="card__head"><h2 class="card__title">User account</h2></div>
    <div class="card__body">${content}</div>
  </section>`;
}

export default createEmployeeProfilePage();
