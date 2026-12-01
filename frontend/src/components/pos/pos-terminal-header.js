// @ts-check
/**
 * <pos-terminal-header>: the register's top bar (design system §17): the page heading, the terminal and shift
 * status, the cashier, the network state and the shift actions.
 *
 * Set `view` = `{ terminal, shift, user, online, canSell, canSwitch }`. Actions emit a bubbling
 * `pos-header-action` with `{ action }`: `switch`, `sales`, `cash`, `x-reading`, `close`, `exit`.
 * Shift actions show only while a shift is open; Cash in/out only for the shift's own cashier.
 */
import { emit } from '../../core/events.js';
import { html } from '../../core/html.js';

/**
 * @typedef {{ terminal: { code: string, name: string } | null, shift: any | null, user: { id: string, name: string } | null,
 *   online: boolean, canSell: boolean, canSwitch: boolean }} HeaderView
 */

export class PosTerminalHeader extends HTMLElement {
  /** @type {HeaderView | null} */
  #view = null;

  /** @param {HeaderView} view */
  set view(view) {
    this.#view = view;
    this.#render();
  }

  connectedCallback() {
    if (!this.dataset.wired) {
      this.dataset.wired = '1';
      this.addEventListener('click', (event) => {
        const button = /** @type {HTMLElement | null} */ (
          /** @type {HTMLElement} */ (event.target).closest('[data-action]')
        );
        if (button) emit(this, 'pos-header-action', { action: button.dataset.action });
      });
    }
    this.#render();
  }

  #render() {
    const view = this.#view;
    if (!view || !this.isConnected) return;
    const { terminal, shift, user, online } = view;
    const own = Boolean(shift && user && shift.cashier?.id === user.id);
    const focused = /** @type {HTMLElement | null} */ (document.activeElement)?.closest?.('[data-action]');
    const focusedAction =
      focused && this.contains(focused) ? /** @type {HTMLElement} */ (focused).dataset.action : null;
    this.replaceChildren(
      html`<header class="pos-head">
        <h1 class="pos-head__title" tabindex="-1">Register${terminal ? ` · ${terminal.code}` : ''}</h1>
        ${
          terminal
            ? html`<span class="tag ${shift ? 'tag--green' : 'tag--gray'}"
                >${shift ? `Shift open · ${terminal.name}` : `No open shift · ${terminal.name}`}</span
              >`
            : null
        }
        ${user ? html`<span class="pos-head__who">${shift && !own ? `Shift of ${shift.cashier?.display_name ?? 'another cashier'} · ` : ''}${user.name}</span>` : null}
        <span class="tag ${online ? 'tag--gray' : 'tag--red'} pos-net" role="status"
          >${online ? 'Online' : 'Offline'}</span
        >
        <div class="pos-head__actions">
          ${
            shift
              ? html`<button type="button" class="btn btn--neutral" data-action="sales">Sales</button>
                  ${
                    own && view.canSell
                      ? html`<button type="button" class="btn btn--neutral" data-action="cash">Cash in/out</button>`
                      : null
                  }
                  <button type="button" class="btn btn--neutral" data-action="x-reading">X-reading</button>
                  <button type="button" class="btn btn--neutral" data-action="close">Close shift</button>`
              : null
          }
          ${view.canSwitch && !shift ? html`<button type="button" class="btn btn--neutral" data-action="switch">Change terminal</button>` : null}
          <button type="button" class="btn btn--ghost" data-action="exit">Exit register</button>
        </div>
      </header>`,
    );
    if (focusedAction)
      /** @type {HTMLElement | null} */ (this.querySelector(`[data-action="${focusedAction}"]`))?.focus();
  }
}

if (!customElements.get('pos-terminal-header')) customElements.define('pos-terminal-header', PosTerminalHeader);
