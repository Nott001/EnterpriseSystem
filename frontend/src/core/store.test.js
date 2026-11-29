import { describe, expect, it, vi } from 'vitest';
import { createStore } from './store.js';

describe('createStore', () => {
  it('returns the initial state and merges partial updates', () => {
    const store = createStore({ count: 0, name: 'a' });
    expect(store.get()).toEqual({ count: 0, name: 'a' });
    store.set({ count: 1 });
    expect(store.get()).toEqual({ count: 1, name: 'a' });
  });

  it('notifies subscribers with the new and previous state until they unsubscribe', () => {
    const store = createStore({ count: 0 });
    const fn = vi.fn();
    const unsubscribe = store.subscribe(fn);
    store.set({ count: 1 });
    expect(fn).toHaveBeenCalledWith({ count: 1 }, { count: 0 });
    unsubscribe();
    store.set({ count: 2 });
    expect(fn).toHaveBeenCalledTimes(1);
  });

  it('does not notify when nothing changed', () => {
    const store = createStore({ count: 0 });
    const fn = vi.fn();
    store.subscribe(fn);
    store.set({ count: 0 });
    expect(fn).not.toHaveBeenCalled();
  });

  it('hands out a frozen state so callers cannot mutate it in place', () => {
    const store = createStore({ count: 0 });
    expect(Object.isFrozen(store.get())).toBe(true);
  });

  it('keeps notifying other subscribers when one unsubscribes during notification', () => {
    const store = createStore({ count: 0 });
    const second = vi.fn();
    /** @type {() => void} */
    let unsubscribeFirst = () => {};
    unsubscribeFirst = store.subscribe(() => unsubscribeFirst());
    store.subscribe(second);
    store.set({ count: 1 });
    expect(second).toHaveBeenCalledTimes(1);
  });
});
