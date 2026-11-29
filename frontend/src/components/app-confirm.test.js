import { beforeEach, describe, expect, it } from 'vitest';
import { confirm } from './app-confirm.js';

const esc = () => new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true });

function buttons() {
  const foot = document.querySelector('app-modal .modal__foot');
  return /** @type {HTMLButtonElement[]} */ (Array.from(foot?.querySelectorAll('button') ?? []));
}

describe('confirm()', () => {
  beforeEach(() => {
    document.body.replaceChildren();
  });

  it('shows the title, body and labels in a small modal', () => {
    confirm({ title: 'Void this sale?', body: 'It will be reversed.', confirmLabel: 'Void sale' });
    const modal = document.querySelector('app-modal');
    expect(modal?.getAttribute('size')).toBe('sm');
    expect(modal?.querySelector('.modal__title')?.textContent).toBe('Void this sale?');
    expect(modal?.querySelector('.modal__body')?.textContent).toContain('It will be reversed.');
    expect(buttons().map((b) => b.textContent?.trim())).toEqual(['Cancel', 'Void sale']);
  });

  it('resolves true when confirmed and removes the modal', async () => {
    const result = confirm({ title: 'Save?', body: 'Save the changes.', confirmLabel: 'Save' });
    buttons()[1].click();
    await expect(result).resolves.toBe(true);
    expect(document.querySelector('app-modal')).toBeNull();
  });

  it('resolves false on Cancel', async () => {
    const result = confirm({ title: 'Save?', body: 'x', confirmLabel: 'Save' });
    buttons()[0].click();
    await expect(result).resolves.toBe(false);
  });

  it('resolves false on Esc', async () => {
    const result = confirm({ title: 'Save?', body: 'x', confirmLabel: 'Save' });
    document.querySelector('app-modal dialog')?.dispatchEvent(esc());
    await expect(result).resolves.toBe(false);
    expect(document.querySelector('app-modal')).toBeNull();
  });

  it('starts on Cancel and uses a danger button when danger is set', () => {
    confirm({ title: 'Delete?', body: 'x', confirmLabel: 'Delete employee', danger: true });
    const [cancel, ok] = buttons();
    expect(document.activeElement).toBe(cancel);
    expect(ok.classList.contains('btn--danger')).toBe(true);
  });

  it('starts on the confirm button otherwise', () => {
    confirm({ title: 'Save?', body: 'x', confirmLabel: 'Save', cancelLabel: 'Keep editing' });
    const [cancel, ok] = buttons();
    expect(cancel.textContent?.trim()).toBe('Keep editing');
    expect(document.activeElement).toBe(ok);
    expect(ok.classList.contains('btn--primary')).toBe(true);
  });

  it('returns focus to the element focused before it opened', async () => {
    const opener = document.createElement('button');
    document.body.append(opener);
    opener.focus();
    const result = confirm({ title: 'Save?', body: 'x', confirmLabel: 'Save' });
    buttons()[0].click();
    await result;
    expect(document.activeElement).toBe(opener);
  });

  it('renders text as text, never markup', () => {
    confirm({ title: '<b>x</b>', body: '<img src=x onerror=alert(1)>', confirmLabel: 'OK' });
    expect(document.querySelector('app-modal img, app-modal b')).toBeNull();
  });
});
