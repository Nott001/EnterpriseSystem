// @ts-check
/**
 * Privacy notice (spec 06 §2, ADR 026 item 8). Everyone with `settings.read` sees the published
 * version and date. With `settings.manage`: a Markdown textarea, a plain-text preview of what is
 * typed (never parsed here), and "Publish new version", confirmed first because every user must
 * acknowledge the new notice. The published notice shows through `renderHtml` (the privacy
 * module's sanitising `renderNotice`) when given, else as plain Markdown text.
 */
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { formatDateTime } from '../../core/regional.js';
import { confirm } from '../../components/app-confirm.js';
import { toast } from '../../components/app-toast.js';
import '../../components/app-form-field.js';

/**
 * @typedef {object} Notice
 * @property {number} version
 * @property {string} published_at
 * @property {string} body_md
 * @property {string} [body_html]
 */

/**
 * @typedef {object} NoticeEditorOptions
 * @property {import('../../core/api-client.js').ApiClient} api
 * @property {boolean} canManage
 * @property {(html: string) => DocumentFragment} [renderHtml]
 * @property {import('../../core/regional.js').Regional} [regional]
 */

/** @param {unknown} error */
function messageOf(error) {
  return error instanceof ApiError ? error.detail || error.title : 'Something went wrong. Try again.';
}

/**
 * @param {NoticeEditorOptions} options
 * @returns {{ element: HTMLElement, load: () => Promise<void> }}
 */
export function createNoticeEditor({ api, canManage, renderHtml, regional }) {
  const fragment = html`<section class="card notice-editor span-2" aria-labelledby="notice-editor-title">
    <div class="card__head"><h2 class="card__title" id="notice-editor-title">Privacy notice</h2></div>
    <div class="card__body stack">
      <p data-notice-meta class="text-muted">Loading the current notice…</p>
      <div data-notice-current class="notice-editor__current" hidden></div>
      ${
        canManage
          ? html`<div class="stack" data-notice-form>
              <app-form-field
                label="New version (Markdown)"
                hint="Headings, lists, links and emphasis are supported. HTML is shown as text."
              >
                <textarea class="textarea notice-editor__source" name="body_md" rows="12"></textarea>
              </app-form-field>
              <div>
                <h3 class="form-section__title" id="notice-preview-title">Preview (plain text)</h3>
                <pre class="notice-editor__preview" data-notice-preview></pre>
              </div>
              <div class="btn-row">
                <button type="button" class="btn btn--primary" data-publish>Publish new version</button>
              </div>
            </div>`
          : null
      }
    </div>
  </section>`;
  const element = /** @type {HTMLElement} */ (fragment.firstElementChild);
  const meta = /** @type {HTMLElement} */ (element.querySelector('[data-notice-meta]'));
  const current = /** @type {HTMLElement} */ (element.querySelector('[data-notice-current]'));
  const textarea = /** @type {HTMLTextAreaElement | null} */ (element.querySelector('textarea'));
  const fieldHost = /** @type {HTMLElement | null} */ (element.querySelector('app-form-field'));
  const preview = /** @type {HTMLElement | null} */ (element.querySelector('[data-notice-preview]'));
  const publish = /** @type {HTMLButtonElement | null} */ (element.querySelector('[data-publish]'));

  const syncPreview = () => {
    if (preview && textarea) preview.textContent = textarea.value;
  };

  /** @param {Notice | null} notice */
  const show = (notice) => {
    if (!notice) {
      meta.textContent = 'No privacy notice has been published yet.';
      current.hidden = true;
      current.replaceChildren();
      return;
    }
    meta.textContent = `Version ${notice.version}, published ${formatDateTime(notice.published_at, regional)}.`;
    if (renderHtml && typeof notice.body_html === 'string') current.replaceChildren(renderHtml(notice.body_html));
    else current.replaceChildren(html`<pre class="notice-editor__preview">${notice.body_md}</pre>`);
    current.hidden = false;
    if (textarea) {
      textarea.value = notice.body_md;
      syncPreview();
    }
  };

  const load = async () => {
    try {
      const result = await api.get('/privacy/notice');
      show(result.data);
    } catch (error) {
      if (error instanceof ApiError && error.status === 404) show(null);
      else meta.textContent = messageOf(error);
    }
  };

  textarea?.addEventListener('input', () => {
    syncPreview();
    fieldHost?.removeAttribute('error');
  });

  publish?.addEventListener('click', async () => {
    if (!textarea) return;
    const body = textarea.value;
    if (!body.trim()) {
      fieldHost?.setAttribute('error', 'Write the notice before publishing it.');
      textarea.focus();
      return;
    }
    const ok = await confirm({
      title: 'Publish a new privacy notice?',
      body: 'Everyone will be asked to acknowledge the new notice at their next request.',
      confirmLabel: 'Publish',
    });
    if (!ok) return;
    publish.disabled = true;
    try {
      const result = await api.post('/privacy/notices', { body_md: body });
      show(result.data);
      toast.show({ message: `Version ${result.data.version} of the privacy notice is published.`, tone: 'success' });
    } catch (error) {
      const fieldMessage = error instanceof ApiError ? Object.values(error.errors).flat()[0] : undefined;
      fieldHost?.setAttribute('error', String(fieldMessage ?? messageOf(error)));
      textarea.focus();
    } finally {
      publish.disabled = false;
    }
  });

  return { element, load };
}
