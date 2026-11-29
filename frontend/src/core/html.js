// @ts-check
/**
 * Safe DOM building (01 §6, VAL-03).
 *
 * `html` is a tagged template that returns a DocumentFragment:
 * - text-position values become text nodes (never parsed as markup);
 * - Node / DocumentFragment values are inserted as nodes; arrays are flattened;
 *   null, undefined and false render nothing;
 * - values inside quoted attributes are attribute-escaped; URL attributes keep only
 *   http(s), mailto, tel and relative URLs (anything else becomes "#");
 * - interpolating into an event-handler attribute, a tag or attribute name, an unquoted
 *   attribute value, a comment, or a <script>/<style> element throws a TypeError.
 *
 * This module is the only place allowed to parse markup. It does so through a Trusted Types
 * policy, so the CSP `require-trusted-types-for 'script'` holds.
 */

const URL_ATTRIBUTES = new Set(['href', 'src', 'action', 'formaction', 'xlink:href', 'poster', 'cite']);
const SAFE_SCHEMES = new Set(['http', 'https', 'mailto', 'tel']);
// Raw-text and escapable-raw-text elements: a placeholder comment would show as literal text there.
const RAW_TEXT_ELEMENTS = new Set(['script', 'style', 'textarea', 'title']);
const PLACEHOLDER = /^h:(\d+)$/;

/** @typedef {'text' | 'tagName' | 'tag' | 'afterEquals' | 'attrDouble' | 'attrSingle' | 'attrUnquoted' | 'comment' | 'rawText'} State */

/** @type {{ createHTML(input: string): any } | null | undefined} */
let policy;

function trustedHtml(/** @type {string} */ markup) {
  if (policy === undefined) {
    const tt = /** @type {any} */ (globalThis).trustedTypes;
    policy = tt?.createPolicy ? tt.createPolicy('app-html', { createHTML: (/** @type {string} */ s) => s }) : null;
  }
  return policy ? policy.createHTML(markup) : markup;
}

/**
 * Walks static template text and tracks where the next interpolation would land.
 */
class Scanner {
  constructor() {
    /** @type {State} */
    this.state = 'text';
    this.tagName = '';
    this.attrName = '';
    this.closingTag = false;
  }

  /** @param {string} chunk */
  scan(chunk) {
    for (let i = 0; i < chunk.length; i++) {
      const ch = chunk[i];
      switch (this.state) {
        case 'text':
          if (ch === '<') {
            if (chunk.startsWith('!--', i + 1)) {
              this.state = 'comment';
              i += 3;
            } else {
              this.state = 'tagName';
              this.tagName = '';
              this.closingTag = false;
            }
          }
          break;
        case 'tagName':
          if (ch === '/' && this.tagName === '') {
            this.closingTag = true;
          } else if (/\s/.test(ch)) {
            this.state = 'tag';
            this.attrName = '';
          } else if (ch === '>') {
            this.endTag();
          } else {
            this.tagName += ch.toLowerCase();
          }
          break;
        case 'tag':
          if (ch === '>') {
            this.endTag();
          } else if (ch === '=') {
            this.state = 'afterEquals';
          } else if (/\s|\//.test(ch)) {
            this.attrName = '';
          } else {
            this.attrName += ch.toLowerCase();
          }
          break;
        case 'afterEquals':
          if (ch === '"') {
            this.state = 'attrDouble';
          } else if (ch === "'") {
            this.state = 'attrSingle';
          } else if (!/\s/.test(ch)) {
            this.state = ch === '>' ? 'text' : 'attrUnquoted';
          }
          break;
        case 'attrDouble':
          if (ch === '"') this.leaveAttribute();
          break;
        case 'attrSingle':
          if (ch === "'") this.leaveAttribute();
          break;
        case 'attrUnquoted':
          if (/\s/.test(ch)) {
            this.leaveAttribute();
          } else if (ch === '>') {
            this.endTag();
          }
          break;
        case 'comment':
          if (chunk.startsWith('-->', i)) {
            this.state = 'text';
            i += 2;
          }
          break;
        case 'rawText':
          if (chunk.toLowerCase().startsWith(`</${this.tagName}`, i)) {
            this.state = 'tagName';
            this.closingTag = true;
            i += 1;
            this.tagName = '';
          }
          break;
      }
    }
  }

