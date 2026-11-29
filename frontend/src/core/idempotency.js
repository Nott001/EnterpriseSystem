// @ts-check
import { ulid } from './ulid.js';

/**
 * A fresh `Idempotency-Key` value (02 §5). Create one per user intent (e.g. per "Charge" tap)
 * and reuse it for every retry of that same request.
 * @returns {string}
 */
export function newIdempotencyKey() {
  return ulid();
}
