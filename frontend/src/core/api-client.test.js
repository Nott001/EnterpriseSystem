import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApiClient } from './api-client.js';
import { ApiError } from './errors.js';

/**
 * @typedef {{ url: string, init: RequestInit & { headers: Record<string, string> } }} Call
 */

/**
 * @param {number} status
 * @param {unknown} [body]
 * @param {Record<string, string>} [headers]
 */
function jsonResponse(status, body, headers = {}) {
  const contentType = status >= 400 ? 'application/problem+json' : 'application/json; charset=utf-8';
  return new Response(body === undefined ? null : JSON.stringify(body), {
    status,
    headers: { 'Content-Type': contentType, ...headers },
  });
}

/**
 * A fake fetch that answers from a queue and records every call.
 * @param {Array<Response | Error>} responses
 */
function fakeFetch(responses) {
  /** @type {Call[]} */
  const calls = [];
  const fn = vi.fn(async (/** @type {string} */ url, /** @type {any} */ init) => {
    calls.push({ url, init });
    const next = responses.shift();
    if (!next) throw new Error('unexpected fetch');
    if (next instanceof Error) throw next;
    return next;
  });
  return { fn, calls };
}

/** @param {string} value */
function setCookie(value) {
  document.cookie = value;
}

beforeEach(() => {
  setCookie('XSRF-TOKEN=abc%3D%3D123; path=/');
});

afterEach(() => {
  setCookie('XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/');
});

