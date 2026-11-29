import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createRouter } from './router.js';
import { BEFORE_NAVIGATE, on } from './events.js';

/**
 * A page module that renders an h1 with its title and records its lifecycle.
 * @param {string} title
 */
function makePage(title) {
  return {
    title,
    render: vi.fn((/** @type {Element} */ container, /** @type {Record<string, string>} */ params) => {
      const h1 = document.createElement('h1');
      h1.textContent = title;
      const p = document.createElement('p');
      p.textContent = JSON.stringify(params);
      container.replaceChildren(h1, p);
    }),
    destroy: vi.fn(),
  };
}

/** @param {Partial<{ authenticated: boolean, mfa: boolean, permissions: string[] }>} [state] */
function makeSession(state = {}) {
  const { authenticated = true, mfa = false, permissions = [] } = state;
  return {
    isAuthenticated: () => authenticated,
    mfaPending: () => mfa,
    hasPermission: (/** @type {string} */ code) => permissions.includes(code),
  };
}

/** @type {HTMLElement} */
let outlet;
/** @type {Array<{ stop(): void }>} */
let routers = [];

/** @param {Parameters<typeof createRouter>[0]} options */
function track(options) {
  const router = createRouter(options);
  routers.push(router);
  return router;
}

const pages = () => ({
  notFound: makePage('Page not found'),
  unauthorized: makePage('Sign in required'),
  forbidden: makePage('Access denied'),
});

beforeEach(() => {
  history.replaceState(null, '', '/');
  outlet = document.createElement('main');
  document.body.replaceChildren(outlet);
});

afterEach(() => {
  for (const router of routers) router.stop();
  routers = [];
  document.body.replaceChildren();
});

