// @ts-check
/**
 * People module wiring (spec 07). `routes.js` spreads `peopleRoutes` into its table and
 * `main.js` calls `registerPeopleNav()` once. Fixed paths come before `:id` paths.
 */
import { navRegistry } from '../../core/nav-registry.js';

/** @type {import('../../core/router.js').Route[]} */
export const peopleRoutes = [
  {
    path: '/people/employees',
    title: 'Employees',
    permission: 'employees.read|employees.read_directory',
    lazy: () => import('./employee-list-page.js'),
  },
  {
    path: '/people/employees/:id',
    title: 'Employee',
    permission: 'employees.read',
    lazy: () => import('./employee-profile-page.js'),
  },
];

export function registerPeopleNav() {
  navRegistry.register({
    label: 'Employees',
    icon: 'i-users',
    route: '/people/employees',
    permission: 'employees.read|employees.read_directory',
    group: 'People',
    order: 10,
  });
}
