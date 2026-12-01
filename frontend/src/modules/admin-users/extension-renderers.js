// @ts-check
/**
 * Renderers for User Accounts extension sections (spec 05 extension slot). A module that registers an
 * extension on the server may register how its `data` is shown; others get the generic key/value list.
 */

/** @typedef {(data: any) => DocumentFragment | Node} ExtensionRenderer */

/** @type {Map<string, ExtensionRenderer>} */
const renderers = new Map();

/** @param {string} key The extension's server key. @param {ExtensionRenderer} render */
export function registerExtensionRenderer(key, render) {
  renderers.set(key, render);
}

/** @param {string} key */
export function extensionRenderer(key) {
  return renderers.get(key) ?? null;
}
