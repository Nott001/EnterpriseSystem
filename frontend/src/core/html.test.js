import { describe, expect, it } from 'vitest';
import { html, render } from './html.js';

/** @param {DocumentFragment} fragment */
function mount(fragment) {
  const host = document.createElement('div');
  render(host, fragment);
  return host;
}

describe('html`` escapes text interpolations', () => {
  it('renders markup in a value as text, never as elements', () => {
    const host = mount(html`<p>${'<img src=x onerror=alert(1)>'}</p>`);
    expect(host.querySelector('img')).toBeNull();
    expect(host.querySelector('p')?.textContent).toBe('<img src=x onerror=alert(1)>');
  });

  it('renders a script tag value as text', () => {
    const host = mount(html`<div>${'<script>alert(1)</script>'}</div>`);
    expect(host.querySelector('script')).toBeNull();
  });

  it('renders numbers as text and null/undefined/false as nothing', () => {
    const host = mount(html`<p>${42}|${null}|${undefined}|${false}</p>`);
    expect(host.querySelector('p')?.textContent).toBe('42|||');
  });

  it('inserts nested fragments as nodes', () => {
    const inner = html`<strong>${'<b>'}</strong>`;
    const host = mount(html`<p>${inner}</p>`);
    expect(host.querySelector('p > strong')?.textContent).toBe('<b>');
  });

  it('renders arrays of fragments in order', () => {
    const items = ['a', 'b', 'c'].map((x) => html`<li>${x}</li>`);
    const host = mount(
      html`<ul>
        ${items}
      </ul>`,
    );
    expect([...host.querySelectorAll('li')].map((li) => li.textContent)).toEqual(['a', 'b', 'c']);
  });
});

describe('html`` escapes attribute interpolations', () => {
  it('keeps an attribute breakout payload inside the attribute', () => {
    const payload = '" onmouseover="alert(1)';
    const host = mount(html`<span title="${payload}">x</span>`);
    const span = /** @type {HTMLElement} */ (host.querySelector('span'));
    expect(span.getAttribute('title')).toBe(payload);
    expect(span.hasAttribute('onmouseover')).toBe(false);
  });

  it('keeps a single-quote breakout inside a single-quoted attribute', () => {
    const payload = "' onfocus='alert(1)";
    const host = mount(html`<span title="${payload}">x</span>`);
    const span = /** @type {HTMLElement} */ (host.querySelector('span'));
    expect(span.getAttribute('title')).toBe(payload);
    expect(span.hasAttribute('onfocus')).toBe(false);
  });

  it.each([
    ['javascript:alert(1)'],
    ['JaVaScRiPt:alert(1)'],
    ['\tjavascript:alert(1)'],
    ['java\nscript:alert(1)'],
    ['  javascript:alert(1)'],
    ['data:text/html,<script>alert(1)</script>'],
    ['vbscript:msgbox(1)'],
  ])('neutralises the dangerous URL %j in href', (url) => {
    const host = mount(html`<a href="${url}">x</a>`);
    expect(host.querySelector('a')?.getAttribute('href')).toBe('#');
  });

  it.each([
    ['https://ok.example/x?y=1'],
    ['/employees/01JD5Z8Q3N4M6P7R8S9T0V1W2X'],
    ['#main'],
    ['mailto:a@example.test'],
    ['tel:+63000'],
  ])('keeps the safe URL %j', (url) => {
    const host = mount(html`<a href="${url}">x</a>`);
    expect(host.querySelector('a')?.getAttribute('href')).toBe(url);
  });

  it('sanitises src and form action URLs too', () => {
    const host = mount(
      html`<img src="${'javascript:x'}" alt="" />
        <form action="${'javascript:y'}"></form>`,
    );
    expect(host.querySelector('img')?.getAttribute('src')).toBe('#');
    expect(host.querySelector('form')?.getAttribute('action')).toBe('#');
  });

  it('sanitises xlink:href inside SVG', () => {
    const host = mount(
      html`<svg>
        <a xlink:href="${'javascript:x'}"><text>t</text></a>
      </svg>`,
    );
    const a = /** @type {Element} */ (host.querySelector('svg a'));
    expect(a.getAttribute('xlink:href')).toBe('#');
  });
});

describe('html`` refuses unsafe interpolation positions', () => {
  it('throws for an event-handler attribute', () => {
    expect(() => html`<a onclick="${'alert(1)'}">x</a>`).toThrow(TypeError);
  });

  it('throws for a tag name', () => {
    const tag = 'script';
    expect(() => html`<${tag}>x</${tag}>`).toThrow(TypeError);
  });

  it('throws for an attribute name or unquoted value', () => {
    expect(() => html`<a ${'onclick'}="x">x</a>`).toThrow(TypeError);
    expect(() => html`<a href=${'/x'}>x</a>`).toThrow(TypeError);
  });

  it('throws inside script and style elements', () => {
    expect(
      () =>
        html`<script>
          ${'x'};
        </script>`,
    ).toThrow(TypeError);
    expect(
      () =>
        html`<style>
          ${'x'}
        </style>`,
    ).toThrow(TypeError);
  });
});

describe('render()', () => {
  it('replaces the target content', () => {
    const host = document.createElement('div');
    render(host, html`<p>one</p>`);
    render(host, html`<p>two</p>`);
    expect(host.textContent).toBe('two');
  });
});
