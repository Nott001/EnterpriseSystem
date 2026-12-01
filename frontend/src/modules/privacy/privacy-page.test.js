import { beforeEach, describe, expect, it } from 'vitest';
import { fakeBackend, problem } from '../account/test-support.js';
import { createPrivacyPage } from './privacy-page.js';

const flush = async () => {
  for (let i = 0; i < 4; i++) await new Promise((resolve) => setTimeout(resolve, 0));
};

/** @param {Record<string, any>} handlers @param {boolean} [signedIn] */
async function renderPage(handlers, signedIn = false) {
  const { api } = fakeBackend(handlers);
  const session = {
    isAuthenticated: () => signedIn,
    me: () =>
      signedIn
        ? { regional: { timezone: 'Asia/Manila', date_format: 'DD/MM/YYYY', currency_display: 'symbol' } }
        : null,
  };
  const page = createPrivacyPage(() => ({ api, session }));
  const container = document.createElement('main');
  document.body.replaceChildren(container);
  await page.render(container, {});
  await flush();
  return container;
}

describe('/privacy page', () => {
  beforeEach(() => document.body.replaceChildren());

  it('shows the published notice, its version and date, sanitised', async () => {
    const c = await renderPage(
      {
        'GET /privacy/notice': {
          body: {
            data: {
              version: 3,
              published_at: '2026-11-29T20:00:00Z',
              body_md: 'x',
              body_html: '<h2>What we collect</h2><p onclick="x()">Names.</p><script>bad()</script>',
            },
          },
        },
      },
      true,
    );
    expect(c.querySelector('h1')?.textContent).toBe('Privacy notice');
    expect(c.querySelector('h3')?.textContent).toBe('What we collect');
    expect(c.querySelector('script')).toBeNull();
    expect(c.querySelector('[onclick]')).toBeNull();
    // 20:00 UTC on 29 Nov is 30 Nov in Manila, shown in the session's DD/MM/YYYY format.
    expect(c.textContent).toContain('Version 3');
    expect(c.textContent).toContain('30/11/2026');
  });

  it('says when no notice has been published', async () => {
    const c = await renderPage({
      'GET /privacy/notice': problem('PRIVACY_NOTICE_NOT_PUBLISHED', 'No notice', 404),
    });
    expect(c.textContent).toContain('No privacy notice has been published yet.');
    expect(c.querySelector('a[href="/login"]')).not.toBeNull();
  });

  it('shows an error alert when loading fails', async () => {
    const c = await renderPage({ 'GET /privacy/notice': problem('SERVER_ERROR', 'Broken', 500) });
    expect(c.querySelector('[role="alert"]')?.textContent).toContain("couldn't load");
  });
});
