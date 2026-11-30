/**
 * One runner per shared fixture file, keyed `<domain>/<name>` exactly like the PHP map in
 * backend/tests/Fixtures/FixtureRunners.php. A fixture file without a runner fails the suite.
 */
import { applyRate, divRoundHalfUp, formatCentavos, multiplyQty } from '../src/core/money.js';

/** @typedef {(input: any, testCase?: import('./fixtures-loader.js').FixtureCase) => unknown} FixtureRunner */

/** @type {Record<string, FixtureRunner>} */
export const fixtureRunners = {
  'money/div-round-half-up': ({ num, den }) => divRoundHalfUp(num, den),
  'money/apply-rate': ({ centavos, qty, ppm }) => applyRate(multiplyQty(centavos, qty), ppm),
  'money/format': ({ centavos }) => formatCentavos(centavos),
};

/**
 * Fixture keys that have no runner.
 * @param {string[]} keys
 * @returns {string[]}
 */
export function unmappedFixtures(keys) {
  return keys.filter((key) => !Object.hasOwn(fixtureRunners, key));
}
