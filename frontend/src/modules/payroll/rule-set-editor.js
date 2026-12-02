// @ts-check
/**
 * Rule set rendering and the draft editor (spec 10 §4.3).
 *
 * - `ruleSetView` renders a definition as readable tables.
 * - `ruleSetForm` is the draft form: methods and their numbers per contribution, and the tax bracket editor. Every
 *   control is named by its definition path (`sss.rate_ppm`, `tax.table.2.base`), so API field errors land on it.
 * - `readDefinition` turns the form back into a definition (centavos, ppm) or field errors.
 * - `checkBrackets` mirrors the server's monotonicity rules, so the editor flags a bad bracket as you type.
 */
import { html } from '../../core/html.js';
import '../../components/app-form-field.js';
import { amountText, detailList, parsePercentPpm, peso, percent, percentInput, readAmount } from './shared.js';

/** Number fields per contribution method: `ppm` or `centavos` (mirrors RuleSetValidator). */
export const METHODS = /** @type {Record<string, Record<string, Record<string, 'ppm' | 'centavos'>>>} */ ({
  sss: {
    percent_cap: { rate_ppm: 'ppm', cap: 'centavos' },
    bracket_table: {},
    msc_step: { msc_min: 'centavos', msc_max: 'centavos', step: 'centavos', ee_rate_ppm: 'ppm' },
  },
  philhealth: {
    percent_clamp: { rate_ppm: 'ppm', min: 'centavos', max: 'centavos' },
    premium_share: { rate_ppm: 'ppm', salary_floor: 'centavos', salary_ceiling: 'centavos', employee_share_ppm: 'ppm' },
  },
  pagibig: {
    flat: { amount: 'centavos' },
    tiered_cap: { low_threshold: 'centavos', low_rate_ppm: 'ppm', rate_ppm: 'ppm', cap: 'centavos' },
  },
});

/** @type {Record<string, string>} */
export const CONTRIBUTIONS = { sss: 'SSS', philhealth: 'PhilHealth', pagibig: 'Pag-IBIG' };

/** @type {Record<string, string>} */
const METHOD_LABELS = {
  percent_cap: 'Percent with a cap',
  bracket_table: 'Bracket table',
  msc_step: 'Monthly salary credit steps',
  percent_clamp: 'Percent between a minimum and maximum',
  premium_share: 'Premium with an employee share',
  flat: 'Flat amount',
  tiered_cap: 'Two rates with a cap',
};

/** @type {Record<string, string>} */
const FIELD_LABELS = {
  rate_ppm: 'Rate (%)',
  cap: 'Cap (₱)',
  zero_below: 'Nothing below (₱)',
  msc_min: 'Lowest salary credit (₱)',
  msc_max: 'Highest salary credit (₱)',
  step: 'Step (₱)',
  ee_rate_ppm: 'Employee rate (%)',
  min: 'Minimum (₱)',
  max: 'Maximum (₱)',
  salary_floor: 'Salary floor (₱)',
  salary_ceiling: 'Salary ceiling (₱)',
  employee_share_ppm: 'Employee share (%)',
  amount: 'Amount (₱)',
  low_threshold: 'Low-rate threshold (₱)',
  low_rate_ppm: 'Rate up to the threshold (%)',
};

/** @type {Record<string, string>} */
const BASIS_MODES = { period: 'Each pay period on its own', monthly_projected: 'Projected to the month' };
/** @type {Record<string, string>} */
const BASES = { gross: 'Gross pay', basic: 'Basic pay' };
/** @type {Record<string, string>} */
const TAX_BASES = { gross: 'Gross pay', gross_less_contributions: 'Gross pay less contributions' };

/** @param {'ppm' | 'centavos'} kind @param {number} v */
const show = (kind, v) => (kind === 'ppm' ? percent(v) : peso(v));

/**
 * The definition as readable tables.
 * @param {any} d
 */
