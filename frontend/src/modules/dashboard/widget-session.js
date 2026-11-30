// @ts-check
/**
 * What the dashboard widgets need from the session: the regional settings and permission checks.
 * @typedef {object} WidgetSession
 * @property {() => { regional?: import('../../core/regional.js').Regional } | null} me
 * @property {(code: string) => boolean} can
 */
import { html } from '../../core/html.js';
import { DEFAULT_REGIONAL } from '../../core/regional.js';

/** @param {WidgetSession} session */
export const regionalOf = (session) => session.me()?.regional ?? DEFAULT_REGIONAL;

/** @param {string} id */
export const icon = (id) =>
  html`<svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#${id}"></use></svg>`;

/**
 * One fact in a widget's definition list.
 * @param {string} label
 * @param {unknown} value
 */
export const fact = (label, value) =>
  html`<div class="dash-facts__row">
    <dt>${label}</dt>
    <dd>${value}</dd>
  </div>`;

/**
 * A tag whose meaning is in its text, never in its colour alone.
 * @param {string} label
 * @param {'green' | 'red' | 'gray' | 'amber'} tone
 * @param {string} iconId
 */
export const statusTag = (label, tone, iconId) => html`<span class="tag tag--${tone}">${icon(iconId)}${label}</span>`;

/** @param {unknown} value */
export const count = (value) => (typeof value === 'number' && Number.isFinite(value) ? value.toLocaleString('en-US') : '—');
