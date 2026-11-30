// @ts-check
/**
 * A small state container with explicit subscriptions (01 §6). State is replaced, never
 * mutated: `set` shallow-merges into a new frozen object and notifies subscribers if any
 * top-level value changed.
 */

/**
 * @template {object} T
 * @typedef {object} Store
 * @property {() => Readonly<T>} get
 * @property {(partial: Partial<T>) => void} set
 * @property {(fn: (state: Readonly<T>, previous: Readonly<T>) => void) => () => void} subscribe Returns unsubscribe.
 */

/**
 * @template {object} T
 * @param {T} initial
 * @returns {Store<T>}
 */
export function createStore(initial) {
  /** @type {Readonly<T>} */
  let state = Object.freeze({ ...initial });
  /** @type {Set<(state: Readonly<T>, previous: Readonly<T>) => void>} */
  const subscribers = new Set();

  return {
    get: () => state,
    set(partial) {
      const changed = Object.keys(partial).some(
        (key) => !Object.is(/** @type {any} */ (state)[key], /** @type {any} */ (partial)[key]),
      );
      if (!changed) return;
      const previous = state;
      state = Object.freeze({ ...state, ...partial });
      for (const fn of [...subscribers]) fn(state, previous);
    },
    subscribe(fn) {
      subscribers.add(fn);
      return () => {
        subscribers.delete(fn);
      };
    },
  };
}
