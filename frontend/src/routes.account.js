// @ts-check
/**
 * Routes for My Account and user administration (spec 05 Task 7). `routes.js` spreads
 * `accountRoutes` into its table; `main.js` calls `configureIdentityPages({ api, session,
 * navigate })` once the API client and router exist. `/admin/users/new` sits before
 * `/admin/users/:id` because the router takes the first match.
 */
export { configureIdentityPages } from './modules/account/deps.js';

/** @type {import('./core/router.js').Route[]} */
export const accountRoutes = [
  {
    path: '/account',
    title: 'My account',
    permission: 'self.profile',
    lazy: () => import('./modules/account/account-page.js'),
  },
  {
    path: '/admin/users',
    title: 'Users',
    permission: 'users.read',
    lazy: () => import('./modules/admin-users/users-list-page.js'),
  },
  {
    path: '/admin/users/new',
    title: 'Create user',
    permission: 'users.manage',
    lazy: () => import('./modules/admin-users/user-form-page.js'),
  },
  {
    path: '/admin/users/:id',
    title: 'User',
    permission: 'users.read',
    lazy: () => import('./modules/admin-users/user-detail-page.js'),
  },
];