describe('createApiClient', () => {
  it('sends FormData as is, without a JSON content type, with the CSRF header (uploads, spec 06)', async () => {
    const { fn, calls } = fakeFetch([jsonResponse(200, { data: { group: 'company' } })]);
    const api = createApiClient({ fetch: fn });
    const form = new FormData();
    form.append('logo', new File(['png'], 'logo.png', { type: 'image/png' }));
    await api.post('/settings/company/logo', form);
    expect(calls[0].init.body).toBe(form);
    expect(calls[0].init.headers['Content-Type']).toBeUndefined();
    expect(calls[0].init.headers['X-XSRF-TOKEN']).toBe('abc==123');
  });

  it('hands back the raw Response for a download, with the requested Accept (spec 06)', async () => {
    const csv = new Response('a,b\n', { status: 200, headers: { 'Content-Type': 'text/csv', ETag: '"x"' } });
    const { fn, calls } = fakeFetch([csv]);
    const api = createApiClient({ fetch: fn });
    const result = await api.post(
      '/reports/exports/01KB0EXP000000000000000001/download',
      { actor: 'ana' },
      { raw: true, accept: 'text/csv' },
    );
    expect(calls[0].init.headers.Accept).toBe('text/csv');
    expect(result.data).toBeNull();
    expect(await result.response?.text()).toBe('a,b\n');
  });

  it('still turns a raw request error into an ApiError and reports a lost session', async () => {
    const onUnauthenticated = vi.fn();
    const { fn } = fakeFetch([jsonResponse(401, { code: 'SESSION_EXPIRED', title: 'Expired.' })]);
    const api = createApiClient({ fetch: fn, onUnauthenticated });
    await expect(
      api.post('/reports/exports/01KB0EXP000000000000000001/download', {}, { raw: true }),
    ).rejects.toBeInstanceOf(ApiError);
    expect(onUnauthenticated).toHaveBeenCalledTimes(1);
  });

  it('sends JSON headers, same-origin credentials and builds the URL from baseUrl', async () => {
    const { fn, calls } = fakeFetch([jsonResponse(200, { data: { id: '1' } })]);
    const api = createApiClient({ fetch: fn });
    const result = await api.get('/employees/1');
    expect(calls[0].url).toBe('/api/v1/employees/1');
    expect(calls[0].init.method).toBe('GET');
    expect(calls[0].init.credentials).toBe('same-origin');
    expect(calls[0].init.headers.Accept).toBe('application/json');
    expect(calls[0].init.headers['Content-Type']).toBeUndefined();
    expect(result).toEqual({ status: 200, data: { id: '1' }, meta: null, links: null, etag: null });
  });

  it('encodes query parameters, including nested page and filter objects', async () => {
    const { fn, calls } = fakeFetch([jsonResponse(200, { data: [] })]);
    const api = createApiClient({ fetch: fn });
    await api.get('/employees', { query: { page: { number: 2, size: 25 }, sort: 'name,-hired', q: 'ana', x: null } });
    const url = new URL(calls[0].url, 'https://example.test');
    expect(url.pathname).toBe('/api/v1/employees');
    expect(url.searchParams.get('page[number]')).toBe('2');
    expect(url.searchParams.get('page[size]')).toBe('25');
    expect(url.searchParams.get('sort')).toBe('name,-hired');
    expect(url.searchParams.get('q')).toBe('ana');
    expect(url.searchParams.has('x')).toBe(false);
  });

  it('returns data, meta and links of a list response', async () => {
    const meta = { page: { number: 1, size: 25, total: 1, total_pages: 1 } };
    const links = { next: null, prev: null };
    const { fn } = fakeFetch([jsonResponse(200, { data: [{ id: '1' }], meta, links })]);
    const result = await createApiClient({ fetch: fn }).get('/employees');
    expect(result.data).toEqual([{ id: '1' }]);
    expect(result.meta).toEqual(meta);
    expect(result.links).toEqual(links);
  });

  it('sends X-XSRF-TOKEN (decoded cookie) on POST but not on GET', async () => {
    const { fn, calls } = fakeFetch([jsonResponse(200, { data: null }), jsonResponse(201, { data: { id: '9' } })]);
    const api = createApiClient({ fetch: fn });
    await api.get('/things');
    await api.post('/things', { name: 'x' });
    expect(calls[0].init.headers['X-XSRF-TOKEN']).toBeUndefined();
    expect(calls[1].init.headers['X-XSRF-TOKEN']).toBe('abc==123');
    expect(calls[1].init.headers['Content-Type']).toBe('application/json');
    expect(calls[1].init.body).toBe('{"name":"x"}');
  });

  it('sends the CSRF header on PUT, PATCH and DELETE too', async () => {
    const { fn, calls } = fakeFetch([jsonResponse(204), jsonResponse(204), jsonResponse(204)]);
    const api = createApiClient({ fetch: fn });
    await api.put('/a', { x: 1 });
    await api.patch('/a', { x: 1 });
    const result = await api.del('/a');
    expect(calls.map((c) => c.init.method)).toEqual(['PUT', 'PATCH', 'DELETE']);
    expect(calls.every((c) => c.init.headers['X-XSRF-TOKEN'] === 'abc==123')).toBe(true);
    expect(result).toEqual({ status: 204, data: null, meta: null, links: null, etag: null });
  });

  it('adds an Idempotency-Key only when idempotent', async () => {
    const { fn, calls } = fakeFetch([jsonResponse(201, { data: null }), jsonResponse(201, { data: null })]);
    const api = createApiClient({ fetch: fn });
    await api.post('/sales', { a: 1 });
    await api.post('/sales', { a: 1 }, { idempotent: true });
    expect(calls[0].init.headers['Idempotency-Key']).toBeUndefined();
    expect(calls[1].init.headers['Idempotency-Key']).toMatch(/^[0-9A-HJKMNP-TV-Z]{26}$/);
  });

  it('uses a caller-supplied idempotency key', async () => {
    const { fn, calls } = fakeFetch([jsonResponse(201, { data: null })]);
    await createApiClient({ fetch: fn }).post('/sales', {}, { idempotent: true, idempotencyKey: 'KEY-1' });
    expect(calls[0].init.headers['Idempotency-Key']).toBe('KEY-1');
  });

  it('on 419 fetches the CSRF cookie once and retries with the same Idempotency-Key', async () => {
    const { fn, calls } = fakeFetch([
      jsonResponse(419, { status: 419, code: 'CSRF_TOKEN_MISMATCH', title: 'Page expired.' }),
      new Response(null, { status: 204 }),
      jsonResponse(201, { data: { id: 's1' } }),
    ]);
    const api = createApiClient({ fetch: fn });
    const result = await api.post('/sales', { total_centavos: 100 }, { idempotent: true });
    expect(calls).toHaveLength(3);
    expect(calls[1].url).toBe('/api/v1/auth/csrf');
    expect(calls[1].init.method).toBe('GET');
    expect(calls[1].init.credentials).toBe('same-origin');
    expect(calls[2].url).toBe('/api/v1/sales');
    expect(calls[2].init.headers['Idempotency-Key']).toBe(calls[0].init.headers['Idempotency-Key']);
    expect(result.data).toEqual({ id: 's1' });
  });

  it('re-reads the XSRF cookie for the retry after a 419', async () => {
    // The first two calls are answered by the one-off implementations below, the third from the queue.
    const { fn, calls } = fakeFetch([jsonResponse(200, { data: null })]);
    fn.mockImplementationOnce(async (url, init) => {
      calls.push({ url, init });
      return /** @type {Response} */ (jsonResponse(419, { code: 'CSRF_TOKEN_MISMATCH' }));
    });
    fn.mockImplementationOnce(async (url, init) => {
      calls.push({ url, init });
      setCookie('XSRF-TOKEN=fresh; path=/');
      return new Response(null, { status: 204 });
    });
    await createApiClient({ fetch: fn }).post('/x', {});
    expect(calls[2].init.headers['X-XSRF-TOKEN']).toBe('fresh');
  });

  it('gives up after one 419 retry', async () => {
    const { fn, calls } = fakeFetch([
      jsonResponse(419, { code: 'CSRF_TOKEN_MISMATCH' }),
      new Response(null, { status: 204 }),
      jsonResponse(419, { code: 'CSRF_TOKEN_MISMATCH', title: 'Page expired.' }),
    ]);
    const error = await createApiClient({ fetch: fn })
      .post('/x', {})
      .catch((e) => e);
    expect(calls).toHaveLength(3);
    expect(error).toBeInstanceOf(ApiError);
    expect(error.status).toBe(419);
  });

  it('turns a problem+json 422 into an ApiError with code, errors and traceId', async () => {
    const problem = {
      type: 'https://example.test/problems/validation-failed',
      title: 'Your request has invalid fields.',
      status: 422,
      detail: '1 field needs attention.',
      code: 'VALIDATION_FAILED',
      errors: { tin: ['TIN must be 9 or 12 digits.'] },
      trace_id: '01JTRACE',
    };
    const { fn } = fakeFetch([jsonResponse(422, problem)]);
    const error = await createApiClient({ fetch: fn })
      .post('/employees', { tin: '1' })
      .catch((e) => e);
    expect(error).toBeInstanceOf(ApiError);
    expect(error).toBeInstanceOf(Error);
    expect(error.status).toBe(422);
    expect(error.code).toBe('VALIDATION_FAILED');
    expect(error.title).toBe('Your request has invalid fields.');
    expect(error.detail).toBe('1 field needs attention.');
    expect(error.errors).toEqual({ tin: ['TIN must be 9 or 12 digits.'] });
    expect(error.traceId).toBe('01JTRACE');
    expect(error.retryAfter).toBeNull();
    expect(error.message).toBe('1 field needs attention.');
  });

  it('keeps well-formed path-specific problems of a publish failure (spec 08)', async () => {
    const body = {
      status: 422,
      code: 'CATALOG_PUBLISH_INVALID',
      title: 'This profile cannot be published yet.',
      problems: [
        { path: 'pages', message: 'Add at least one subpage.' },
        { path: 'pages.0.items.2.attributes.isbn', message: 'ISBN is not valid.', code: 'X' },
        { path: 3, message: 'dropped' },
        'dropped',
      ],
    };
    const { fn } = fakeFetch([jsonResponse(422, body)]);
    const error = await createApiClient({ fetch: fn })
      .post('/catalog/profiles/x/publish', {})
      .catch((e) => e);
    expect(error.problems).toEqual([
      { path: 'pages', message: 'Add at least one subpage.' },
      { path: 'pages.0.items.2.attributes.isbn', message: 'ISBN is not valid.', code: 'X' },
    ]);
  });

  it('keeps extension members such as the quote of a 409 PRICE_CHANGED (spec 09)', async () => {
    const body = {
      status: 409,
      code: 'PRICE_CHANGED',
      title: 'Conflict',
      trace_id: 'T',
      quote: { amount_due_centavos: 12_000 },
    };
    const { fn } = fakeFetch([jsonResponse(409, body)]);
    const error = await createApiClient({ fetch: fn })
      .post('/pos/sales', {})
      .catch((e) => e);
    expect(error.extensions).toEqual({ quote: { amount_due_centavos: 12_000 } });
  });

  it('gives an error without a problem body a generic code and message', async () => {
    const { fn } = fakeFetch([new Response('<html>Bad gateway</html>', { status: 502 })]);
    const error = await createApiClient({ fetch: fn })
      .get('/x')
      .catch((e) => e);
    expect(error).toBeInstanceOf(ApiError);
    expect(error.status).toBe(502);
    expect(error.code).toBe('HTTP_502');
    expect(error.errors).toEqual({});
    expect(error.message).not.toContain('html');
  });

  it('on 401 calls onUnauthenticated, then rejects', async () => {
    const onUnauthenticated = vi.fn();
    const { fn } = fakeFetch([jsonResponse(401, { status: 401, code: 'UNAUTHENTICATED', title: 'Please sign in.' })]);
    const error = await createApiClient({ fetch: fn, onUnauthenticated })
      .get('/me')
      .catch((e) => e);
    expect(onUnauthenticated).toHaveBeenCalledTimes(1);
    expect(onUnauthenticated.mock.calls[0][0]).toBe(error);
    expect(error).toBeInstanceOf(ApiError);
    expect(error.code).toBe('UNAUTHENTICATED');
  });

  it('on 429 reads Retry-After seconds', async () => {
    const { fn } = fakeFetch([
      jsonResponse(429, { code: 'RATE_LIMITED', title: 'Too many requests.' }, { 'Retry-After': '30' }),
    ]);
    const error = await createApiClient({ fetch: fn })
      .get('/x')
      .catch((e) => e);
    expect(error.status).toBe(429);
    expect(error.retryAfter).toBe(30);
  });

  it('reads an HTTP-date Retry-After as seconds from now', async () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date('2026-11-30T00:00:00Z'));
    try {
      const { fn } = fakeFetch([
        jsonResponse(429, { code: 'RATE_LIMITED' }, { 'Retry-After': 'Mon, 30 Nov 2026 00:01:00 GMT' }),
      ]);
      const error = await createApiClient({ fetch: fn })
        .get('/x')
        .catch((e) => e);
      expect(error.retryAfter).toBe(60);
    } finally {
      vi.useRealTimers();
    }
  });

  it('turns a network failure into ApiError status 0 NETWORK_ERROR', async () => {
    const { fn } = fakeFetch([new TypeError('Failed to fetch')]);
    const error = await createApiClient({ fetch: fn })
      .get('/x')
      .catch((e) => e);
    expect(error).toBeInstanceOf(ApiError);
    expect(error.status).toBe(0);
    expect(error.code).toBe('NETWORK_ERROR');
  });

  it('lets an abort propagate unchanged', async () => {
    const abort = new DOMException('The operation was aborted.', 'AbortError');
    const { fn, calls } = fakeFetch([abort]);
    const controller = new AbortController();
    const error = await createApiClient({ fetch: fn })
      .get('/x', { signal: controller.signal })
      .catch((e) => e);
    expect(error).toBe(abort);
    expect(calls[0].init.signal).toBe(controller.signal);
  });

  it('forwards If-Match and reads the ETag response header', async () => {
    const { fn, calls } = fakeFetch([jsonResponse(200, { data: { id: '1' } }, { ETag: '"v2"' })]);
    const result = await createApiClient({ fetch: fn }).patch('/employees/1', { name: 'B' }, { ifMatch: '"v1"' });
    expect(calls[0].init.headers['If-Match']).toBe('"v1"');
    expect(result.etag).toBe('"v2"');
  });

  it('falls back to meta.etag when the header is absent', async () => {
    const { fn } = fakeFetch([jsonResponse(200, { data: {}, meta: { etag: '"m1"' } })]);
    const result = await createApiClient({ fetch: fn }).get('/settings');
    expect(result.etag).toBe('"m1"');
  });

  // A CDN that compresses the response (Cloudflare on preview) rewrites the header to a weak tag, which the
  // server's strong If-Match comparison rejects with 412. The body's meta.etag is never rewritten.
  it('prefers meta.etag over a header a CDN weakened', async () => {
    const { fn } = fakeFetch([jsonResponse(200, { data: {}, meta: { etag: '"m1"' } }, { ETag: 'W/"m1"' })]);
    const result = await createApiClient({ fetch: fn }).get('/users/1');
    expect(result.etag).toBe('"m1"');
  });

  it('strips a weak prefix when only the header carries the tag', async () => {
    const { fn } = fakeFetch([jsonResponse(200, { data: {} }, { ETag: 'W/"v2"' })]);
    const result = await createApiClient({ fetch: fn }).get('/users/1');
    expect(result.etag).toBe('"v2"');
  });

  it('returns an unwrapped JSON body as data (health endpoint)', async () => {
    const { fn } = fakeFetch([jsonResponse(200, { status: 'ok', version: '0.1.0' })]);
    const result = await createApiClient({ fetch: fn }).get('/health');
    expect(result.data).toEqual({ status: 'ok', version: '0.1.0' });
  });

  it('rejects a success response that is not valid JSON', async () => {
    const { fn } = fakeFetch([new Response('not json', { status: 200 })]);
    const error = await createApiClient({ fetch: fn })
      .get('/x')
      .catch((e) => e);
    expect(error).toBeInstanceOf(ApiError);
    expect(error.code).toBe('INVALID_RESPONSE');
  });

  it('honours a custom baseUrl and csrfCookiePath', async () => {
    const { fn, calls } = fakeFetch([
      jsonResponse(419, { code: 'CSRF_TOKEN_MISMATCH' }),
      new Response(null, { status: 204 }),
      jsonResponse(200, { data: null }),
    ]);
    await createApiClient({ fetch: fn, baseUrl: '/api/v2', csrfCookiePath: '/csrf' }).request('post', '/x', {
      body: {},
    });
    expect(calls.map((c) => c.url)).toEqual(['/api/v2/x', '/csrf', '/api/v2/x']);
    expect(calls[0].init.method).toBe('POST');
  });
});

