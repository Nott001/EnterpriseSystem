import { afterEach, describe, expect, it, vi } from 'vitest';
import { bindForm } from './forms.js';
import { ApiError } from './errors.js';
import { BEFORE_NAVIGATE, emit } from './events.js';
import { html, render } from './html.js';

/** @type {Array<{ destroy(): void }>} */
let bindings = [];

function makeForm() {
  const host = document.createElement('div');
  document.body.replaceChildren(host);
  render(
    host,
    html`<form>
      <label class="field"
        ><span class="field__label">Name</span><input class="input" name="name" id="f-name" value="Ana" /><span
          class="field__hint"
          id="f-name-hint"
          >As on ID</span
        ></label
      >
      <label class="field"
        ><span class="field__label">TIN</span><input class="input" name="tin" aria-describedby="tin-hint" /><span
          id="tin-hint"
          class="field__hint"
          >9 or 12 digits</span
        ><span class="field__error" hidden></span
      ></label>
      <div class="field">
        <span class="field__label">Item quantity</span><input class="input" name="items[0][qty]" />
      </div>
      <label class="field"><span class="field__label">Tags</span><input name="tag" value="a" /></label>
      <input name="tag" value="b" />
      <input type="checkbox" name="active" value="1" />
      <button type="submit">Save</button>
    </form>`,
  );
  return /** @type {HTMLFormElement} */ (host.querySelector('form'));
}

/** @param {HTMLFormElement} form @param {Parameters<typeof bindForm>[1]} options */
function bind(form, options) {
  const binding = bindForm(form, options);
  bindings.push(binding);
  return binding;
}

/** @param {HTMLFormElement} form */
function submit(form) {
  const event = new Event('submit', { bubbles: true, cancelable: true });
  form.dispatchEvent(event);
  return event;
}

/** @param {Element} el */
function edit(el) {
  el.dispatchEvent(new Event('input', { bubbles: true }));
}

/** @param {Element} field */
function describedErrorText(field) {
  const ids = (field.getAttribute('aria-describedby') ?? '').split(/\s+/).filter(Boolean);
  return ids
    .map((id) => document.getElementById(id))
    .filter((el) => el?.classList.contains('field__error'))
    .map((el) => el?.textContent?.trim())
    .join('|');
}

afterEach(() => {
  vi.unstubAllGlobals();
  for (const b of bindings) b.destroy();
  bindings = [];
  document.body.replaceChildren();
});