describe('createRouter', () => {
  it('matches :param segments and passes decoded params to render', async () => {
    const detail = makePage('Employee');
    const router = track({
      routes: [{ path: '/employees/:id', title: 'Employee', lazy: async () => ({ default: detail }) }],
      outlet,
      session: makeSession(),
      pages: pages(),
      appName: 'ERP-lite',
    });
    await router.start();
    await router.navigate('/employees/01H%20X');
    expect(detail.render).toHaveBeenCalledWith(outlet, { id: '01H X' });
    expect(location.pathname).toBe('/employees/01H%20X');
    expect(router.current?.params).toEqual({ id: '01H X' });
    expect(router.current?.route?.path).toBe('/employees/:id');
  });

  it('accepts a lazy loader that resolves to the page object itself', async () => {
    const home = makePage('Home');
    const router = track({
      routes: [{ path: '/', title: 'Home', lazy: async () => home }],
      outlet,
      session: makeSession(),
      pages: pages(),
      appName: 'ERP-lite',
    });
    await router.start();
    expect(home.render).toHaveBeenCalled();
  });

  it('shows the 404 page for an unknown path', async () => {
    const p = pages();
    const router = track({ routes: [], outlet, session: makeSession(), pages: p, appName: 'ERP-lite' });
    await router.start();
    await router.navigate('/nope');
    expect(p.notFound.render).toHaveBeenCalled();
    expect(document.title).toBe('Page not found · ERP-lite');
  });

  it('shows the 401 page for an auth route when not signed in (stub session)', async () => {
    const p = pages();
    const secret = makePage('Secret');
    const router = track({
      routes: [{ path: '/secret', title: 'Secret', lazy: async () => ({ default: secret }) }],
      outlet,
      session: { isAuthenticated: () => false, mfaPending: () => false, hasPermission: () => false },
      pages: p,
      appName: 'ERP-lite',
    });
    await router.start();
    await router.navigate('/secret');
    expect(p.unauthorized.render).toHaveBeenCalled();
    expect(secret.render).not.toHaveBeenCalled();
  });

  it('shows the 401 page while MFA is pending', async () => {
    const p = pages();
    const secret = makePage('Secret');
    const router = track({
      routes: [{ path: '/secret', title: 'Secret', lazy: async () => ({ default: secret }) }],
      outlet,
      session: makeSession({ mfa: true }),
      pages: p,
      appName: 'ERP-lite',
    });
    await router.start();
    await router.navigate('/secret');
    expect(p.unauthorized.render).toHaveBeenCalled();
    expect(secret.render).not.toHaveBeenCalled();
  });

  it('shows the 403 page when the permission is missing', async () => {
    const p = pages();
    const payroll = makePage('Payroll');
    const router = track({
      routes: [
        { path: '/payroll', title: 'Payroll', permission: 'payroll.read', lazy: async () => ({ default: payroll }) },
      ],
      outlet,
      session: makeSession({ permissions: ['employees.read'] }),
      pages: p,
      appName: 'ERP-lite',
    });
    await router.start();
    await router.navigate('/payroll');
    expect(p.forbidden.render).toHaveBeenCalled();
    expect(payroll.render).not.toHaveBeenCalled();
  });

  it('renders a public route without a session', async () => {
    const about = makePage('About');
    const router = track({
      routes: [{ path: '/about', title: 'About', auth: false, lazy: async () => ({ default: about }) }],
      outlet,
      session: makeSession({ authenticated: false }),
      pages: pages(),
      appName: 'ERP-lite',
    });
    await router.start();
    await router.navigate('/about');
    expect(about.render).toHaveBeenCalled();
  });

  it('renders a route whose permission the session has', async () => {
    const payroll = makePage('Payroll');
    const router = track({
      routes: [
        { path: '/payroll', title: 'Payroll', permission: 'payroll.read', lazy: async () => ({ default: payroll }) },
      ],
      outlet,
      session: makeSession({ permissions: ['payroll.read'] }),
      pages: pages(),
      appName: 'ERP-lite',
    });
    await router.start();
    await router.navigate('/payroll');
    expect(payroll.render).toHaveBeenCalledWith(outlet, {});
  });

  it('does not load the page module when a guard fails', async () => {
    const lazy = vi.fn(async () => ({ default: makePage('Secret') }));
    const router = track({
      routes: [{ path: '/secret', title: 'Secret', lazy }],
      outlet,
      session: makeSession({ authenticated: false }),
      pages: pages(),
      appName: 'ERP-lite',
    });
    await router.start();
    await router.navigate('/secret');
    expect(lazy).not.toHaveBeenCalled();
  });

  it("calls the previous page's destroy(), sets the title, focuses the h1 and announces the title", async () => {
    const a = makePage('First');
    const b = makePage('Second page');
    const router = track({
      routes: [
        { path: '/', title: 'First', lazy: async () => ({ default: a }) },
        { path: '/b', title: 'Second page', lazy: async () => ({ default: b }) },
      ],
      outlet,
      session: makeSession(),
      pages: pages(),
      appName: 'ERP-lite',
    });
    await router.start();
    expect(a.destroy).not.toHaveBeenCalled();
    await router.navigate('/b');
    expect(a.destroy).toHaveBeenCalledTimes(1);
    expect(document.title).toBe('Second page · ERP-lite');
    const h1 = outlet.querySelector('h1');
    expect(h1?.getAttribute('tabindex')).toBe('-1');
    expect(document.activeElement).toBe(h1);
    expect(document.querySelector('[aria-live]')?.textContent?.trim()).toBe('Second page');
  });

  it('replaces instead of pushing a history entry when asked', async () => {
    const router = track({
      routes: [
        { path: '/', title: 'Home', lazy: async () => makePage('Home') },
        { path: '/b', title: 'B', lazy: async () => makePage('B') },
      ],
      outlet,
      session: makeSession(),
      pages: pages(),
      appName: 'ERP-lite',
    });
    await router.start();
    const length = history.length;
    await router.navigate('/b', { replace: true });
    expect(history.length).toBe(length);
    expect(location.pathname).toBe('/b');
    await router.navigate('/');
    expect(history.length).toBe(length + 1);
  });

  it('intercepts same-origin link clicks but not modified, targeted, download or external ones', async () => {
    const b = makePage('B');
    const router = track({
      routes: [
        { path: '/', title: 'Home', lazy: async () => makePage('Home') },
        { path: '/b', title: 'B', lazy: async () => ({ default: b }) },
      ],
      outlet,
      session: makeSession(),
      pages: pages(),
      appName: 'ERP-lite',
    });
    await router.start();

    /** @param {string} href @param {Record<string, string>} [attrs] @param {MouseEventInit} [init] */
    const click = (href, attrs = {}, init = {}) => {
      const a = document.createElement('a');
      // happy-dom follows an unprevented link click while the event is still bubbling, before the
      // router's document listener runs (browsers wait until dispatch ends). Use the plain element
      // dispatch so the test sees the router's decision without a real navigation.
      a.dispatchEvent = HTMLElement.prototype.dispatchEvent;
      a.href = href;
      for (const [k, v] of Object.entries(attrs)) a.setAttribute(k, v);
      const span = document.createElement('span');
      a.append(span);
      document.body.append(a);
      const event = new MouseEvent('click', { bubbles: true, cancelable: true, button: 0, ...init });
      span.dispatchEvent(event);
      a.remove();
      return event;
    };

    expect(click('/b', {}, { ctrlKey: true }).defaultPrevented).toBe(false);
    expect(click('/b', {}, { metaKey: true }).defaultPrevented).toBe(false);
    expect(click('/b', {}, { shiftKey: true }).defaultPrevented).toBe(false);
    expect(click('/b', {}, { button: 1 }).defaultPrevented).toBe(false);
    expect(click('/b', { target: '_blank' }).defaultPrevented).toBe(false);
    expect(click('/b', { download: '' }).defaultPrevented).toBe(false);
    expect(click('https://elsewhere.example/b').defaultPrevented).toBe(false);
    expect(click('#main').defaultPrevented).toBe(false);
    expect(b.render).not.toHaveBeenCalled();

    expect(click('/b').defaultPrevented).toBe(true);
    await vi.waitFor(() => expect(b.render).toHaveBeenCalled());
    expect(location.pathname).toBe('/b');
  });

  it('renders the matching page on popstate', async () => {
    const home = makePage('Home');
    const b = makePage('B');
    const router = track({
      routes: [
        { path: '/', title: 'Home', lazy: async () => ({ default: home }) },
        { path: '/b', title: 'B', lazy: async () => ({ default: b }) },
      ],
      outlet,
      session: makeSession(),
      pages: pages(),
      appName: 'ERP-lite',
    });
    await router.start();
    await router.navigate('/b');
    history.replaceState(null, '', '/');
    window.dispatchEvent(new PopStateEvent('popstate'));
    await vi.waitFor(() => expect(home.render).toHaveBeenCalledTimes(2));
    expect(b.destroy).toHaveBeenCalled();
  });

  it('stays put when a before-navigate listener cancels', async () => {
    const b = makePage('B');
    const router = track({
      routes: [
        { path: '/', title: 'Home', lazy: async () => makePage('Home') },
        { path: '/b', title: 'B', lazy: async () => ({ default: b }) },
      ],
      outlet,
      session: makeSession(),
      pages: pages(),
      appName: 'ERP-lite',
    });
    await router.start();
    const off = on(window, BEFORE_NAVIGATE, (event) => event.preventDefault());
    const moved = await router.navigate('/b');
    off();
    expect(moved).toBe(false);
    expect(b.render).not.toHaveBeenCalled();
    expect(location.pathname).toBe('/');
  });

  it('ignores a slow page load that a newer navigation overtook', async () => {
    /** @type {(value: unknown) => void} */
    let release = () => {};
    const slow = makePage('Slow');
    const fast = makePage('Fast');
    const router = track({
      routes: [
        { path: '/', title: 'Home', lazy: async () => makePage('Home') },
        {
          path: '/slow',
          title: 'Slow',
          lazy: () =>
            new Promise((resolve) => {
              release = () => resolve({ default: slow });
            }),
        },
        { path: '/fast', title: 'Fast', lazy: async () => ({ default: fast }) },
      ],
      outlet,
      session: makeSession(),
      pages: pages(),
      appName: 'ERP-lite',
    });
    await router.start();
    const first = router.navigate('/slow');
    await router.navigate('/fast');
    release(undefined);
    await first;
    expect(slow.render).not.toHaveBeenCalled();
    expect(fast.render).toHaveBeenCalled();
    expect(document.title).toBe('Fast · ERP-lite');
  });

  it('matches with a trailing slash and ignores the query string', async () => {
    const list = makePage('Employees');
    const router = track({
      routes: [{ path: '/employees', title: 'Employees', lazy: async () => ({ default: list }) }],
      outlet,
      session: makeSession(),
      pages: pages(),
      appName: 'ERP-lite',
    });
    await router.start();
    await router.navigate('/employees/?page=2');
    expect(list.render).toHaveBeenCalled();
    expect(location.search).toBe('?page=2');
  });

  it('shows the optional error page when a page module fails to load', async () => {
    const logged = vi.spyOn(console, 'error').mockImplementation(() => {});
    const error = makePage('Something went wrong');
    const router = track({
      routes: [
        {
          path: '/',
          title: 'Home',
          lazy: async () => {
            throw new Error('chunk failed');
          },
        },
      ],
      outlet,
      session: makeSession(),
      pages: { ...pages(), error },
      appName: 'ERP-lite',
    });
    await router.start();
    expect(error.render).toHaveBeenCalled();
    expect(logged).toHaveBeenCalled();
    expect(document.title).toBe('Something went wrong · ERP-lite');
  });
});
