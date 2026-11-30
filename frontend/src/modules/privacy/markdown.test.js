import { afterEach, describe, expect, it, vi } from 'vitest';
import { renderNotice } from './markdown.js';

const VOID = new Set(['br', 'hr']);

/**
 * Serialises a node tree to HTML-like text (attributes in order; text escaped) without an HTML sink.
 * @param {Node} node
 * @returns {string}
 */
function serialise(node) {
  if (node.nodeType === Node.TEXT_NODE) {
    return (node.textContent ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
  }
  const inner = Array.from(node.childNodes).map(serialise).join('');
  if (node.nodeType !== Node.ELEMENT_NODE) return inner;
  const el = /** @type {Element} */ (node);
  const attrs = Array.from(el.attributes)
    .map((a) => ` ${a.name}="${a.value.replaceAll('"', '&quot;')}"`)
    .join('');
  return VOID.has(el.localName) ? `<${el.localName}${attrs}>` : `<${el.localName}${attrs}>${inner}</${el.localName}>`;
}

/** @param {DocumentFragment} fragment */
const markup = (fragment) => serialise(fragment);

describe('renderNotice', () => {
  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('keeps the allowed tags and their text', () => {
    const out = markup(
      renderNotice(
        '<h2>Who we are</h2><p>We keep <strong>your</strong> <em>data</em> safe.</p><ul><li>One</li></ul><ol><li>Two</li></ol><blockquote>Q</blockquote><pre><code>x</code></pre><hr><p>a<br>b</p>',
      ),
    );
    expect(out).toBe(
      '<h3>Who we are</h3><p>We keep <strong>your</strong> <em>data</em> safe.</p><ul><li>One</li></ul><ol><li>Two</li></ol><blockquote>Q</blockquote><pre><code>x</code></pre><hr><p>a<br>b</p>',
    );
  });

  it('moves every heading down one level, so the notice never adds a second h1 to the page', () => {
    expect(markup(renderNotice('<h1>A</h1><h2>B</h2><h3>C</h3><h4>D</h4>'))).toBe(
      '<h2>A</h2><h3>B</h3><h4>C</h4><h5>D</h5>',
    );
  });

  it('renderNotice drops script, onclick and javascript: links', () => {
    const out = markup(
      renderNotice(
        '<script>alert(1)</script><p onclick="alert(2)" class="x" style="color:red">Hi <a href="javascript:alert(3)">bad</a> <a href=" JAVASCRIPT:alert(4)">bad2</a></p><img src=x onerror="alert(5)"><style>p{}</style>',
      ),
    );
    expect(out).toBe('<p>Hi bad bad2</p>');
    expect(out).not.toMatch(/script|onclick|onerror|javascript|style|img/i);
  });

  it('keeps http, https and mailto links with rel="noopener noreferrer" and nothing else', () => {
    const out = markup(
      renderNotice(
        '<p><a href="https://example.test/p" title="t" target="_blank">s</a> <a href="http://example.test">h</a> <a href="mailto:dpo@example.test">m</a> <a href="/relative">r</a> <a href="data:text/html,x">d</a> <a>n</a></p>',
      ),
    );
    expect(out).toBe(
      '<p><a href="https://example.test/p" rel="noopener noreferrer">s</a> <a href="http://example.test" rel="noopener noreferrer">h</a> <a href="mailto:dpo@example.test" rel="noopener noreferrer">m</a> r d n</p>',
    );
  });

  it('unwraps unknown elements but keeps their text, and drops comments, object, noscript and svg', () => {
    const out = markup(
      renderNotice(
        '<div><span>Kept</span> <h5>five</h5><table><tr><td>cell</td></tr></table></div><!-- c --><object><p>fallback</p></object><noscript><p>ns</p></noscript><svg><text>s</text></svg>',
      ),
    );
    expect(out).toBe('Kept fivecell');
  });

  it('returns an empty fragment for empty input', () => {
    expect(renderNotice('').childNodes).toHaveLength(0);
  });

  it('parses through a Trusted Types policy named privacy-markdown when available', async () => {
    vi.resetModules();
    const createHTML = vi.fn((/** @type {string} */ s) => s);
    const createPolicy = vi.fn((/** @type {string} */ _name, /** @type {any} */ rules) => ({
      createHTML: (/** @type {string} */ s) => {
        createHTML(s);
        return rules.createHTML(s);
      },
    }));
    vi.stubGlobal('trustedTypes', { createPolicy });
    const fresh = await import('./markdown.js');
    const out = markup(fresh.renderNotice('<p>Hello</p>'));
    expect(out).toBe('<p>Hello</p>');
    expect(createPolicy).toHaveBeenCalledWith('privacy-markdown', expect.any(Object));
    expect(createHTML).toHaveBeenCalledWith('<p>Hello</p>');
  });
});
