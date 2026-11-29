import { beforeEach, describe, expect, it, vi } from 'vitest';
import { html } from '../core/html.js';
import './app-tabs.js';

/** @returns {any} */
function mount(selected = '') {
  document.body.append(
    html`<app-tabs label="Account sections" selected="${selected}">
      <section data-tab="Profile"><p>Profile panel</p></section>
      <section data-tab="Security"><p>Security panel</p></section>
      <section data-tab="Preferences"><p>Preferences panel</p></section>
    </app-tabs>`,
  );
  return document.querySelector('app-tabs');
}

/** @param {Element} el */
const tabs = (el) => /** @type {HTMLButtonElement[]} */ (Array.from(el.querySelectorAll('[role="tab"]')));
/** @param {Element} el */
const panels = (el) => /** @type {HTMLElement[]} */ (Array.from(el.querySelectorAll('[role="tabpanel"]')));
const key = (k) => new KeyboardEvent('keydown', { key: k, bubbles: true, cancelable: true });

describe('<app-tabs>', () => {
  beforeEach(() => {
    document.body.replaceChildren();
  });

  it('builds a labelled tablist with tabs wired to panels', () => {
    const el = mount();
    const list = el.querySelector('[role="tablist"]');
    expect(list.getAttribute('aria-label')).toBe('Account sections');
    expect(tabs(el).map((t) => t.textContent?.trim())).toEqual(['Profile', 'Security', 'Preferences']);
    tabs(el).forEach((tab, i) => {
      const panel = panels(el)[i];
      expect(tab.getAttribute('aria-controls')).toBe(panel.id);
      expect(panel.getAttribute('aria-labelledby')).toBe(tab.id);
      expect(tab.getAttribute('type')).toBe('button');
    });
  });

  it('selects the first tab by default with a roving tabindex', () => {
    const el = mount();
    expect(tabs(el).map((t) => t.getAttribute('aria-selected'))).toEqual(['true', 'false', 'false']);
    expect(tabs(el).map((t) => t.tabIndex)).toEqual([0, -1, -1]);
    expect(panels(el).map((p) => p.hidden)).toEqual([false, true, true]);
    expect(panels(el)[0].tabIndex).toBe(0);
  });

  it('honours the selected attribute', () => {
    const el = mount('2');
    expect(tabs(el)[2].getAttribute('aria-selected')).toBe('true');
    expect(el.selectedIndex).toBe(2);
  });

  it('moves focus with the arrow keys without activating (manual activation)', () => {
    const el = mount();
    tabs(el)[0].focus();
    tabs(el)[0].dispatchEvent(key('ArrowRight'));
    expect(document.activeElement).toBe(tabs(el)[1]);
    expect(tabs(el)[0].getAttribute('aria-selected')).toBe('true');
    tabs(el)[1].dispatchEvent(key('ArrowRight'));
    tabs(el)[2].dispatchEvent(key('ArrowRight'));
    expect(document.activeElement).toBe(tabs(el)[0]);
    tabs(el)[0].dispatchEvent(key('ArrowLeft'));
    expect(document.activeElement).toBe(tabs(el)[2]);
  });

  it('jumps to the first and last tab with Home and End', () => {
    const el = mount();
    tabs(el)[1].focus();
    tabs(el)[1].dispatchEvent(key('End'));
    expect(document.activeElement).toBe(tabs(el)[2]);
    tabs(el)[2].dispatchEvent(key('Home'));
    expect(document.activeElement).toBe(tabs(el)[0]);
  });

  it('activates the focused tab with Enter or Space and emits app-tab-change', () => {
    const el = mount();
    const onChange = vi.fn();
    el.addEventListener('app-tab-change', onChange);
    tabs(el)[0].focus();
    tabs(el)[0].dispatchEvent(key('ArrowRight'));
    const enter = key('Enter');
    tabs(el)[1].dispatchEvent(enter);
    expect(enter.defaultPrevented).toBe(true);
    expect(tabs(el)[1].getAttribute('aria-selected')).toBe('true');
    expect(tabs(el).map((t) => t.tabIndex)).toEqual([-1, 0, -1]);
    expect(panels(el).map((p) => p.hidden)).toEqual([true, false, true]);
    expect(onChange.mock.calls[0][0].detail).toEqual({ index: 1, label: 'Security' });
    tabs(el)[1].dispatchEvent(key('ArrowRight'));
    tabs(el)[2].dispatchEvent(key(' '));
    expect(el.selectedIndex).toBe(2);
  });

  it('activates on click and does not emit twice for the selected tab', () => {
    const el = mount();
    const onChange = vi.fn();
    el.addEventListener('app-tab-change', onChange);
    tabs(el)[2].click();
    tabs(el)[2].click();
    expect(onChange).toHaveBeenCalledTimes(1);
    expect(el.selectedIndex).toBe(2);
  });

  it('renders tab labels as text', () => {
    document.body.append(html`<app-tabs label="X"><section data-tab="<b>bold</b>">x</section></app-tabs>`);
    const el = document.querySelector('app-tabs');
    expect(el?.querySelector('[role="tab"] b')).toBeNull();
    expect(el?.querySelector('[role="tab"]')?.textContent?.trim()).toBe('<b>bold</b>');
  });

  it('keeps its tabs when moved in the DOM', () => {
    const el = mount();
    document.body.append(el);
    expect(el.querySelectorAll('[role="tablist"]')).toHaveLength(1);
    expect(tabs(el)).toHaveLength(3);
  });
});