  endTag() {
    this.state = !this.closingTag && RAW_TEXT_ELEMENTS.has(this.tagName) ? 'rawText' : 'text';
  }

  leaveAttribute() {
    this.state = 'tag';
    this.attrName = '';
  }
}

/** @param {string} value */
function escapeAttribute(value) {
  return value
    .replaceAll('&', '&amp;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#39;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;');
}

/**
 * Keeps http(s), mailto, tel and scheme-less (relative) URLs; everything else becomes "#".
 * Browsers ignore ASCII tab/newline and leading control/space characters when parsing a
 * scheme, so those are stripped before checking.
 * @param {string} url
 */
export function sanitizeUrl(url) {
  // eslint-disable-next-line no-control-regex
  const cleaned = url.replace(/[\u0000- ]+/g, '');
  const scheme = /^([a-z][a-z0-9+.-]*):/i.exec(cleaned);
  if (!scheme) return url;
  return SAFE_SCHEMES.has(scheme[1].toLowerCase()) ? url : '#';
}

/**
 * @param {unknown} value
 * @returns {string}
 */
function attributeText(value) {
  if (value === null || value === undefined || value === false) return '';
  if (Array.isArray(value)) return value.map((v) => attributeText(v)).join(' ');
  return String(value);
}

/**
 * @param {unknown} value
 * @param {Node[]} out
 */
function toNodes(value, out) {
  if (value === null || value === undefined || value === false) return;
  if (Array.isArray(value)) {
    for (const item of value) toNodes(item, out);
  } else if (value instanceof Node) {
    out.push(value);
  } else {
    out.push(document.createTextNode(String(value)));
  }
}

/**
 * @param {TemplateStringsArray} strings
 * @param {...unknown} values
 * @returns {DocumentFragment}
 */
export function html(strings, ...values) {
  const scanner = new Scanner();
  /** @type {Map<number, unknown>} */
  const nodeValues = new Map();
  let markup = '';

  strings.forEach((chunk, index) => {
    markup += chunk;
    scanner.scan(chunk);
    if (index >= values.length) return;

    const value = values[index];
    switch (scanner.state) {
      case 'text':
        nodeValues.set(index, value);
        markup += `<!--h:${index}-->`;
        break;
      case 'attrDouble':
      case 'attrSingle': {
        const name = scanner.attrName;
        if (name.startsWith('on')) {
          throw new TypeError(`Unsafe interpolation: event-handler attribute "${name}"`);
        }
        let text = attributeText(value);
        if (URL_ATTRIBUTES.has(name)) text = sanitizeUrl(text);
        markup += escapeAttribute(text);
        break;
      }
      default:
        throw new TypeError(`Unsafe interpolation: values are not allowed in position "${scanner.state}"`);
    }
  });

  const template = document.createElement('template');
  template.innerHTML = trustedHtml(markup);
  const fragment = template.content;

  if (nodeValues.size > 0) {
    const walker = document.createTreeWalker(fragment, NodeFilter.SHOW_COMMENT);
    /** @type {Comment[]} */
    const placeholders = [];
    while (walker.nextNode()) {
      const comment = /** @type {Comment} */ (walker.currentNode);
      if (PLACEHOLDER.test(comment.data)) placeholders.push(comment);
    }
    for (const comment of placeholders) {
      const match = PLACEHOLDER.exec(comment.data);
      const index = Number(match?.[1]);
      if (!nodeValues.has(index)) continue;
      /** @type {Node[]} */
      const nodes = [];
      toNodes(nodeValues.get(index), nodes);
      comment.replaceWith(...nodes);
    }
  }

  return fragment;
}

/**
 * Replaces the children of `target` with `content`.
 * @param {Element} target
 * @param {Node} content
 */
export function render(target, content) {
  target.replaceChildren(content);
}
