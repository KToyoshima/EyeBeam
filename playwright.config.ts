import { defineConfig } from '@playwright/test';

/** These tests need a running demo shop. See the README. */
export default defineConfig({
    testDir: 'frontend/tests',
    testMatch: '**/*.browser.ts',
    // The tests share one saved layout, so they run one after another.
    workers: 1,
    use: {
        baseURL: process.env.DEMO_SHOP_ADDRESS ?? 'http://localhost:8000',
        viewport: { width: 1440, height: 900 },
        launchOptions: { executablePath: process.env.CHROME_PATH },
    },
});
