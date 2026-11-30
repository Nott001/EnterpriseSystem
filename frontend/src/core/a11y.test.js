import { afterEach, describe, expect, it } from 'vitest';
import { announce, focusFirst, trapFocus } from './a11y.js';

/**
 * @param {Element} target
 * @param {boolean} [shiftKey]
 */
function pressTab(target, shiftKey = false) {
  const event = new KeyboardEvent('keydown', { key: 'Tab', shiftKey, bubbles: true, cancelable: true });
  target.dispatchEvent(event);
  return event;
}

afterEach(() => {
  document.body.replaceChildren();
});

describe('announce', () => {
  it('writes every message into one visually hidden live region', () => {
    announce('Saved');
    announce('Deleted');
    const regions = document.querySelectorAll('[aria-live]');
    expect(regions).toHaveLength(1);
    const region = /** @type {HTMLElement} */ (regions[0]);
    expect(region.classList.contains('visually-hidden')).toBe(true);
    expect(region.getAttribute('aria-live')).toBe('polite');
    expect(region.getAttribute('aria-atomic')).toBe('true');
    expect(region.textContent?.trim()).toBe('Deleted');
  });

  it('switches politeness when asked', () => {
    announce('Connection lost', 'assertive');
    expect(document.querySelector('[aria-live]')?.getAttribute('aria-live')).toBe('assertive');
  });

  it('changes the text when the same message repeats, so it is announced again', () => {
    announce('Item added');
    const region = /** @type {HTMLElement} */ (document.querySelector('[aria-live]'));
    const first = region.textContent;
    announce('Item added');
    expect(region.textContent).not.toBe(first);
    expect(region.textContent?.trim()).toBe('Item added');
  });

  it('recreates the region if it was removed from the page', () => {
    announce('One');
    document.body.replaceChildren();
    announce('Two');
    expect(document.querySelector('[aria-live]')?.textContent?.trim()).toBe('Two');
  });
});

describe('trapFocus', () => {
  function setup() {
    const outside = document.createElement('button');
    outside.textContent = 'Outside';
    const dialog = document.createElement('div');
    const first = document.createElement('button');
    first.textContent = 'First';
    const disabled = document.createElement('button');
    disabled.disabled = true;
    const hiddenInput = document.createElement('input');
    hiddenInput.type = 'hidden';
    const last = document.createElement('a');
    last.href = '/somewhere';
    last.textContent = 'Last';
    dialog.append(first, disabled, hiddenInput, last);
    document.body.append(outside, dialog);
    return { outside, dialog, first, last };
  }

  it('cycles Tab from the last element to the first and Shift+Tab back', () => {
    const { dialog, first, last } = setup();
    const release = trapFocus(dialog);
    last.focus();
    const forward = pressTab(last);
    expect(forward.defaultPrevented).toBe(true);
    expect(document.activeElement).toBe(first);
    const backward = pressTab(first, true);
    expect(backward.defaultPrevented).toBe(true);
    expect(document.activeElement).toBe(last);
    release();
  });

  it('leaves Tab alone between inner elements', () => {
    const { dialog, first } = setup();
    const release = trapFocus(dialog);
    first.focus();
    expect(pressTab(first).defaultPrevented).toBe(false);
    release();
  });

  it('release stops trapping and restores the previously focused element', () => {
    const { outside, dialog, last } = setup();
    outside.focus();
    const release = trapFocus(dialog);
    last.focus();
    release();
    expect(document.activeElement).toBe(outside);
    last.focus();
    expect(pressTab(last).defaultPrevented).toBe(false);
  });
});

describe('focusFirst', () => {
  it('focuses the first focusable element', () => {
    const box = document.createElement('div');
    const input = document.createElement('input');
    box.append(document.createElement('p'), input);
    document.body.append(box);
    expect(focusFirst(box)).toBe(input);
    expect(document.activeElement).toBe(input);
  });

  it('focuses the container itself when it has nothing focusable', () => {
    const box = document.createElement('div');
    document.body.append(box);
    expect(focusFirst(box)).toBe(box);
    expect(box.getAttribute('tabindex')).toBe('-1');
    expect(document.activeElement).toBe(box);
  });
});
