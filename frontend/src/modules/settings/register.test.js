import { describe, expect, it, vi } from 'vitest';
import { navRegistry } from '../../core/nav-registry.js';
import { auditRoutes, registerAuditNav } from '../audit/register.js';
import { registerSettingsNav, settingsRoutes } from './register.js';

describe('settings and audit registration', () => {
  it('exports routes guarded by their read permissions', () => {
    expect(settingsRoutes.map((r) => [r.path, r.permission])).toEqual([
      ['/admin/settings', 'settings.read'],
      ['/admin/settings/:group', 'settings.read'],
    ]);
    expect(auditRoutes.map((r) => [r.path, r.permission])).toEqual([['/admin/audit', 'audit.read']]);
    for (const route of [...settingsRoutes, ...auditRoutes]) expect(typeof route.lazy).toBe('function');
  });

  it('registers the Administration nav entries', () => {
    const register = vi.spyOn(navRegistry, 'register').mockImplementation(() => {});
    registerSettingsNav();
    registerAuditNav();
    expect(register.mock.calls.map((c) => c[0])).toEqual([
      {
        label: 'Settings',
        icon: 'i-sliders',
        route: '/admin/settings/regional',
        permission: 'settings.read',
        group: 'Administration',
        order: 20,
      },
      {
        label: 'Audit log',
        icon: 'i-shield',
        route: '/admin/audit',
        permission: 'audit.read',
        group: 'Administration',
        order: 30,
      },
    ]);
  });
});
