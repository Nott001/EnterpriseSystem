import { describe, expect, it } from 'vitest';
import { authLayout } from './layout.js';

describe('authLayout', () => {
  it('shows the logo in the sign-in card too, for screens without the brand panel', () => {
    const root = document.createElement('div');
    root.append(authLayout({ title: 'Welcome back', body: document.createElement('form') }));
    const card = /** @type {HTMLElement} */ (root.querySelector('.auth__card'));
    const logo = /** @type {HTMLElement} */ (card.querySelector('.auth__card-logo'));
    expect(logo.querySelector('.brand-logo')).not.toBeNull();
    expect(logo.textContent?.trim()).toBe('OmniProduct');
    // The logo comes before the page heading.
    expect(card.firstElementChild).toBe(logo);
    expect(root.querySelector('.auth__brand .brand-logo')).not.toBeNull();
  });
});
