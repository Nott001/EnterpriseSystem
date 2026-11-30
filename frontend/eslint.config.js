import js from '@eslint/js';
import globals from 'globals';

const SINK_MESSAGE = 'HTML sinks are banned (VAL-03). Build DOM with the html`` template from core/html.js.';

export default [
  {
    ignores: ['dist/**', 'node_modules/**', 'playwright-report/**', 'test-results/**', 'tests/fixtures/eslint/**'],
  },
  js.configs.recommended,
  {
    files: ['**/*.js', '**/*.mjs'],
    languageOptions: {
      ecmaVersion: 2022,
      sourceType: 'module',
      globals: { ...globals.browser },
    },
    rules: {
      'no-restricted-syntax': [
        'error',
        { selector: "MemberExpression[property.name='innerHTML']", message: SINK_MESSAGE },
        { selector: "MemberExpression[property.name='outerHTML']", message: SINK_MESSAGE },
        { selector: "CallExpression[callee.property.name='insertAdjacentHTML']", message: SINK_MESSAGE },
        {
          selector: "CallExpression[callee.object.name='document'][callee.property.name=/^write(ln)?$/]",
          message: SINK_MESSAGE,
        },
      ],
      'no-implicit-globals': 'error',
      'prefer-const': 'error',
      'no-var': 'error',
      eqeqeq: ['error', 'always'],
    },
  },
  {
    // The one place allowed to parse markup, through the Trusted Types policy.
    files: ['src/core/html.js'],
    rules: { 'no-restricted-syntax': 'off' },
  },
  {
    files: ['public/theme-boot.js'],
    languageOptions: { sourceType: 'script' },
  },
  {
    files: ['*.config.js', 'scripts/**', 'tests/**', 'e2e/**'],
    languageOptions: { globals: { ...globals.node, ...globals.browser } },
  },
];
