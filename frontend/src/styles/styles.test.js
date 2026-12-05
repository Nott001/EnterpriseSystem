import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

// Vitest stubs CSS imports (even ?raw) to empty strings, so read the files directly.
const here = dirname(fileURLToPath(import.meta.url));
const read = (name) => readFileSync(join(here, name), 'utf8');
const tokens = read('tokens.css');
const base = read('base.css');
const components = read('components.css');
const print = read('print.css');
const index = read('index.css');

describe('tokens.css', () => {
  it('copies the design-system palette verbatim', () => {
    expect(tokens).toContain('--blue-500: #2261fa;');
    expect(tokens).toContain('--gray-600: #636e80;');
    expect(tokens).toContain('--focus-ring: 0 0 0 3px rgba(34, 97, 250, 0.35);');
    expect(tokens).toMatch(/\[data-theme=['"]dark['"]\]\s*{/);
  });

  it('a .stack column never grows past its container, so wide tables scroll inside it (spec 06)', () => {
    expect(read('base.css')).toMatch(/\.stack \{[^}]*grid-template-columns: minmax\(0, 1fr\);/);
  });

  it('uses 44px as the smallest control size (ADR 008)', () => {
    expect(tokens).toMatch(/--control-md:\s*44px/);
    expect(tokens).toMatch(/--control-lg:\s*48px/);
    expect(tokens).toMatch(/--control-xl:\s*64px/);
    expect(tokens).not.toContain('--control-sm');
  });

  it('falls back to the OS dark preference when no theme is set', () => {
    expect(tokens).toMatch(/@media \(prefers-color-scheme: dark\)\s*{\s*:root:not\(\[data-theme\]\)/);
  });

  it('self-hosts the fonts with font-display: swap', () => {
    const faces = tokens.match(/@font-face\s*{[^}]*}/g) ?? [];
    expect(faces).toHaveLength(3);
    for (const face of faces) expect(face).toContain('font-display: swap');
    expect(tokens).toContain("url('/fonts/InterVariable.woff2')");
    expect(tokens).toContain("url('/fonts/JetBrainsMono-Medium.woff2')");
    expect(tokens).toContain("url('/fonts/JetBrainsMono-Bold.woff2')");
    expect(tokens).not.toMatch(/fonts\.(googleapis|gstatic)/);
  });

  it('documents the breakpoints', () => {
    expect(tokens).toMatch(/720\s*\/\s*1100\s*\/\s*1280\s*\/\s*1600/);
  });
});

/** WCAG relative luminance contrast of two #rrggbb colours. */
function contrast(a, b) {
  const lum = (hex) => {
    const [r, g, b2] = [1, 3, 5].map((i) => {
      const c = parseInt(hex.slice(i, i + 2), 16) / 255;
      return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b2;
  };
  const [hi, lo] = [lum(a), lum(b)].sort((x, y) => y - x);
  return (hi + 0.05) / (lo + 0.05);
}

/** The value of a custom property in each block of tokens.css that sets it, in file order. */
function tokenValues(name) {
  return [...tokens.matchAll(new RegExp(`${name}:\\s*([^;]+);`, 'g'))].map((m) => m[1].trim());
}

describe('focus outline contrast (WCAG 1.4.11)', () => {
  it('derives the outline colour from the link colour', () => {
    expect(tokens).toMatch(/--focus-outline:\s*var\(--text-link\);/);
  });

  it('reaches 3:1 against every page and surface colour in light and dark themes', () => {
    const [lightLink, ...darkLinks] = tokenValues('--text-link');
    expect(lightLink).toBe('var(--blue-500)');
    const light = tokenValues('--blue-500')[0];
    const dark = darkLinks[0];
    expect(darkLinks.every((v) => v === dark)).toBe(true);

    const lightBackgrounds = [
      '#ffffff',
      tokenValues('--gray-25')[0],
      tokenValues('--bg-app-solid')[0],
      tokenValues('--blue-50')[0],
    ];
    // Index 1 is the [data-theme='dark'] block; the prefers-color-scheme block repeats it.
    const darkBackgrounds = ['--surface', '--surface-sunken', '--bg-app-solid', '--surface-hover'].map(
      (name) => tokenValues(name)[1],
    );
    expect(darkBackgrounds.every((v) => /^#[0-9a-f]{6}$/i.test(v))).toBe(true);
    for (const bg of lightBackgrounds) expect(contrast(light, bg), `light on ${bg}`).toBeGreaterThanOrEqual(3);
    for (const bg of darkBackgrounds) expect(contrast(dark, bg), `dark on ${bg}`).toBeGreaterThanOrEqual(3);
  });
});

describe('focus outline in components', () => {
  it('gives text inputs the same solid outline on focus', () => {
    expect(components).toMatch(
      /\.input:focus,\s*\.select:focus,\s*\.textarea:focus\s*{[^}]*outline:\s*2px solid var\(--focus-outline\);/,
    );
  });

  it('draws the outline inside segmented buttons and tabs, whose containers can clip it', () => {
    for (const selector of ['.seg__btn', '.tabs__btn']) {
      const rule = components.match(new RegExp(`\\${selector}:focus-visible\\s*{([^}]*)}`))?.[1] ?? '';
      expect(rule, selector).toMatch(/outline-offset:\s*-[0-9]+px/);
      expect(rule, selector).not.toMatch(/outline:\s*(none|0)/);
    }
  });
});

describe('base.css', () => {
  it('draws a solid focus outline with the soft halo and a forced-colors override (ADR 008, WCAG 1.4.11)', () => {
    expect(base).toMatch(
      /:focus-visible\s*{[^}]*outline:\s*2px solid var\(--focus-outline\);[^}]*outline-offset:\s*2px;[^}]*box-shadow:\s*var\(--focus-ring\)/,
    );
    expect(base).toMatch(/@media \(forced-colors: active\)\s*{\s*:focus-visible\s*{\s*outline-color:\s*CanvasText/);
  });

  it('provides visually-hidden, skip-link and wrapping helpers', () => {
    expect(base).toContain('.visually-hidden');
    expect(base).toContain('.skip-link');
    expect(base).toMatch(/\.wrap-anywhere[^{]*{[^}]*overflow-wrap:\s*anywhere/);
    expect(base).toMatch(/scroll-padding-top:\s*var\(--topbar-h\)/);
  });

  it('respects reduced motion', () => {
    expect(base).toMatch(/@media \(prefers-reduced-motion: reduce\)/);
  });
});

describe('components.css', () => {
  it('uses tokens only: no raw hex colours', () => {
    expect(components).not.toMatch(/#[0-9a-fA-F]{3,6}\b/);
  });

  it('is mobile-first: min-width queries only', () => {
    expect(components).not.toMatch(/max-width:\s*\d+px\)/);
    expect(components).toMatch(/@media \(min-width: 720px\)/);
  });

  it('has no control smaller than 44px', () => {
    expect(components).not.toContain('--control-sm');
    const controls = [
      '.btn',
      '.input',
      '.chip',
      '.seg__btn',
      '.tabs__btn',
      '.pager__btn',
      '.qty-stepper button',
      '.input-group > .input-action',
      '.sidenav__item',
      '.toast__close',
      '.check',
      '.user-menu__btn',
      '.user-menu__item',
      '.dash-link',
    ];
    for (const selector of controls) {
      const size = controlHeight(components, selector);
      expect(size, selector).not.toBeNull();
      expect(size, selector).toBeGreaterThanOrEqual(44);
    }
  });

  it('lays out .form-grid in one column, two from 720px', () => {
    expect(components).toMatch(/\.form-grid\s*{[^}]*grid-template-columns:\s*minmax\(0, 1fr\)/);
    expect(components).toMatch(
      /@media \(min-width: 720px\)\s*{[^@]*\.form-grid\s*{[^}]*grid-template-columns:\s*repeat\(2, minmax\(0, 1fr\)\)/,
    );
  });

  /** The body of the `@media (min-width: Npx)` block that holds `selector`'s first rule there. */
  const ruleIn = (/** @type {number} */ min, /** @type {string} */ selector) => {
    const escaped = selector.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const re = new RegExp(`@media \\(min-width: ${min}px\\)\\s*{[^@]*?${escaped}\\s*{([^}]*)}`);
    return re.exec(components)?.[1] ?? null;
  };

  it('shell breakpoints (spec 06): group labels hidden on the rail, shown in the sidebar', () => {
    expect(ruleIn(720, '.app__side .sidenav__label')).toMatch(/clip-path:\s*inset\(50%\)/);
    expect(ruleIn(1280, '.app__side .sidenav__label')).toMatch(/clip-path:\s*none/);
    // Hidden visually, never with display:none, so the label still names its list.
    expect(components).not.toMatch(/\.sidenav__label\s*{[^}]*display:\s*none/);
  });

  it('shell breakpoints (spec 06): the user name shows from 1280px and stays in the accessibility tree', () => {
    expect(components).toMatch(/\.user-menu__name\s*{[^}]*clip-path:\s*inset\(50%\)/);
    expect(ruleIn(1280, '.user-menu__name')).toMatch(/clip-path:\s*none/);
  });

  it('the header is one solid bar with a hairline edge, set apart from the page', () => {
    const header = components.match(/\.app__brand,\s*\.app__top\s*{([^}]*)}/)?.[1] ?? '';
    expect(header).not.toMatch(/border/);
    const frost = components.match(/\.app__brand::before,\s*\.app__top::before\s*{([^}]*)}/)?.[1] ?? '';
    expect(frost).toMatch(/background:\s*var\(--header-bg\)/);
    expect(frost).toMatch(/box-shadow:\s*inset 0 -1px 0 var\(--border\)/);
    expect(components).not.toMatch(/\.app__brand\s*{[^}]*border-right/);
    expect(tokens).toMatch(/--header-bg:\s*var\(--surface\)/);
  });

  it('keeps the brand link a 44px target when only the mark shows', () => {
    expect(ruleIn(720, '.app__brand')).toMatch(/min-width:\s*var\(--control-md\)/);
  });

  it('the sidebar separates nav groups with a hairline', () => {
    expect(components).toMatch(
      /\.sidenav__group \+ \.sidenav__group\s*{[^}]*border-top:\s*1px solid var\(--border-subtle\)/,
    );
    expect(ruleIn(1280, '.app__side .sidenav__group + .sidenav__group') ?? '').not.toMatch(/border-top:\s*0/);
  });

  it('the sidebar matches the page; the phone drawer keeps its own tint', () => {
    expect(tokens).toMatch(/--sidebar-bg:\s*#ebf0fa/);
    const side = ruleIn(720, '.app__side') ?? '';
    expect(side).toMatch(/background:\s*transparent/);
    expect(side).not.toMatch(/border-right/);
    expect(components).toMatch(/\.app__drawer\s*{[^}]*background:\s*var\(--sidebar-bg\)/);
  });

  it('sign-in brand panel uses the frontpage photo on the left', () => {
    const brand = components.match(/\.auth__brand\s*{([^}]*)}/)?.[1] ?? '';
    expect(brand).toMatch(/url\('\/brand\/frontpage\.jpg'\)/);
    expect(brand).toMatch(/background-size:\s*cover/);
  });

  it('sign-in pages drop the empty navigation rail and menu button', () => {
    expect(components).toMatch(/\.app:has\(\.auth\)\s*{[^}]*grid-template-areas:\s*'brand top'\s*'main main'/);
    expect(components).toMatch(
      /\.app:has\(\.auth\) \.app__side,\s*\.app:has\(\.auth\) \.app__menu\s*{[^}]*display:\s*none/,
    );
  });

  it('dashboard: cards wrap to fill each row, share the row height and pin their links to the bottom', () => {
    const grid = components.match(/\.dash-grid\s*{([^}]*)}/)?.[1] ?? '';
    expect(grid).toMatch(/display:\s*flex/);
    expect(grid).toMatch(/flex-wrap:\s*wrap/);
    expect(grid).toMatch(/align-items:\s*stretch/);
    // Cards grow from a minimum width, so a row never leaves an empty cell; wide cards take the row.
    expect(components).toMatch(/\.dash-grid > \*\s*{[^}]*flex:\s*1 1 var\(--dash-card-min\)/);
    expect(components).toMatch(/\.dash-grid > \.dash-wide\s*{[^}]*flex-basis:\s*100%/);
    expect(components).toMatch(/\.dash-card\s*{[^}]*flex-direction:\s*column/);
    expect(components).toMatch(/\.dash-card > \.card__body\s*{[^}]*flex:\s*1/);
    expect(components).toMatch(/\.dash-actions\s*{[^}]*margin-top:\s*auto/);
    // A wide card lays its facts out in columns (container query), not one thin column.
    expect(components).toMatch(/\.dash-card\s*{[^}]*container-type:\s*inline-size/);
    expect(components).toMatch(/@container \(min-width: 560px\)\s*{\s*\.dash-facts\s*{[^}]*repeat\(auto-fit/);
    // No grid-auto-flow: dense or order: the visual order stays the DOM (and focus) order.
    expect(components).not.toMatch(/\.dash-[\w-]+\s*{[^}]*(grid-auto-flow|order:)/);
  });

  it('leaves out the documentation chrome', () => {
    expect(components).not.toMatch(/\.doc[_-]|\.swatch|\.type-row|\.spec-table|\.screen__/);
  });
});

describe('print.css', () => {
  it('prints black on white without the shell, with a 58 mm receipt', () => {
    expect(print).toMatch(/@media print/);
    expect(print).toMatch(/@page\s*{[^}]*margin/);
    expect(print).toMatch(/\.app__top|\.app__side/);
    expect(print).toMatch(/\.receipt\s*{[^}]*width:\s*58mm/);
  });
});

describe('index.css', () => {
  it('imports every stylesheet in cascade order', () => {
    const order = ['tokens.css', 'base.css', 'components.css', 'print.css'].map((f) => index.indexOf(f));
    expect(order.every((i) => i >= 0)).toBe(true);
    expect([...order].sort((a, b) => a - b)).toEqual(order);
  });
});

/**
 * Height (or min-height) in px of the first rule whose selector list contains `selector`.
 * Resolves var(--control-*) and var(--_h) (buttons default to --control-md).
 */
function controlHeight(css, selector) {
  const sizes = { 'control-md': 44, 'control-lg': 48, 'control-xl': 64, _h: 44 };
  const rules = css.replace(/\/\*[\s\S]*?\*\//g, '').matchAll(/([^{}]+){([^}]*)}/g);
  for (const [, selectors, body] of rules) {
    const list = selectors.split(',').map((s) => s.trim());
    if (!list.includes(selector)) continue;
    const match = /(?:^|;|\s)(?:min-)?height:\s*(?:var\(--([\w-]+)\)|(\d+)px)/.exec(body);
    if (!match) continue;
    return match[1] ? (sizes[match[1]] ?? null) : Number(match[2]);
  }
  return null;
}
