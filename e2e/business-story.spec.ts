import { expect, test } from '@playwright/test';
import { readFile } from 'node:fs/promises';
import QRCode from 'qrcode';

test('the story download matches the preview and QR for this business', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/login');
    await page.getByRole('button', { name: /مدیر کسب‌وکار/ }).click();
    await page.waitForURL(/\/dashboard/);
    await page.goto('/business-profile');
    const trigger = page.getByRole('button', { name: 'کارت استوری رزرو' });
    await trigger.focus();
    await page.keyboard.press('Enter');
    const dialog = page.getByRole('dialog', { name: 'کارت استوری رزرو' });
    const preview = dialog.locator('[data-story-preview]');
    await expect(preview).toBeVisible();
    const original = await preview.getAttribute('src');
    const localLogo = await page.evaluate(() => {
        const canvas = document.createElement('canvas');
        canvas.width = 80;
        canvas.height = 40;
        const ctx = canvas.getContext('2d')!;
        ctx.fillStyle = '#f00';
        ctx.fillRect(0, 0, 80, 40);
        return canvas.toDataURL('image/png').split(',')[1];
    });
    const writes: string[] = [];
    page.on('request', (request) => {
        if (request.method() !== 'GET') writes.push(request.method());
    });
    const upload = dialog.locator('input[type=file]');
    await upload.setInputFiles({ name: 'logo.png', mimeType: 'image/png', buffer: Buffer.from(localLogo, 'base64') });
    await expect(preview).toBeVisible();
    expect((await preview.getAttribute('src')) !== original).toBe(true);
    await dialog.getByRole('button', { name: 'بازگشت به لوگوی پیش‌فرض' }).click();
    await expect(preview).toBeVisible();
    expect((await preview.getAttribute('src')) === original).toBe(true);
    expect(writes).toEqual([]);
    await dialog.getByRole('radio', { name: 'نیلی' }).check();
    await expect(preview).toBeVisible();
    expect((await preview.getAttribute('src')) !== original).toBe(true);
    await dialog.getByRole('checkbox').uncheck();
    await expect(preview).toBeVisible();
    const link = dialog.getByRole('link', { name: 'دانلود تصویر PNG' });
    const data = await preview.getAttribute('src');
    expect(data?.startsWith('data:image/png;base64,')).toBe(true);
    expect((await link.getAttribute('href')) === data).toBe(true);
    const pending = page.waitForEvent('download');
    await link.click();
    const download = await pending;
    expect(download.suggestedFilename()).toBe('nobat-pars-clinic-story.png');
    const bytes = await readFile(await download.path());
    expect(bytes.readUInt32BE(16)).toBe(1080);
    expect(bytes.readUInt32BE(20)).toBe(1920);
    expect(bytes.toString('base64') === data!.split(',')[1]).toBe(true);

    // Compare every pixel of the embedded QR, including its white margin,
    // with a clean QR for the public clinic, never the manager's current URL.
    const publicUrl = new URL('/b/pars-clinic', page.url()).href;
    const reference = await QRCode.toDataURL(publicUrl, { errorCorrectionLevel: 'M', margin: 4, width: 480 });
    const matches = await preview.evaluate(async (node, expected) => {
        const image = node as HTMLImageElement;
        const qr = new Image();
        qr.src = expected;
        await Promise.all([image.decode(), qr.decode()]);
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = 480;
        const ctx = canvas.getContext('2d')!;
        ctx.drawImage(image, -300, -856);
        const actual = ctx.getImageData(0, 0, 480, 480).data;
        ctx.drawImage(qr, 0, 0);
        const target = ctx.getImageData(0, 0, 480, 480).data;
        return actual.every((value, index) => value === target[index]);
    }, reference);
    expect(matches).toBe(true);
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(trigger).toBeFocused();
});