describe('createApiClient — authentication (spec 05)', () => {
  const reauthProblem = () =>
    jsonResponse(401, { status: 401, code: 'REAUTH_REQUIRED', title: 'Confirm your identity to continue.' });

  it('uses /api/v1/auth/csrf as the default CSRF path', async () => {
    const { fn, calls } = fakeFetch([
      jsonResponse(419, { code: 'CSRF_TOKEN_MISMATCH' }),
      new Response(null, { status: 204 }),
      jsonResponse(200, { data: null }),
    ]);
    await createApiClient({ fetch: fn }).post('/x', {});
    expect(calls[1].url).toBe('/api/v1/auth/csrf');
  });

  it('on REAUTH_REQUIRED awaits onReauthRequired and retries once with the same body and Idempotency-Key', async () => {
    const onReauthRequired = vi.fn(async () => true);
    const onUnauthenticated = vi.fn();
    const { fn, calls } = fakeFetch([reauthProblem(), jsonResponse(200, { data: { ok: true } })]);
    const api = createApiClient({ fetch: fn, onReauthRequired, onUnauthenticated });
    const result = await api.put('/users/1/roles', { roles: ['HR'] }, { idempotent: true });
    expect(onReauthRequired).toHaveBeenCalledTimes(1);
    expect(onUnauthenticated).not.toHaveBeenCalled();
    expect(calls).toHaveLength(2);
    expect(calls[1].init.method).toBe('PUT');
    expect(calls[1].init.body).toBe('{"roles":["HR"]}');
    expect(calls[1].init.headers['Idempotency-Key']).toBeTruthy();
    expect(calls[1].init.headers['Idempotency-Key']).toBe(calls[0].init.headers['Idempotency-Key']);
    expect(result.data).toEqual({ ok: true });
  });

  it('throws the original error when the reauth dialog is cancelled', async () => {
    const onReauthRequired = vi.fn(async () => false);
    const { fn, calls } = fakeFetch([reauthProblem()]);
    const error = await createApiClient({ fetch: fn, onReauthRequired })
      .del('/me/mfa')
      .catch((e) => e);
    expect(error).toBeInstanceOf(ApiError);
    expect(error.code).toBe('REAUTH_REQUIRED');
    expect(calls).toHaveLength(1);
  });

  it('throws a second REAUTH_REQUIRED after the retry instead of looping', async () => {
    const onReauthRequired = vi.fn(async () => true);
    const { fn, calls } = fakeFetch([reauthProblem(), reauthProblem()]);
    const error = await createApiClient({ fetch: fn, onReauthRequired })
      .post('/me/mfa/recovery-codes')
      .catch((e) => e);
    expect(error.code).toBe('REAUTH_REQUIRED');
    expect(onReauthRequired).toHaveBeenCalledTimes(1);
    expect(calls).toHaveLength(2);
  });

  it('throws REAUTH_REQUIRED unchanged without an onReauthRequired option', async () => {
    const { fn } = fakeFetch([reauthProblem()]);
    const error = await createApiClient({ fetch: fn })
      .post('/x')
      .catch((e) => e);
    expect(error.code).toBe('REAUTH_REQUIRED');
  });

  it('passes SESSION_EXPIRED to onUnauthenticated', async () => {
    const onUnauthenticated = vi.fn();
    const { fn } = fakeFetch([jsonResponse(401, { code: 'SESSION_EXPIRED', title: 'Your session expired.' })]);
    await createApiClient({ fetch: fn, onUnauthenticated })
      .get('/users')
      .catch(() => {});
    expect(onUnauthenticated).toHaveBeenCalledTimes(1);
    expect(onUnauthenticated.mock.calls[0][0].code).toBe('SESSION_EXPIRED');
  });

  it('does not treat wrong credentials or a wrong code as a lost session', async () => {
    const onUnauthenticated = vi.fn();
    const { fn } = fakeFetch([
      jsonResponse(401, { code: 'AUTH_INVALID_CREDENTIALS', title: 'Invalid username or password.' }),
      jsonResponse(401, { code: 'AUTH_MFA_INVALID', title: 'Invalid code.' }),
    ]);
    const api = createApiClient({ fetch: fn, onUnauthenticated });
    await api.post('/auth/login', {}).catch(() => {});
    await api.post('/auth/mfa/verify', {}).catch(() => {});
    expect(onUnauthenticated).not.toHaveBeenCalled();
  });

  it('skips onUnauthenticated for a request made with skipAuthHandler', async () => {
    const onUnauthenticated = vi.fn();
    const { fn } = fakeFetch([jsonResponse(401, { code: 'UNAUTHENTICATED' })]);
    const error = await createApiClient({ fetch: fn, onUnauthenticated })
      .get('/auth/me', { skipAuthHandler: true })
      .catch((e) => e);
    expect(error.status).toBe(401);
    expect(onUnauthenticated).not.toHaveBeenCalled();
  });

  it('calls onResponse for every answer except a 401', async () => {
    const onResponse = vi.fn();
    const { fn } = fakeFetch([
      jsonResponse(200, { data: null }),
      jsonResponse(422, { code: 'VALIDATION' }),
      jsonResponse(401, { code: 'UNAUTHENTICATED' }),
    ]);
    const api = createApiClient({ fetch: fn, onResponse });
    await api.get('/a');
    await api.post('/b', {}).catch(() => {});
    await api.get('/c').catch(() => {});
    expect(onResponse).toHaveBeenCalledTimes(2);
  });

  it('does not call onResponse when the server is unreachable', async () => {
    const onResponse = vi.fn();
    const { fn } = fakeFetch([new TypeError('Failed to fetch')]);
    await createApiClient({ fetch: fn, onResponse })
      .get('/a')
      .catch(() => {});
    expect(onResponse).not.toHaveBeenCalled();
  });
});

