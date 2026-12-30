import react from '@vitejs/plugin-react';
import { resolve } from 'path';
import { defineConfig } from 'vitest/config';

export default defineConfig({
  plugins: [react()],

  resolve: {
    alias: {
      '@': resolve(import.meta.dirname, './resources/js'),
    },
  },

  test: {
    environment: 'happy-dom',
    setupFiles: ['resources/js/setupTests.ts'],
    include: ['resources/js/**/*.{test,spec}.{ts,tsx}'],
    globals: true,

    pool: 'vmThreads',

    // VM workers keep the memory of finished test files until they restart. Without a
    // low limit, a coverage run uses about 14 GB and is slower than the `threads` pool.
    vmMemoryLimit: '400MB',

    // A local .env can enable React Query devtools and load them in every test file.
    env: { VITE_REACT_QUERY_DEVTOOLS_ENABLED: 'false' },

    coverage: {
      provider: 'v8',
      reporter: [['text', { skipFull: true }], 'html'],
      include: [
        /*
         * Disregard coverage for Alpine.js stuff, mounting code, /pages, and /tools.
         *  - Alpine.js stuff will be removed.
         *  - Covering mounting code would just test the framework.
         *  - /tools is internal and not user-facing.
         *  - /pages should be covered by controller tests.
         */
        'resources/js/common',
        'resources/js/features',
        'resources/js/utils',
      ],
      exclude: [
        'resources/js/common/components/+vendor/**', // shadcn/ui lib code
        'resources/js/common/components/GlobalSearchProvider/**', // has to pierce the global window context
        'resources/js/common/hooks/useIsHydrated.ts', // the 3rd arg is not coverable under test
        'resources/js/common/utils/+vendor/**', // 3rd party utils
        '**/index.ts',
        '**/*.model.ts',
        '**/*.test.ts',
        '**/*.test.tsx',
        '**/*.spec.ts',
        '**/*.spec.tsx',
        '**/.DS_Store',
        '**/TODO',
      ],
      thresholds: {
        lines: 99,
        functions: 100,
        branches: 99.5,
        statements: 99,
      },
    },
  },
});
