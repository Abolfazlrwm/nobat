import { defineConfig } from '@playwright/test';

if (process.env.APP_ENV !== 'e2e' || !process.env.LARAVEL_STORAGE_PATH) {
    throw new Error('Start the isolated browser suite with npm run test:e2e.');
}

// Overridable for hosts where 8080 is taken or reserved (Hyper-V/WSL ranges).
const port = Number(process.env.NOBAT_E2E_PORT || 8080);
const origin = `http://127.0.0.1:${port}`;

export default defineConfig({
    testDir: './e2e',
    timeout: 30_000,
    // One worker on purpose: a shared SQLite DB, a shared log file and the
    // per-phone OTP rate limiter all assume the specs run sequentially.
    workers: 1,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : [['list']],
    use: {
        baseURL: origin,
        channel: process.env.NOBAT_E2E_CHANNEL,
        trace: 'retain-on-failure',
    },
    webServer: {
        // Start the router directly so the PHP process serving requests inherits
        // the same environment (including its isolated storage path) as migrations.
        cwd: 'public',
        command: `"${process.env.PHP_BIN || 'php'}" -d variables_order=EGPCS -S 127.0.0.1:${port} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
        url: `${origin}/health`,
        reuseExistingServer: false,
        timeout: 120_000,
    },
});
