import { describe, expect, it } from 'vitest';
import { session } from './session.js';

describe('session stub (until spec 05)', () => {
  it('has no user and no permissions', async () => {
    expect(await session.load()).toBeNull();
    expect(session.isAuthenticated()).toBe(false);
    expect(session.hasPermission('employees.read')).toBe(false);
    expect(session.mfaPending()).toBe(false);
  });
});
