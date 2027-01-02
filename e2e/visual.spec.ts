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

/**
 * README screenshots. CI captures them from the seeded demo data and uploads
 * them as the "screenshots" artifact, so README.md and README.en.md can be
 * refreshed without a local browser and never show real customer data.
 *
 *   NOBAT_VISUAL_DIR=/tmp/shots npm run test:e2e -- e2e/visual.spec.ts --grep @readme
 */
type WizardLabels = { next: string; anyStaff: string; firstAvailable: string; step: string; slot: RegExp };

const persian: WizardLabels = {
    next: 'بعدی',
    anyStaff: 'فرقی نمی‌کند',
    firstAvailable: 'پیدا کردن اولین وقت آزاد',
    step: 'زمان',
    slot: /^\s*[۰-۹]{2}:[۰-۹]{2}\s*$/,
};

const english: WizardLabels = {
    next: 'Next',
    anyStaff: 'Any available',
    firstAvailable: 'Find the first available time',
    step: 'Time',
    slot: /^\s*\d{1,2}:\d{2}/,
};

async function captureViewport(page: Page, name: string): Promise<void> {
    mkdirSync(dir!, { recursive: true });
    await page.evaluate(() => document.fonts.ready);
    await page.screenshot({ path: join(dir!, `${name}.png`), animations: 'disabled', caret: 'hide' });
}

/** Walks the seeded clinic's wizard to the time step and lets it pick the first free slot. */
async function pickFirstAvailable(page: Page, labels: WizardLabels): Promise<void> {
    const next = page.getByRole('button', { name: labels.next, exact: true });

    await page.getByRole('button', { name: /ویزیت عمومی/ }).click();
    await next.click();
    await page.getByRole('button', { name: labels.anyStaff }).click();
    await next.click();
    await page.getByRole('button', { name: labels.firstAvailable }).click();
    await expect(page.getByRole('button', { pressed: true, name: labels.slot })).toBeVisible();
}

/**
 * Saves the wizard card at phone width with a 16 px margin. A full-page clip keeps
 * the translucent sticky header, and whatever scrolls under it, out of the image.
 */
async function capturePhone(page: Page, name: string, step: string): Promise<void> {
    const card = page.getByRole('region', { name: step, exact: true }).locator('xpath=ancestor::div[contains(@class, "bg-card")][1]');
    const box = await card.boundingBox();
    expect(box).not.toBeNull();
    const scrollY = await page.evaluate(() => window.scrollY);
    const width = page.viewportSize()?.width ?? 390;

    mkdirSync(dir!, { recursive: true });
    await page.evaluate(() => document.fonts.ready);
    await page.screenshot({
        path: join(dir!, `${name}.png`),
        fullPage: true,
        clip: { x: 0, y: box!.y + scrollY - 16, width, height: box!.height + 32 },
        animations: 'disabled',
        caret: 'hide',
    });
}

test.describe('readme screenshots @readme', () => {
    test.use({ reducedMotion: 'reduce', colorScheme: 'light' });

    test.describe('on a phone', () => {
        test.use({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 });

        test('booking in Persian', async ({ page }) => {
            await page.goto('/b/pars-clinic');
            await pickFirstAvailable(page, persian);
            await capturePhone(page, 'readme-booking-fa', persian.step);
        });

        test('booking in English', async ({ page }) => {
            await page.goto('/');
            await page.getByRole('button', { name: 'تغییر زبان' }).click();
            await page.getByRole('menuitem', { name: 'English' }).click();
            await expect(page.locator('html')).toHaveAttribute('lang', 'en');

            await page.goto('/b/pars-clinic');
            await pickFirstAvailable(page, english);
            await capturePhone(page, 'readme-booking-en', english.step);
        });
    });

    test('manager calendar on a desktop', async ({ page }) => {
        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto('/login');
        await page.getByRole('button', { name: /مدیر کسب‌وکار/ }).click();
        await page.waitForURL(/\/dashboard/);

        await page.goto('/calendar');
        await expect(page.getByRole('heading', { level: 1, name: 'تقویم نوبت‌ها' })).toBeVisible();
        await page.waitForLoadState('networkidle');
        await captureViewport(page, 'readme-calendar');
    });
});

/**
 * The end of the landing page, from the business directory to the footer, on a desktop
 * and a phone. CI uploads it with the README screenshots, so a change to that part
 * of the page gets a before and an after without a local browser. With NOBAT_DEMO=false
 * the database holds no demo data, as on a fresh installation, and the files get a
 * "-fresh" suffix.
 *
 *   NOBAT_VISUAL_DIR=/tmp/shots npm run test:e2e -- e2e/visual.spec.ts --grep @landing
 */
const viewports = [
    { device: 'desktop', width: 1280, height: 800 },
    { device: 'phone', width: 390, height: 844 },
];
const landingVariant = process.env.NOBAT_DEMO === 'false' ? '-fresh' : '';

