// @ts-check
/**
 * Calendar days in the company time zone → UTC instants (spec 06 audit filters and chain
 * verification). The API takes a half-open range `[from, to)`: the start of the first day and
 * the start of the day after the last day, both in `regional.timezone`.
 */

const DAY_MS = 24 * 60 * 60 * 1000;
const DATE = /^(\d{4})-(\d{2})-(\d{2})$/;

/** @type {Map<string, Intl.DateTimeFormat>} */
const formatters = new Map();

/** @param {string} timeZone */
function formatter(timeZone) {
  let f = formatters.get(timeZone);
  if (!f) {
    f = new Intl.DateTimeFormat('en-US', {
      timeZone,
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
      hourCycle: 'h23',
    });
    formatters.set(timeZone, f);
  }
  return f;
}

/**
 * Wall-clock fields of the instant `ms` in `timeZone`.
 * @param {number} ms
 * @param {string} timeZone
 */
function wallClock(ms, timeZone) {
  /** @type {Record<string, number>} */
  const p = {};
  for (const { type, value } of formatter(timeZone).formatToParts(ms)) {
    if (type !== 'literal') p[type] = Number(value);
  }
  return p;
}

/**
 * How far `timeZone` is ahead of UTC at the instant `ms`, in ms.
 * @param {number} ms
 * @param {string} timeZone
 */
function offsetAt(ms, timeZone) {
  const p = wallClock(ms, timeZone);
  const asUtc = Date.UTC(p.year, p.month - 1, p.day, p.hour, p.minute, p.second);
  return asUtc - Math.floor(ms / 1000) * 1000;
}

/** @param {number} ms */
function iso(ms) {
  return new Date(ms).toISOString().replace('.000Z', 'Z');
}

/**
 * The UTC instant (ms) at which the calendar day `date` (YYYY-MM-DD) starts in `timeZone`.
 * @param {string} date
 * @param {string} timeZone
 */
export function zonedDayStart(date, timeZone) {
  const m = DATE.exec(date);
  if (!m) throw new RangeError(`Not a YYYY-MM-DD date: ${date}`);
  const [year, month, day] = [Number(m[1]), Number(m[2]), Number(m[3])];
  const wall = Date.UTC(year, month - 1, day);
  const check = new Date(wall);
  if (check.getUTCMonth() !== month - 1 || check.getUTCDate() !== day) throw new RangeError(`No such date: ${date}`);
  // Guess with the offset at the wall time, then correct once for a DST change in between.
  let utc = wall - offsetAt(wall, timeZone);
  utc = wall - offsetAt(utc, timeZone);
  return utc;
}

/**
 * @param {string} date YYYY-MM-DD
 * @returns {string} the next calendar day, YYYY-MM-DD
 */
function nextDay(date) {
  const m = /** @type {RegExpExecArray} */ (DATE.exec(date));
  return new Date(Date.UTC(Number(m[1]), Number(m[2]) - 1, Number(m[3])) + DAY_MS).toISOString().slice(0, 10);
}

/**
 * @param {string} fromDate YYYY-MM-DD or '' for no lower bound
 * @param {string} toDate YYYY-MM-DD (inclusive) or '' for no upper bound
 * @param {string} timeZone IANA name
 * @returns {{ from: string | undefined, to: string | undefined }} ISO 8601 UTC, half-open
 */
export function dayRangeToUtc(fromDate, toDate, timeZone) {
  return {
    from: fromDate ? iso(zonedDayStart(fromDate, timeZone)) : undefined,
    to: toDate ? iso(zonedDayStart(nextDay(toDate), timeZone)) : undefined,
  };
}

/**
 * Number of calendar days from `fromDate` to `toDate`, both included.
 * @param {string} fromDate
 * @param {string} toDate
 */
export function daysInclusive(fromDate, toDate) {
  return Math.round((Date.parse(`${toDate}T00:00:00Z`) - Date.parse(`${fromDate}T00:00:00Z`)) / DAY_MS) + 1;
}

/**
 * Today's calendar date in `timeZone`, YYYY-MM-DD.
 * @param {string} timeZone
 * @param {number} [now]
 */
export function todayIn(timeZone, now = Date.now()) {
  const p = wallClock(now, timeZone);
  return `${p.year}-${String(p.month).padStart(2, '0')}-${String(p.day).padStart(2, '0')}`;
}

/**
 * The calendar date `days` before `date`.
 * @param {string} date YYYY-MM-DD
 * @param {number} days
 */
export function daysBefore(date, days) {
  return new Date(Date.parse(`${date}T00:00:00Z`) - days * DAY_MS).toISOString().slice(0, 10);
}
