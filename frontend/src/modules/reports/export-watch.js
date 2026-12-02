// @ts-check
/**
 * Watches queued CSV exports (spec 11 §4, ADR 035 item 13): polls `GET /reports/exports/{id}` every 5 seconds while
 * any is queued or running, then shows a toast and announces the result. Stops polling when nothing is pending.
 */
import { announce } from '../../core/a11y.js';
import { toast } from '../../components/app-toast.js';

export const POLL_MS = 5000;
const PENDING = ['queued', 'running'];

/**
 * @param {{
 *   api: Pick<import('../../core/api-client.js').ApiClient, 'get'>,
 *   interval?: number,
 *   notify?: (message: string, tone: 'success' | 'danger') => void,
 * }} options
 */
export function createExportWatch({ api, interval = POLL_MS, notify }) {
  /** @type {Set<string>} */
  const pending = new Set();
  /** @type {ReturnType<typeof setTimeout> | null} */
  let timer = null;
  const say =
    notify ??
    ((message, tone) => {
      toast.show({ message, tone, timeout: tone === 'danger' ? 0 : 8000 });
      announce(message, tone === 'danger' ? 'assertive' : 'polite');
    });

  const tick = async () => {
    timer = null;
    for (const id of [...pending]) {
      try {
        const { data } = await api.get(`/reports/exports/${id}`);
        if (PENDING.includes(data.status)) continue;
        pending.delete(id);
        if (data.status === 'ready') say('Your export is ready. Download it from My exports.', 'success');
        else say('Your export failed. Try again, or narrow the report.', 'danger');
      } catch {
        // Gone (expired or not ours): stop watching it.
        pending.delete(id);
      }
    }
    schedule();
  };
  const schedule = () => {
    if (timer === null && pending.size > 0) timer = setTimeout(() => void tick(), interval);
  };

  return {
    /** @param {string} id */
    watch(id) {
      pending.add(id);
      schedule();
    },
    /** Whether a poll is scheduled. */
    get polling() {
      return timer !== null;
    },
    get pending() {
      return pending.size;
    },
    stop() {
      if (timer !== null) clearTimeout(timer);
      timer = null;
      pending.clear();
    },
  };
}

/** @type {ReturnType<typeof createExportWatch> | null} */
let shared = null;

/** The app's watcher, shared by every page so a page change keeps polling. @param {Pick<import('../../core/api-client.js').ApiClient, 'get'>} api */
export function exportWatch(api) {
  shared ??= createExportWatch({ api });
  return shared;
}
