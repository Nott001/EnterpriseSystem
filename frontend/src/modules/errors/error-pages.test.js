import { afterEach, describe, expect, it } from 'vitest';
import {
  forbiddenPage,
  notFoundPage,
  serverErrorPage,
  sessionExpiredPage,
  tooManyRequestsPage,
  unauthorizedPage,
} from './error-pages.js';

const PAGES = [
  [unauthorizedPage, 'Please sign in', 'link', 'Go to home'],
  [forbiddenPage, "You don't have access to this page", 'link', 'Go to home'],
  [notFoundPage, 'Page not found', 'link', 'Go to home'],
  [sessionExpiredPage, 'Your session expired', 'button', 'Try again'],
  [tooManyRequestsPage, 'Too many requests', 'button', 'Try again'],
  [serverErrorPage, 'Something went wrong', 'button', 'Try again'],
];

/** @param {any} page */
function renderPage(page) {
  const container = document.createElement('main');
  document.body.append(container);
  page.render(container, {});
  return container;
}

describe('error pages', () => {
  afterEach(() => {
    document.body.replaceChildren();
    history.replaceState(null, '', '/');
  });

  it.each(PAGES)('%#: renders an h1, one sentence and the primary action', (page, title, kind, action) => {
    const container = renderPage(page);
    expect(/** @type {any} */ (page).title).toBe(title);
    expect(/** @type {any} */ (page).permission).toBeNull();
    expect(container.querySelector('h1')?.textContent).toBe(title);
    expect(container.querySelector('p')?.textContent?.trim().length).toBeGreaterThan(0);
    const primary = container.querySelector('.btn--primary');
    expect(primary?.tagName).toBe(kind === 'link' ? 'A' : 'BUTTON');
    expect(primary?.textContent?.trim()).toBe(action);
    if (kind === 'link') expect(primary?.getAttribute('href')).toBe('/');
  });

  it('shows a trace ID passed in the URL', () => {
    history.replaceState(null, '', '/500?trace_id=01JDTRACE0000000000000000A');
    expect(renderPage(serverErrorPage).textContent).toContain('Trace ID: 01JDTRACE0000000000000000A');
  });

  it('does not show a trace ID that is not a plain identifier', () => {
    history.replaceState(null, '', '/500?trace_id=%3Cimg%20src%3Dx%3E');
    const container = renderPage(serverErrorPage);
    expect(container.textContent).not.toContain('Trace ID');
    expect(container.querySelector('img')).toBeNull();
  });
});
