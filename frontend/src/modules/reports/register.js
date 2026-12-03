// @ts-check
/**
 * Reports module wiring (spec 11 §4). `routes.js` spreads `reportsRoutes`; `main.js` calls `registerReports()` once
 * for the "Reports" nav group and the dashboard widget renderers.
 */
import { navRegistry } from '../../core/nav-registry.js';
import { session as appSession } from '../../core/session.js';
import { widgetRegistry } from '../../core/widget-registry.js';
import {
  createHeadcountWidget,
  createPayrollStatusWidget,
  createPendingActionsWidget,
  createSalesMonthWidget,
  createTodaySalesWidget,
  createTopProductsWidget,
} from './widgets.js';

export const ANY_REPORT = 'reports.sales|reports.employees|reports.payroll|audit.read';

/** @type {import('../../core/router.js').Route[]} */
export const reportsRoutes = [
  { path: '/reports', title: 'Reports', permission: ANY_REPORT, lazy: () => import('./reports-hub-page.js') },
  {
    path: '/reports/sales',
    title: 'Sales reports',
    permission: 'reports.sales',
    lazy: () => import('./sales-reports-page.js'),
  },
  {
    path: '/reports/employees',
    title: 'Employee reports',
    permission: 'reports.employees',
    lazy: () => import('./employee-reports-page.js'),
  },
  {
    path: '/reports/payroll',
    title: 'Payroll reports',
    permission: 'reports.payroll',
    lazy: () => import('./payroll-reports-page.js'),
  },
  {
    path: '/reports/access-reviews',
    title: 'Access reviews',
    permission: 'audit.read',
    lazy: () => import('./access-reviews-page.js'),
  },
  {
    path: '/reports/access-reviews/:id',
    title: 'Access review',
    permission: 'audit.read',
    lazy: () => import('./access-review-page.js'),
  },
  { path: '/reports/exports', title: 'My exports', lazy: () => import('./exports-page.js') },
  { path: '/reports/exports/:id/print', title: 'Print view', lazy: () => import('./print-view.js') },
];

/**
 * @param {{
 *   nav?: Pick<typeof navRegistry, 'register'>,
 *   widgets?: Pick<typeof widgetRegistry, 'register'>,
 *   session?: import('../dashboard/widget-session.js').WidgetSession,
 * }} [options]
 */
export function registerReports({ nav = navRegistry, widgets = widgetRegistry, session = appSession } = {}) {
  const entries = [
    ['All reports', 'i-grid', '/reports', ANY_REPORT],
    ['Sales', 'i-cart', '/reports/sales', 'reports.sales'],
    ['Employees', 'i-users', '/reports/employees', 'reports.employees'],
    ['Payroll', 'i-wallet', '/reports/payroll', 'reports.payroll'],
    ['Access reviews', 'i-shield', '/reports/access-reviews', 'audit.read'],
    ['My exports', 'i-download', '/reports/exports', ANY_REPORT],
  ];
  entries.forEach(([label, iconId, route, permission], i) =>
    nav.register({ label, icon: iconId, route, permission, group: 'Reports', order: (i + 1) * 10 }),
  );
  widgets.register('today_sales', createTodaySalesWidget(session));
  widgets.register('sales_month', createSalesMonthWidget(session));
  widgets.register('top_products', createTopProductsWidget(session));
  widgets.register('payroll_status', createPayrollStatusWidget(session));
  widgets.register('headcount', createHeadcountWidget(session));
  widgets.register('pending_actions', createPendingActionsWidget());
}
