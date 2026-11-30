import { describe, expect, it } from 'vitest';
import { createWidgetRegistry } from './widget-registry.js';

describe('widgetRegistry', () => {
  it('maps a widget key to its renderer and returns null for an unknown key', () => {
    const widgets = createWidgetRegistry();
    const render = () => document.createDocumentFragment();
    widgets.register('security', { title: 'Security', render });

    expect(widgets.get('security')?.render).toBe(render);
    expect(widgets.get('unknown')).toBeNull();
  });

  it('refuses a second renderer for the same key', () => {
    const widgets = createWidgetRegistry();
    widgets.register('security', { title: 'Security', render: () => document.createDocumentFragment() });
    expect(() =>
      widgets.register('security', { title: 'Again', render: () => document.createDocumentFragment() }),
    ).toThrow(/already/);
  });
});
