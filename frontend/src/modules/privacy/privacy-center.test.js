import { afterEach, describe, expect, it } from 'vitest';
import { buttonNamed, fakeBackend, flush, problem } from '../account/test-support.js';
import { createIncidentDetailPage } from './incident-detail-page.js';
import { fromLocalInput, toLocalInput } from './incident-form.js';
import { createPrivacyCenterPage, visibleTabs } from './privacy-center-page.js';
import { privacyRoutes, registerPrivacyNav } from './routes.js';
import { ACTIONS } from './shared.js';

const INCIDENT = '01KB0INC000000000000000001';
const DPO = ['privacy.manage', 'privacy.incidents.read'];

/** @param {string[]} permissions */
const session = (permissions) => ({
  can: (/** @type {string} */ code) => code.split('|').some((c) => permissions.includes(c)),
  me: () => ({ regional: { timezone: 'Asia/Manila', currency: 'PHP', date_format: 'Y-m-d' } }),
});

const empty = { body: { data: [], meta: { page: { number: 1, size: 25, total: 0, total_pages: 0 } } } };
const LISTS = {
  'GET /privacy/dsars': empty,
  'GET /privacy/incidents': empty,
  'GET /privacy/consents': empty,
  'GET /privacy/legal-holds': { body: { data: [] } },
  'GET /privacy/retention-rules': { body: { data: [] } },
  'GET /privacy/notice': { body: { data: { version: 3, body_html: '', published_at: '2026-11-01T00:00:00.000Z' } } },
};

/** @param {{ permissions?: string[], handlers?: Record<string, any>, tab?: string }} [options] */
async function renderCenter({ permissions = DPO, handlers = {}, tab } = {}) {
  const backend = fakeBackend({ ...LISTS, ...handlers });
  const container = document.createElement('div');
  document.body.append(container);
  const page = createPrivacyCenterPage(
    () => ({ api: backend.api, session: session(permissions) }),
    () => new URLSearchParams(tab ? `tab=${tab}` : ''),
  );
  await page.render(container);
  await flush();
  return { container, calls: backend.calls };
}

afterEach(() => {
  document.body.replaceChildren();
});

