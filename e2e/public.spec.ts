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

    test('the landing gives business owners a way to get in touch', async ({ page }) => {
        await page.goto('/');

        // .env.e2e sets NOBAT_CONTACT_URL to an example address.
        const contact = page.getByRole('link', { name: 'تماس برای راه‌اندازی' });
        await expect(contact).toHaveAttribute('href', 'mailto:hello@example.com');
        await expect(contact).not.toHaveAttribute('target', '_blank');

        // The footer's business sign-up link leads to the same place, not to a plain account.
        await expect(page.getByRole('contentinfo').getByRole('link', { name: 'ثبت‌نام کسب‌وکار' })).toHaveAttribute(
            'href',
            'mailto:hello@example.com',
        );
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
        await expect(page.getByText('Everything an appointment-driven business needs').first()).toBeVisible();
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
