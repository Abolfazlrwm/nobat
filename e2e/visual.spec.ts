import { expect, type Page, test } from '@playwright/test';
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';

/**
 * Visual capture for styling migrations (Tailwind upgrades, theme changes).
 * Opt-in: runs only when NOBAT_VISUAL_DIR is set, and writes full-page PNGs
 * there so a "before" and an "after" run can be diffed pixel by pixel.
 * Screenshots are platform-dependent (font rasterisation), so baselines are
 * compared on one machine rather than committed as a CI gate.
 *
 *   NOBAT_VISUAL_DIR=/tmp/before npm run test:e2e -- e2e/visual.spec.ts
 */
const dir = process.env.NOBAT_VISUAL_DIR;

test.skip(!dir, 'set NOBAT_VISUAL_DIR to capture visual snapshots');

async function capture(page: Page, name: string): Promise<void> {
    mkdirSync(dir!, { recursive: true });
    await page.waitForLoadState('networkidle');
    await page.evaluate(() => document.fonts.ready);
    await page.screenshot({ path: join(dir!, `${name}.png`), fullPage: true, animations: 'disabled', caret: 'hide' });
}

test.describe('visual capture', () => {
    test.use({ viewport: { width: 1280, height: 900 }, reducedMotion: 'reduce', colorScheme: 'light' });

    test('public pages', async ({ page }) => {
        await page.goto('/');
        await capture(page, '01-landing-fa');

        await page.goto('/b/pars-clinic');
        await capture(page, '02-business-fa');

        await page.getByRole('button', { name: /ویزیت عمومی/ }).click();
        await page.getByRole('button', { name: 'بعدی' }).click();
        await page.getByRole('button', { name: 'فرقی نمی‌کند' }).click();
        await page.getByRole('button', { name: 'بعدی' }).click();
        await expect(page.locator('button[data-iso][tabindex="0"]')).toHaveCount(1);
        await capture(page, '03-booking-calendar-fa');

        await page.getByRole('button', { name: 'پیدا کردن اولین وقت آزاد' }).click();
        await expect(page.getByRole('button', { pressed: true, name: /^[۰-۹]{2}:[۰-۹]{2}$/ })).toBeVisible();
        await page.getByRole('region', { name: 'زمان', exact: true }).screenshot({
            path: join(dir!, '25-first-available.png'),
            animations: 'disabled',
            caret: 'hide',
        });

        await page.goto('/login');
        await capture(page, '04-login-fa');

        await page.goto('/');
        await page.getByRole('button', { name: 'تغییر زبان' }).click();
        await page.getByRole('menuitem', { name: 'English' }).click();
        await expect(page.locator('html')).toHaveAttribute('lang', 'en');
        await capture(page, '05-landing-en');
    });

    test('dark mode and mobile', async ({ page }) => {
        await page.addInitScript(() => localStorage.setItem('appearance', 'dark'));
        await page.goto('/');
        await capture(page, '06-landing-dark');

        await page.setViewportSize({ width: 390, height: 844 });
        await page.addInitScript(() => localStorage.setItem('appearance', 'light'));
        await page.goto('/b/pars-clinic');
        await capture(page, '07-business-mobile');
    });

    test('manager dashboard', async ({ page }) => {
        // Fifteen full-page captures: well past the default per-test budget on slower machines.
        test.setTimeout(120_000);
        await page.goto('/login');
        await page.getByRole('button', { name: /مدیر کسب‌وکار/ }).click();
        await page.waitForURL(/\/dashboard/);
        await capture(page, '08-dashboard');

        await page.goto('/appointments');
        await capture(page, '09-appointments');

        await page.goto('/services');
        await capture(page, '10-services');

        const panel = [
            'calendar',
            'customers',
            'analytics',
            'reports',
            'discounts',
            'reviews',
            'waitlist',
            'webhooks',
            'staff',
            'working-hours',
            'gallery',
            'api-tokens',
        ];
        for (const [index, path] of panel.entries()) {
            await page.goto(`/${path}`);
            await capture(page, `${String(11 + index).padStart(2, '0')}-${path}`);
        }

        await page.goto('/settings/profile');
        await capture(page, '23-settings-profile');
    });

    test('super-admin businesses', async ({ page }) => {
        await page.goto('/login');
        await page.getByRole('button', { name: /مدیر کل سامانه/ }).click();
        await page.waitForURL(/\/dashboard/);
        await page.goto('/businesses');
        await capture(page, '24-admin-businesses');
    });
});
