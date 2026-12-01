import { beforeEach, describe, expect, it } from 'vitest';
import { createEmployeeProfilePage } from './employee-profile-page.js';
import { buttonNamed, fakeBackend, flush, peopleSession, problem, sampleEmployee, typeInto } from './test-support.js';

const ID = '01KB0EMP000000000000000001';
const TIMELINE = {
  body: {
    data: [
      {
        action: 'employee.updated',
        outcome: 'success',
        occurred_at: '2026-03-02T02:00:00.000Z',
        actor_name: 'Hana Reyes',
        changes: { before: { tin: '[REDACTED]', city: 'Quezon City' }, after: { tin: '[REDACTED]', city: 'Pasig' } },
        reason: null,
      },
      {
        action: 'employee.created',
        outcome: 'success',
        occurred_at: '2026-03-01T02:00:00.000Z',
        actor_name: 'Hana Reyes',
        changes: null,
        reason: null,
      },
    ],
  },
};

async function renderProfile(permissions, employee = sampleEmployee(), extra = {}) {
  const backend = fakeBackend({
    [`GET /employees/${ID}`]: { body: { data: employee, meta: { etag: '"e1"' } }, headers: { ETag: '"e1"' } },
    [`GET /employees/${ID}/timeline`]: TIMELINE,
    ...extra,
  });
  const container = document.createElement('div');
  document.body.append(container);
  const page = createEmployeeProfilePage(() => ({
    api: backend.api,
    session: peopleSession(permissions),
    raw: async () => new Response(''),
  }));
  await page.render(container, { id: ID });
  await flush();
  return { container, calls: backend.calls };
}

/** @param {HTMLElement} root @param {string} label */
function row(root, label) {
  const dt = Array.from(root.querySelectorAll('dt')).find((d) => d.textContent?.trim() === label);
  return /** @type {HTMLElement} */ (dt?.nextElementSibling);
}

describe('employee profile page', () => {
  beforeEach(() => document.body.replaceChildren());

  it('shows the record with masked sensitive fields: the hint for IDs, "Hidden" otherwise, "Not set" when empty', async () => {
    const { container } = await renderProfile(['employees.read'], sampleEmployee({ revealable: [] }));
    expect(container.querySelector('h1')?.textContent).toBe('Dela Cruz, Maria S.');
    expect(container.textContent).toContain('EMP-2026-0001');
    expect(row(container, 'TIN').textContent).toContain('•••• 6789');
    expect(row(container, 'Birthdate').textContent).toContain('Hidden');
    expect(row(container, 'School').textContent).toContain('Not set');
    expect(row(container, 'Basic rate').textContent).toContain('125.00');
    expect(container.querySelectorAll('button[data-reveal]')).toHaveLength(0);
  });

  it('offers Reveal only for revealable fields that are set, and shows the value after posting the field', async () => {
    const { container, calls } = await renderProfile(['employees.read', 'employees.read_pay_ids'], sampleEmployee(), {
      [`POST /employees/${ID}/reveal`]: { body: { data: { tin: '123-456-789' } } },
    });
    expect(row(container, 'Birthdate').querySelector('button[data-reveal]')).toBeNull();
    const button = /** @type {HTMLButtonElement} */ (row(container, 'TIN').querySelector('button[data-reveal]'));
    expect(button.getAttribute('aria-label')).toBe('Reveal TIN');
    button.click();
    await flush();
    expect(calls.find((c) => c.method === 'POST')?.body).toEqual({ fields: ['tin'] });
    expect(row(container, 'TIN').textContent).toContain('123-456-789');
    expect(row(container, 'TIN').querySelector('button[data-reveal]')).toBeNull();
  });

  it('shows a message when reveal is refused', async () => {
    const { container } = await renderProfile(['employees.read', 'employees.read_pay_ids'], sampleEmployee(), {
      [`POST /employees/${ID}/reveal`]: problem('FORBIDDEN', "You don't have permission to see these fields.", 403),
    });
    /** @type {HTMLButtonElement} */ (row(container, 'TIN').querySelector('button[data-reveal]')).click();
    await flush();
    expect(row(container, 'TIN').textContent).toContain("You don't have permission to see these fields.");
  });

  it('renders the timeline with "Redacted" for redacted values', async () => {
    const { container } = await renderProfile(['employees.read']);
    const timeline = /** @type {HTMLElement} */ (container.querySelector('[data-timeline]'));
    expect(timeline.textContent).toContain('Updated');
    expect(timeline.textContent).toContain('Hana Reyes');
    expect(timeline.textContent).toContain('Redacted');
    expect(timeline.textContent).not.toContain('[REDACTED]');
    expect(timeline.textContent).toContain('Pasig');
  });

  it('archives with a date and a required reason', async () => {
    const { container, calls } = await renderProfile(['employees.read', 'employees.manage'], sampleEmployee(), {
      [`POST /employees/${ID}/archive`]: {
        body: { data: sampleEmployee({ status: 'separated', date_separated: '2026-03-01' }), meta: { etag: '"e2"' } },
        headers: { ETag: '"e2"' },
      },
    });
    buttonNamed(container, 'Archive')?.click();
    await flush();
    const dialog = /** @type {HTMLElement} */ (document.querySelector('app-modal[data-archive-dialog]'));
    typeInto(/** @type {HTMLInputElement} */ (dialog.querySelector('input[name="date_separated"]')), '2026-03-01');
    buttonNamed(dialog, 'Archive employee')?.click();
    await flush();
    expect(calls.some((c) => c.method === 'POST')).toBe(false);
    expect(dialog.textContent).toContain('Enter a reason.');
    typeInto(/** @type {HTMLTextAreaElement} */ (dialog.querySelector('textarea[name="reason"]')), 'Resigned');
    buttonNamed(dialog, 'Archive employee')?.click();
    await flush();
    expect(calls.find((c) => c.method === 'POST')?.body).toEqual({ date_separated: '2026-03-01', reason: 'Resigned' });
    expect(container.textContent).toContain('Separated');
    expect(buttonNamed(container, 'Reinstate')).not.toBeNull();
  });

  it('hides Edit, Archive and Reinstate without employees.manage', async () => {
    const { container } = await renderProfile(['employees.read']);
    expect(container.querySelector('a[href$="/edit"]')).toBeNull();
    expect(buttonNamed(container, 'Archive')).toBeNull();
  });

  it('links a user account: "Create user account" with users.manage, the account when linked', async () => {
    const { container } = await renderProfile(['employees.read', 'users.manage', 'users.read']);
    expect(container.querySelector(`a[href="/admin/users/new?employee=${ID}"]`)?.textContent).toContain(
      'Create user account',
    );
    document.body.replaceChildren();
    const linked = await renderProfile(
      ['employees.read', 'users.read'],
      sampleEmployee({
        linked_account: { user_id: '01JDUSER0000000000000000A1', username: 'maria.dc', active: false },
      }),
    );
    const card = /** @type {HTMLElement} */ (linked.container.querySelector('[data-account]'));
    expect(card.querySelector('a[href="/admin/users/01JDUSER0000000000000000A1"]')?.textContent).toContain('maria.dc');
    expect(card.textContent).toContain('Disabled');
  });

  it('shows "Employee not found" for a 404', async () => {
    const { container } = await renderProfile(['employees.read'], sampleEmployee(), {
      [`GET /employees/${ID}`]: problem('NOT_FOUND', 'Not found', 404),
    });
    expect(container.querySelector('h1')?.textContent).toBe('Employee not found');
  });
});
