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

    await page.getByLabel('نشانی').fill('تهران، خیابان ولیعصر، پلاک ۲۰۰');
    await page.getByLabel('شماره‌ی تماس').fill('۰۲۱-۸۸۷۷ ۶۶۰۰');
    await page.getByRole('button', { name: 'ذخیره‌ی تغییرات' }).click();

    await expect(page.getByText('ذخیره شد.')).toBeVisible();
    // The server stores the phone in its canonical form and the form shows what was saved.
    await expect(page.getByLabel('شماره‌ی تماس')).toHaveValue('02188776600');

    await page.goto('/b/pars-clinic');
    await expect(page.getByText('تهران، خیابان ولیعصر، پلاک ۲۰۰').first()).toBeVisible();
});
