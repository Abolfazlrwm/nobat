import { expect, test } from '@playwright/test';

/**
 * The public surface a first-time visitor sees, asserted like a guest
 * would: the health endpoint, the Persian landing, a real seeded business
 * page and the language switcher.
 */
test.describe('public pages', () => {
    test('health endpoint reports ok and a semver version', async ({ request }) => {
        const res = await request.get('/health');
        const body = await res.json();

        expect(res.ok()).toBeTruthy();
        expect(body.status).toBe('ok');
        expect(body.database).toBe(true);
        // Semver-shaped but never pinned — the suite must outlive releases.
        expect(String(body.version)).toMatch(/^\d+\.\d+\.\d+$/);
    });

    test('the landing renders in Persian with the brand', async ({ page }) => {
        await page.goto('/');

        await expect(page.locator('html')).toHaveAttribute('lang', 'fa');
        await expect(page.getByText('نوبت', { exact: false }).first()).toBeVisible();
    });

    test('mobile visitors can reach booking and management by keyboard', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto('/');
        const booking = page.getByRole('link', { name: 'رزرو نوبت', exact: true });
        await booking.focus();
        await booking.press('Enter');
        await expect(page.locator('#businesses')).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(page.locator('#businesses input[type=search]')).toBeFocused();

        const owner = page.getByRole('link', { name: 'صاحب کسب‌وکارم' });
        await owner.focus();
        await owner.press('Enter');
        await expect(page.locator('#owners')).toBeFocused();
        await expect(page.locator('#owners img')).toHaveJSProperty('naturalWidth', 1016);
        await page.getByRole('link', { name: 'راه‌های تماس' }).click();
        await expect(page.locator('#contact')).toBeInViewport();
    });

    test('the mobile landing fits Persian, English and Arabic', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto('/');
        const root = page.locator('html');
        const fits = () => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
        await expect(page.getByRole('link', { name: 'صاحب کسب‌وکارم' })).toBeVisible();
        expect(await fits()).toBe(true);
        await page.getByRole('button', { name: 'تغییر زبان' }).click();
        await page.getByRole('menuitem', { name: 'English' }).click();
        await expect(page.getByRole('link', { name: 'I run a business' })).toBeVisible();
        await expect(root).toHaveAttribute('dir', 'ltr');
        expect(await fits()).toBe(true);
        await page.getByRole('button', { name: 'Change language' }).click();
        await page.getByRole('menuitem', { name: 'العربية' }).click();
        await expect(page.getByRole('link', { name: 'لديّ نشاط تجاري' })).toBeVisible();
        await expect(root).toHaveAttribute('dir', 'rtl');
        expect(await fits()).toBe(true);
    });

    test('the landing gives business owners a way to get in touch', async ({ page }) => {
        await page.goto('/');

        const owner = page.getByRole('region', { name: 'برای کسب‌وکارت صفحه‌ی رزرو بساز' });
        const telegram = owner.getByRole('link', { name: 'پیام در تلگرام' });
        await expect(telegram).toHaveAttribute('href', 'https://t.me/nobat_example');
        await expect(telegram).toHaveAttribute('target', '_blank');
        await expect(telegram).toHaveAttribute('rel', 'noopener');

        const email = owner.getByRole('link', { name: 'ارسال ایمیل' });
        await expect(email).toHaveAttribute('href', 'mailto:hello@example.com');
        await expect(email).not.toHaveAttribute('target', '_blank');

        const footer = page.getByRole('contentinfo');
        await expect(footer.getByRole('link', { name: 'ثبت‌نام کسب‌وکار' })).toHaveAttribute('href', 'https://t.me/nobat_example');
    });

    test('a seeded business page shows the clinic and its staff', async ({ page }) => {
        await page.goto('/b/pars-clinic');

        await expect(page.getByText('کلینیک سلامت پارس', { exact: false }).first()).toBeVisible();
        await expect(page.getByText('دکتر سارا محمدی', { exact: false }).first()).toBeVisible();
    });

    test('the language switcher flips the whole shell to English', async ({ page }) => {
        await page.goto('/');

        await page.getByRole('button', { name: 'تغییر زبان' }).click();
        await page.getByRole('menuitem', { name: 'English' }).click();

        await expect(page.locator('html')).toHaveAttribute('lang', 'en', { timeout: 10_000 });
        // The English catalog is a lazy chunk: real English copy proves it loaded
        // instead of the Persian fallback rendering under an English lang attribute.
        await expect(page.getByRole('heading', { name: 'See your day at a glance' })).toBeVisible();
    });

    test('a chosen palette and dark mode survive a reload without a flash', async ({ page }) => {
        await page.goto('/');

        await page.getByRole('button', { name: 'ظاهر' }).click();
        await page.getByRole('button', { name: 'تاریک' }).click();
        // The radio itself is visually hidden behind its swatch; click the swatch like a person would.
        const lajvard = page.getByRole('radio', { name: 'لاجوردی' });
        await page.locator('label', { has: lajvard }).click();
        await expect(lajvard).toBeChecked();

        await expect(page.locator('html')).toHaveAttribute('data-theme', 'lajvard');
        await expect(page.locator('html')).toHaveClass(/\bdark\b/);

        // The server renders both from cookies, so the raw HTML already has them.
        const html = await (await page.request.get('/')).text();
        expect(html).toMatch(/<html[^>]*data-theme="lajvard"/);
        expect(html).toMatch(/<html[^>]*class="[^"]*\bdark\b/);

        await page.reload();
        await expect(page.locator('html')).toHaveAttribute('data-theme', 'lajvard');
        await expect(page.locator('html')).toHaveClass(/\bdark\b/);
    });
});

