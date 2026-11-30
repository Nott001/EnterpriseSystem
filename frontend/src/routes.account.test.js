import { describe, expect, it } from 'vitest';
import { accountRoutes, configureIdentityPages } from './routes.account.js';

describe('account routes', () => {
  it('declares the four pages with their permissions, /new before /:id', () => {
    expect(accountRoutes.map((r) => [r.path, r.permission])).toEqual([
      ['/account', 'self.profile'],
      ['/admin/users', 'users.read'],
      ['/admin/users/new', 'users.manage'],
      ['/admin/users/:id', 'users.read'],
    ]);
    expect(typeof configureIdentityPages).toBe('function');
  });

  it('loads page modules whose default export is a page', async () => {
    for (const route of accountRoutes) {
      const loaded = /** @type {any} */ (await route.lazy());
      expect(typeof loaded.default.render).toBe('function');
    }
  });
});
