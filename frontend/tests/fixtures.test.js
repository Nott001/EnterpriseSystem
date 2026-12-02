import { describe, expect, it } from 'vitest';
import { loadFixtures } from './fixtures-loader.js';
import { fixtureRunners, isServerOnly, unmappedFixtures } from './fixture-runners.js';

const fixtures = loadFixtures();

describe('shared fixtures harness', () => {
  it('finds the money fixture files', () => {
    expect(Object.keys(fixtures)).toEqual(
      expect.arrayContaining(['money/div-round-half-up', 'money/apply-rate', 'money/format']),
    );
  });

  it('has a runner for every fixture file', () => {
    expect(unmappedFixtures(Object.keys(fixtures))).toEqual([]);
  });

  it('reports a fixture file without a runner', () => {
    expect(unmappedFixtures(['money/format', 'pos/not-yet-mapped'])).toEqual(['pos/not-yet-mapped']);
  });

  it('leaves server-only payroll fixtures to the PHP suite', () => {
    expect(unmappedFixtures(['payroll/legacy-2019'])).toEqual([]);
    expect(isServerOnly('payroll/legacy-2019')).toBe(true);
    expect(isServerOnly('money/format')).toBe(false);
  });

  for (const [key, cases] of Object.entries(fixtures).filter(([key]) => !isServerOnly(key))) {
    describe(key, () => {
      it('is a non-empty array of named cases', () => {
        expect(Array.isArray(cases)).toBe(true);
        expect(cases.length).toBeGreaterThan(0);
      });

      for (const testCase of cases) {
        it(testCase.name, () => {
          const run = fixtureRunners[key];
          expect(run, `no runner for ${key}`).toBeTypeOf('function');
          expect(run(testCase.input, testCase)).toEqual(testCase.expected);
        });
      }
    });
  }
});
