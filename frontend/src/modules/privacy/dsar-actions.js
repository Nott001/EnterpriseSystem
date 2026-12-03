// @ts-check
/**
 * Which DSAR actions the UI offers, by status (spec 12 §2.1, ADR 036 item 5). The server still
 * enforces the status machine; this only decides what to show.
 *
 * @typedef {object} DsarAction
 * @property {'verify' | 'start' | 'export' | 'anonymize' | 'close' | 'deny' | 'letter'} code
 * @property {string} label
 * @property {'primary' | 'neutral' | 'danger' | 'ghost'} [tone]
 */

/**
 * @param {{ status?: string, type?: string }} dsar
 * @returns {DsarAction[]}
 */
export function dsarActions(dsar) {
  const status = String(dsar.status ?? '');
  const type = String(dsar.type ?? '');
  /** @type {DsarAction[]} */
  const actions = [];
  if (status === 'received') {
    actions.push({ code: 'verify', label: 'Verify identity', tone: 'primary' });
    actions.push({ code: 'deny', label: 'Deny', tone: 'danger' });
  }
  if (status === 'verified') {
    actions.push({ code: 'start', label: 'Start processing', tone: 'primary' });
    if (type === 'access') actions.push({ code: 'export', label: 'Generate access bundle' });
    if (type === 'erasure') actions.push({ code: 'anonymize', label: 'Run erasure', tone: 'danger' });
    actions.push({ code: 'deny', label: 'Deny', tone: 'danger' });
  }
  if (status === 'in_progress') {
    if (type === 'access') actions.push({ code: 'export', label: 'Generate access bundle' });
    if (type === 'erasure') actions.push({ code: 'anonymize', label: 'Run erasure', tone: 'danger' });
    actions.push({ code: 'close', label: 'Close request', tone: 'primary' });
    actions.push({ code: 'deny', label: 'Deny', tone: 'danger' });
  }
  if (status === 'completed' || status === 'denied') {
    actions.push({ code: 'letter', label: 'View outcome letter', tone: 'neutral' });
  }
  return actions;
}
