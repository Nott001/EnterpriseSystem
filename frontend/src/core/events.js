// @ts-check
/**
 * CustomEvent helpers: components talk through bubbling events (01 §6).
 */

/**
 * Fired (cancelable) on `window` by the router before it leaves the current page.
 * `detail` is `{ from, to }` (paths). Call `preventDefault()` to stay.
 */
export const BEFORE_NAVIGATE = 'app:before-navigate';

/**
 * Fired on `window` by the router after it shows a page. `detail` is `{ path }`, the pathname now shown.
 * The shell moves the sidebar's `aria-current` with it.
 */
export const NAVIGATED = 'app:navigated';

/**
 * Dispatches a bubbling, composed, cancelable CustomEvent.
 * @param {EventTarget} target
 * @param {string} name
 * @param {unknown} [detail]
 * @returns {boolean} false if a listener called `preventDefault()`.
 */
export function emit(target, name, detail) {
  return target.dispatchEvent(new CustomEvent(name, { detail, bubbles: true, composed: true, cancelable: true }));
}

/**
 * Adds a listener and returns the function that removes it.
 * @param {EventTarget} target
 * @param {string} name
 * @param {(event: CustomEvent) => void} handler
 * @param {AddEventListenerOptions} [options]
 * @returns {() => void}
 */
export function on(target, name, handler, options) {
  const listener = /** @type {EventListener} */ (handler);
  target.addEventListener(name, listener, options);
  return () => target.removeEventListener(name, listener, options);
}