export function ruleSetView(d) {
  return html`<div class="stack">
    ${detailList([
      ['Periods a year', String(d.periods_per_year)],
      ['Contribution basis', BASIS_MODES[d.contribution_basis_mode] ?? d.contribution_basis_mode],
    ])}
    ${Object.entries(CONTRIBUTIONS).map(([key, label]) => {
      const c = d[key] ?? {};
      const fields = METHODS[key][c.method] ?? {};
      return html`<section class="card card--flat">
        <div class="card__body stack">
          <h2 class="card__title">${label}</h2>
          ${detailList([
            ['Method', METHOD_LABELS[c.method] ?? c.method],
            ['Basis', BASES[c.basis ?? 'gross'] ?? c.basis],
            ...Object.entries(fields).map(
              ([f, kind]) => /** @type {[string, string]} */ ([FIELD_LABELS[f] ?? f, show(kind, c[f])]),
            ),
            ...(c.zero_below !== undefined
              ? [/** @type {[string, string]} */ ([FIELD_LABELS.zero_below, peso(c.zero_below)])]
              : []),
          ])}
          ${
            c.method === 'bracket_table'
              ? html`<div class="table-wrap" role="region" aria-label="${`${label} table`}" tabindex="0">
                  <table class="table">
                    <caption class="visually-hidden">
                      ${`${label} table`}
                    </caption>
                    <thead>
                      <tr>
                        <th scope="col" class="align-end">From</th>
                        <th scope="col" class="align-end">To</th>
                        <th scope="col" class="align-end">Employee share</th>
                      </tr>
                    </thead>
                    <tbody>
                      ${(c.rows ?? []).map(
                        (/** @type {any} */ r) =>
                          html`<tr>
                            <td class="align-end">${peso(r.from)}</td>
                            <td class="align-end">${r.to === null || r.to === undefined ? 'and up' : peso(r.to)}</td>
                            <td class="align-end">${peso(r.ee)}</td>
                          </tr>`,
                      )}
                    </tbody>
                  </table>
                </div>`
              : null
          }
        </div>
      </section>`;
    })}
    <section class="card card--flat">
      <div class="card__body stack">
        <h2 class="card__title">Withholding tax (annual table)</h2>
        ${detailList([['Taxable basis', TAX_BASES[d.tax?.taxable_basis] ?? d.tax?.taxable_basis]])}
        <div class="table-wrap" role="region" aria-label="Tax brackets" tabindex="0">
          <table class="table">
            <caption class="visually-hidden">
              Tax brackets
            </caption>
            <thead>
              <tr>
                <th scope="col" class="align-end">Over</th>
                <th scope="col" class="align-end">Up to</th>
                <th scope="col" class="align-end">Base tax</th>
                <th scope="col" class="align-end">Rate on the excess</th>
              </tr>
            </thead>
            <tbody>
              ${(d.tax?.table ?? []).map(
                (/** @type {any} */ b) =>
                  html`<tr>
                    <td class="align-end">${peso(b.over)}</td>
                    <td class="align-end">${b.up_to === null ? 'and up' : peso(b.up_to)}</td>
                    <td class="align-end">${peso(b.base)}</td>
                    <td class="align-end">${percent(b.rate_ppm)}</td>
                  </tr>`,
              )}
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </div>`;
}

/**
 * @param {string} name
 * @param {Record<string, string>} options
 * @param {string} value
 * @param {string} label
 */
function selectField(name, options, value, label) {
  const fragment = html`<app-form-field label="${label}">
    <select class="select" name="${name}">
      ${Object.entries(options).map(([v, l]) => html`<option value="${v}">${l}</option>`)}
    </select>
  </app-form-field>`;
  /** @type {HTMLSelectElement} */ (fragment.querySelector('select')).value = value;
  return fragment;
}

/** @param {string} name @param {string} label @param {string} value @param {string} [hint] */
function textField(name, label, value, hint = '') {
  return html`<app-form-field label="${label}" hint="${hint}">
    <input class="input" name="${name}" value="${value}" inputmode="decimal" autocomplete="off" />
  </app-form-field>`;
}

