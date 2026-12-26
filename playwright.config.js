const { defineConfig } = require('@playwright/test');

module.exports = defineConfig({
  testDir: './tests/e2e',
  fullyParallel: false,
  workers: 1,
  retries: process.env.CI ? 1 : 0,
  use: {
    baseURL: process.env.WP_BASE_URL || 'http://localhost:8899',
    browserName: 'chromium',
    trace: 'retain-on-failure',
  },
});
