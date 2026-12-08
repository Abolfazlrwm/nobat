import { chromium, expect } from '@playwright/test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

// The deploy workflow runs this in a fresh browser with no Render credentials.
// Only inspect the public directory and availability; never submit a booking.
const origin = 'https://nobat-demo.onrender.com';
const manifest = JSON.parse(readFileSync(new URL('../public/build/manifest.json', import.meta.url), 'utf8'));
const browser = await chromium.launch();
try {
    const context = await browser.newContext({ baseURL: origin, viewport: { width: 390, height: 844 }, reducedMotion: 'reduce' });
    const health = await context.request.get('/health', { timeout: 60_000 });
    assert.equal(health.status(), 200);
    const { status, version } = await health.json();
    assert.equal(status, 'ok');
    if (process.env.GITHUB_REF_TYPE === 'tag') assert.equal(`v${version}`, process.env.GITHUB_REF_NAME);

    const page = await context.newPage();
    await page.goto('/b/pars-clinic', { waitUntil: 'commit', timeout: 60_000 });
    await expect(page.getByRole('heading', { name: 'کلینیک سلامت پارس' })).toBeVisible({ timeout: 60_000 });
    const entry = manifest['resources/js/app.ts'];
    await expect(page.locator(`script[src$="/build/${entry.file}"]`)).toHaveCount(1);
    // A stylesheet link alone doesn't establish that the CSS loaded.
    await expect(page.locator('body')).toHaveCSS('font-family', /Vazirmatn/);
    await page.getByRole('button', { name: /ویزیت عمومی/ }).click();
    await page.getByRole('button', { name: 'بعدی' }).click();
    await page.getByRole('button', { name: 'بعدی' }).click();
    const response = page.waitForResponse((r) => new URL(r.url()).searchParams.get('next_available') === '1');
    await page.getByRole('button', { name: 'پیدا کردن اولین وقت آزاد' }).click();
    const availability = await response;
    assert.equal(availability.status(), 200);
    const { slots } = await availability.json();
    assert.ok(Array.isArray(slots));
    if (slots.length) {
        await expect(page.getByRole('button', { name: 'بعدی' })).toBeEnabled();
    } else {
        await expect(page.getByText('در بازهٔ قابل رزرو وقت آزادی پیدا نشد.', { exact: true })).toBeVisible();
    }
    console.log(`Nobat ${version}: public booking UI, stylesheet, release entry and first-available lookup verified. No booking submitted.`);
} finally {
    await browser.close();
}
