import { describe, expect, it } from 'vitest';
import { amountText, hoursText, parseHours, parsePercentPpm, percent, readAmount } from './shared.js';
import { checkBrackets, readDefinition, ruleSetForm, rowsText, taxAtTop } from './rule-set-editor.js';
import { controlFor } from './entry-drawer.js';
import { actionsFor, moveIn } from './run-page.js';
import { PH_2025, payrollSession, sampleRuleSet } from './test-support.js';

describe('payroll formatting', () => {
  it('turns hours ×100 into text and back', () => {
    expect(hoursText(8800)).toBe('88');
    expect(hoursText(8750)).toBe('87.5');
    expect(hoursText(8725)).toBe('87.25');
    expect(parseHours('87.5')).toBe(8750);
    expect(parseHours('')).toBe(0);
    expect(parseHours('1000')).toBeNull();
    expect(parseHours('8.125')).toBeNull();
    expect(parseHours('-1')).toBeNull();
  });

  it('reads percentages as ppm without floating-point drift', () => {
    expect(parsePercentPpm('3.63')).toBe(36300);
    expect(parsePercentPpm('5%')).toBe(50000);
    expect(parsePercentPpm('0.0001')).toBe(1);
    expect(parsePercentPpm('100')).toBe(1_000_000);
    expect(parsePercentPpm('100.5')).toBeNull();
    expect(parsePercentPpm('1.23456')).toBeNull();
    expect(percent(36300)).toBe('3.63%');
  });

  it('reads amounts, allowing a minus sign only when asked', () => {
    expect(readAmount('1,234.50')).toEqual({ centavos: 123450 });
    expect(readAmount('')).toEqual({ centavos: 0 });
    expect(readAmount('', { required: true }).error).toBe('Enter an amount.');
    expect(readAmount('-5').error).toBeTruthy();
    expect(readAmount('-5', { allowNegative: true })).toEqual({ centavos: -500 });
    expect(amountText(123450)).toBe('1,234.50');
  });
});

describe('tax bracket checks (mirror RuleSetValidator)', () => {
  const table = structuredClone(PH_2025.tax.table);

  it('accepts the seeded TRAIN table and computes each base exactly', () => {
    expect(checkBrackets(table)).toEqual({});
    expect(taxAtTop(table[1])).toBe(2250000);
  });

  it('flags a skipped band (the legacy 32 % defect) on the bracket that starts late', () => {
    const skipped = structuredClone(table);
    skipped[4].over = 300000000;
    expect(Object.keys(checkBrackets(skipped))).toEqual(['tax.table.4.over']);
  });

  it('flags a base that does not chain, naming the expected base', () => {
    const bad = structuredClone(table);
    bad[2].base = 2000000;
    expect(checkBrackets(bad)['tax.table.2.base']).toContain('₱22,500.00');
  });

  it('needs an open-ended last bracket and a first bracket at 0', () => {
    const closed = structuredClone(table);
    closed[5].up_to = 900000000;
    expect(checkBrackets(closed)).toHaveProperty('tax.table.5.up_to');
    const late = structuredClone(table);
    late[0].over = 100;
    expect(checkBrackets(late)).toHaveProperty('tax.table.0.over');
  });
});

describe('rule set form', () => {
  it('round-trips a definition through the form unchanged', () => {
    const fragment = ruleSetForm(sampleRuleSet({ editable: true, status: 'draft' }));
    document.body.replaceChildren(fragment);
    const form = document.querySelector('form');
    const { errors, definition, name } = readDefinition(form);
    expect(errors).toEqual({});
    expect(name).toBe('Philippines 2025 rates (semi-monthly)');
    expect(definition).toEqual(PH_2025);
  });

  it('writes SSS bracket rows as text lines and reads them back', () => {
    const rows = [
      { from: 0, to: 99999, ee: 0 },
      { from: 100000, to: null, ee: 3630 },
    ];
    expect(rowsText(rows)).toBe('0.00; 999.99; 0.00\n1,000.00; ; 36.30');
    const ruleSet = sampleRuleSet({
      definition: { ...structuredClone(PH_2025), sss: { method: 'bracket_table', basis: 'gross', rows } },
    });
    document.body.replaceChildren(ruleSetForm(ruleSet));
    expect(readDefinition(document.querySelector('form')).definition.sss).toEqual({
      method: 'bracket_table',
      basis: 'gross',
      rows,
    });
  });

  it('swaps the number fields when a method changes', () => {
    document.body.replaceChildren(ruleSetForm(sampleRuleSet()));
    const method = document.querySelector('[name="pagibig.method"]');
    method.value = 'flat';
    method.dispatchEvent(new Event('change', { bubbles: true }));
    expect(document.querySelector('[name="pagibig.amount"]')).not.toBeNull();
    expect(document.querySelector('[name="pagibig.cap"]')).toBeNull();
  });
});

describe('run page rules', () => {
  const officer = payrollSession(['payroll.prepare']);
  const approver = payrollSession(['payroll.approve']);

  it('shows actions by state and permission', () => {
    expect(actionsFor('draft', officer)).toEqual(['compute', 'sync']);
    expect(actionsFor('computed', officer)).toEqual(['compute', 'sync', 'submit']);
    expect(actionsFor('submitted', officer)).toEqual([]);
    expect(actionsFor('submitted', approver)).toEqual(['approve', 'reject']);
    expect(actionsFor('approved', approver)).toEqual(['release', 'reject']);
    expect(actionsFor('released', approver)).toEqual(['print']);
    expect(actionsFor('computed', approver)).toEqual([]);
  });

  it('hides approve, reject and release from someone who prepared or edited the run (ADR 042)', () => {
    const accounting = payrollSession(['payroll.prepare', 'payroll.approve']);
    expect(actionsFor('submitted', accounting, false)).toEqual([]);
    expect(actionsFor('approved', accounting, false)).toEqual([]);
    expect(actionsFor('released', accounting, false)).toEqual(['print']);
    expect(actionsFor('computed', accounting, false)).toEqual(['compute', 'sync', 'submit']);
    expect(actionsFor('submitted', accounting, true)).toEqual(['approve', 'reject']);
  });

  it('moves around the grid with arrows, Home and End, staying inside it', () => {
    expect(moveIn('ArrowDown', [0, 1], [3, 14])).toEqual([1, 1]);
    expect(moveIn('ArrowUp', [0, 1], [3, 14])).toEqual([0, 1]);
    expect(moveIn('ArrowRight', [2, 13], [3, 14])).toEqual([2, 13]);
    expect(moveIn('Home', [2, 5], [3, 14])).toEqual([2, 0]);
    expect(moveIn('End', [2, 5], [3, 14], true)).toEqual([2, 13]);
    expect(moveIn('Home', [2, 5], [3, 14], true)).toEqual([0, 0]);
    expect(moveIn('Tab', [0, 0], [3, 14])).toBeNull();
  });

  it('maps API field keys to drawer controls', () => {
    expect(controlFor('basic_hours_x100')).toBe('basic_hours');
    expect(controlFor('honorarium_rate_centavos')).toBe('honorarium_rate');
    expect(controlFor('loans.0.reason')).toBe('loan_reason_0');
    expect(controlFor('loans.1.amount_centavos')).toBe('loan_amount_1');
    expect(controlFor('other_deductions.2.amount_centavos')).toBe('other_amount_2');
    expect(controlFor('adjustments.0.reference_entry_id')).toBe('adj_label_0');
    expect(controlFor('rate_change_reason')).toBe('rate_change_reason');
  });
});