test.describe('landing page end @landing', () => {
    test.use({ reducedMotion: 'reduce', colorScheme: 'light' });

    for (const { device, width, height } of viewports) {
        test(`on a ${device}`, async ({ page }) => {
            await page.setViewportSize({ width, height });
            await page.goto('/');
            await page.waitForLoadState('networkidle');

            // Demo accounts exist only in a demo; a fresh installation must not advertise them.
            const demoPanel = page.getByRole('heading', { level: 2, name: 'قبل از هر چیز، سامانه را زنده ببین' });
            await expect(demoPanel).toHaveCount(landingVariant ? 0 : 1);

            const calendar = page.locator('#owners img');
            await calendar.scrollIntoViewIfNeeded();
            await expect(calendar).toHaveJSProperty('naturalWidth', 1016);
            await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
            const box = await page.locator('#businesses').boundingBox();
            expect(box).not.toBeNull();
            const scrollY = await page.evaluate(() => window.scrollY);
            const pageHeight = await page.evaluate(() => document.documentElement.scrollHeight);
            const top = box!.y + scrollY;

            mkdirSync(dir!, { recursive: true });
            await page.evaluate(() => document.fonts.ready);
            await page.screenshot({
                path: join(dir!, `landing-full-${device}${landingVariant}.png`),
                fullPage: true,
                animations: 'disabled',
                caret: 'hide',
            });
            await page.screenshot({
                path: join(dir!, `landing-end-${device}${landingVariant}.png`),
                fullPage: true,
                clip: { x: 0, y: top, width, height: pageHeight - top },
                animations: 'disabled',
                caret: 'hide',
            });
        });
    }
});

/**
 * The business details page of the panel, on a desktop and a phone, for the
 * before and after of changes to it.
 *
 *   NOBAT_VISUAL_DIR=/tmp/shots npm run test:e2e -- e2e/visual.spec.ts --grep @panel
 */
test.describe('business details @panel', () => {
    test.use({ reducedMotion: 'reduce', colorScheme: 'light' });

    for (const { device, width, height } of viewports) {
        test(`on a ${device}`, async ({ page }) => {
            await page.setViewportSize({ width, height });
            await page.goto('/login');
            await page.getByRole('button', { name: /مدیر کسب‌وکار/ }).click();
            await page.waitForURL(/\/dashboard/);

            await page.goto('/business-profile');
            await expect(page.getByRole('heading', { level: 1, name: 'اطلاعات کسب‌وکار' })).toBeVisible();
            await capture(page, `business-profile-${device}`);
        });
    }
});

test.describe('optional tour @landing', () => {
    test.use({ reducedMotion: 'reduce', colorScheme: 'light' });

    for (const { device, width, height } of viewports) {
        test(`guide on ${device}`, async ({ page }) => {
            await page.setViewportSize({ width, height });
            await page.goto('/');
            await expect(page.locator('#owners')).toBeVisible();
            if (landingVariant) {
                await expect(page.locator('#demo')).toHaveCount(0);
                await expect(page.getByRole('button', { name: 'شروع راهنمای مدیر' })).toHaveCount(0);
                return;
            }
            for (const variant of ['before', 'after']) {
                const guided = variant === 'after';
                await page.goto(`/b/pars-clinic${guided ? '?tour=customer' : ''}`);
                const service = page.getByRole('button', { name: /ویزیت عمومی/ });
                await expect(service).toBeVisible();
                await expect(page.locator('#tour')).toHaveCount(guided ? 1 : 0);
                await page.evaluate(() => document.fonts.ready);
                await page.waitForLoadState('networkidle');
                await service.evaluate((button) => button.scrollIntoView({ block: 'center', behavior: 'instant' }));
                await captureViewport(page, `tour-customer-${device}-${variant}`);
            }
            await page.goto('/');
            await page.getByRole('button', { name: 'شروع راهنمای مدیر' }).click();
            await expect(page.locator('#tour')).toBeVisible();
            await page.waitForLoadState('networkidle');
            await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
            await captureViewport(page, `tour-manager-${device}-after`);
            await page.goto('/calendar');
            await expect(page.getByRole('heading', { level: 1, name: 'تقویم نوبت‌ها' })).toBeVisible();
            await captureViewport(page, `tour-manager-${device}-before`);
        });
    }
});

test.describe('appointment receipt @panel', () => {
    test.use({ reducedMotion: 'reduce', colorScheme: 'light' });

    test('captures the same test booking on phone, desktop and paper', async ({ page }) => {
        await page.goto('/b/pars-clinic');
        await pickFirstAvailable(page, persian);
        await page.getByRole('button', { name: persian.next, exact: true }).click();
        await page.getByLabel('نام و نام خانوادگی').fill('مشتری آزمایشی');
        await page.getByLabel('شماره موبایل').fill('09120000000');
        await page.getByRole('button', { name: 'ثبت نهایی نوبت' }).click();
        await page.waitForURL(/\/bookings\/[A-Z0-9]+/i);
        await expect(page.getByRole('heading', { name: /فقط پرداخت مانده/ })).toBeVisible();
        await expect(page.locator('main img[src^="data:image/png"]')).toBeVisible();
        for (const { device, width, height } of viewports) {
            await page.setViewportSize({ width, height });
            await capture(page, `receipt-${device}`);
        }
        await page.emulateMedia({ media: 'print' });
        await capture(page, 'receipt-print');
    });
});