describe('createApiClient — privacy acknowledgment (spec 06, Review Focus 3)', () => {
  const ackProblem = () =>
    jsonResponse(403, { status: 403, code: 'PRIVACY_ACK_REQUIRED', title: 'Acknowledge the privacy notice.' });

  it('on 403 PRIVACY_ACK_REQUIRED awaits onPrivacyAckRequired and retries once with the same key', async () => {
    const onPrivacyAckRequired = vi.fn(async () => true);
    const { fn, calls } = fakeFetch([ackProblem(), jsonResponse(200, { data: { ok: true } })]);
    const api = createApiClient({ fetch: fn, onPrivacyAckRequired });
    const result = await api.post('/users', { username: 'x' }, { idempotent: true });
    expect(onPrivacyAckRequired).toHaveBeenCalledTimes(1);
    expect(calls).toHaveLength(2);
    expect(calls[1].init.body).toBe('{"username":"x"}');
    expect(calls[1].init.headers['Idempotency-Key']).toBe(calls[0].init.headers['Idempotency-Key']);
    expect(result.data).toEqual({ ok: true });
  });

  it('throws the 403 when the user did not acknowledge (signed out instead)', async () => {
    const onPrivacyAckRequired = vi.fn(async () => false);
    const { fn, calls } = fakeFetch([ackProblem()]);
    const error = await createApiClient({ fetch: fn, onPrivacyAckRequired })
      .get('/users')
      .catch((e) => e);
    expect(error).toBeInstanceOf(ApiError);
    expect(error.code).toBe('PRIVACY_ACK_REQUIRED');
    expect(calls).toHaveLength(1);
  });

  it('retries only once: a second PRIVACY_ACK_REQUIRED is thrown', async () => {
    const onPrivacyAckRequired = vi.fn(async () => true);
    const { fn, calls } = fakeFetch([ackProblem(), ackProblem()]);
    const error = await createApiClient({ fetch: fn, onPrivacyAckRequired })
      .get('/users')
      .catch((e) => e);
    expect(error.code).toBe('PRIVACY_ACK_REQUIRED');
    expect(onPrivacyAckRequired).toHaveBeenCalledTimes(1);
    expect(calls).toHaveLength(2);
  });

  it('does not call the hook for other 403s', async () => {
    const onPrivacyAckRequired = vi.fn(async () => true);
    const { fn } = fakeFetch([jsonResponse(403, { status: 403, code: 'FORBIDDEN', title: 'No.' })]);
    const error = await createApiClient({ fetch: fn, onPrivacyAckRequired })
      .get('/users')
      .catch((e) => e);
    expect(error.code).toBe('FORBIDDEN');
    expect(onPrivacyAckRequired).not.toHaveBeenCalled();
  });

  it('then handles REAUTH_REQUIRED on the retried request', async () => {
    const onPrivacyAckRequired = vi.fn(async () => true);
    const onReauthRequired = vi.fn(async () => true);
    const { fn, calls } = fakeFetch([
      ackProblem(),
      jsonResponse(401, { status: 401, code: 'REAUTH_REQUIRED', title: 'Confirm.' }),
      jsonResponse(200, { data: 1 }),
    ]);
    const result = await createApiClient({ fetch: fn, onPrivacyAckRequired, onReauthRequired }).post('/x', {});
    expect(result.data).toBe(1);
    expect(calls).toHaveLength(3);
  });
});
