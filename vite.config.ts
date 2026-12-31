import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vitest/config';

export default defineConfig({
    plugins: [vue()],
    build: {
        outDir: 'dist',
        emptyOutDir: true,
        license: { fileName: 'third-party-licences.md' },
        chunkSizeWarningLimit: 2500,
        rollupOptions: {
            input: 'frontend/src/main.ts',
            output: {
                entryFileNames: 'eyebeam.js',
                assetFileNames: 'eyebeam[extname]',
                codeSplitting: false,
            },
        },
    },
    test: {
        include: ['frontend/tests/**/*.test.ts'],
    },
});
