// Test-only helpers. happy-dom has no ElementInternals (attachInternals); this stub records
// what a form-associated element hands to the platform so tests can assert on it.
// Imported by *.test.js files only; never by production code.

/**
 * @typedef {object} InternalsStub
 * @property {HTMLElement} host
 * @property {string | null | undefined} formValue
 * @property {Record<string, boolean>} validity
 * @property {string} validationMessage
 */

/** @returns {{ created: InternalsStub[], restore: () => void }} */
export function stubAttachInternals() {
  /** @type {InternalsStub[]} */
  const created = [];
  const proto = /** @type {any} */ (HTMLElement.prototype);
  const original = proto.attachInternals;
  proto.attachInternals = function attachInternals() {
    const host = this;
    /** @type {InternalsStub & Record<string, any>} */
    const internals = {
      host,
      formValue: undefined,
      validity: { valid: true },
      validationMessage: '',
      get form() {
        return host.closest('form');
      },
      /** @param {string | null} value */
      setFormValue(value) {
        internals.formValue = value;
      },
      /** @param {Record<string, boolean>} flags @param {string} [message] */
      setValidity(flags = {}, message = '') {
        const invalid = Object.values(flags).some(Boolean);
        internals.validity = { ...flags, valid: !invalid };
        internals.validationMessage = invalid ? message : '';
      },
      checkValidity() {
        return internals.validity.valid;
      },
      reportValidity() {
        return internals.validity.valid;
      },
    };
    created.push(internals);
    return internals;
  };
  return {
    created,
    restore() {
      if (original) proto.attachInternals = original;
      else delete proto.attachInternals;
    },
  };
}