test.describe('guided demo', () => {
    test.use({ viewport: { width: 390, height: 844 }, reducedMotion: 'reduce' });

    test('the customer guide follows the wizard without submitting a booking', async ({ page }) => {
        await page.goto('/#demo');
        await page.getByRole('link', { name: 'امتحان رزرو' }).click();
        const tour = page.locator('#tour');
        await expect(tour).toContainText('۱ از ۴');
        await tour.getByRole('button', { name: 'بستن راهنما' }).click();
        await expect(tour.getByRole('button')).toHaveAttribute('aria-expanded', 'false');
        await tour.getByRole('button', { name: 'ادامه‌ی راهنما' }).click();
        await page.getByRole('button', { name: /ویزیت عمومی/ }).click();
        const next = page.getByRole('button', { name: 'بعدی', exact: true });
        await next.click();
        await expect(tour).toContainText('۲ از ۴');
        await next.click();
        await expect(tour).toContainText('۳ از ۴');
        await page.getByRole('button', { name: 'پیدا کردن اولین وقت آزاد' }).click();
        await expect(next).toBeEnabled();
        await next.click();
        await expect(tour).toContainText('۴ از ۴');
        await expect(tour.getByRole('link', { name: 'تماس برای راه‌اندازی' })).toHaveAttribute('href', '/#contact');
        await tour.getByRole('link', { name: 'انتخاب دوباره‌ی نقش' }).click();
        await expect(page.locator('#demo')).toBeInViewport();
        await page.goto('/b/pars-clinic');
        await expect(page.getByRole('button', { name: /ویزیت عمومی/ })).toBeVisible();
        await expect(tour).toHaveCount(0);
    });

    test('manager tour uses regular sign-in and visits all four panel pages', async ({ page }) => {
        await page.goto('/#demo');
        await page.getByRole('button', { name: 'شروع راهنمای مدیر' }).click();
        const tour = page.locator('#tour');
        for (const path of ['calendar', 'appointments', 'services', 'working-hours']) {
            await expect(page).toHaveURL(new RegExp(`/${path}[?]tour=manager$`));
            await expect(tour).toBeVisible();
            if (path !== 'working-hours') await tour.getByRole('link', { name: 'مرحله‌ی بعد' }).click();
        }
        await tour.getByRole('link', { name: 'تماس برای راه‌اندازی' }).click();
        await expect(page.locator('#contact')).toBeInViewport();
        await page.goto('/calendar');
        await expect(page.getByRole('heading', { level: 1, name: 'تقویم نوبت‌ها' })).toBeVisible();
        await expect(tour).toHaveCount(0);
    });
});