/** SSS bracket rows as text: one "from, to, ee" line in pesos; the last row's "to" is blank. @param {any[]} rows */
export function rowsText(rows) {
  return (rows ?? [])
    .map((r) =>
      [amountText(r.from), r.to === null || r.to === undefined ? '' : amountText(r.to), amountText(r.ee)].join('; '),
    )
    .join('\n');
}

/**
 * The number fields of one contribution for its method.
 * @param {string} key
 * @param {any} c
 */
function contributionFields(key, c) {
  const fields = METHODS[key][c.method] ?? {};
  const fragment = html`${Object.entries(fields).map(([f, kind]) =>
    textField(
      `${key}.${f}`,
      FIELD_LABELS[f] ?? f,
      c[f] === undefined ? '' : kind === 'ppm' ? percentInput(c[f]) : amountText(c[f]),
    ),
  )}${
    c.method === 'percent_cap'
      ? textField(
          `${key}.zero_below`,
          FIELD_LABELS.zero_below,
          c.zero_below === undefined ? '' : amountText(c.zero_below),
          'Optional.',
        )
      : null
  }${
    c.method === 'bracket_table'
      ? html`<app-form-field
          label="Table rows"
          hint="One row per line: from; to; employee share, in pesos. Leave the last row's “to” empty."
        >
          <textarea class="textarea payroll-json" name="${`${key}.rows`}" spellcheck="false"></textarea>
        </app-form-field>`
      : null
  }`;
  const rows = /** @type {HTMLTextAreaElement | null} */ (fragment.querySelector('textarea'));
  if (rows) rows.value = rowsText(c.rows);
  return fragment;
}

/** @param {any} b @param {number} i */
export function bracketRow(b, i) {
  return html`<div class="payroll-bracket" data-bracket>
    ${textField(`tax.table.${i}.over`, 'Over (₱)', amountText(b.over ?? 0))}
    ${textField(`tax.table.${i}.up_to`, 'Up to (₱)', b.up_to === null || b.up_to === undefined ? '' : amountText(b.up_to), 'Empty on the last bracket.')}
    ${textField(`tax.table.${i}.base`, 'Base tax (₱)', amountText(b.base ?? 0))}
    ${textField(`tax.table.${i}.rate_ppm`, 'Rate on the excess (%)', percentInput(b.rate_ppm ?? 0))}
    <button type="button" class="btn btn--ghost" data-remove-bracket>
      Remove<span class="visually-hidden">${` bracket ${i + 1}`}</span>
    </button>
  </div>`;
}

/**
 * The draft form. Changing a contribution's method swaps its number fields.
 * @param {any} ruleSet
 */
