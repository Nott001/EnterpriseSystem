import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { html } from '../core/html.js';
import { bindForm } from '../core/forms.js';
import { stubAttachInternals } from './test-support.js';
import './app-form-field.js';
import './app-money-input.js';

/** @returns {any} */
function mount(fragment) {
  const form = document.createElement('form');
  form.append(fragment);
  document.body.append(form);
  return form.querySelector('app-form-field');
}

describe('<app-form-field>', () => {
  beforeEach(() => {
    document.body.replaceChildren();
  });

  it('labels its control, generating an id when missing', () => {
    const field = mount(html`<app-form-field label="Email"><input name="email" type="email" /></app-form-field>`);
    const label = field.querySelector('label.field__label');
    const input = field.querySelector('input');
    expect(input.id).toBeTruthy();
    expect(label.getAttribute('for')).toBe(input.id);
    expect(label.textContent).toContain('Email');
    expect(field.classList.contains('field')).toBe(true);
  });

  it('keeps an existing control id', () => {
    const field = mount(html`<app-form-field label="Email"><input id="email-x" name="email" /></app-form-field>`);
    expect(field.querySelector('label').getAttribute('for')).toBe('email-x');
  });

  it('marks required fields visually and for screen readers', () => {
    const field = mount(html`<app-form-field label="Name" required><input name="name" /></app-form-field>`);
    const req = field.querySelector('.field__label .req');
    expect(req?.textContent).toBe('*');
    expect(req?.getAttribute('aria-hidden')).toBe('true');
    expect(field.querySelector('.field__label .visually-hidden')?.textContent?.trim()).toBe('required');
    expect(field.querySelector('input').required).toBe(true);
  });

  it('links the hint with aria-describedby', () => {
    const field = mount(html`<app-form-field label="TIN" hint="9 to 12 digits."><input name="tin" /></app-form-field>`);
    const hint = field.querySelector('.field__hint');
    expect(hint.textContent).toBe('9 to 12 digits.');
    expect(field.querySelector('input').getAttribute('aria-describedby')).toBe(hint.id);
  });

  it('shows an error linked with the hint and marks the control invalid', () => {
    const field = mount(
      html`<app-form-field label="TIN" hint="9 to 12 digits." error="Enter digits only."
        ><input name="tin"
      /></app-form-field>`,
    );
    const input = field.querySelector('input');
    const hint = field.querySelector('.field__hint');
    const error = field.querySelector('.field__error');
    expect(error.hidden).toBe(false);
    expect(error.querySelector('.field__error-text').textContent).toBe('Enter digits only.');
    expect(error.querySelector('svg use')?.getAttribute('href')).toBe('/icons.svg#i-alert');
    expect(input.getAttribute('aria-invalid')).toBe('true');
    expect(input.classList.contains('is-invalid')).toBe(true);
    expect(input.getAttribute('aria-describedby')?.split(' ')).toEqual([hint.id, error.id]);
  });

  it('clears the error when the attribute is removed', () => {
    const field = mount(html`<app-form-field label="TIN" error="Bad."><input name="tin" /></app-form-field>`);
    field.removeAttribute('error');
    const input = field.querySelector('input');
    expect(field.querySelector('.field__error').hidden).toBe(true);
    expect(input.hasAttribute('aria-invalid')).toBe(false);
    expect(input.classList.contains('is-invalid')).toBe(false);
    expect(input.hasAttribute('aria-describedby')).toBe(false);
  });

  it('wraps long error text (Review Focus 5)', () => {
    const field = mount(html`<app-form-field label="X" error="${'C'.repeat(60)}"><input name="x" /></app-form-field>`);
    expect(field.querySelector('.field__error-text').classList.contains('wrap-anywhere')).toBe(true);
  });

  it('gives forms.js one .field__error to write server errors into', () => {
    const field = mount(html`<app-form-field label="Email" hint="Work email."><input name="email" /></app-form-field>`);
    const binding = bindForm(field.closest('form'), { onSubmit: () => {}, guard: false });
    binding.setErrors({ email: 'This email is already in use.' });
    const errors = field.querySelectorAll('.field__error');
    expect(errors).toHaveLength(1);
    expect(errors[0].hidden).toBe(false);
    expect(errors[0].textContent).toContain('This email is already in use.');
    expect(field.querySelector('input').getAttribute('aria-describedby')).toContain(errors[0].id);
    binding.destroy();
  });

  describe('with <app-money-input>', () => {
    /** @type {ReturnType<typeof stubAttachInternals>} */
    let stub;
    beforeEach(() => {
      stub = stubAttachInternals();
    });
    afterEach(() => stub.restore());

    it('labels the inner text input', async () => {
      const field = mount(
        html`<app-form-field label="Basic rate" hint="Per month." required
          ><app-money-input name="rate"></app-money-input
        ></app-form-field>`,
      );
      await Promise.resolve();
      const input = field.querySelector('app-money-input input');
      expect(field.querySelector('label').getAttribute('for')).toBe(input.id);
      expect(input.getAttribute('aria-describedby')).toContain(field.querySelector('.field__hint').id);
      expect(input.required).toBe(true);
    });
  });
});
