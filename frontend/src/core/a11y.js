// @ts-check
/**
 * Accessibility helpers (ADR 008): one live region for announcements, focus trapping for
 * modal surfaces, and moving focus into new content.
 */

const LIVE_REGION_ID = 'app-live-region';
// Appended to a repeated message so the DOM text changes and screen readers announce it again.
const NBSP = String.fromCharCode(0xa0);

const FOCUSABLE = [
  'a[href]',
  'area[href]',
  'button:not([disabled])',
  'input:not([disabled]):not([type="hidden"])',
  'select:not([disabled])',
  'textarea:not([disabled])',
  'iframe',
  'audio[controls]',
  'video[controls]',
  '[contenteditable]:not([contenteditable="false"])',
  '[tabindex]:not([tabindex="-1"])',
].join(',');

/** @returns {HTMLElement} */
function liveRegion() {
  let region = document.getElementById(LIVE_REGION_ID);
  if (!region || !region.isConnected) {
    region = document.createElement('div');
    region.id = LIVE_REGION_ID;
    region.className = 'visually-hidden';
    region.setAttribute('aria-live', 'polite');
    region.setAttribute('aria-atomic', 'true');
    document.body.append(region);
  }
  return region;
}

/**
 * Announces a message to screen readers through a single visually hidden live region.
 * @param {string} message
 * @param {'polite' | 'assertive'} [politeness]
 */
export function announce(message, politeness = 'polite') {
  const region = liveRegion();
  if (region.getAttribute('aria-live') !== politeness) region.setAttribute('aria-live', politeness);
  const text = region.textContent === message ? message + NBSP : message;
  region.replaceChildren(document.createTextNode(text));
}

/**
 * Focusable, enabled, not hidden descendants of `container`, in DOM order.
 * @param {Element} container
 * @returns {HTMLElement[]}
 */
export function focusableElements(container) {
  return /** @type {HTMLElement[]} */ (Array.from(container.querySelectorAll(FOCUSABLE))).filter(
    (el) => !el.closest('[hidden], [inert], fieldset[disabled]'),
  );
}

/**
 * Keeps Tab and Shift+Tab inside `container` (modals, the phone nav drawer).
 * `release()` removes the trap and returns focus to the element focused before the trap.
 * @param {HTMLElement} container
 * @returns {() => void} release
 */
export function trapFocus(container) {
  const previous = document.activeElement instanceof HTMLElement ? document.activeElement : null;

  /** @param {KeyboardEvent} event */
  const onKeydown = (event) => {
    if (event.key !== 'Tab') return;
    const items = focusableElements(container);
    if (items.length === 0) {
      event.preventDefault();
      container.focus();
      return;
    }
    const first = items[0];
    const last = items[items.length - 1];
    const active = document.activeElement;
    const outside = !active || !container.contains(active) || active === container;
    if (event.shiftKey && (active === first || outside)) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && (active === last || outside)) {
      event.preventDefault();
      first.focus();
    }
  };

  container.addEventListener('keydown', onKeydown);
  return () => {
    container.removeEventListener('keydown', onKeydown);
    if (previous?.isConnected) previous.focus();
  };
}

/**
 * Focuses the first focusable element in `container`, or the container itself
 * (made focusable with `tabindex="-1"`) when it has none.
 * @param {HTMLElement} container
 * @returns {HTMLElement} the element that received focus
 */
export function focusFirst(container) {
  const target = focusableElements(container)[0];
  if (target) {
    target.focus();
    return target;
  }
  if (!container.hasAttribute('tabindex')) container.setAttribute('tabindex', '-1');
  container.focus();
  return container;
}
