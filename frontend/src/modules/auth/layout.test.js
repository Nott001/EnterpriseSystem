import { describe, expect, it } from 'vitest';
import { authLayout } from './layout.js';

describe('authLayout', () => {
  it('keeps the brand panel and card without repeating the logo', () => {
    const root = document.createElement('div');
    root.append(authLayout({ title: 'Welcome back', body: document.createElement('form') }));
    // The header owns the wordmark; the sign-in page keeps its original two-part layout.
    expect(root.querySelector('.auth__brand')).not.toBeNull();
    expect(root.querySelector('.auth__brand .brand-logo')).toBeNull();
    expect(root.querySelector('.brand-logo')).toBeNull();
    expect(root.querySelector('.auth__tagline')?.textContent).toContain('Sell, schedule and pay');
    const card = /** @type {HTMLElement} */ (root.querySelector('.auth__card'));
    expect(card.querySelector('.auth__card-logo')).toBeNull();
    expect(card.firstElementChild?.tagName).toBe('H1');
    expect(card.querySelector('h1')?.textContent).toBe('Welcome back');
  });
});