export function ruleSetForm(ruleSet) {
  const d = ruleSet.definition;
  const fragment = html`<form class="stack" novalidate data-rule-form>
    <app-form-field label="Name" required>
      <input class="input" name="name" value="${ruleSet.name}" maxlength="100" autocomplete="off" />
    </app-form-field>
    ${selectField('periods_per_year', { 24: '24 (semi-monthly)', 12: '12 (monthly)' }, String(d.periods_per_year), 'Periods a year')}
    ${selectField('contribution_basis_mode', BASIS_MODES, d.contribution_basis_mode, 'Contribution basis')}
    ${Object.entries(CONTRIBUTIONS).map(([key, label]) => {
      const c = d[key] ?? {};
      return html`<fieldset class="payroll-fieldset" data-contribution="${key}">
        <legend>${label}</legend>
        ${selectField(`${key}.method`, Object.fromEntries(Object.keys(METHODS[key]).map((m) => [m, METHOD_LABELS[m]])), c.method, 'Method')}
        ${selectField(`${key}.basis`, BASES, c.basis ?? 'gross', 'Basis')}
        <div class="stack" data-method-fields>${contributionFields(key, c)}</div>
      </fieldset>`;
    })}
    <fieldset class="payroll-fieldset">
      <legend>Withholding tax (annual table)</legend>
      ${selectField('tax.taxable_basis', TAX_BASES, d.tax?.taxable_basis ?? 'gross', 'Taxable basis')}
      <p class="text-muted">
        Each bracket starts where the previous one ends, and its base tax equals the tax at the previous bracket's upper
        limit, so tax never drops as income rises. Problems show as you type.
      </p>
      <div class="payroll-brackets" data-brackets>${(d.tax?.table ?? []).map(bracketRow)}</div>
      <div><button type="button" class="btn btn--neutral" data-add-bracket>Add bracket</button></div>
    </fieldset>
  </form>`;
  const form = /** @type {HTMLFormElement} */ (fragment.querySelector('form'));

  form.addEventListener('change', (event) => {
    const select = /** @type {HTMLSelectElement} */ (event.target);
    const m = /^(sss|philhealth|pagibig)\.method$/.exec(select.name ?? '');
    if (!m) return;
    const host = /** @type {HTMLElement} */ (form.querySelector(`[data-contribution="${m[1]}"] [data-method-fields]`));
    host.replaceChildren(contributionFields(m[1], { method: select.value, rows: [{ from: 0, to: null, ee: 0 }] }));
  });
  const brackets = /** @type {HTMLElement} */ (form.querySelector('[data-brackets]'));
  const renumber = () => {
    brackets.querySelectorAll('[data-bracket]').forEach((row, i) => {
      for (const control of row.querySelectorAll('[name]')) {
        const input = /** @type {HTMLInputElement} */ (control);
        input.name = input.name.replace(/^tax\.table\.\d+\./, `tax.table.${i}.`);
      }
    });
  };
  form.querySelector('[data-add-bracket]')?.addEventListener('click', () => {
    const rows = brackets.querySelectorAll('[data-bracket]');
    brackets.append(bracketRow({ over: 0, up_to: null, base: 0, rate_ppm: 0 }, rows.length));
    /** @type {HTMLElement | null} */ (brackets.lastElementChild?.querySelector('input'))?.focus();
    form.dispatchEvent(new Event('input', { bubbles: true }));
  });
  form.addEventListener('click', (event) => {
    const button = /** @type {HTMLElement} */ (event.target).closest('[data-remove-bracket]');
    if (!button) return;
    button.closest('[data-bracket]')?.remove();
    renumber();
    /** @type {HTMLElement | null} */ (form.querySelector('[data-add-bracket]'))?.focus();
    form.dispatchEvent(new Event('input', { bubbles: true }));
  });
  return fragment;
}

/**
 * Tax due at the top of a bracket: base + (up_to − over) × rate, rounded half up (exact, in BigInt).
 * @param {{ over: number, up_to: number, base: number, rate_ppm: number }} b
 */
export function taxAtTop(b) {
  const num = BigInt(b.up_to - b.over) * BigInt(b.rate_ppm);
  const q = num / 1_000_000n;
  const r = num % 1_000_000n;
  return b.base + Number(q + (r * 2n >= 1_000_000n ? 1n : 0n));
}

/**
 * The server's bracket rules (RuleSetValidator::checkBrackets), keyed like its errors.
 * @param {{ over: number, up_to: number | null, base: number, rate_ppm: number }[]} rows
 * @returns {Record<string, string>}
 */
export function checkBrackets(rows) {
  /** @type {Record<string, string>} */
  const errors = {};
  const last = rows.length - 1;
  if (rows.length === 0) return { 'tax.table': 'Add at least one bracket.' };
  rows.forEach((b, i) => {
    const at = `tax.table.${i}`;
    if (i === 0 && b.over !== 0) errors[`${at}.over`] = 'The first bracket must start at 0.';
    else if (i === 0 && b.base !== 0) errors[`${at}.base`] = "The first bracket's base must be 0.";
    else if (i === last && b.up_to !== null)
      errors[`${at}.up_to`] = 'The last bracket must be open-ended (leave “Up to” empty).';
    else if (i !== last && b.up_to === null) errors[`${at}.up_to`] = 'Only the last bracket may be open-ended.';
    else if (b.up_to !== null && b.up_to <= b.over)
      errors[`${at}.up_to`] = "Each bracket's upper limit must be above its lower limit.";
    else if (i > 0 && b.over <= rows[i - 1].over) errors[`${at}.over`] = 'Brackets must be in ascending order.';
  });
  if (Object.keys(errors).length) return errors;
  for (let i = 1; i <= last; i++) {
    const prev = rows[i - 1];
    const b = rows[i];
    if (b.over !== prev.up_to) {
      errors[`tax.table.${i}.over`] =
        'This bracket must start where the previous one ends; a skipped band lets tax drop as income rises.';
      return errors;
    }
    const expected = taxAtTop(/** @type {any} */ (prev));
    if (b.base !== expected) {
      errors[`tax.table.${i}.base`] =
        `The base must equal the tax at the previous bracket's upper limit: ${peso(expected)}.`;
      return errors;
    }
  }
  return errors;
}

