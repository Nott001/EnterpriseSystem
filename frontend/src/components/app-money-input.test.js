import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { html } from '../core/html.js';
import { stubAttachInternals } from './test-support.js';
import './app-form-field.js';
import './app-money-input.js';

/** @type {ReturnType<typeof stubAttachInternals>} */
let stub;

/** @returns {{ el: any, input: HTMLInputElement }} */
function mount(attrs = {}) {
  const el = document.createElement('app-money-input');
  el.setAttribute('name', 'amount');
  for (const [k, v] of Object.entries(attrs)) el.setAttribute(k, v);
  const form = document.createElement('form');
  form.append(el);
  document.body.append(form);
  return { el, input: /** @type {HTMLInputElement} */ (el.querySelector('input')) };
}

/** @param {HTMLInputElement} input @param {string} text */
function type(input, text) {
  input.focus();
  input.value = text;
  input.dispatchEvent(new Event('input', { bubbles: true }));
}

/** @param {HTMLInputElement} input */
function blur(input) {
  input.dispatchEvent(new FocusEvent('blur'));
  input.dispatchEvent(new Event('change', { bubbles: true }));
}

const enter = () => new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true });

describe('<app-money-input>', () => {
  beforeEach(() => {
    document.body.replaceChildren();
    stub = stubAttachInternals();
  });
  afterEach(() => {
    stub.restore();
  });

  it('is form-associated', () => {
    expect(/** @type {any} */ (customElements.get('app-money-input')).formAssociated).toBe(true);
  });

  it('renders a decimal text input styled for money', () => {
    const { input } = mount();
    expect(input.type).toBe('text');
    expect(input.getAttribute('inputmode')).toBe('decimal');
    expect(input.classList.contains('input')).toBe(true);
    expect(input.classList.contains('input--money')).toBe(true);
    expect(input.hasAttribute('name')).toBe(false);
  });

  it("parses '₱ 1,234.5' on blur into 123450 centavos and reformats the text", () => {
    const { el, input } = mount();
    const onChange = vi.fn();
    el.addEventListener('change', onChange);
    type(input, '₱ 1,234.5');
    blur(input);
    expect(el.value).toBe(123450);
    expect(input.value).toBe('1,234.50');
    expect(onChange).toHaveBeenCalledTimes(1);
    expect(onChange.mock.calls[0][0].detail).toEqual({ centavos: 123450 });
  });

  it('commits on Enter', () => {
    const { el, input } = mount();
    type(input, '12');
    const event = enter();
    input.dispatchEvent(event);
    expect(el.value).toBe(1200);
    expect(input.value).toBe('12.00');
    expect(event.defaultPrevented).toBe(false);
  });

  it('submits the centavos as the form value', () => {
    const { input } = mount();
    type(input, '1,234.50');
    blur(input);
    const internals = stub.created.at(-1);
    expect(internals?.formValue).toBe('123450');
    expect(internals?.validity.valid).toBe(true);
  });

  it('keeps invalid text, shows the reason and leaves the value unchanged', () => {
    const { el, input } = mount({ value: '500' });
    const onChange = vi.fn();
    el.addEventListener('change', onChange);
    type(input, '1.234,50');
    blur(input);
    expect(input.value).toBe('1.234,50');
    expect(el.value).toBe(500);
    expect(input.getAttribute('aria-invalid')).toBe('true');
    expect(input.classList.contains('is-invalid')).toBe(true);
    const error = el.querySelector('.field__error');
    expect(error?.hidden).toBe(false);
    expect(error?.textContent).toContain('Enter an amount like 1,234.50.');
    expect(input.getAttribute('aria-describedby')).toContain(error?.id);
    expect(el.validationMessage).toBe('Enter an amount like 1,234.50.');
    expect(onChange).not.toHaveBeenCalled();
  });

  it('blocks form submission on Enter when the text is invalid', () => {
    const { input } = mount();
    type(input, '0.005');
    const event = enter();
    input.dispatchEvent(event);
    expect(event.defaultPrevented).toBe(true);
    expect(input.getAttribute('aria-invalid')).toBe('true');
  });

  it('clears the error once the text is valid again', () => {
    const { el, input } = mount();
    type(input, 'abc');
    blur(input);
    type(input, '5');
    blur(input);
    expect(input.hasAttribute('aria-invalid')).toBe(false);
    expect(el.querySelector('.field__error')?.hidden).toBe(true);
    expect(el.value).toBe(500);
  });

  it('formats the initial value attribute and the value property', () => {
    const { el, input } = mount({ value: '123450' });
    expect(input.value).toBe('1,234.50');
    expect(el.value).toBe(123450);
    el.value = 5;
    expect(input.value).toBe('0.05');
    el.value = null;
    expect(input.value).toBe('');
  });

  it('requires an amount when required', () => {
    const { el, input } = mount({ required: '' });
    type(input, '');
    blur(input);
    expect(el.value).toBeNull();
    expect(el.querySelector('.field__error')?.textContent).toContain('Enter an amount.');
    expect(input.required).toBe(true);
  });

  it('allows an empty optional amount', () => {
    const { el, input } = mount({ value: '100' });
    const onChange = vi.fn();
    el.addEventListener('change', onChange);
    type(input, '  ');
    blur(input);
    expect(el.value).toBeNull();
    expect(input.hasAttribute('aria-invalid')).toBe(false);
    expect(stub.created.at(-1)?.formValue).toBeNull();
    expect(onChange.mock.calls[0][0].detail).toEqual({ centavos: null });
  });

  it('enforces min and max in centavos', () => {
    const { el, input } = mount({ min: '100', max: '10000' });
    type(input, '0.50');
    blur(input);
    expect(el.querySelector('.field__error')?.textContent).toContain('Enter at least ₱1.00.');
    type(input, '100.01');
    blur(input);
    expect(el.querySelector('.field__error')?.textContent).toContain('Enter at most ₱100.00.');
    type(input, '100');
    blur(input);
    expect(el.value).toBe(10000);
  });

  it('does not leak the inner native change event', () => {
    const { el, input } = mount();
    const events = [];
    el.addEventListener('change', (e) => events.push(e));
    type(input, '1');
    blur(input);
    expect(events).toHaveLength(1);
    expect(events[0]).toBeInstanceOf(CustomEvent);
  });

  it('emits change only when the value changes', () => {
    const { el, input } = mount({ value: '100' });
    const onChange = vi.fn();
    el.addEventListener('change', onChange);
    type(input, '1.00');
    blur(input);
    expect(onChange).not.toHaveBeenCalled();
  });

  it('reports parse errors through an enclosing <app-form-field>', async () => {
    document.body.append(
      html`<app-form-field label="Basic rate"><app-money-input name="rate"></app-money-input></app-form-field>`,
    );
    await Promise.resolve();
    const field = document.querySelector('app-form-field');
    const input = /** @type {HTMLInputElement} */ (field?.querySelector('input'));
    type(input, '--5');
    blur(input);
    expect(field?.getAttribute('error')).toBe('Enter an amount like 1,234.50.');
    expect(field?.querySelectorAll('.field__error')).toHaveLength(1);
    type(input, '5');
    blur(input);
    expect(field?.hasAttribute('error')).toBe(false);
  });
});
