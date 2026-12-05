import { describe, expect, it } from 'vitest';
import { createNavRegistry, NAV_GROUPS } from './nav-registry.js';

const can = (/** @type {string[]} */ granted) => ({ hasPermission: (/** @type {string} */ p) => granted.includes(p) });

describe('navRegistry', () => {
  it('groups permitted entries in the fixed group order, sorted by order then label', () => {
    const nav = createNavRegistry();
    nav.register({
      label: 'Settings',
      icon: 'i-gear',
      route: '/admin/settings/regional',
      permission: 'settings.read',
      group: 'Administration',
      order: 20,
    });
    nav.register({
      label: 'Users',
      icon: 'i-users',
      route: '/admin/users',
      permission: 'users.read',
      group: 'Administration',
      order: 10,
    });
    nav.register({
      label: 'Dashboard',
      icon: 'i-grid',
      route: '/',
      permission: 'dashboard.view',
      group: 'Dashboard',
      order: 0,
    });

    const groups = nav.groups(can(['users.read', 'settings.read', 'dashboard.view']));

    expect(NAV_GROUPS).toEqual(['Dashboard', 'POS', 'POS admin', 'People', 'Payroll', 'Reports', 'Administration']);
    expect(groups.map((g) => g.group)).toEqual(['Dashboard', 'Administration']);
    expect(groups[1].items.map((i) => i.label)).toEqual(['Users', 'Settings']);
  });

  it('hides entries without permission and groups with no visible entry', () => {
    const nav = createNavRegistry();
    nav.register({
      label: 'Users',
      icon: 'i-users',
      route: '/admin/users',
      permission: 'users.read',
      group: 'Administration',
      order: 10,
    });
    nav.register({
      label: 'Dashboard',
      icon: 'i-grid',
      route: '/',
      permission: 'dashboard.view',
      group: 'Dashboard',
      order: 0,
    });

    expect(nav.groups(can(['dashboard.view'])).map((g) => g.group)).toEqual(['Dashboard']);
    expect(nav.groups(can([]))).toEqual([]);
  });

  it('rejects an unknown group and a duplicate route', () => {
    const nav = createNavRegistry();
    nav.register({ label: 'A', icon: 'i-a', route: '/a', permission: 'x', group: 'Administration', order: 1 });

    expect(() =>
      nav.register({
        label: 'B',
        icon: 'i-b',
        route: '/b',
        permission: 'x',
        group: /** @type {any} */ ('Other'),
        order: 1,
      }),
    ).toThrow(/group/);
    expect(() =>
      nav.register({ label: 'A2', icon: 'i-a', route: '/a', permission: 'x', group: 'Administration', order: 2 }),
    ).toThrow(/already/);
  });

  it('notifies subscribers when an entry is registered', () => {
    const nav = createNavRegistry();
    let calls = 0;
    nav.subscribe(() => calls++);
    nav.register({ label: 'A', icon: 'i-a', route: '/a', permission: 'x', group: 'Administration', order: 1 });
    expect(calls).toBe(1);
  });
});
