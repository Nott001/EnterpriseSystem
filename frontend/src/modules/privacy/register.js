// @ts-check
/**
 * Privacy wiring for main.js (spec 06). `createPrivacyGate(deps)` gives:
 * - `check()`: after `session.load()`, a fully signed-in user who has not acknowledged the current
 *   notice sees the acknowledgment modal before the router starts. Resolves false only when the
 *   user chose Sign out in the modal.
 * - `onRequired()`: the api-client `onPrivacyAckRequired` hook (403 `PRIVACY_ACK_REQUIRED`, e.g.
 *   a notice published mid-session): opens the modal; true retries the request.
 */
import { createPrivacyAck } from './privacy-ack-modal.js';

/**
 * @typedef {import('./privacy-ack-modal.js').PrivacyAckDeps & {
 *   session: import('./privacy-ack-modal.js').PrivacyAckDeps['session'] & { isAuthenticated: () => boolean, mfaPending: () => boolean }
 * }} PrivacyGateDeps
 */

/** @param {PrivacyGateDeps} deps */
export function createPrivacyGate(deps) {
  const ack = createPrivacyAck(deps);
  // A viewing admin is never asked: the acknowledgment belongs to the viewed user, the server skips its gate and
  // refuses the write while viewing (ADR 040 item 6).
  const viewingAs = () => Boolean(deps.session.me()?.viewing_as);
  return {
    /** @returns {Promise<boolean>} */
    async check() {
      const { api, session } = deps;
      if (!session.isAuthenticated() || session.mfaPending() || viewingAs()) return true;
      try {
        const { data } = await api.get('/me/privacy-acknowledgment');
        if (data && data.acknowledged === false && data.current_version !== null) return ack.request();
      } catch {
        // The server gate still answers 403 PRIVACY_ACK_REQUIRED later, which opens the modal.
      }
      return true;
    },
    /** @returns {Promise<boolean>} */
    onRequired() {
      if (viewingAs()) return Promise.resolve(true);
      return ack.request();
    },
  };
}
