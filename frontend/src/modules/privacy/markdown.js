// @ts-check
/**
 * Privacy notice HTML (ADR 026 item 8). The server renders the Markdown with league/commonmark
 * (`html_input: escape`, `allow_unsafe_links: false`); the browser still treats `body_html` as
 * untrusted and rebuilds it from an allow-list:
 *
 * - the string is parsed by `DOMParser` into an inert document (no scripts run, nothing loads),
 *   through the Trusted Types policy `privacy-markdown` so `require-trusted-types-for 'script'`
 *   holds; the policy is private to this module and its output never reaches a live sink;
 * - the result is copied node by node with `createElement` / `createTextNode`: only
 *   `p h1 h2 h3 h4 ul ol li strong em a code pre blockquote hr br` survive, with no attributes,
 *   except `a[href]` with an `http:`, `https:` or `mailto:` URL, which gets
 *   `rel="noopener noreferrer"`;
 * - headings move down one level (h1 → h2 … h4 → h5): the notice sits under a page or dialog
 *   heading, so it must never add a second h1;
 * - any other element is unwrapped (its text kept), except the ones in DROP, which are removed
 *   with their content; comments are dropped.
 */

const ALLOWED = new Set([
  'p',
  'h1',
  'h2',
  'h3',
  'h4',
  'ul',
  'ol',
  'li',
  'strong',
  'em',
  'a',
  'code',
  'pre',
  'blockquote',
  'hr',
  'br',
]);
/** Each allowed heading and the level it is shown at. */
const HEADING_AS = { h1: 'h2', h2: 'h3', h3: 'h4', h4: 'h5' };
const DROP = new Set(['script', 'style', 'template', 'noscript', 'iframe', 'object', 'embed', 'svg', 'math', 'head']);
const LINK_SCHEMES = new Set(['http:', 'https:', 'mailto:']);

/** @type {{ createHTML(input: string): any } | null | undefined} */
let policy;

/** @param {string} markup */
function trusted(markup) {
  if (policy === undefined) {
    const tt = /** @type {any} */ (globalThis).trustedTypes;
    policy = tt?.createPolicy
      ? tt.createPolicy('privacy-markdown', { createHTML: (/** @type {string} */ s) => s })
      : null;
  }
  return policy ? policy.createHTML(markup) : markup;
}

/**
 * The href when it is an absolute http(s) or mailto URL, else null.
 * @param {string | null} href
 */
function safeHref(href) {
  if (!href) return null;
  // Browsers ignore control characters and spaces around a scheme; check what they would see.
  // eslint-disable-next-line no-control-regex
  const cleaned = href.replace(/[\u0000- ]+/g, '');
  try {
    const url = new URL(cleaned);
    return LINK_SCHEMES.has(url.protocol) ? cleaned : null;
  } catch {
    return null; // relative or malformed
  }
}

/**
 * Copies the allowed parts of `source`'s children into `target`.
 * @param {Node} source
 * @param {Node} target
 */
function copyChildren(source, target) {
  for (const node of Array.from(source.childNodes)) {
    if (node.nodeType === Node.TEXT_NODE) {
      target.appendChild(document.createTextNode(node.textContent ?? ''));
      continue;
    }
    if (node.nodeType !== Node.ELEMENT_NODE) continue;
    const element = /** @type {Element} */ (node);
    const tag = element.localName;
    if (DROP.has(tag)) continue;
    if (!ALLOWED.has(tag)) {
      copyChildren(element, target);
      continue;
    }
    if (tag === 'a') {
      const href = safeHref(element.getAttribute('href'));
      if (!href) {
        copyChildren(element, target);
        continue;
      }
      const link = document.createElement('a');
      link.setAttribute('href', href);
      link.setAttribute('rel', 'noopener noreferrer');
      copyChildren(element, link);
      target.appendChild(link);
      continue;
    }
    const copy = document.createElement(/** @type {Record<string, string>} */ (HEADING_AS)[tag] ?? tag);
    copyChildren(element, copy);
    target.appendChild(copy);
  }
}

/**
 * Turns the server's `body_html` into a safe DocumentFragment.
 * @param {string} html
 * @returns {DocumentFragment}
 */
export function renderNotice(html) {
  const fragment = document.createDocumentFragment();
  if (!html) return fragment;
  const parsed = new DOMParser().parseFromString(trusted(html), 'text/html');
  if (parsed.body) copyChildren(parsed.body, fragment);
  return fragment;
}