/**
 * Reads the form into `{ name, definition }`, or field errors keyed by control name.
 * @param {HTMLFormElement} form
 * @returns {{ errors: Record<string, string>, name: string, definition: any }}
 */
export function readDefinition(form) {
  /** @type {Record<string, string>} */
  const errors = {};
  const value = (/** @type {string} */ n) =>
    /** @type {HTMLInputElement | null} */ (form.elements.namedItem(n))?.value.trim() ?? '';
  const amount = (/** @type {string} */ n, required = true) => {
    const text = value(n);
    if (!required && text === '') return undefined;
    const r = readAmount(text, { required: true });
    if (r.error) errors[n] = r.error;
    return r.centavos ?? 0;
  };
  const ppm = (/** @type {string} */ n) => {
    const v = parsePercentPpm(value(n));
    if (v === null) errors[n] = 'Enter a percentage from 0 to 100, at most 4 decimals.';
    return v ?? 0;
  };
  const name = value('name');
  if (!name) errors.name = 'Enter a name.';
  /** @type {any} */
  const definition = {
    periods_per_year: Number(value('periods_per_year')),
    contribution_basis_mode: value('contribution_basis_mode'),
  };
  for (const key of Object.keys(CONTRIBUTIONS)) {
    const method = value(`${key}.method`);
    /** @type {any} */
    const c = { method, basis: value(`${key}.basis`) };
    for (const [f, kind] of Object.entries(METHODS[key][method] ?? {})) {
      c[f] = kind === 'ppm' ? ppm(`${key}.${f}`) : amount(`${key}.${f}`);
    }
    if (method === 'percent_cap') {
      const zero = amount(`${key}.zero_below`, false);
      if (zero !== undefined) c.zero_below = zero;
    }
    if (method === 'bracket_table') {
      /** @type {any[]} */
      const rows = [];
      const lines = value(`${key}.rows`)
        .split('\n')
        .map((l) => l.trim())
        .filter(Boolean);
      lines.forEach((line, i) => {
        const [from = '', to = '', ee = ''] = line.split(';').map((p) => p.trim());
        const f = readAmount(from, { required: true });
        const t = to === '' ? { centavos: null, error: undefined } : readAmount(to, { required: true });
        const e = readAmount(ee, { required: true });
        if (f.error || t.error || e.error) errors[`${key}.rows`] = `Line ${i + 1}: ${f.error ?? t.error ?? e.error}`;
        rows.push({ from: f.centavos ?? 0, to: t.centavos ?? null, ee: e.centavos ?? 0 });
      });
      c.rows = rows;
    }
    definition[key] = c;
  }
  /** @type {any[]} */
  const table = [];
  form.querySelectorAll('[data-bracket]').forEach((_row, i) => {
    const upTo = value(`tax.table.${i}.up_to`);
    table.push({
      over: amount(`tax.table.${i}.over`),
      up_to: upTo === '' ? null : amount(`tax.table.${i}.up_to`),
      base: amount(`tax.table.${i}.base`),
      rate_ppm: ppm(`tax.table.${i}.rate_ppm`),
    });
  });
  definition.tax = { taxable_basis: value('tax.taxable_basis'), table };
  if (Object.keys(errors).length === 0) Object.assign(errors, checkBrackets(table));
  return { errors, name, definition };
}
