// @ts-check
/**
 * The employee CSV export (spec 07 §4, ADR 028 item 12), through the spec 11 export pipeline: column ticks,
 * sensitive columns only when the caller may reveal them, and a required reason; the file is built in the
 * background and downloaded from My exports.
 */
import { openExportDialog as openReportExport } from '../reports/export-dialog.js';
import { SENSITIVE_LABELS } from './shared.js';

/** @typedef {import('./deps.js').PeopleDeps} PeopleDeps */

/** Non-sensitive columns: [key, label, ticked by default]. */
export const PLAIN_COLUMNS = /** @type {const} */ ([
  ['employee_no', 'Employee no.', true],
  ['surname', 'Surname', true],
  ['first_name', 'First name', true],
  ['middle_name', 'Middle name', true],
  ['suffix', 'Suffix', true],
  ['department', 'Department', true],
  ['position', 'Position', true],
  ['employment_status', 'Employment status', true],
  ['status', 'Status', true],
  ['date_hired', 'Date hired', true],
  ['date_separated', 'Date separated', false],
  ['sex', 'Sex', false],
  ['city', 'City', false],
  ['province', 'Province', false],
  ['zip_code', 'ZIP code', false],
  ['basic_rate_centavos', 'Basic rate (centavos)', false],
  ['honorarium_rate_centavos', 'Honorarium rate (centavos)', false],
  ['other_rate_centavos', 'Other rate (centavos)', false],
  ['default_basic_hours_x100', 'Default basic hours (× 100)', false],
  ['payroll_group', 'Payroll group', false],
  ['bank_name', 'Bank', false],
]);

/**
 * Opens the spec 11 export dialog for the employee directory; resolves when it closes.
 * @param {{ deps: PeopleDeps, filters: Record<string, string | undefined>, revealable: string[] }} options
 * @returns {Promise<void>}
 */
export async function openExportDialog({ deps, filters, revealable }) {
  /** @type {Record<string, string>} */
  const filter = {};
  for (const [k, v] of Object.entries(filters)) if (v) filter[k] = v;
  await openReportExport({
    deps,
    report: 'employees.directory',
    title: 'Employees',
    format: 'csv',
    params: { filter },
    columns: PLAIN_COLUMNS.map(([key, label, on]) => /** @type {[string, string, boolean]} */ ([key, label, on])),
    // The caller already knows which fields this user may reveal; the server checks again.
    sensitive: Object.keys(SENSITIVE_LABELS)
      .filter((f) => revealable.includes(f))
      .map((f) => /** @type {[string, string, string]} */ ([f, SENSITIVE_LABELS[f], ''])),
  });
}
