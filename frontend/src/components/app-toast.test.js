import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { toast } from './app-toast.js';

/** @returns {any} */
function mount() {
  const el = document.createElement('app-toast');
  document.body.append(el);
  return el;
}

const LONG = 'A'.repeat(60);

describe('<app-toast>', () => {
  beforeEach(() => {
    document.body.replaceChildren();
    vi.useFakeTimers();
  });
  afterEach(() => {
    vi.useRealTimers();
  });

  it('renders a polite status region and an alert region before any message', () => {
    const el = mount();
    const status = el.querySelector('[role="status"]');
    expect(status?.getAttribute('aria-live')).toBe('polite');
    expect(el.querySelector('[role="alert"]')).not.toBeNull();
  });

  it('shows info, success and warning toasts in the status region', () => {
    const el = mount();
    el.show({ message: 'Employee saved', tone: 'success' });
    const item = el.querySelector('[role="status"] .toast');
    expect(item?.textContent).toContain('Employee saved');
    expect(item?.classList.contains('toast--success')).toBe(true);
    el.show({ message: 'Heads up' });
    expect(el.querySelector('[role="status"] .toast--info')).not.toBeNull();
  });

  it('puts danger toasts in the alert region', () => {
    const el = mount();
    el.show({ message: 'Could not save', tone: 'danger' });
    expect(el.querySelector('[role="alert"] .toast--danger')?.textContent).toContain('Could not save');
    expect(el.querySelector('[role="status"] .toast')).toBeNull();
  });

  it('removes a toast after the default 5 second timeout', () => {
    const el = mount();
    el.show({ message: 'Saved' });
    vi.advanceTimersByTime(4999);
    expect(el.querySelector('.toast')).not.toBeNull();
    vi.advanceTimersByTime(1);
    expect(el.querySelector('.toast')).toBeNull();
  });

  it('keeps a toast with timeout 0 until dismissed', () => {
    const el = mount();
    el.show({ message: 'Stays', timeout: 0 });
    vi.advanceTimersByTime(60_000);
    expect(el.querySelector('.toast')).not.toBeNull();
  });

  it('pauses while hovered and resumes with the remaining time', () => {
    const el = mount();
    el.show({ message: 'Saved' });
    const item = el.querySelector('.toast');
    vi.advanceTimersByTime(3000);
    item.dispatchEvent(new MouseEvent('mouseenter'));
    vi.advanceTimersByTime(10_000);
    expect(item.isConnected).toBe(true);
    item.dispatchEvent(new MouseEvent('mouseleave'));
    vi.advanceTimersByTime(1999);
    expect(item.isConnected).toBe(true);
    vi.advanceTimersByTime(1);
    expect(item.isConnected).toBe(false);
  });

  it('pauses while focus is inside the toast', () => {
    const el = mount();
    el.show({ message: 'Saved' });
    const item = el.querySelector('.toast');
    item.dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
    vi.advanceTimersByTime(20_000);
    expect(item.isConnected).toBe(true);
    item.dispatchEvent(new FocusEvent('focusout', { bubbles: true, relatedTarget: document.body }));
    vi.advanceTimersByTime(5000);
    expect(item.isConnected).toBe(false);
  });

  it('has a Dismiss button that removes the toast', () => {
    const el = mount();
    const handle = el.show({ message: 'Saved', timeout: 0 });
    const button = el.querySelector('.toast button');
    expect(button?.getAttribute('aria-label')).toBe('Dismiss');
    expect(button?.getAttribute('type')).toBe('button');
    button.click();
    expect(el.querySelector('.toast')).toBeNull();
    expect(typeof handle.dismiss).toBe('function');
  });

  it('dismisses through the returned handle', () => {
    const el = mount();
    const handle = el.show({ message: 'Saved', timeout: 0 });
    handle.dismiss();
    expect(el.querySelector('.toast')).toBeNull();
  });

  it('renders the message as text, never markup', () => {
    const el = mount();
    el.show({ message: '<img src=x onerror=alert(1)>' });
    expect(el.querySelector('img')).toBeNull();
    expect(el.querySelector('.toast__message')?.textContent).toBe('<img src=x onerror=alert(1)>');
  });

  it('wraps a 60-character unbroken message (Review Focus 5)', () => {
    const el = mount();
    el.show({ message: LONG });
    expect(el.querySelector('.toast__message')?.classList.contains('wrap-anywhere')).toBe(true);
  });

  it('toast.show() creates one shared <app-toast> when the page has none', () => {
    toast.show({ message: 'One' });
    toast.show({ message: 'Two' });
    const hosts = document.querySelectorAll('app-toast');
    expect(hosts).toHaveLength(1);
    expect(hosts[0].querySelectorAll('.toast')).toHaveLength(2);
  });

  it('toast.show() reuses an existing <app-toast>', () => {
    const el = mount();
    toast.show({ message: 'Hello' });
    expect(document.querySelectorAll('app-toast')).toHaveLength(1);
    expect(el.querySelector('.toast')).not.toBeNull();
  });
});
