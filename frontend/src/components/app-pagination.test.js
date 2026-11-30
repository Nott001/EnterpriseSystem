import { beforeEach, describe, expect, it, vi } from 'vitest';
import './app-pagination.js';

/** @returns {any} */
function mount(page, size, total) {
  const el = document.createElement('app-pagination');
  el.setAttribute('page', String(page));
  el.setAttribute('size', String(size));
  el.setAttribute('total', String(total));
  document.body.append(el);
  return el;
}

/** @param {Element} el */
const pageButtons = (el) => Array.from(el.querySelectorAll('.pager__pages button'));
/** @param {Element} el */
const labels = (el) => Array.from(el.querySelectorAll('.pager__pages li')).map((li) => li.textContent?.trim() ?? '');

describe('<app-pagination>', () => {
  beforeEach(() => {
    document.body.replaceChildren();
  });

  it('is a navigation landmark labelled Pagination', () => {
    const el = mount(1, 25, 100);
    expect(el.querySelector('nav')?.getAttribute('aria-label')).toBe('Pagination');
  });

  it('marks the current page with aria-current', () => {
    const el = mount(2, 25, 100);
    const current = el.querySelectorAll('[aria-current="page"]');
    expect(current).toHaveLength(1);
    expect(current[0].textContent?.trim()).toBe('2');
    expect(pageButtons(el).map((b) => b.getAttribute('aria-label'))).toEqual(['Page 1', 'Page 2', 'Page 3', 'Page 4']);
  });

  it('emits app-page-change with { page, size } when a page is chosen', () => {
    const el = mount(1, 25, 100);
    const onChange = vi.fn();
    el.addEventListener('app-page-change', onChange);
    /** @type {HTMLButtonElement} */ (pageButtons(el)[2]).click();
    expect(onChange.mock.calls[0][0].detail).toEqual({ page: 3, size: 25 });
    expect(el.getAttribute('page')).toBe('3');
  });

  it('does not emit when the current page is clicked', () => {
    const el = mount(2, 25, 100);
    const onChange = vi.fn();
    el.addEventListener('app-page-change', onChange);
    /** @type {HTMLButtonElement} */ (el.querySelector('[aria-current="page"]')).click();
    expect(onChange).not.toHaveBeenCalled();
  });

  it('has Previous and Next buttons, disabled at the ends', () => {
    const el = mount(1, 25, 50);
    const prev = el.querySelector('button[data-action="prev"]');
    const next = el.querySelector('button[data-action="next"]');
    expect(prev.getAttribute('aria-label')).toBe('Previous page');
    expect(next.getAttribute('aria-label')).toBe('Next page');
    expect(prev.disabled).toBe(true);
    expect(next.disabled).toBe(false);
    const onChange = vi.fn();
    el.addEventListener('app-page-change', onChange);
    next.click();
    expect(onChange.mock.calls[0][0].detail).toEqual({ page: 2, size: 25 });
    expect(el.querySelector('button[data-action="next"]').disabled).toBe(true);
  });

  it('shows a compact "Page N of M" status', () => {
    const el = mount(2, 25, 100);
    expect(el.querySelector('.pager__status')?.textContent?.trim()).toBe('Page 2 of 4');
  });

  it('offers page sizes 10, 25, 50 and 100 only', () => {
    const el = mount(1, 25, 100);
    const select = el.querySelector('select');
    expect(Array.from(select.options).map((o) => o.value)).toEqual(['10', '25', '50', '100']);
    expect(select.value).toBe('25');
    expect(el.querySelector(`label[for="${select.id}"]`)).not.toBeNull();
  });

  it('never uses a page size above 100', () => {
    const el = mount(1, 500, 1000);
    expect(el.querySelector('select').value).toBe('100');
    expect(el.querySelector('.pager__status')?.textContent?.trim()).toBe('Page 1 of 10');
  });

  it('returns to page 1 when the size changes', () => {
    const el = mount(3, 25, 200);
    const onChange = vi.fn();
    el.addEventListener('app-page-change', onChange);
    const select = el.querySelector('select');
    select.value = '50';
    select.dispatchEvent(new Event('change', { bubbles: true }));
    expect(onChange.mock.calls[0][0].detail).toEqual({ page: 1, size: 50 });
  });

  it('handles an empty result as page 1 of 1', () => {
    const el = mount(1, 25, 0);
    expect(el.querySelector('.pager__status')?.textContent?.trim()).toBe('Page 1 of 1');
    expect(el.querySelector('button[data-action="prev"]').disabled).toBe(true);
    expect(el.querySelector('button[data-action="next"]').disabled).toBe(true);
  });

  it('clamps a page beyond the last one', () => {
    const el = mount(9, 25, 50);
    expect(el.querySelector('[aria-current="page"]').textContent.trim()).toBe('2');
  });

  it('windows long page ranges with gaps', () => {
    const el = mount(10, 10, 200);
    expect(labels(el)).toEqual(['1', '…', '9', '10', '11', '…', '20']);
  });

  it('keeps focus on the activated control after re-rendering', () => {
    const el = mount(1, 25, 100);
    el.querySelector('button[data-action="next"]').focus();
    el.querySelector('button[data-action="next"]').click();
    expect(document.activeElement).toBe(el.querySelector('button[data-action="next"]'));
    pageButtons(el)[3].focus();
    /** @type {HTMLButtonElement} */ (pageButtons(el)[3]).click();
    expect(document.activeElement).toBe(el.querySelector('[aria-current="page"]'));
  });

  it('moves focus to the current page when Next becomes disabled', () => {
    const el = mount(3, 25, 100);
    el.querySelector('button[data-action="next"]').focus();
    el.querySelector('button[data-action="next"]').click();
    expect(document.activeElement).toBe(el.querySelector('[aria-current="page"]'));
  });
});
