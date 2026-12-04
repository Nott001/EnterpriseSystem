// @ts-check
/**
 * Known audit actions by module, for the audit log filters (spec 06 §2). The module is the
 * part of the action code before the first dot. Spec 05 (report §1 row 10), spec 06, spec 07 and spec 11 actions;
 * later specs add their own entries here.
 */

/** @typedef {{ module: string, label: string, actions: string[] }} AuditModule */

/** @type {AuditModule[]} */
export const AUDIT_MODULES = [
  {
    module: 'auth',
    label: 'Sign-in',
    actions: [
      'auth.login',
      'auth.mfa_verified',
      'auth.device_trusted',
      'auth.mfa_trusted_device',
      'auth.locked',
      'auth.logout',
      'auth.reauth',
    ],
  },
  {
    module: 'mfa',
    label: 'Two-step verification',
    actions: ['mfa.enrolled', 'mfa.disabled', 'mfa.recovery_codes_regenerated'],
  },
  {
    module: 'password',
    label: 'Passwords',
    actions: ['password.changed', 'password.reset_requested', 'password.reset'],
  },
  { module: 'session', label: 'Sessions', actions: ['session.revoked'] },
  {
    module: 'user',
    label: 'User accounts',
    actions: [
      'user.created',
      'user.updated',
      'user.roles_changed',
      'user.disabled',
      'user.enabled',
      'user.unlocked',
      'user.mfa_reset',
      'user.password_reset_forced',
      'user.password_reset_one_time',
      'user.sessions_revoked',
      'user.profile_updated',
      'user.avatar_changed',
      'user.avatar_removed',
      'user.view_as_started',
      'user.view_as_ended',
    ],
  },
  { module: 'settings', label: 'Settings', actions: ['settings.updated', 'settings.logo_updated'] },
  { module: 'privacy_notice', label: 'Privacy notice', actions: ['privacy_notice.published'] },
  { module: 'privacy', label: 'Privacy', actions: ['privacy.acknowledged'] },
  { module: 'audit', label: 'Audit log', actions: ['audit.verified', 'audit.exported'] },
  // Spec 11: the export pipeline (audit.exported is the spec 06 export, kept for older entries), access reviews
  // and the nightly reconciliation.
  { module: 'report', label: 'Report exports', actions: ['report.exported', 'report.export_downloaded'] },
  {
    module: 'access_review',
    label: 'Access reviews',
    actions: ['access_review.started', 'access_review.items_decided', 'access_review.signed_off'],
  },
  { module: 'reporting', label: 'Reporting jobs', actions: ['reporting.reconciled'] },
  {
    module: 'employee',
    label: 'Employees',
    actions: [
      'employee.created',
      'employee.updated',
      'employee.sensitive_revealed',
      'employee.archived',
      'employee.reinstated',
      'employee.photo_updated',
      'employee.photo_removed',
      'employee.exported',
    ],
  },
  { module: 'department', label: 'Departments', actions: ['department.created', 'department.updated'] },
  { module: 'position', label: 'Positions', actions: ['position.created', 'position.updated'] },
];

export const OUTCOMES = /** @type {const} */ (['success', 'failed', 'denied']);

/**
 * The actions to offer for a module; every known action when `module` is empty.
 * @param {string} module
 * @returns {string[]}
 */
export function actionsFor(module) {
  if (!module) return AUDIT_MODULES.flatMap((m) => m.actions);
  return AUDIT_MODULES.find((m) => m.module === module)?.actions ?? [];
}
