/* eslint-env node */
require('@rushstack/eslint-patch/modern-module-resolution')

module.exports = {
  root: true,
  env: {
    browser: true,
    es2022: true,
    node: true
  },
  extends: [
    'plugin:vue/vue3-recommended',
    'eslint:recommended',
    '@vue/eslint-config-prettier/skip-formatting'
  ],
  parserOptions: {
    ecmaVersion: 'latest',
    sourceType: 'module'
  },
  rules: {
    'vue/multi-word-component-names': 'off',
    'no-unused-vars': ['error', { argsIgnorePattern: '^_' }]
  },
  /* P1-13 前置条件：让 ESLint 能解析 .ts 与 .vue 内的 <script lang="ts">。
   * 在此之前本仓完全 lint 不了 TS，导致「一改组件为 lang="ts" 就让 lint 红掉」。 */
  overrides: [
    {
      files: ['**/*.ts', '**/*.tsx'],
      parser: '@typescript-eslint/parser',
      plugins: ['@typescript-eslint'],
      parserOptions: { ecmaVersion: 'latest', sourceType: 'module' },
      rules: {
        // TS 中「未使用」有类型层信号（如 import type / 仅类型引用），基础规则会误报
        'no-unused-vars': 'off',
        '@typescript-eslint/no-unused-vars': ['warn', { argsIgnorePattern: '^_' }]
      }
    },
    {
      // .vue 的 <script lang="ts">：vue-eslint-parser 转派给 TS 解析器（对纯 JS 脚本同样安全）
      files: ['**/*.vue'],
      parserOptions: {
        parser: '@typescript-eslint/parser',
        ecmaVersion: 'latest',
        sourceType: 'module'
      }
    }
  ]
}