describe('Privacy Center', () => {
  it('shows every tab to the DPO and opens Requests first', async () => {
    const { container, calls } = await renderCenter();
    const tabs = [...container.querySelectorAll('[role="tab"]')].map((t) => t.textContent?.trim());
    expect(tabs).toEqual(['Requests', 'Retention', 'Legal holds', 'Consents', 'Acknowledgments', 'Incidents']);
    expect(calls.map((c) => c.path)).toContain('/privacy/dsars');
    expect(calls.map((c) => c.path)).not.toContain('/privacy/incidents');
  });

  it('shows the Auditor only the Incidents tab, without the record button', async () => {
    const { container, calls } = await renderCenter({ permissions: ['privacy.incidents.read'] });
    expect([...container.querySelectorAll('[role="tab"]')].map((t) => t.textContent?.trim())).toEqual(['Incidents']);
    expect(calls.map((c) => c.path)).toEqual(['/privacy/incidents']);
    expect(container.querySelector('[data-new-incident]')).toBeNull();
  });

  it('opens the tab named in ?tab= (the dashboard links there)', async () => {
    const { calls } = await renderCenter({ tab: 'incidents' });
    expect(calls.map((c) => c.path)).toEqual(['/privacy/incidents']);
  });

  it('lists acknowledgments for the current notice version, pending first in the summary', async () => {
    const { container, calls } = await renderCenter({
      tab: 'acknowledgments',
      handlers: {
        'GET /privacy/acknowledgments': {
          body: {
            data: [
              { user_id: 'u1', username: 'ana', display_name: 'Ana', status: 'pending', acknowledged_at: null },
              {
                user_id: 'u2',
                username: 'ben',
                display_name: 'Ben',
                status: 'acknowledged',
                acknowledged_at: '2026-11-02T00:00:00.000Z',
              },
            ],
          },
        },
      },
    });
    const call = calls.find((c) => c.path === '/privacy/acknowledgments');
    expect(call?.query.get('filter[notice_version]')).toBe('3');
    expect(container.querySelector('[data-ack-summary]')?.textContent).toBe('Version 3: 1 acknowledged, 1 pending.');
  });

  it('shows the breach deadline in text in the incident list', async () => {
    const deadline = new Date(Date.now() + 5 * 3600 * 1000).toISOString();
    const { container } = await renderCenter({
      tab: 'incidents',
      handlers: {
        'GET /privacy/incidents': {
          body: {
            data: [
              {
                id: INCIDENT,
                title: 'Lost laptop',
                category: 'security',
                severity: 'high',
                status: 'open',
                is_personal_data_breach: true,
                discovered_at: new Date().toISOString(),
                npc_deadline_at: deadline,
                npc_notified_at: null,
              },
            ],
            meta: { page: { number: 1, size: 25, total: 1, total_pages: 1 } },
          },
        },
      },
    });
    const text = container.textContent ?? '';
    expect(text).toContain('Lost laptop');
    expect(text).toContain('Personal data breach');
    expect(text).toMatch(/\d+ h/);
  });

  it('wires the legal hold form (it validates before calling the API)', async () => {
    const { container, calls } = await renderCenter({ tab: 'holds' });
    const form = /** @type {HTMLFormElement} */ (container.querySelector('[data-hold-form]'));
    buttonNamed(form, 'Place hold')?.click();
    await flush();
    expect(calls.some((c) => c.method === 'POST')).toBe(false);
    expect(form.querySelector('[name="subject_ulid"]')?.closest('app-form-field')?.getAttribute('error')).toBe(
      'Enter the subject ID.',
    );
  });

  it('renders the retention rules and runs a dry run', async () => {
    const { container } = await renderCenter({
      tab: 'retention',
      handlers: {
        'GET /privacy/retention-rules': {
          body: {
            data: [
              {
                category: 'identity.login_attempts',
                retain_days: 90,
                action: 'delete',
                basis_note: 'Review',
                version: 1,
                floor_days: 30,
              },
            ],
          },
        },
        'POST /privacy/retention/dry-run': {
          body: {
            data: {
              run_id: 'r1',
              categories: [{ category: 'identity.login_attempts', rule_version: 1, action: 'delete', count: 12 }],
            },
          },
        },
      },
    });
    expect(container.querySelector('[data-retain-days="identity.login_attempts"]')).not.toBeNull();
    buttonNamed(container, 'Preview disposal (dry run)')?.click();
    await flush();
    expect(container.querySelector('[data-dry-run-result]')?.textContent).toContain('12');
  });

  it('opens the request list with its Log request button', async () => {
    const { container } = await renderCenter();
    expect(buttonNamed(container, 'Log request')).toBeTruthy();
    expect(container.querySelector('[data-list-alert]')?.hasAttribute('hidden')).toBe(true);
  });

  it('lists only the tabs the session may open', () => {
    expect(visibleTabs(session([])).map((t) => t.key)).toEqual([]);
    expect(visibleTabs(session(['privacy.manage'])).map((t) => t.key)).not.toContain('incidents');
  });
});

describe('Privacy routes and nav', () => {
  it('keeps the public notice at /privacy and puts the center under it', () => {
    expect(privacyRoutes.map((r) => r.path)).toEqual([
      '/privacy/center',
      '/privacy/dsars/:id',
      '/privacy/incidents/:id',
    ]);
    /** @type {any[]} */
    const entries = [];
    registerPrivacyNav({ register: (entry) => entries.push(entry) });
    expect(entries[0]).toMatchObject({ route: '/privacy/center', group: 'Administration' });
  });

  it('labels every event the API writes', () => {
    for (const action of [
      'received',
      'verified',
      'held',
      'completed',
      'recorded',
      'note',
      'npc_notified',
      'overdue',
      'closed',
    ]) {
      expect(ACTIONS[action]).toBeTruthy();
    }
  });
});

