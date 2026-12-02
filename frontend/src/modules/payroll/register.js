// @ts-check
/**
 * Payroll module wiring (spec 10 §4). `routes.js` spreads `payrollRoutes` into its table and `main.js` calls
 * `registerPayrollNav()` once. Fixed paths come before `:id` paths.
 */
import { navRegistry } from '../../core/nav-registry.js';

const RUNS = 'payroll.prepare|payroll.approve';
const RULES_READ = 'payroll.rules.manage|reports.payroll|payroll.prepare|payroll.approve';
const PAYSLIP = 'payroll.prepare|payroll.approve|reports.payroll|self.payslips';

/** @type {import('../../core/router.js').Route[]} */
export const payrollRoutes = [
  { path: '/payroll', title: 'Pay runs', permission: RUNS, lazy: () => import('./runs-page.js') },
  {
    path: '/payroll/rule-sets',
    title: 'Rule sets',
    permission: RULES_READ,
    lazy: () => import('./rule-sets-page.js'),
  },
  {
    path: '/payroll/rule-sets/:id',
    title: 'Rule set',
    permission: RULES_READ,
    lazy: () => import('./rule-set-page.js'),
  },
  {
    path: '/payroll/loans',
    title: 'Loans and savings',
    permission: 'payroll.prepare',
    lazy: () => import('./loans-page.js'),
  },
  {
    path: '/payroll/runs/:id/payslips',
    title: 'Print payslips',
    permission: RUNS,
    lazy: () => import('./batch-payslips-page.js'),
  },
  { path: '/payroll/runs/:id', title: 'Pay run', permission: RUNS, lazy: () => import('./run-page.js') },
  { path: '/payroll/payslips/:id', title: 'Payslip', permission: PAYSLIP, lazy: () => import('./payslip-page.js') },
  {
    path: '/me/payslips',
    title: 'My payslips',
    permission: 'self.payslips',
    lazy: () => import('./my-payslips-page.js'),
  },
];

export function registerPayrollNav() {
  navRegistry.register({
    label: 'Pay runs',
    icon: 'i-wallet',
    route: '/payroll',
    permission: RUNS,
    group: 'Payroll',
    order: 10,
  });
  navRegistry.register({
    label: 'Loans and savings',
    icon: 'i-cash',
    route: '/payroll/loans',
    permission: 'payroll.prepare',
    group: 'Payroll',
    order: 20,
  });
  navRegistry.register({
    label: 'Rule sets',
    icon: 'i-sliders',
    route: '/payroll/rule-sets',
    permission: 'payroll.rules.manage|reports.payroll',
    group: 'Payroll',
    order: 30,
  });
  navRegistry.register({
    label: 'My payslips',
    icon: 'i-receipt',
    route: '/me/payslips',
    permission: 'self.payslips',
    group: 'Payroll',
    order: 40,
  });
}
