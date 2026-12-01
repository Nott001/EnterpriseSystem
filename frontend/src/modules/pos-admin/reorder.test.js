import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createReorderList } from './reorder.js';

function list(onMove = vi.fn(), disabled = false) {
  const reorder = createReorderList({
    label: 'Pages',
    name: (p) => p.name,
    key: (p) => p.id,
    content: (p) => document.createTextNode(p.name),
    onMove,
    disabled,
  });
  document.body.append(reorder.element);
  reorder.update([
    { id: 'a', name: 'Meals' },
    { id: 'b', name: 'Drinks' },
    { id: 'c', name: 'Bundles' },
  ]);
  return { reorder, onMove };
}

const live = () => document.querySelector('[aria-live]')?.textContent ?? '';

describe('reorder list', () => {
  beforeEach(() => document.body.replaceChildren());

  it('moves a row with the arrow keys on its handle, keeps focus on it and announces the position', () => {
    const { reorder, onMove } = list();
    const handle = reorder.element.querySelector('[data-key="a"] [data-handle]');
    handle.focus();
    handle.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));

    expect(reorder.items.map((p) => p.id)).toEqual(['b', 'a', 'c']);
    expect(onMove).toHaveBeenCalledWith(
      [
        { id: 'b', name: 'Drinks' },
        { id: 'a', name: 'Meals' },
        { id: 'c', name: 'Bundles' },
      ],
      { id: 'a', name: 'Meals' },
    );
    expect(document.activeElement).toBe(reorder.element.querySelector('[data-key="a"] [data-handle]'));
    expect(live()).toContain('Meals moved to position 2 of 3.');

    document.activeElement.dispatchEvent(new KeyboardEvent('keydown', { key: 'End', bubbles: true }));
    expect(reorder.items.map((p) => p.id)).toEqual(['b', 'c', 'a']);
  });

  it('has labelled Move up and Move down buttons, disabled at the ends', () => {
    const { reorder, onMove } = list();
    const up = reorder.element.querySelector('[aria-label="Move Meals up"]');
    const down = reorder.element.querySelector('[aria-label="Move Bundles down"]');
    expect(up.disabled).toBe(true);
    expect(down.disabled).toBe(true);

    reorder.element.querySelector('[aria-label="Move Bundles up"]').click();
    expect(reorder.items.map((p) => p.id)).toEqual(['a', 'c', 'b']);
    expect(onMove).toHaveBeenCalledTimes(1);
  });

  it('shows no handles or move buttons when read-only', () => {
    const { reorder } = list(vi.fn(), true);
    expect(reorder.element.querySelector('[data-handle]')).toBeNull();
    expect(reorder.element.querySelector('[data-up]')).toBeNull();
    expect(reorder.element.getAttribute('aria-label')).toBe('Pages');
  });
});
