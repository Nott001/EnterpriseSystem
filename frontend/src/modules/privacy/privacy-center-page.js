// @ts-check
/**
 * `/privacy/center` — the Privacy Center (spec 12 §2.1, ADR 037 item 32). Tabs: Requests, Retention,
 * Legal holds, Consents, Acknowledgments, Incidents. `?tab=` opens a tab, so the dashboard's pending
 * actions can link straight to it. A user with only `privacy.incidents.read` (the Auditor) sees the
 * Incidents tab alone, read-only. The public notice stays at `/privacy`.
 */
import '../../components/app-tabs.js';
import { html } from '../../core/html.js';
import { acknowledgmentsTab } from './acknowledgments-tab.js';
import { renderConsentsTab } from './consents-tab.js';
import { renderDsarList } from './dsar-list.js';
import { renderIncidentsTab } from './incidents-tab.js';
import { renderLegalHoldsTab } from './legal-holds-tab.js';
import { renderRetentionTab } from './retention-tab.js';
import { privacyDeps } from './shared.js';

/** @typedef {import('./shared.js').PrivacyDeps} PrivacyDeps */

/**
 * @typedef {object} CenterTab
 * @property {string} key
 * @property {string} label
 * @property {string} permission
 * @property {(host: HTMLElement, deps: PrivacyDeps) => Promise<void>} render
 */

/** @type {CenterTab[]} */
export const TABS = [
  { key: 'requests', label: 'Requests', permission: 'privacy.manage', render: renderDsarList },
  { key: 'retention', label: 'Retention', permission: 'privacy.manage', render: renderRetentionTab },
  { key: 'holds', label: 'Legal holds', permission: 'privacy.manage', render: renderLegalHoldsTab },
  { key: 'consents', label: 'Consents', permission: 'privacy.manage', render: renderConsentsTab },
  { key: 'acknowledgments', label: 'Acknowledgments', permission: 'privacy.manage', render: acknowledgmentsTab },
  { key: 'incidents', label: 'Incidents', permission: 'privacy.incidents.read', render: renderIncidentsTab },
];

/**
 * The tabs this session may open.
 * @param {{ can: (code: string) => boolean }} session
 */
export const visibleTabs = (session) => TABS.filter((tab) => session.can(tab.permission));

/**
 * @param {() => PrivacyDeps} [getDeps]
 * @param {() => URLSearchParams} [search]
 * @returns {import('../../core/router.js').Page}
 */
export function createPrivacyCenterPage(
  getDeps = privacyDeps,
  search = () => new URLSearchParams(window.location.search),
) {
  let generation = 0;
  return {
    title: 'Privacy Center',
    permission: 'privacy.manage|privacy.incidents.read',
    async render(container) {
      const ticket = ++generation;
      const deps = getDeps();
      const tabs = visibleTabs(deps.session);
      const selected = Math.max(
        0,
        tabs.findIndex((tab) => tab.key === search().get('tab')),
      );
      const fragment = html`<div class="page-head">
          <div class="page-head__text">
            <h1 class="page-head__title">Privacy Center</h1>
            <p class="page-head__sub">Data subject requests, retention, legal holds, consents and incidents.</p>
          </div>
        </div>
        <app-tabs label="Privacy Center sections" selected="${String(selected)}">
          ${tabs.map((tab) => html`<section data-tab="${tab.label}" data-privacy-tab="${tab.key}"></section>`)}
        </app-tabs>`;
      const element = /** @type {HTMLElement} */ (fragment.querySelector('app-tabs'));
      container.replaceChildren(fragment);

      /** @type {Set<string>} */
      const loaded = new Set();
      /** @param {number} index */
      const open = async (index) => {
        const tab = tabs[index];
        if (!tab || ticket !== generation) return;
        const url = new URL(window.location.href);
        url.searchParams.set('tab', tab.key);
        window.history.replaceState(window.history.state, '', `${url.pathname}${url.search}`);
        if (loaded.has(tab.key)) return;
        loaded.add(tab.key);
        const host = /** @type {HTMLElement} */ (container.querySelector(`[data-privacy-tab="${tab.key}"]`));
        await tab.render(host, deps);
      };
      element.addEventListener('app-tab-change', (event) => {
        void open(/** @type {CustomEvent<{ index: number }>} */ (event).detail.index);
      });
      await open(selected);
    },
    destroy() {
      generation++;
    },
  };
}

export default createPrivacyCenterPage();
