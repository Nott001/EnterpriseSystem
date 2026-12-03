import { defineConfig } from 'vite';

// ADR 016: synthetic default name; real names come from the environment.
process.env.VITE_APP_NAME ??= 'OmniProduct';

export default defineConfig({
  build: {
    target: 'es2022',
    outDir: 'dist',
    emptyOutDir: true,
    manifest: true,
    assetsDir: 'assets',
    sourcemap: false,
    // No injected polyfill: every supported browser has modulepreload (ADR 011).
    modulePreload: { polyfill: false },
  },
});
