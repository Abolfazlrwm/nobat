import { expect, test } from '@playwright/test';

/**
 * The booking wizard's Jalali calendar, driven with a real keyboard in a
 * real browser: the roving cursor, RTL-aware arrows, month flips and the
 * Enter-to-select that feeds the slot picker. Walks the same guest path a
 * visitor takes on the seeded clinic page.
 */
test.describe('booking calendar keyboard', () => {
    test('arrows move the cursor, PageDown flips the month, Enter selects', async ({ page }) => {
        await page.goto('/b/pars-clinic');

        // Step 1: a service — "ویزیت عمومی" is seeded on the clinic.
        await page.getByRole('button', { name: /ویزیت عمومی/ }).click();
        await page.getByRole('button', { name: 'بعدی' }).click();

        // Step 2: "فرقی نمی‌کند" (any staff), then on to the date grid.
        await page.getByRole('button', { name: 'فرقی نمی‌کند' }).click();
        await page.getByRole('button', { name: 'بعدی' }).click();

        // The grid anchors its roving cursor on today (min-date = today).
        const cursor = page.locator('button[data-iso][tabindex="0"]:not([data-iso=""])');
        await expect(cursor).toHaveCount(1);
        await cursor.focus();
        const startIso = await page.evaluate(() => document.activeElement?.getAttribute('data-iso'));
        expect(startIso).toBeTruthy();

        // The day button announces a full Jalali date, not a bare number:
        // "<weekday> <day> <month> <year>" in Persian digits.
        const fa = (opts: Intl.DateTimeFormatOptions) => new Intl.DateTimeFormat('fa-IR-u-ca-persian-nu-arabext', opts).format(new Date());
        const label = await cursor.getAttribute('aria-label');
        expect(label).toContain(fa({ day: 'numeric' }));
        expect(label).toContain(fa({ month: 'long' }));
        expect(label).toContain(fa({ year: 'numeric' }));
        expect(label!.split(' ')).toHaveLength(4);
        await expect(cursor).toHaveAttribute('aria-current', 'date');

        // ArrowDown = one week later (grid column below).
        await page.keyboard.press('ArrowDown');
        const weekIso = await page.evaluate(() => document.activeElement?.getAttribute('data-iso'));
        expect(daysBetween(startIso!, weekIso!)).toBe(7);

        // RTL grid: ArrowLeft is the NEXT day.
        await page.keyboard.press('ArrowLeft');
        const nextIso = await page.evaluate(() => document.activeElement?.getAttribute('data-iso'));
        expect(daysBetween(startIso!, nextIso!)).toBe(8);

        // PageDown flips the month; the cursor keeps the day number.
        await page.keyboard.press('PageDown');
        const flippedIso = await page.evaluate(() => document.activeElement?.getAttribute('data-iso'));
        expect(flippedIso).toBeTruthy();
        expect(daysBetween(startIso!, flippedIso!)).not.toBe(8); // landed in another month
        await page.keyboard.press('PageUp'); // back to today's month
        const backIso = await page.evaluate(() => document.activeElement?.getAttribute('data-iso'));
        expect(daysBetween(startIso!, backIso!)).toBe(8);

        // Enter selects the day the cursor sits on — the "pick a day" hint
        // disappears and the picked cell takes the selected style.
        await page.keyboard.press('Enter');
        await expect(page.getByText('برای مشاهده بازه‌ها تاریخ را انتخاب کنید')).toBeHidden();
        await expect(page.locator('button[aria-current="date"], button[data-iso]:not([data-iso=""]).bg-primary')).toHaveCount(2); // today + the picked day
    });
});

/** Gregorian day distance between two ISO dates (jalali offsets align). */
function daysBetween(fromIso: string, toIso: string): number {
    const from = new Date(`${fromIso}T00:00:00Z`);
    const to = new Date(`${toIso}T00:00:00Z`);

    return Math.round((to.getTime() - from.getTime()) / 86_400_000);
}
