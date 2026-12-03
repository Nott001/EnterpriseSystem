// @ts-check
/**
 * Small dependency-free SVG charts for the report pages (spec 11 §4). Each chart is `role="img"` with an
 * `aria-label` summary; the same numbers are always in the table beside it, so the chart is never the only
 * place a value appears. Colours are design-system chart tokens.
 */
const NS = 'http://www.w3.org/2000/svg';

/**
 * @param {string} name
 * @param {Record<string, string | number>} attrs
 */
function el(name, attrs = {}) {
  const node = document.createElementNS(NS, name);
  for (const [k, v] of Object.entries(attrs)) node.setAttribute(k, String(v));
  return node;
}

/**
 * @typedef {object} Point
 * @property {string} label
 * @property {number} value
 */

/**
 * @typedef {object} ChartOptions
 * @property {string} label What the chart shows, e.g. "Net sales per day".
 * @property {(value: number) => string} [format] Value text for the summary and titles.
 */

/** @param {Point[]} points @param {ChartOptions} options */
function summary(points, { label, format = String }) {
  if (points.length === 0) return `${label}: no data.`;
  const max = points.reduce((a, b) => (b.value > a.value ? b : a));
  const min = points.reduce((a, b) => (b.value < a.value ? b : a));
  return `${label}: ${points.length} values from ${points[0].label} to ${points[points.length - 1].label}; highest ${format(max.value)} on ${max.label}, lowest ${format(min.value)} on ${min.label}.`;
}

/** @param {Point[]} points @param {ChartOptions} options */
function frame(points, options) {
  const svg = el('svg', { viewBox: '0 0 600 200', preserveAspectRatio: 'none', class: 'report-chart', role: 'img' });
  svg.setAttribute('aria-label', summary(points, options));
  svg.append(el('line', { x1: 0, y1: 190, x2: 600, y2: 190, class: 'report-chart__axis' }));
  return svg;
}

/**
 * A bar chart, one bar per point.
 * @param {Point[]} points
 * @param {ChartOptions} options
 * @returns {SVGSVGElement}
 */
export function barChart(points, options) {
  const svg = /** @type {SVGSVGElement} */ (frame(points, options));
  const max = Math.max(1, ...points.map((p) => p.value));
  const width = 600 / Math.max(points.length, 1);
  points.forEach((p, i) => {
    const h = Math.max(0, (p.value / max) * 180);
    const bar = el('rect', {
      x: i * width + width * 0.1,
      y: 190 - h,
      width: width * 0.8,
      height: h,
      class: 'report-chart__bar',
    });
    const title = el('title');
    title.textContent = `${p.label}: ${(options.format ?? String)(p.value)}`;
    bar.append(title);
    svg.append(bar);
  });
  return svg;
}

/**
 * A line chart through the points, left to right.
 * @param {Point[]} points
 * @param {ChartOptions} options
 * @returns {SVGSVGElement}
 */
export function lineChart(points, options) {
  const svg = /** @type {SVGSVGElement} */ (frame(points, options));
  const max = Math.max(1, ...points.map((p) => p.value));
  const step = points.length > 1 ? 600 / (points.length - 1) : 0;
  const coords = points.map((p, i) => `${(i * step).toFixed(1)},${(190 - (p.value / max) * 180).toFixed(1)}`);
  if (coords.length > 0) svg.append(el('polyline', { points: coords.join(' '), class: 'report-chart__line' }));
  return svg;
}

/**
 * A donut chart: one ring segment per point, coloured `--chart-1` … `--chart-6` in order. Draw a legend beside it
 * with the same numbers (the legend is the text alternative; the ring is decorative detail).
 * @param {Point[]} points
 * @param {ChartOptions} options
 * @returns {SVGSVGElement}
 */
export function donutChart(points, { label, format = String }) {
  const svg = /** @type {SVGSVGElement} */ (el('svg', { viewBox: '0 0 42 42', class: 'donut-chart', role: 'img' }));
  const total = points.reduce((sum, p) => sum + Math.max(0, p.value), 0);
  svg.setAttribute(
    'aria-label',
    total === 0
      ? `${label}: no data.`
      : `${label}: ${points.map((p) => `${p.label} ${format(p.value)} (${share(p.value, total)})`).join(', ')}.`,
  );
  svg.append(el('circle', { cx: 21, cy: 21, r: 15.915, class: 'donut-chart__track' }));
  let offset = 25; // start at 12 o'clock
  points.forEach((p, i) => {
    if (total === 0 || p.value <= 0) return;
    const pct = (p.value / total) * 100;
    const seg = el('circle', {
      cx: 21,
      cy: 21,
      r: 15.915,
      class: `donut-chart__seg donut-chart__seg--${(i % 6) + 1}`,
      'stroke-dasharray': `${pct.toFixed(3)} ${(100 - pct).toFixed(3)}`,
      'stroke-dashoffset': offset.toFixed(3),
    });
    const title = el('title');
    title.textContent = `${p.label}: ${format(p.value)} (${share(p.value, total)})`;
    seg.append(title);
    svg.append(seg);
    offset -= pct;
  });
  return svg;
}

/**
 * A value's share of the total as display text, one decimal ("42.5%"). Display only, never stored.
 * @param {number} value
 * @param {number} total
 */
export function share(value, total) {
  if (total <= 0) return '0%';
  return `${(Math.round((value * 1000) / total) / 10).toFixed(1)}%`;
}
