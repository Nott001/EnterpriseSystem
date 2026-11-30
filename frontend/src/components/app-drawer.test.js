import { beforeEach, describe, expect, it } from 'vitest';
import { html } from '../core/html.js';
import './app-drawer.js';

function mount() {
  document.body.append(
    html`<div>
      <button type="button" id="opener">Open</button>
      <app-drawer heading="Audit entry">
        <p>Body text</p>
        <button type="button" id="inner">Inner</button>
      </app-drawer>
    </div>`,
  );
  return {
    drawer: /** @type {any} */ (document.querySelector('app-drawer')),
    opener: /** @type {HTMLButtonElement} */ (document.getElementById('opener')),
  };
}

const esc = () => new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true });

describe('<app-drawer>', () => {
  beforeEach(() => {
    document.body.replaceChildren();
  });

  it('is a native dialog labelled by its heading', () => {
    const { drawer } = mount();
    const dialog = drawer.querySelector('dialog');
    const title = drawer.querySelector('h2');
    expect(dialog.classList.contains('drawer')).toBe(true);
    expect(title.textContent).toBe('Audit entry');
    expect(dialog.getAttribute('aria-labelledby')).toBe(title.id);
    expect(drawer.querySelector('.drawer__body p')?.textContent).toBe('Body text');
  });

  it('moves focus in on open and back to the opener on close', () => {
    const { drawer, opener } = mount();
    opener.focus();
    drawer.open();
    expect(drawer.isOpen).toBe(true);
    expect(drawer.contains(document.activeElement)).toBe(true);
    drawer.close();
    expect(drawer.isOpen).toBe(false);
    expect(document.activeElement).toBe(opener);
  });

  it('focuses the heading when the body has no control yet', () => {
    const { drawer, opener } = mount();
    drawer.body.replaceChildren(html`<p>Loading…</p>`);
    opener.focus();
    drawer.open();
    expect(document.activeElement).toBe(drawer.querySelector('h2'));
  });

  it('closes on Escape and emits app-drawer-close', () => {
    const { drawer, opener } = mount();
    let closed = 0;
    drawer.addEventListener('app-drawer-close', () => closed++);
    opener.focus();
    drawer.open();
    drawer.querySelector('dialog').dispatchEvent(esc());
    expect(drawer.isOpen).toBe(false);
    expect(closed).toBe(1);
    expect(document.activeElement).toBe(opener);
  });

  it('closes from its Close button', () => {
    const { drawer } = mount();
    drawer.open();
    /** @type {HTMLButtonElement} */ (drawer.querySelector('[data-drawer-close]')).click();
    expect(drawer.isOpen).toBe(false);
  });
});
