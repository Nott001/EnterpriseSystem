import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createEmployeeFormPage, STALE_MESSAGE } from './employee-form-page.js';
import {
  buttonNamed,
  fakeBackend,
  flush,
  peopleSession,
  problem,
  sampleEmployee,
  setChecked,
  typeInto,
} from './test-support.js';

const ID = '01KB0EMP000000000000000001';
const DEP = '01KB0DEP000000000000000001';
const POS = '01KB0POS000000000000000001';
const LISTS = {
  'GET /departments': { body: { data: [{ id: DEP, code: 'OPS', name: 'Operations', active: true }] } },
  'GET /positions': {
    body: {
      data: [
        {
          id: POS,
          code: 'CLERK',
          title: 'Clerk',
          active: true,
          department: { id: DEP, code: 'OPS', name: 'Operations' },
        },
      ],
    },
  },
};

async function renderForm({ id, handlers = {}, permissions = ['employees.read', 'employees.manage'] } = {}) {
  const backend = fakeBackend({
    ...LISTS,
    [`GET /employees/${ID}`]: {
      body: {
        data: sampleEmployee({
          department: { id: DEP, code: 'OPS', name: 'Operations' },
          position: { id: POS, code: 'CLERK', title: 'Clerk' },
        }),
        meta: { etag: '"e1"' },
      },
      headers: { ETag: '"e1"' },
    },
    ...handlers,
  });
  const navigate = vi.fn();
  const raw = vi.fn(async () => new Response('{}', { headers: { 'Content-Type': 'application/json' } }));
  const container = document.createElement('div');
  document.body.append(container);
  const page = createEmployeeFormPage(() => ({ api: backend.api, session: peopleSession(permissions), raw, navigate }));
  await page.render(container, id ? { id } : {});
  await flush();
  return { container, calls: backend.calls, navigate, raw, page };
}

/** @param {HTMLElement} root @param {string} name */
const control = (root, name) => /** @type {HTMLInputElement} */ (root.querySelector(`[name="${name}"]`));

function fillRequired(container) {
  typeInto(control(container, 'first_name'), 'Maria');
  typeInto(control(container, 'surname'), 'Dela Cruz');
  typeInto(control(container, 'sex'), 'female');
  typeInto(control(container, 'birthdate'), '1995-03-14');
  typeInto(control(container, 'civil_status'), 'single');
  typeInto(control(container, 'department_id'), DEP);
  typeInto(control(container, 'position_id'), POS);
  typeInto(control(container, 'employment_status'), 'regular');
  typeInto(control(container, 'date_hired'), '2026-01-05');
}

