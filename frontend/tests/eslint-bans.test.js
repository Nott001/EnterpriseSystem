// @vitest-environment node
import { ESLint } from 'eslint';
import { describe, expect, it } from 'vitest';

const root = process.cwd();

/** @param {string} file */
async function sinkErrors(file) {
  const eslint = new ESLint({ cwd: root, ignore: false });
  const [result] = await eslint.lintFiles([file]);
  return result.messages.filter((m) => m.ruleId === 'no-restricted-syntax');
}

describe('ESLint bans HTML sinks (VAL-03)', () => {
  it('reports innerHTML, outerHTML, insertAdjacentHTML and document.write', async () => {
    const errors = await sinkErrors('tests/fixtures/eslint/bad-innerhtml.js');
    expect(errors.map((e) => e.line)).toEqual([3, 4, 5, 6]);
  });

  it('allows the sink inside core/html.js only', async () => {
    expect(await sinkErrors('src/core/html.js')).toEqual([]);
  });
});
