// @ts-check
/**
 * Dashboard registrations (spec 06), called once by main.js: the "Dashboard" nav entry and the
 * Security and System widget renderers.
 */
import { navRegistry } from '../../core/nav-registry.js';
import { session as appSession } from '../../core/session.js';
import { widgetRegistry } from '../../core/widget-registry.js';
import { createSecurityWidget } from './security-widget.js';
import { createSystemWidget } from './system-widget.js';

/**
 * @param {{
 *   nav?: Pick<typeof navRegistry, 'register'>,
 *   widgets?: Pick<typeof widgetRegistry, 'register'>,
 *   session?: import('./widget-session.js').WidgetSession,
 * }} [options]
 */
export function registerDashboard({ nav = navRegistry, widgets = widgetRegistry, session = appSession } = {}) {
  nav.register({
    label: 'Dashboard',
    icon: 'i-dashboard',
    route: '/',
    permission: 'dashboard.view',
    group: 'Dashboard',
    order: 0,
  });
  widgets.register('security', createSecurityWidget(session));
  widgets.register('system', createSystemWidget(session));
}
