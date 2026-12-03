// @ts-check
/**
 * `/` — the dashboard (spec 06 §2, ADR 026 item 16; `dashboard.view`). Fetches `GET /dashboard`
 * (`[{ key, data }]`, only the widgets the user may see) and renders each item with the renderer
 * the widget registry holds for its key, as a card (design system section 13) in a responsive
 * grid. Unknown keys are skipped. Loading, error (with Try again) and empty states.
 */
import { announce } from '../../core/a11y.js';
import { html } from '../../core/html.js';
import { widgetRegistry } from '../../core/widget-registry.js';
import { getAppContext } from '../auth/context.js';

/**
 * @typedef {object} DashboardDeps
 * @property {Pick<import('../../core/api-client.js').ApiClient, 'get'>} api
 * @property {{ get: (key: string) => import('../../core/widget-registry.js').WidgetRenderer | null }} widgets
 */

/** @returns {DashboardDeps} */
const defaultDeps = () => ({ api: getAppContext().api, widgets: widgetRegistry });

/**
 * @param {() => DashboardDeps} [getDeps]
 * @returns {import('../../core/router.js').Page}
 */
export function createDashboardPage(getDeps = defaultDeps) {
  let generation = 0;

  return {
    title: 'Dashboard',
    permission: 'dashboard.view',
    async render(container) {
      const deps = getDeps();
      container.replaceChildren(
        html`<div class="page-head"><h1 class="page-head__title">Dashboard</h1></div>
          <div class="dash-grid" data-dashboard></div>`,
      );
      const grid = /** @type {HTMLElement} */ (container.querySelector('[data-dashboard]'));

      const load = async () => {
        const ticket = ++generation;
        grid.setAttribute('aria-busy', 'true');
        grid.replaceChildren(
          html`<div class="card dash-card">
            <div class="card__body"><p class="dash-muted">Loading the dashboard…</p></div>
          </div>`,
        );
        /** @type {DocumentFragment} */
        let content;
        let failed = false;
        try {
          const { data } = await deps.api.get('/dashboard');
          content = cards(Array.isArray(data) ? data : [], deps.widgets);
        } catch {
          failed = true;
          content = html`<div class="alert alert--danger dash-wide" role="alert">
            <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-alert"></use></svg>
            <div class="alert__text">
              <p>We couldn't load the dashboard. Check your connection and try again.</p>
              <button type="button" class="btn btn--secondary" data-retry>Try again</button>
            </div>
          </div>`;
        }
        if (ticket !== generation) return;
        grid.removeAttribute('aria-busy');
        grid.replaceChildren(content);
        if (failed) {
          grid.querySelector('[data-retry]')?.addEventListener('click', () => {
            announce('Loading the dashboard');
            void load();
          });
        }
      };

      await load();
    },
    destroy() {
      generation++;
    },
  };
}

/**
 * @param {Array<{ key?: unknown, data?: unknown }>} items
 * @param {DashboardDeps['widgets']} widgets
 */
function cards(items, widgets) {
  const rendered = [];
  for (const item of items) {
    const key = typeof item?.key === 'string' ? item.key : '';
    const renderer = key ? widgets.get(key) : null;
    if (!renderer) continue;
    const titleId = `dash-widget-${key.replace(/[^a-z0-9_-]/gi, '')}`;
    rendered.push(
      html`<section class="${renderer.wide ? 'card dash-card dash-wide' : 'card dash-card'}" data-widget="${key}">
        <div class="card__head"><h2 class="card__title" id="${titleId}">${renderer.title}</h2></div>
        <div class="card__body">${renderer.render(item.data ?? {})}</div>
      </section>`,
    );
  }
  if (rendered.length === 0) {
    return html`<div class="card card--flat dash-wide">
      <div class="empty">
        <div class="empty__icon">
          <svg class="i i--xl" aria-hidden="true" focusable="false"><use href="/icons.svg#i-dashboard"></use></svg>
        </div>
        <p class="empty__title">Nothing to show yet</p>
        <p>Widgets appear here as modules are added.</p>
      </div>
    </div>`;
  }
  return html`${rendered}`;
}

export default createDashboardPage();
