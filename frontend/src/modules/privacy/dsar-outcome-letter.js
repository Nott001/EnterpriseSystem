// @ts-check
/**
 * The DSAR outcome letter (spec 12 §2.1, ADR 037 item 12). It is rendered in the browser as a
 * printable article; there is no server-side PDF. Every erased, blocked or held category is
 * listed with its legal basis and, for blocked data, the date the retention period ends.
 */
import { html } from '../../core/html.js';
import { DEFAULT_REGIONAL, formatDate } from '../../core/regional.js';
import { dsarTypeLabel, text } from './shared.js';

/**
 * The categories from `outcome_summary`, accepting either a list or `{ categories: [...] }`.
 * @param {any} dsar
 * @returns {any[]}
 */
export function outcomeCategories(dsar) {
  const summary = dsar?.outcome_summary;
  if (Array.isArray(summary)) return summary;
  if (Array.isArray(summary?.categories)) return summary.categories;
  if (Array.isArray(dsar?.outcome?.categories)) return dsar.outcome.categories;
  return [];
}

/** @type {Record<string, string>} */
const OUTCOME = {
  erase: 'Erased',
  erased: 'Erased',
  anonymize: 'Anonymized',
  anonymized: 'Anonymized',
  block: 'Blocked until retention ends',
  blocked: 'Blocked until retention ends',
  held: 'Retained under legal hold',
  retain: 'Retained',
  retained: 'Retained',
};

/** @param {string} outcome */
const outcomeLabel = (outcome) => OUTCOME[outcome] ?? text(outcome).replaceAll('_', ' ');

/** @param {string | null | undefined} value @param {import('../../core/regional.js').Regional} regional */
const day = (value, regional) => (value ? formatDate(value, regional) : '—');

/**
 * @param {any} dsar
 * @param {{ regional?: import('../../core/regional.js').Regional, printable?: boolean }} [options]
 * @returns {DocumentFragment}
 */
export function renderOutcomeLetter(dsar, { regional = DEFAULT_REGIONAL, printable = true } = {}) {
  const categories = outcomeCategories(dsar);
  const reference = text(dsar?.id ?? dsar?.ulid, '');
  const summaryText = text(dsar?.outcome_summary?.summary ?? dsar?.outcome ?? '', '');
  return html`<article class="card" data-outcome-letter aria-labelledby="outcome-letter-title">
    <div class="card__head">
      <div>
        <h2 class="card__title" id="outcome-letter-title">Outcome letter</h2>
        <p class="card__sub">Data subject request ${reference || '—'} · ${dsarTypeLabel(String(dsar?.type ?? ''))}</p>
      </div>
      ${printable ? html`<button type="button" class="btn btn--neutral btn--sm" data-print-letter>Print</button>` : null}
    </div>
    <div class="card__body stack">
      <p>
        We have completed our review of your request received on
        <strong>${day(dsar?.received_at, regional)}</strong>. This letter records what we did with each category of
        personal data.
      </p>
      ${
        categories.length === 0
          ? html`<p>${summaryText || 'No category breakdown was recorded for this request.'}</p>`
          : html`<div class="table-wrap" role="region" aria-label="Outcome by data category" tabindex="0">
              <table class="table">
                <caption class="visually-hidden">
                  Outcome by data category
                </caption>
                <thead>
                  <tr>
                    <th scope="col">Data category</th>
                    <th scope="col">Outcome</th>
                    <th scope="col">Legal basis / reason</th>
                    <th scope="col">Retention ends</th>
                  </tr>
                </thead>
                <tbody>
                  ${categories.map(
                    (/** @type {any} */ c) =>
                      html`<tr>
                        <td>${text(c.category ?? c.name)}</td>
                        <td>${outcomeLabel(String(c.outcome ?? c.result ?? ''))}</td>
                        <td>${text(c.basis ?? c.basis_note ?? c.reason)}</td>
                        <td>${day(c.retain_until ?? c.retention_ends_at, regional)}</td>
                      </tr>`,
                  )}
                </tbody>
              </table>
            </div>`
      }
      ${dsar?.legal_basis_note ? html`<p><strong>Legal basis:</strong> ${String(dsar.legal_basis_note)}</p>` : null}
      <p class="text-muted">
        If you believe this outcome is wrong, you may contact our Data Protection Officer and ask us to review it.
      </p>
    </div>
  </article>`;
}
