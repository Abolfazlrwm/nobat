import { spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { existsSync, mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { join, resolve } from 'node:path';

// Never bootstrap Laravel against the developer's .env or cached configuration.
// Only runtime/browser settings cross the boundary, not application credentials.
// NOBAT_DEMO=false may cross too, so CI can also render a fresh installation.
if (!existsSync('.env.e2e')) throw new Error('Missing committed .env.e2e; refusing to start.');
const parent = resolve('storage/framework/testing');
mkdirSync(parent, { recursive: true });
const run = mkdtempSync(join(parent, 'browser-'));
try {
    const env = Object.fromEntries(
        Object.entries(process.env).filter(([key]) =>
            /^(PATH|HOME|USERPROFILE|LOCALAPPDATA|APPDATA|SYSTEMROOT|WINDIR|COMSPEC|PATHEXT|TEMP|TMP|TMPDIR|LANG|DISPLAY|XAUTHORITY|CI|PHP_BIN|PHPRC|PHP_INI_SCAN_DIR|PLAYWRIGHT_BROWSERS_PATH|NOBAT_E2E_CHANNEL|NOBAT_E2E_PORT|NOBAT_VISUAL_DIR|NOBAT_DEMO)$/i.test(
                key,
            ),
        ),
    );
    Object.assign(env, {
        APP_ENV: 'e2e',
        APP_URL: `http://127.0.0.1:${Number(process.env.NOBAT_E2E_PORT || 8080)}`,
        APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
        APP_CONFIG_CACHE: join(run, 'config.php'),
        APP_ROUTES_CACHE: join(run, 'routes.php'),
        APP_EVENTS_CACHE: join(run, 'events.php'),
        DB_CONNECTION: 'sqlite',
        DB_DATABASE: join(run, 'bookings.sqlite'),
        LARAVEL_STORAGE_PATH: run,
    });
    for (const dir of ['framework/cache/data', 'framework/views', 'framework/sessions', 'logs']) {
        mkdirSync(join(run, dir), { recursive: true });
    }
    writeFileSync(env.DB_DATABASE, '', { flag: 'wx' });

    function execute(program, args) {
        const result = spawnSync(program, args, { env, stdio: 'inherit' });
        if (result.error) throw result.error;
        return result.status ?? 1;
    }

    const status = execute(env.PHP_BIN || 'php', ['artisan', 'migrate', '--seed', '--no-interaction']);
    process.exitCode =
        status || execute(process.execPath, [createRequire(import.meta.url).resolve('@playwright/test/cli'), 'test', ...process.argv.slice(2)]);
} finally {
    rmSync(run, { recursive: true, force: true, maxRetries: 3 });
}
