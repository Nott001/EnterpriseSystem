import { describe, expect, it } from 'vitest';
import { ApiError } from './errors.js';

describe('ApiError', () => {
  it('carries the Problem Details fields', () => {
    const error = new ApiError({
      status: 409,
      code: 'SHIFT_ALREADY_OPEN',
      title: 'A shift is already open.',
      detail: 'Close the open shift first.',
      errors: {},
      traceId: '01JTRACE',
      retryAfter: null,
    });
    expect(error).toBeInstanceOf(Error);
    expect(error.name).toBe('ApiError');
    expect(error.status).toBe(409);
    expect(error.code).toBe('SHIFT_ALREADY_OPEN');
    expect(error.title).toBe('A shift is already open.');
    expect(error.detail).toBe('Close the open shift first.');
    expect(error.traceId).toBe('01JTRACE');
    expect(error.message).toBe('Close the open shift first.');
  });

  it('defaults optional fields', () => {
    const error = new ApiError({ status: 500, code: 'HTTP_500', title: 'Something went wrong.' });
    expect(error.detail).toBeNull();
    expect(error.errors).toEqual({});
    expect(error.traceId).toBeNull();
    expect(error.retryAfter).toBeNull();
    expect(error.message).toBe('Something went wrong.');
  });
});
