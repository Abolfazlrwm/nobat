import { expect, type Page, test } from '@playwright/test';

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

async function openTimeStep(page: Page) {
    await page.goto('/b/pars-clinic');
    await page.getByRole('button', { name: /ویزیت عمومی/ }).click();
    await page.getByRole('button', { name: 'بعدی' }).click();
    await page.getByRole('button', { name: 'بعدی' }).click();
    await expect(page.getByRole('button', { name: 'پیدا کردن اولین وقت آزاد' })).toBeVisible();
}

test('a mobile guest can retry an unavailable calendar and select the first real opening', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    const next = page.getByRole('button', { name: 'بعدی' });
    await openTimeStep(page);
    // One simulated outage, then use the real seeded backend.
    await page.route('**/slots?**', (route) => route.fulfill({ status: 503, body: '' }), { times: 1 });
    await page.getByRole('button', { name: 'پیدا کردن اولین وقت آزاد' }).click();
    await expect(page.getByRole('alert')).toContainText('ساعت‌های آزاد دریافت نشد');
    await expect(next).toBeDisabled();
    await expect(page.getByRole('button', { name: 'ثبت‌نام در لیست انتظار' })).toHaveCount(0);

    const response = page.waitForResponse((r) => new URL(r.url()).searchParams.get('next_available') === '1' && r.ok());
    await page.getByRole('button', { name: 'تلاش دوباره' }).click();
    const { date, slots } = await (await response).json();
    expect(slots.length).toBeGreaterThan(0);
    await expect(page.locator(`button[data-iso="${date}"]`)).toHaveClass(/bg-primary/);
    await expect(page.getByRole('button', { pressed: true, name: /^[۰-۹]{2}:[۰-۹]{2}$/ })).toHaveText(
        slots[0].label.replace(/\d/g, (d: string) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]),
    );
    await expect(next).toBeEnabled();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await next.click();
    await expect(page.getByLabel('نام و نام خانوادگی')).toBeVisible();
});

test('a late response from a previous day does not replace the selected day’s slots', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await openTimeStep(page);
    const cursor = page.locator('button[data-iso][tabindex="0"]:not([data-iso=""])');
    const first = await cursor.getAttribute('data-iso');
    let releaseFirst!: () => void;
    const gate = new Promise<void>((resolve) => {
        releaseFirst = resolve;
    });
    await page.route('**/slots?**', async (route) => {
        const day = new URL(route.request().url()).searchParams.get('date');
        if (day === first) await gate;
        const time = day === first ? '09:00' : '13:00';
        await route.fulfill({ json: { date: day, slots: [{ starts_at: `${day}T${time}:00`, label: time, ends_label: time, staff_ids: [1] }] } });
    });
    try {
        const requested = page.waitForRequest((r) => new URL(r.url()).searchParams.get('date') === first);
        await cursor.click();
        await requested;
        await cursor.focus();
        await page.keyboard.press('ArrowLeft');
        await page.keyboard.press('Enter');
        await expect(page.getByRole('button', { name: '۱۳:۰۰' })).toBeVisible();
    } finally {
        releaseFirst();
    }
    await page.unrouteAll({ behavior: 'wait' });
    await expect(page.getByRole('button', { name: '۰۹:۰۰' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: '۱۳:۰۰' })).toBeVisible();
});

test('mobile actions stay visible while browsing slots and restore a valid choice', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await openTimeStep(page);
    await page.getByRole('button', { name: 'پیدا کردن اولین وقت آزاد' }).click();
    const selected = page.getByRole('button', { pressed: true, name: /^[۰-۹]{2}:[۰-۹]{2}$/ });
    await expect(selected).toBeVisible();
    const time = await selected.innerText();
    const next = page.getByRole('button', { name: 'بعدی', exact: true });
    await selected.evaluate((item) => item.scrollIntoView({ block: 'center', behavior: 'instant' }));
    await expect(next).toBeInViewport({ ratio: 1 });
    await next.click();
    await page.getByRole('button', { name: 'قبلی', exact: true }).click();
    await expect(selected).toHaveText(time);
    await expect(next).toBeEnabled();
    await page.setViewportSize({ width: 320, height: 640 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
});
