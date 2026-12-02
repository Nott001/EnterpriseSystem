// Test-only fixtures for the settings pages. Imported by *.test.js files only.
import { SAMPLE_ROLES } from '../account/test-support.js';

export const SCHEMA = {
  groups: [
    {
      group: 'company',
      keys: [
        {
          key: 'legal_name',
          type: 'string',
          min: 1,
          max: 200,
          allowed: null,
          default: 'Company name',
          read_only: false,
        },
        { key: 'trade_name', type: 'string', min: 0, max: 200, allowed: null, default: '', read_only: false },
        { key: 'address', type: 'string', min: 0, max: 500, allowed: null, default: '', read_only: false },
        { key: 'tin', type: 'string', min: 0, max: 12, allowed: null, default: '', read_only: false },
        { key: 'contact_email', type: 'string', min: 0, max: 254, allowed: null, default: '', read_only: false },
        { key: 'logo_key', type: 'string', min: 0, max: 100, allowed: null, default: '', read_only: true },
      ],
    },
    {
      group: 'regional',
      keys: [
        {
          key: 'timezone',
          type: 'enum',
          min: null,
          max: null,
          allowed: ['Asia/Manila', 'UTC'],
          default: 'Asia/Manila',
          read_only: false,
        },
        {
          key: 'date_format',
          type: 'enum',
          min: null,
          max: null,
          allowed: ['YYYY-MM-DD', 'MM/DD/YYYY', 'DD/MM/YYYY', 'MMM D, YYYY'],
          default: 'MMM D, YYYY',
          read_only: false,
        },
        {
          key: 'currency_display',
          type: 'enum',
          min: null,
          max: null,
          allowed: ['symbol', 'code'],
          default: 'symbol',
          read_only: false,
        },
      ],
    },
    {
      group: 'security',
      keys: [
        { key: 'idle_minutes', type: 'int', min: 5, max: 30, allowed: null, default: 15, read_only: false },
        { key: 'absolute_hours', type: 'int', min: 1, max: 12, allowed: null, default: 12, read_only: false },
        { key: 'lockout_threshold', type: 'int', min: 3, max: 10, allowed: null, default: 5, read_only: false },
        {
          key: 'mfa_extra_roles',
          type: 'json',
          min: null,
          max: null,
          allowed: ['SUPERVISOR', 'CASHIER', 'EMPLOYEE'],
          default: [],
          read_only: false,
        },
      ],
    },
    {
      group: 'privacy',
      keys: [
        { key: 'dpo_name', type: 'string', min: 0, max: 200, allowed: null, default: '', read_only: false },
        { key: 'dpo_contact', type: 'string', min: 0, max: 254, allowed: null, default: '', read_only: false },
      ],
    },
    {
      group: 'pos',
      keys: [
        {
          key: 'variance_threshold_centavos',
          type: 'int',
          min: 0,
          max: 1000000,
          allowed: null,
          default: 10000,
          read_only: false,
        },
        { key: 'refund_window_days', type: 'int', min: 0, max: 90, allowed: null, default: 7, read_only: false },
        { key: 'bir_accredited', type: 'bool', min: null, max: null, allowed: null, default: false, read_only: false },
        { key: 'ptu_number', type: 'string', min: 0, max: 40, allowed: null, default: '', read_only: false },
      ],
    },
    {
      group: 'payroll',
      keys: [
        {
          key: 'other_deduction_label_1',
          type: 'string',
          min: 1,
          max: 40,
          allowed: null,
          default: 'Other 1',
          read_only: false,
        },
        {
          key: 'weekend_pay_date',
          type: 'enum',
          min: null,
          max: null,
          allowed: ['previous_business_day', 'keep'],
          default: 'previous_business_day',
          read_only: false,
        },
      ],
    },
  ],
};

/** @type {Record<string, Record<string, unknown>>} */
export const VALUES = {
  company: {
    legal_name: 'Sample Trading Corp',
    trade_name: 'Sample Mart',
    address: '1 Example St',
    tin: '',
    contact_email: '',
    logo_key: '',
  },
  regional: { timezone: 'Asia/Manila', date_format: 'MMM D, YYYY', currency_display: 'symbol' },
  security: { idle_minutes: 15, absolute_hours: 12, lockout_threshold: 5, mfa_extra_roles: ['CASHIER'] },
  privacy: { dpo_name: 'Data Officer', dpo_contact: 'dpo@example.test' },
  pos: { variance_threshold_centavos: 10000, refund_window_days: 7, bir_accredited: false, ptu_number: '' },
  payroll: { other_deduction_label_1: 'Canteen', weekend_pay_date: 'previous_business_day' },
};

/**
 * @param {string} group
 * @param {string} [etag]
 * @param {Record<string, unknown>} [values]
 */
export function groupResponse(group, etag = '"v1"', values = VALUES[group]) {
  return { body: { data: { group, values }, meta: { etag } }, headers: { ETag: etag } };
}

/** Handlers for a fakeBackend serving every settings endpoint. */
export function settingsHandlers() {
  return {
    'GET /settings/schema': { body: { data: SCHEMA } },
    'GET /roles': { body: { data: SAMPLE_ROLES } },
    'GET /settings/company': groupResponse('company'),
    'GET /settings/regional': groupResponse('regional'),
    'GET /settings/security': groupResponse('security'),
    'GET /settings/privacy': groupResponse('privacy'),
    'GET /settings/pos': groupResponse('pos'),
    'GET /settings/payroll': groupResponse('payroll'),
    'GET /privacy/notice': {
      body: {
        data: {
          version: 2,
          published_at: '2026-11-20T02:00:00Z',
          body_md: '# Notice\n\nWe keep your data safe.',
          body_html: '<h1>Notice</h1><p>We keep your data safe.</p>',
        },
      },
    },
  };
}
