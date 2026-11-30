import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '../../core/errors.js';
import { createRawRequest } from './raw-request.js';

const problemResponse = (/** @type {number} */ status, /** @type {Record<string, unknown>} */ body) =>
  Response.json(body, { status, headers: { 'Content-Type': 'application/problem+json' } });

describe('createRawRequest', () => {
  beforeEach(() => {
    document.cookie = 'XSRF-TOKEN=tok%3D1';
  });

  it('sends FormData as is, with the XSRF header and no JSON content type', async () => {
    const fetch = vi.fn(async () => new Response('ok', { status: 200 }));
    const raw = createRawRequest({ fetch });
    const form = new FormData();
    form.append('logo', new File(['x'], 'a.png', { type: 'image/png' }));
    const response = await raw('POST', '/settings/company/logo', { body: form });
    expect(await response.text()).toBe('ok');
    const [, init] = fetch.mock.calls[0];
    expect(init.body).toBe(form);
    expect(init.headers['X-XSRF-TOKEN']).toBe('tok=1');
    expect(init.headers['Content-Type']).toBeUndefined();
    expect(init.credentials).toBe('same-origin');
  });

  it('sends a plain object as JSON', async () => {
    const fetch = vi.fn(async () => new Response('a,b', { status: 200, headers: { 'Content-Type': 'text/csv' } }));
    const raw = createRawRequest({ fetch });
    await raw('POST', '/audit-logs/export', { body: { actor: 'ana' }, accept: 'text/csv' });
    const [, init] = fetch.mock.calls[0];
    expect(init.headers['Content-Type']).toBe('application/json');
    expect(init.headers.Accept).toBe('text/csv');
    expect(JSON.parse(init.body)).toEqual({ actor: 'ana' });
  });

  it('turns Problem Details into ApiError', async () => {
    const fetch = vi.fn(async () =>
      problemResponse(422, { code: 'EXPORT_TOO_LARGE', title: 'Too many rows', detail: 'Narrow the filters.' }),
    );
    const raw = createRawRequest({ fetch });
    const error = await raw('POST', '/audit-logs/export', { body: {} }).catch((e) => e);
    expect(error).toBeInstanceOf(ApiError);
    expect(error.code).toBe('EXPORT_TOO_LARGE');
    expect(error.detail).toBe('Narrow the filters.');
  });

  it('asks for re-authentication on 401 REAUTH_REQUIRED and retries once', async () => {
    const fetch = vi
      .fn()
      .mockResolvedValueOnce(problemResponse(401, { code: 'REAUTH_REQUIRED', title: 'Confirm it is you' }))
      .mockResolvedValueOnce(new Response('done', { status: 200 }));
    const onReauthRequired = vi.fn(async () => true);
    const raw = createRawRequest({ fetch, onReauthRequired });
    const response = await raw('POST', '/audit-logs/export', { body: {} });
    expect(onReauthRequired).toHaveBeenCalledTimes(1);
    expect(fetch).toHaveBeenCalledTimes(2);
    expect(await response.text()).toBe('done');
  });

  it('rejects when re-authentication is cancelled', async () => {
    const fetch = vi.fn(async () => problemResponse(401, { code: 'REAUTH_REQUIRED', title: 'Confirm it is you' }));
    const raw = createRawRequest({ fetch, onReauthRequired: async () => false });
    const error = await raw('POST', '/x', {}).catch((e) => e);
    expect(error.code).toBe('REAUTH_REQUIRED');
    expect(fetch).toHaveBeenCalledTimes(1);
  });

  it('refreshes the CSRF cookie once on 419', async () => {
    const fetch = vi
      .fn()
      .mockResolvedValueOnce(new Response('', { status: 419 }))
      .mockResolvedValueOnce(new Response('', { status: 204 }))
      .mockResolvedValueOnce(new Response('ok', { status: 200 }));
    const raw = createRawRequest({ fetch });
    await raw('POST', '/x', {});
    expect(fetch.mock.calls.map((c) => c[0])).toEqual(['/api/v1/x', '/api/v1/auth/csrf', '/api/v1/x']);
  });

  it('reports a network failure as NETWORK_ERROR', async () => {
    const fetch = vi.fn(async () => {
      throw new TypeError('offline');
    });
    const error = await createRawRequest({ fetch })('GET', '/x').catch((e) => e);
    expect(error.code).toBe('NETWORK_ERROR');
  });
});