describe('Incident detail', () => {
  const incident = (overrides = {}) => ({
    id: INCIDENT,
    title: 'Lost laptop',
    category: 'security',
    severity: 'high',
    status: 'open',
    is_personal_data_breach: true,
    discovered_at: '2026-12-01T00:00:00.000Z',
    npc_deadline_at: '2026-12-04T00:00:00.000Z',
    npc_notified_at: null,
    subjects_notified_at: null,
    est_subjects: 3,
    closed_at: null,
    created_at: '2026-12-01T00:00:00.000Z',
    systems_affected: null,
    data_affected: 'Payslips',
    containment_actions: null,
    root_cause: null,
    corrective_actions: null,
    lessons_learned: null,
    events: [{ action: 'recorded', note: 'Incident recorded.', occurred_at: '2026-12-01T00:00:00.000Z' }],
    ...overrides,
  });

  /** @param {{ permissions?: string[], handlers?: Record<string, any>, data?: any }} [options] */
  async function renderDetail({ permissions = DPO, handlers = {}, data = incident() } = {}) {
    const backend = fakeBackend({
      [`GET /privacy/incidents/${INCIDENT}`]: { body: { data }, headers: { ETag: '"i1"' } },
      ...handlers,
    });
    const container = document.createElement('div');
    document.body.append(container);
    const page = createIncidentDetailPage(() => ({ api: backend.api, session: session(permissions) }));
    await page.render(container, { id: INCIDENT });
    await flush();
    return { container, calls: backend.calls };
  }

  it('warns about the open NPC clock and shows the timeline', async () => {
    const { container } = await renderDetail();
    expect(container.querySelector('[data-npc-clock]')?.textContent).toContain('Notify the NPC by');
    expect(container.querySelector('[data-incident-timeline]')?.textContent).toContain('Incident recorded');
  });

  it('is read-only for the Auditor', async () => {
    const { container } = await renderDetail({ permissions: ['privacy.incidents.read'] });
    expect(container.querySelector('[data-note-form]')).toBeNull();
    expect(container.querySelector('[data-edit-form]')).toBeNull();
    expect(container.querySelector('[data-close-form]')).toBeNull();
  });

  it('refuses to close a breach without the NPC notification time, before calling the API', async () => {
    const { container, calls } = await renderDetail();
    const form = /** @type {HTMLFormElement} */ (container.querySelector('[data-close-form]'));
    buttonNamed(form, 'Close incident')?.click();
    await flush();
    expect(calls.some((c) => c.path.endsWith('/close'))).toBe(false);
    expect(form.querySelector('[name="npc_notified_at"]')?.closest('app-form-field')?.getAttribute('error')).toBe(
      'Record when the NPC was notified.',
    );
  });

  it('sends edits with the ETag it was given', async () => {
    const { container, calls } = await renderDetail({
      handlers: { [`PATCH /privacy/incidents/${INCIDENT}`]: { body: { data: incident({ status: 'contained' }) } } },
    });
    const form = /** @type {HTMLFormElement} */ (container.querySelector('[data-edit-form]'));
    /** @type {HTMLSelectElement} */ (form.elements.namedItem('status')).value = 'contained';
    buttonNamed(form, 'Save changes')?.click();
    await flush();
    const patch = calls.find((c) => c.method === 'PATCH');
    expect(patch?.headers['If-Match']).toBe('"i1"');
    expect(patch?.body).toMatchObject({ status: 'contained', title: 'Lost laptop', is_personal_data_breach: true });
  });

  it('asks for a reason when the breach flag is cleared', async () => {
    const { container, calls } = await renderDetail();
    const form = /** @type {HTMLFormElement} */ (container.querySelector('[data-edit-form]'));
    /** @type {HTMLInputElement} */ (form.elements.namedItem('is_personal_data_breach')).checked = false;
    buttonNamed(form, 'Save changes')?.click();
    await flush();
    expect(calls.some((c) => c.method === 'PATCH')).toBe(false);
    expect(form.querySelector('[name="reason"]')?.closest('app-form-field')?.getAttribute('error')).toContain(
      'not a personal data breach',
    );
  });

  it('shows a server refusal on the close form', async () => {
    const { container } = await renderDetail({
      data: incident({ is_personal_data_breach: false }),
      handlers: {
        [`POST /privacy/incidents/${INCIDENT}/close`]: problem('INCIDENT_CLOSED', 'This incident is closed.', 409),
      },
    });
    const form = /** @type {HTMLFormElement} */ (container.querySelector('[data-close-form]'));
    for (const name of ['root_cause', 'corrective_actions', 'lessons_learned']) {
      /** @type {HTMLTextAreaElement} */ (form.elements.namedItem(name)).value = 'Done';
    }
    buttonNamed(form, 'Close incident')?.click();
    await flush();
    expect(container.querySelector('[data-action-alert]')?.textContent).toBe('This incident is closed.');
  });
});

describe('incident form times', () => {
  it('round-trips a UTC time through the local datetime input', () => {
    const iso = '2026-12-01T03:04:00.000Z';
    expect(fromLocalInput(toLocalInput(iso))).toBe(iso);
    expect(fromLocalInput('')).toBeNull();
    expect(toLocalInput(null)).toBe('');
  });
});