describe('bindForm', () => {
  it('reads values, collecting repeated names into arrays', () => {
    const form = makeForm();
    const binding = bind(form, { onSubmit: vi.fn() });
    expect(binding.values()).toEqual({ name: 'Ana', tin: '', 'items[0][qty]': '', tag: ['a', 'b'] });
  });

  it('maps server errors to fields with aria-invalid and aria-describedby, keeping existing hints', () => {
    const form = makeForm();
    const binding = bind(form, { onSubmit: vi.fn() });
    binding.setErrors({ tin: ['TIN must be 9 or 12 digits.'], name: 'Required.' });
    const tin = /** @type {HTMLInputElement} */ (form.elements.namedItem('tin'));
    const name = /** @type {HTMLInputElement} */ (form.elements.namedItem('name'));
    expect(tin.getAttribute('aria-invalid')).toBe('true');
    expect(tin.classList.contains('is-invalid')).toBe(true);
    expect(tin.getAttribute('aria-describedby')?.split(' ')).toContain('tin-hint');
    expect(describedErrorText(tin)).toBe('TIN must be 9 or 12 digits.');
    const tinError = /** @type {HTMLElement} */ (form.querySelector('.field__error'));
    expect(tinError.hidden).toBe(false);
    expect(name.getAttribute('aria-invalid')).toBe('true');
    expect(describedErrorText(name)).toBe('Required.');
  });

  it('maps dotted server keys to bracketed field names', () => {
    const form = makeForm();
    const binding = bind(form, { onSubmit: vi.fn() });
    binding.setErrors({ 'items.0.qty': ['Must be at least 1.'] });
    const qty = /** @type {HTMLInputElement} */ (form.elements.namedItem('items[0][qty]'));
    expect(qty.getAttribute('aria-invalid')).toBe('true');
    expect(describedErrorText(qty)).toBe('Must be at least 1.');
  });

  it('focuses the first invalid field in form order', () => {
    const form = makeForm();
    const binding = bind(form, { onSubmit: vi.fn() });
    binding.setErrors({ tin: ['Bad.'], name: ['Required.'] });
    expect(document.activeElement).toBe(form.elements.namedItem('name'));
  });

  it('returns server error keys that match no field', () => {
    const form = makeForm();
    const binding = bind(form, { onSubmit: vi.fn() });
    expect(binding.setErrors({ name: ['Required.'], unknown_thing: ['Oops.'] })).toEqual(['unknown_thing']);
  });

  it('clearErrors removes the invalid state and only the error link', () => {
    const form = makeForm();
    const binding = bind(form, { onSubmit: vi.fn() });
    binding.setErrors({ tin: ['Bad.'], name: ['Required.'] });
    binding.clearErrors();
    const tin = /** @type {HTMLInputElement} */ (form.elements.namedItem('tin'));
    const name = /** @type {HTMLInputElement} */ (form.elements.namedItem('name'));
    expect(tin.hasAttribute('aria-invalid')).toBe(false);
    expect(tin.classList.contains('is-invalid')).toBe(false);
    expect(tin.getAttribute('aria-describedby')).toBe('tin-hint');
    expect(name.hasAttribute('aria-describedby')).toBe(false);
    expect(/** @type {HTMLElement} */ (form.querySelector('.field__error')).hidden).toBe(true);
  });

  it('submits values, marks clean on success, and maps an ApiError to fields', async () => {
    const form = makeForm();
    const onSubmit = vi
      .fn()
      .mockRejectedValueOnce(
        new ApiError({ status: 422, code: 'VALIDATION_FAILED', title: 'Invalid.', errors: { tin: ['Bad TIN.'] } }),
      )
      .mockResolvedValueOnce(undefined);
    bind(form, { onSubmit });
    const tin = /** @type {HTMLInputElement} */ (form.elements.namedItem('tin'));

    const event = submit(form);
    expect(event.defaultPrevented).toBe(true);
    await vi.waitFor(() => expect(tin.getAttribute('aria-invalid')).toBe('true'));
    expect(onSubmit.mock.calls[0][0]).toMatchObject({ name: 'Ana' });

    submit(form);
    await vi.waitFor(() => expect(onSubmit).toHaveBeenCalledTimes(2));
    await vi.waitFor(() => expect(tin.hasAttribute('aria-invalid')).toBe(false));
  });

  it('ignores a second submit while the first is still running', async () => {
    const form = makeForm();
    /** @type {(value?: unknown) => void} */
    let finish = () => {};
    const onSubmit = vi.fn(() => new Promise((resolve) => (finish = resolve)));
    bind(form, { onSubmit });
    submit(form);
    submit(form);
    expect(onSubmit).toHaveBeenCalledTimes(1);
    expect(form.getAttribute('aria-busy')).toBe('true');
    finish();
    await vi.waitFor(() => expect(form.hasAttribute('aria-busy')).toBe(false));
  });

  it('dirty guard: warns on unload after an edit and not after markClean()', () => {
    const form = makeForm();
    const binding = bind(form, { onSubmit: vi.fn() });

    const before = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(before);
    expect(before.defaultPrevented).toBe(false);

    edit(/** @type {Element} */ (form.elements.namedItem('name')));
    const dirty = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(dirty);
    expect(dirty.defaultPrevented).toBe(true);

    binding.markClean();
    const clean = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(clean);
    expect(clean.defaultPrevented).toBe(false);
  });

  it('dirty guard: asks before a route change and cancels it if the user stays', () => {
    const form = makeForm();
    const binding = bind(form, { onSubmit: vi.fn() });
    const confirm = vi.fn(() => false);
    vi.stubGlobal('confirm', confirm);

    expect(emit(window, BEFORE_NAVIGATE, { to: '/x' })).toBe(true);
    expect(confirm).not.toHaveBeenCalled();

    edit(/** @type {Element} */ (form.elements.namedItem('tin')));
    expect(emit(window, BEFORE_NAVIGATE, { to: '/x' })).toBe(false);
    expect(confirm).toHaveBeenCalledWith('You have unsaved changes. Leave this page?');

    confirm.mockReturnValue(true);
    expect(emit(window, BEFORE_NAVIGATE, { to: '/x' })).toBe(true);

    binding.markClean();
    confirm.mockClear();
    expect(emit(window, BEFORE_NAVIGATE, { to: '/x' })).toBe(true);
    expect(confirm).not.toHaveBeenCalled();
  });

  it('does not guard when guard is false, and destroy() removes every listener', () => {
    const form = makeForm();
    const binding = bind(form, { onSubmit: vi.fn(), guard: false });
    edit(/** @type {Element} */ (form.elements.namedItem('name')));
    const unguarded = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(unguarded);
    expect(unguarded.defaultPrevented).toBe(false);

    const form2 = makeForm();
    const onSubmit = vi.fn();
    const guarded = bindForm(form2, { onSubmit });
    edit(/** @type {Element} */ (form2.elements.namedItem('name')));
    guarded.destroy();
    const after = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(after);
    expect(after.defaultPrevented).toBe(false);
    submit(form2);
    expect(onSubmit).not.toHaveBeenCalled();
    binding.destroy();
  });

  it('maps a server error to the inner control of a named custom element (e.g. app-money-input)', () => {
    if (!customElements.get('x-amount')) {
      customElements.define(
        'x-amount',
        class extends HTMLElement {
          connectedCallback() {
            if (!this.querySelector('input')) this.append(document.createElement('input'));
          }
        },
      );
    }
    const form = document.createElement('form');
    render(
      form,
      html`<div class="field"><x-amount name="total_centavos"></x-amount></div>
        <input name="note" />`,
    );
    document.body.append(form);
    const binding = bindForm(form, { onSubmit: () => {} });

    const unmatched = binding.setErrors({ total_centavos: ['Enter an amount.'] });

    const inner = /** @type {HTMLInputElement} */ (form.querySelector('x-amount input'));
    expect(unmatched).toEqual([]);
    expect(inner.getAttribute('aria-invalid')).toBe('true');
    const errorId = inner.getAttribute('aria-describedby');
    expect(form.querySelector(`#${errorId}`)?.textContent).toContain('Enter an amount.');
    expect(document.activeElement).toBe(inner);

    binding.clearErrors();
    expect(inner.hasAttribute('aria-invalid')).toBe(false);
    binding.destroy();
    form.remove();
  });
});
