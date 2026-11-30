import { beforeEach, describe, expect, it, vi } from 'vitest';
import { html } from '../core/html.js';
import './app-modal.js';

/** @returns {{ modal: any, opener: HTMLButtonElement }} */
function mount(heading = 'Void this sale?', attrs = '') {
  const fragment = html`<div>
    <button type="button" id="opener">Open</button>
    <app-modal heading="${heading}" size="${attrs}">
      <p>Sale will be reversed.</p>
      <label>PIN <input name="pin" /></label>
      <div slot="footer"><button type="button" class="btn" id="keep">Keep sale</button></div>
    </app-modal>
  </div>`;
  document.body.append(fragment);
  return {
    modal: document.querySelector('app-modal'),
    opener: /** @type {HTMLButtonElement} */ (document.getElementById('opener')),
  };
}

const esc = () => new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true });

describe('<app-modal>', () => {
  beforeEach(() => {
    document.body.replaceChildren();
  });

  it('wraps a native dialog labelled by its heading', () => {
    const { modal } = mount();
    const dialog = modal.querySelector('dialog');
    const title = modal.querySelector('.modal__title');
    expect(dialog).not.toBeNull();
    expect(title?.tagName).toBe('H2');
    expect(title?.textContent).toBe('Void this sale?');
    expect(title?.id).toBeTruthy();
    expect(dialog.getAttribute('aria-labelledby')).toBe(title.id);
  });

  it('moves its content into the body and slot="footer" children into the footer', () => {
    const { modal } = mount();
    expect(modal.querySelector('.modal__body p')?.textContent).toBe('Sale will be reversed.');
    expect(modal.querySelector('.modal__foot #keep')).not.toBeNull();
    expect(modal.querySelector('.modal__body #keep')).toBeNull();
  });

  it('applies the size class, md by default', () => {
    const { modal } = mount('T', '');
    expect(modal.querySelector('dialog').classList.contains('modal--md')).toBe(true);
    modal.setAttribute('size', 'lg');
    expect(modal.querySelector('dialog').classList.contains('modal--lg')).toBe(true);
    expect(modal.querySelector('dialog').classList.contains('modal--md')).toBe(false);
  });

  it('updates the title when the heading attribute changes', () => {
    const { modal } = mount();
    modal.setAttribute('heading', 'Delete employee?');
    expect(modal.querySelector('.modal__title').textContent).toBe('Delete employee?');
  });

  it('open() shows the dialog modally and focuses the first field in the body', () => {
    const { modal } = mount();
    modal.open();
    expect(modal.querySelector('dialog').open).toBe(true);
    expect(modal.isOpen).toBe(true);
    expect(document.activeElement).toBe(modal.querySelector('input[name="pin"]'));
  });

  it('focuses an [autofocus] element first', () => {
    const { modal } = mount();
    modal.querySelector('#keep').setAttribute('autofocus', '');
    modal.open();
    expect(document.activeElement).toBe(modal.querySelector('#keep'));
  });

  it('closes on Esc and returns focus to the opener', () => {
    const { modal, opener } = mount();
    opener.focus();
    modal.open();
    const onClose = vi.fn();
    modal.addEventListener('app-modal-close', onClose);
    modal.querySelector('dialog').dispatchEvent(esc());
    expect(modal.querySelector('dialog').open).toBe(false);
    expect(document.activeElement).toBe(opener);
    expect(onClose).toHaveBeenCalledTimes(1);
    expect(onClose.mock.calls[0][0].detail).toEqual({ returnValue: 'cancel' });
  });

  it('closes on the native cancel event (Esc, back gesture)', () => {
    const { modal } = mount();
    modal.open();
    modal.querySelector('dialog').dispatchEvent(new Event('cancel', { cancelable: true }));
    expect(modal.querySelector('dialog').open).toBe(false);
  });

  it('close(returnValue) emits app-modal-close with that value', () => {
    const { modal, opener } = mount();
    opener.focus();
    modal.open();
    const onClose = vi.fn();
    modal.addEventListener('app-modal-close', onClose);
    modal.close('confirm');
    expect(onClose.mock.calls[0][0].detail).toEqual({ returnValue: 'confirm' });
    expect(document.activeElement).toBe(opener);
  });

  it('has a Close button in the header', () => {
    const { modal } = mount();
    modal.open();
    const button = modal.querySelector('.modal__head button');
    expect(button.getAttribute('aria-label')).toBe('Close');
    button.click();
    expect(modal.querySelector('dialog').open).toBe(false);
  });

  it('keeps its content when moved in the DOM', () => {
    const { modal } = mount();
    document.body.append(modal);
    expect(modal.querySelectorAll('dialog')).toHaveLength(1);
    expect(modal.querySelector('.modal__body p')).not.toBeNull();
  });

  it('wraps a 60-character unbroken heading (Review Focus 5)', () => {
    const { modal } = mount('B'.repeat(60));
    expect(modal.querySelector('.modal__title').classList.contains('wrap-anywhere')).toBe(true);
  });
});
