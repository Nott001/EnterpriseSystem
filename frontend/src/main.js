// @ts-check
import './styles/index.css';
import { html, render } from './core/html.js';

// Temporary entry point until the app shell and router land (spec 04, task 11).
const appName = import.meta.env.VITE_APP_NAME;
const app = document.getElementById('app');
if (app) {
  render(
    app,
    html`<main id="main" tabindex="-1">
      <h1>${appName}</h1>
      <p>The application is starting up.</p>
    </main>`,
  );
}
