// @ts-check
/**
 * Privacy Center API wrappers (spec 12). Paths are relative to `/api/v1`; the shared api-client
 * adds CSRF, step-up (re-auth) and the privacy acknowledgment retry. DSAR and incident writes
 * that need `If-Match` take the ETag the server sent, and anonymize carries an Idempotency-Key.
 */

/** @param {string} value */
const enc = (value) => encodeURIComponent(value);
/** @param {string} id */
const dsarPath = (id) => `/privacy/dsars/${enc(id)}`;
/** @param {string} id */
const incidentPath = (id) => `/privacy/incidents/${enc(id)}`;

/**
 * @param {import('../../../core/api-client.js').ApiClient} api
 */
export function createPrivacyApi(api) {
  return {
    /** @param {Record<string, unknown>} [query] */
    listDsars: (query) => api.get('/privacy/dsars', { query }),
    /** @param {string} id */
    getDsar: (id) => api.get(dsarPath(id)),
    /** @param {Record<string, unknown>} body */
    createDsar: (body) => api.post('/privacy/dsars', body, { idempotent: true }),
    /**
     * @param {string} id
     * @param {Record<string, unknown>} body
     * @param {string | null} [etag]
     */
    patchDsar: (id, body, etag) => api.patch(dsarPath(id), body, { ifMatch: etag ?? undefined }),
    /** @param {string} id */
    verifyDsarIdentity: (id) => api.post(`${dsarPath(id)}/verify-identity`),
    /** @param {string} id */
    exportDsar: (id) => api.post(`${dsarPath(id)}/export`),
    /**
     * @param {string} id
     * @param {string} [idempotencyKey]
     */
    anonymizeDsar: (id, idempotencyKey) =>
      api.post(`${dsarPath(id)}/anonymize`, undefined, { idempotent: true, idempotencyKey }),
    /**
     * @param {string} id
     * @param {Record<string, unknown>} [body]
     */
    closeDsar: (id, body) => api.post(`${dsarPath(id)}/close`, body),
    /**
     * @param {string} id
     * @param {FormData} body
     */
    addDsarAttachment: (id, body) => api.post(`${dsarPath(id)}/attachments`, body),
    /**
     * @param {string} id
     * @param {string} attachmentId
     */
    downloadDsarAttachment: (id, attachmentId) =>
      api.get(`${dsarPath(id)}/attachments/${enc(attachmentId)}`, { raw: true }),

    listRetentionRules: () => api.get('/privacy/retention-rules'),
    /**
     * @param {Array<{ category: string, retain_days: number, basis_note: string }>} rules
     * @param {string} reason
     */
    updateRetentionRules: (rules, reason) => api.put('/privacy/retention-rules', { rules, reason }),
    dryRunRetention: () => api.post('/privacy/retention/dry-run'),

    /** @param {Record<string, unknown>} [query] */
    listLegalHolds: (query) => api.get('/privacy/legal-holds', { query }),
    /** @param {Record<string, unknown>} body */
    placeLegalHold: (body) => api.post('/privacy/legal-holds', body),
    /**
     * @param {string} id
     * @param {string} reason
     */
    releaseLegalHold: (id, reason) => api.post(`/privacy/legal-holds/${enc(id)}/release`, { reason }),

    /** @param {Record<string, unknown>} [query] */
    listConsents: (query) => api.get('/privacy/consents', { query }),
    /** @param {string} employeeId */
    withdrawPhotoConsent: (employeeId) =>
      api.post(`/employees/${enc(employeeId)}/consents/photo/withdraw`),

    /** @param {Record<string, unknown>} [query] */
    listAcknowledgments: (query) => api.get('/privacy/acknowledgments', { query }),

    /** @param {Record<string, unknown>} [query] */
    listIncidents: (query) => api.get('/privacy/incidents', { query }),
    /** @param {string} id */
    getIncident: (id) => api.get(incidentPath(id)),
    /** @param {Record<string, unknown>} body */
    createIncident: (body) => api.post('/privacy/incidents', body, { idempotent: true }),
    /**
     * @param {string} id
     * @param {Record<string, unknown>} body
     * @param {string | null} [etag]
     */
    patchIncident: (id, body, etag) => api.patch(incidentPath(id), body, { ifMatch: etag ?? undefined }),
    /**
     * @param {string} id
     * @param {Record<string, unknown>} body
     */
    addIncidentEvent: (id, body) => api.post(`${incidentPath(id)}/events`, body),
    /**
     * @param {string} id
     * @param {Record<string, unknown>} [body]
     */
    closeIncident: (id, body) => api.post(`${incidentPath(id)}/close`, body),
  };
}
