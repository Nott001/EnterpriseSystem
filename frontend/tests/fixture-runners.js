/**
 * One runner per shared fixture file, keyed `<domain>/<name>` exactly like the PHP map in
 * backend/tests/Fixtures/FixtureRunners.php. A fixture file without a runner fails the suite.
 */
import { applyRate, divRoundHalfUp, formatCentavos, multiplyQty } from '../src/core/money.js';
import { SaleRuleError, calculateSale, refundAmount } from '../src/modules/sales/calc/sale-calculator.js';

/**
 * A broken sale rule becomes `{ error: CODE }`, as the fixtures write it.
 * @param {() => unknown} run
 */
function ruleOrResult(run) {
  try {
    return run();
  } catch (error) {
    if (error instanceof SaleRuleError) return { error: error.code };
    throw error;
  }
}

/** @typedef {(input: any, testCase?: import('./fixtures-loader.js').FixtureCase) => unknown} FixtureRunner */

/** @type {Record<string, FixtureRunner>} */
export const fixtureRunners = {
  'money/div-round-half-up': ({ num, den }) => divRoundHalfUp(num, den),
  'money/apply-rate': ({ centavos, qty, ppm }) => applyRate(multiplyQty(centavos, qty), ppm),
  'money/format': ({ centavos }) => formatCentavos(centavos),
  'pos/sale': (input) => ruleOrResult(() => calculateSale(input)),
  // Seeded random carts with the PHP results (backend/tests/Fixtures/RandomPosCarts.php): JS must agree on each.
  'pos/random-carts': (input) => ruleOrResult(() => calculateSale(input)),
  'pos/refund': (input) => ruleOrResult(() => refundAmount(input)),
};

/**
 * Fixture keys that have no runner.
 * @param {string[]} keys
 * @returns {string[]}
 */
export function unmappedFixtures(keys) {
  return keys.filter((key) => !Object.hasOwn(fixtureRunners, key));
}
