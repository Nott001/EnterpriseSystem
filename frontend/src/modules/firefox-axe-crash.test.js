import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

// Firefox's accessibility engine crashed the page ("Page crashed") whenever axe scanned these cards
// while they carried aria-labelledby. It reproduced on GitHub's runners and locally; removing the
// attribute (or naming with aria-label) stopped it. The cards keep their visible h2 headings.
const here = dirname(fileURLToPath(import.meta.url));
const files = [
  'account/account-page.js',
  'dashboard/dashboard-page.js',
  'settings/privacy-notice-editor.js',
  'audit/audit-filters.js',
  'pos-admin/builder-page.js',
  'pos-admin/product-editor-page.js',
  'payroll/entry-drawer.js',
  'payroll/rule-set-page.js',
];

describe('Spec 06 cards avoid the Firefox aria-labelledby crash', () => {
  it.each(files)('%s has no section or form named by aria-labelledby', (file) => {
    const source = readFileSync(join(here, file), 'utf8');
    expect(source).not.toMatch(/<(section|form)\b[^>]*aria-labelledby/);
  });
});
