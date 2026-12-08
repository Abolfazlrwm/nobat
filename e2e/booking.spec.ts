import { expect, test } from '@playwright/test';

/**
 * A guest books a real appointment end to end: service, staff, a free day
 * and slot found through the keyboard-driven calendar, contact details,
 * then the tracking page. The seeded clinic requires online payment, so
 * the booking lands in "pending payment".
 */
test.describe('guest booking', () => {
    test('the wizard books a slot and opens the tracking page', async ({ page }) => {
        await page.goto('/b/pars-clinic');

        const next = page.getByRole('button', { name: 'بعدی' });

        await page.getByRole('button', { name: /ویزیت عمومی/ }).click();
        await expect(page.getByRole('button', { name: /ویزیت عمومی/ })).toHaveAttribute('aria-pressed', 'true');
        await next.click();

        await page.getByRole('button', { name: /فرقی نمی‌کند/ }).click();
        await next.click();

        // Walk forward from today until a day offers free slots.
        const slot = page.getByRole('button', { name: /^\s*[۰-۹]{2}:[۰-۹]{2}\s*$/ });
        for (let day = 0; day < 14 && (await slot.count()) === 0; day++) {
            const cursor = page.locator('button[data-iso][tabindex="0"]:not([data-iso=""])');
            await cursor.focus();
            if (day > 0) await page.keyboard.press('ArrowLeft');
            await page.keyboard.press('Enter');
            await page.waitForResponse((res) => res.url().includes('/slots'), { timeout: 5_000 }).catch(() => null);
            await page.waitForTimeout(150);
        }
        await slot.first().click();
        await expect(slot.first()).toHaveAttribute('aria-pressed', 'true');
        await next.click();

        // The summary shows a localized time, never a raw timestamp.
        await expect(page.getByText(/\d{4}-\d{2}-\d{2}/)).toHaveCount(0);

        await page.getByLabel('نام و نام خانوادگی').fill('مریم احمدی');
        await page.getByLabel('شماره موبایل').fill('09121234567');
        await page.getByRole('button', { name: 'ثبت نهایی نوبت' }).click();

        await page.waitForURL(/\/bookings\/[A-Z0-9]+/);
        const code = page.url().split('/bookings/')[1];

        await expect(page.getByRole('heading', { name: /فقط پرداخت مانده/ })).toBeVisible();
        // The tracking code is printed exactly as it must be typed back.
        await expect(page.getByText(code, { exact: true })).toBeVisible();
    });
});
