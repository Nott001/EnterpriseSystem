/**
 * Loads every shared calculation fixture (spec 04 §2.8) as `{ '<domain>/<name>': cases[] }`.
 * The files live in /shared/fixtures and are also run by the PHP suite.
 */

/** @typedef {{ name: string, rule_set?: string, input: Record<string, unknown>, expected: unknown }} FixtureCase */

const files = /** @type {Record<string, FixtureCase[]>} */ (
  import.meta.glob('../../shared/fixtures/**/*.json', { eager: true, import: 'default' })
);

/** @returns {Record<string, FixtureCase[]>} */
export function loadFixtures() {
  /** @type {Record<string, FixtureCase[]>} */
  const byKey = {};
  for (const [path, cases] of Object.entries(files)) {
    const key = path.replace(/^.*\/shared\/fixtures\//, '').replace(/\.json$/, '');
    byKey[key] = cases;
  }
  return byKey;
}
