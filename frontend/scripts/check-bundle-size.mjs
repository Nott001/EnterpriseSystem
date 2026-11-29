// Initial-JS budget (spec 04 §6): the entry chunk plus its static imports must be ≤ 150 KB gzipped.
// Dynamic imports (lazy pages) are excluded because they are not part of the initial load.
import { readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import { join } from 'node:path';

const BUDGET_BYTES = 150 * 1024;
const dist = new URL('../dist/', import.meta.url).pathname;
const manifest = JSON.parse(readFileSync(join(dist, '.vite/manifest.json'), 'utf8'));

const entries = Object.entries(manifest).filter(([, chunk]) => chunk.isEntry);
if (entries.length === 0) {
  console.error('No entry chunk found in dist/.vite/manifest.json');
  process.exit(1);
}

const seen = new Set();
/** @param {string} key */
function collect(key) {
  if (seen.has(key)) return;
  seen.add(key);
  for (const dep of manifest[key].imports ?? []) collect(dep);
}
for (const [key] of entries) collect(key);

let total = 0;
for (const key of seen) {
  const file = manifest[key].file;
  if (!file.endsWith('.js')) continue;
  total += gzipSync(readFileSync(join(dist, file))).length;
}

const kb = (total / 1024).toFixed(1);
if (total > BUDGET_BYTES) {
  console.error(`Initial JS is ${kb} KB gzipped; the budget is 150 KB.`);
  process.exit(1);
}
console.log(`Initial JS is ${kb} KB gzipped (budget 150 KB).`);