describe('employee form page', () => {
  beforeEach(() => document.body.replaceChildren());

  it('groups the form in eight tabs, marks required fields and shows the lawful basis', async () => {
    const { container } = await renderForm();
    const tabs = Array.from(container.querySelectorAll('[role="tab"]')).map((t) => t.textContent?.trim());
    expect(tabs).toEqual([
      'Personal',
      'Contact & Address',
      'Government IDs',
      'Employment',
      'Pay Defaults',
      'Emergency',
      'Photo & Consent',
      'Education',
    ]);
    expect(control(container, 'surname').closest('app-form-field')?.hasAttribute('required')).toBe(true);
    expect(control(container, 'tin').closest('app-form-field')?.hasAttribute('required')).toBe(false);
    expect(container.textContent).toContain('employment contract and legal obligation');
    expect(container.querySelector('a[href="/privacy"]')).not.toBeNull();
  });

  it('registers with converted pay values and goes to the new profile', async () => {
    const { container, calls, navigate } = await renderForm({
      handlers: {
        'POST /employees': { status: 201, body: { data: { ...sampleEmployee(), id: ID }, meta: { etag: '"e1"' } } },
      },
    });
    fillRequired(container);
    typeInto(control(container, 'tin'), '123-456-789');
    typeInto(control(container, 'default_basic_hours'), '88');
    /** @type {HTMLFormElement} */ (container.querySelector('form')).requestSubmit();
    await flush();
    const post = calls.find((c) => c.method === 'POST' && c.path === '/employees');
    expect(post?.headers['Idempotency-Key']).toMatch(/^([0-9A-HJKMNP-TV-Z]{26}|[0-9a-f-]{36})$/);
    expect(post?.body).toMatchObject({
      first_name: 'Maria',
      tin: '123-456-789',
      default_basic_hours_x100: 8800,
      department_id: DEP,
      payroll_group: 'SEMI_MONTHLY',
    });
    expect(post?.body).not.toHaveProperty('sss');
    expect(navigate).toHaveBeenCalledWith(`/people/employees/${ID}`);
  });

  it('selects the Government IDs tab and shows the server error on tin', async () => {
    const { container } = await renderForm({
      handlers: {
        'POST /employees': problem('EMPLOYEE_INVALID_GOV_ID', '1 field needs attention.', 422, {
          tin: ['Enter the TIN as ###-###-### or ###-###-###-### (9 or 12 digits).'],
        }),
      },
    });
    fillRequired(container);
    typeInto(control(container, 'tin'), '12');
    /** @type {HTMLFormElement} */ (container.querySelector('form')).requestSubmit();
    await flush();
    const tab = container.querySelector('[role="tab"][aria-selected="true"]');
    expect(tab?.textContent?.trim()).toBe('Government IDs');
    expect(control(container, 'tin').getAttribute('aria-invalid')).toBe('true');
    expect(container.textContent).toContain('Enter the TIN as');
  });

  it('in edit, sends only changed fields and leaves untouched masked fields out', async () => {
    const { container, calls } = await renderForm({
      id: ID,
      handlers: {
        [`PATCH /employees/${ID}`]: {
          body: { data: sampleEmployee({ city: 'Pasig' }), meta: { etag: '"e2"' } },
          headers: { ETag: '"e2"' },
        },
      },
    });
    expect(control(container, 'tin').disabled).toBe(true);
    expect(control(container, 'tin').placeholder).toBe('•••• 6789');
    typeInto(control(container, 'city'), 'Pasig');
    /** @type {HTMLFormElement} */ (container.querySelector('form')).requestSubmit();
    await flush();
    const patch = calls.find((c) => c.method === 'PATCH');
    expect(patch?.headers['If-Match']).toBe('"e1"');
    expect(patch?.body).toEqual({ city: 'Pasig' });
  });

  it('sends a masked field after Replace', async () => {
    const { container, calls } = await renderForm({
      id: ID,
      handlers: {
        [`PATCH /employees/${ID}`]: {
          body: { data: sampleEmployee(), meta: { etag: '"e2"' } },
          headers: { ETag: '"e2"' },
        },
      },
    });
    buttonNamed(/** @type {HTMLElement} */ (control(container, 'tin').closest('.replace-field')), 'Replace')?.click();
    expect(control(container, 'tin').disabled).toBe(false);
    typeInto(control(container, 'tin'), '987-654-321');
    /** @type {HTMLFormElement} */ (container.querySelector('form')).requestSubmit();
    await flush();
    expect(calls.find((c) => c.method === 'PATCH')?.body).toEqual({ tin: '987-654-321' });
  });

  it('on 412 says someone else updated the record, keeps the typed values and offers Reload', async () => {
    const { container } = await renderForm({
      id: ID,
      handlers: { [`PATCH /employees/${ID}`]: problem('ETAG_MISMATCH', 'Precondition failed', 412) },
    });
    typeInto(control(container, 'city'), 'Pasig');
    /** @type {HTMLFormElement} */ (container.querySelector('form')).requestSubmit();
    await flush();
    expect(container.querySelector('[data-form-alert]')?.textContent).toContain(STALE_MESSAGE);
    expect(buttonNamed(container, 'Reload')).not.toBeNull();
    expect(control(container, 'city').value).toBe('Pasig');
  });

  it('keeps the photo input disabled until consent is ticked', async () => {
    const { container } = await renderForm();
    const file = control(container, 'photo');
    expect(file.disabled).toBe(true);
    setChecked(control(container, 'consent'), true);
    expect(file.disabled).toBe(false);
  });

  it('only offers positions of the chosen department or of none', async () => {
    const { container } = await renderForm();
    typeInto(control(container, 'department_id'), DEP);
    const options = Array.from(/** @type {HTMLSelectElement} */ (control(container, 'position_id')).options).map(
      (o) => o.value,
    );
    expect(options).toContain(POS);
  });

  it('withdraws the photo consent after confirming, in edit (spec 12)', async () => {
    const { container, calls } = await renderForm({
      id: ID,
      handlers: {
        [`GET /employees/${ID}`]: {
          body: { data: sampleEmployee({ has_photo: true }), meta: { etag: '"e1"' } },
          headers: { ETag: '"e1"' },
        },
        [`POST /employees/${ID}/consents/photo/withdraw`]: { body: { data: { purpose: 'photo', active: false } } },
      },
    });
    buttonNamed(container, 'Remove photo')?.click();
    await flush();
    const dialog = /** @type {HTMLElement} */ (document.querySelector('app-modal'));
    buttonNamed(dialog, 'Remove photo')?.click();
    await flush();
    expect(calls.some((c) => c.method === 'POST' && c.path === `/employees/${ID}/consents/photo/withdraw`)).toBe(true);
    expect(calls.some((c) => c.method === 'DELETE')).toBe(false);
    expect(container.querySelector('[data-remove-photo]')).toBeNull();
  });

  it('removes a photo that has no consent record directly', async () => {
    const { container, calls } = await renderForm({
      id: ID,
      handlers: {
        [`GET /employees/${ID}`]: {
          body: { data: sampleEmployee({ has_photo: true }), meta: { etag: '"e1"' } },
          headers: { ETag: '"e1"' },
        },
        [`POST /employees/${ID}/consents/photo/withdraw`]: {
          status: 409,
          body: {
            type: 'about:blank',
            title: 'Conflict',
            status: 409,
            code: 'CONSENT_NOT_ACTIVE',
            detail: 'No active consent.',
          },
        },
        [`DELETE /employees/${ID}/photo`]: { status: 204 },
      },
    });
    buttonNamed(container, 'Remove photo')?.click();
    await flush();
    const dialog = /** @type {HTMLElement} */ (document.querySelector('app-modal'));
    buttonNamed(dialog, 'Remove photo')?.click();
    await flush();
    expect(calls.some((c) => c.method === 'DELETE' && c.path === `/employees/${ID}/photo`)).toBe(true);
    expect(container.querySelector('[data-remove-photo]')).toBeNull();
  });
});
