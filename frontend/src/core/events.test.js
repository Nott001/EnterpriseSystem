import { describe, expect, it, vi } from 'vitest';
import { emit, on } from './events.js';

describe('events', () => {
  it('emits a bubbling CustomEvent with detail', () => {
    const parent = document.createElement('div');
    const child = document.createElement('span');
    parent.append(child);
    const handler = vi.fn();
    parent.addEventListener('item:selected', handler);
    emit(child, 'item:selected', { id: 'x' });
    expect(handler).toHaveBeenCalledTimes(1);
    const event = /** @type {CustomEvent} */ (handler.mock.calls[0][0]);
    expect(event).toBeInstanceOf(CustomEvent);
    expect(event.detail).toEqual({ id: 'x' });
  });

  it('on() returns an off function', () => {
    const target = document.createElement('div');
    const handler = vi.fn();
    const off = on(target, 'ping', handler);
    emit(target, 'ping');
    off();
    emit(target, 'ping');
    expect(handler).toHaveBeenCalledTimes(1);
  });

  it('returns false when a listener cancels the event', () => {
    const target = document.createElement('div');
    on(target, 'leave', (event) => event.preventDefault());
    expect(emit(target, 'leave')).toBe(false);
    expect(emit(document.createElement('div'), 'leave')).toBe(true);
  });
});
