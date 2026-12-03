// @ts-check
/**
 * Dashboard widget renderers (spec 06 §2). GET /dashboard returns `[{ key, data }]` for the widgets
 * the user may see; the dashboard page renders each with the renderer registered for its key and
 * skips keys it doesn't know.
 */

/**
 * @typedef {object} WidgetRenderer
 * @property {string} title Card heading.
 * @property {boolean} [wide] Spans the whole dashboard row (charts).
 * @property {(data: any) => DocumentFragment} render Builds the card body from the widget's data.
 */

export function createWidgetRegistry() {
  /** @type {Map<string, WidgetRenderer>} */
  const renderers = new Map();

  return {
    /** @param {string} key @param {WidgetRenderer} renderer */
    register(key, renderer) {
      if (renderers.has(key)) throw new Error(`A widget renderer for ${key} already exists`);
      renderers.set(key, renderer);
    },
    /** @param {string} key @returns {WidgetRenderer | null} */
    get(key) {
      return renderers.get(key) ?? null;
    },
  };
}

/** The app's registry. */
export const widgetRegistry = createWidgetRegistry();
