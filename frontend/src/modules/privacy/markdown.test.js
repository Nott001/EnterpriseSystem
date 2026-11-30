import { afterEach, describe, expect, it, vi } from 'vitest';
import { renderNotice } from './markdown.js';

/** @param {DocumentFragment} fragment */
function markup(fragment) {
  const div = document.createElement('div');
  div.append(fragment);
  return div.innerHTML;
}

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
      '<h2>Who we are</h2><p>We keep <strong>your</strong> <em>data</em> safe.</p><ul><li>One</li></ul><ol><li>Two</li></ol><blockquote>Q</blockquote><pre><code>x</code></pre><hr><p>a<br>b</p>',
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
      renderNotice('<div><span>Kept</span> <h5>five</h5><table><tr><td>cell</td></tr></table></div><!-- c --><object><p>fallback</p></object><noscript><p>ns</p></noscript><svg><text>s</text></svg>'),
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
