import { expect, test } from '@playwright/test';

/**
 * The manager keeps the business details current from the panel, and the
 * public booking page shows the change at once.
 */
test('the manager updates the business details and the booking page follows', async ({ page }) => {
    await page.goto('/login');
    await page.getByRole('button', { name: /مدیر کسب‌وکار/ }).click();
    await page.waitForURL(/\/dashboard/);

    await page.goto('/business-profile');
    await expect(page.getByRole('heading', { level: 1, name: 'اطلاعات کسب‌وکار' })).toBeVisible();

    await page.setViewportSize({ width: 390, height: 844 });
    await page.getByRole('radio', { name: 'نیلی' }).check();
    await expect(page.locator('[data-brand=indigo]')).toBeVisible();
    await page.getByLabel('نشانی').fill('تهران، خیابان ولیعصر، پلاک ۲۰۰');
    await page.getByLabel('شماره‌ی تماس').fill('۰۲۱-۸۸۷۷ ۶۶۰۰');
    await page.getByRole('button', { name: 'ذخیره‌ی تغییرات' }).click();

    await expect(page.getByText('ذخیره شد.')).toBeVisible();
    // The server stores the phone in its canonical form and the form shows what was saved.
    await expect(page.getByLabel('شماره‌ی تماس')).toHaveValue('02188776600');

    await page.goto('/b/pars-clinic');
    await expect(page.getByText('تهران، خیابان ولیعصر، پلاک ۲۰۰').first()).toBeVisible();
    await expect(page.locator('[data-brand=indigo]')).toBeVisible();
    await page.locator('[data-brand] summary').click();
    await expect(page.locator('[data-brand] dt')).toHaveCount(7);
    const booking = page.locator('[data-brand] a[href="#booking"]');
    await booking.focus();
    await booking.press('Enter');
    await expect(page.locator('#booking')).toBeFocused();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
});
