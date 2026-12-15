/**
 * Files of a stop (resources/js/pages/trip.js): several are sent in the background, so a delivery
 * answer that is not saved yet stays on the page.
 */
import { expect, fixtures, signIn, test } from './support/test.js';

test('several files are added to a stop and one removed, without losing the answer', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto(`/trips/${fixtures().outTrip}`);

    await page.getByText('Store received it').click();

    const file = (name) => ({ name, mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n%%EOF\n') });

    await page.locator('[data-document-input]').setInputFiles([file('receipt.pdf'), file('gate-pass.pdf')]);

    await expect(page.getByText('2 files added.')).toBeVisible();
    await expect(page.getByRole('link', { name: /receipt\.pdf/ })).toBeVisible();
    await expect(page.getByRole('link', { name: /gate-pass\.pdf/ })).toBeVisible();
    await expect(page.getByRole('radio', { name: /Served/ })).toBeChecked();

    await page.getByRole('button', { name: 'Remove receipt.pdf' }).click();
    await page.getByRole('button', { name: 'Remove', exact: true }).click();

    await expect(page.getByText('File removed.')).toBeVisible();
    await expect(page.getByRole('link', { name: /receipt\.pdf/ })).toHaveCount(0);
    await expect(page.getByRole('radio', { name: /Served/ })).toBeChecked();

    // The redrawn list still works, and a large photo is made smaller before it is sent.
    const photo = await page.evaluate(() => {
        const canvas = Object.assign(document.createElement('canvas'), { width: 3200, height: 2400 });
        const pen = canvas.getContext('2d');

        // Noise, so the picture is as heavy as a real photo.
        for (let x = 0; x < 3200; x += 4) {
            for (let y = 0; y < 2400; y += 4) {
                pen.fillStyle = `hsl(${Math.random() * 360} 70% 50%)`;
                pen.fillRect(x, y, 4, 4);
            }
        }

        return canvas.toDataURL('image/png').split(',')[1];
    });
    await page.locator('[data-document-input]').setInputFiles([{ name: 'goods.png', mimeType: 'image/png', buffer: Buffer.from(photo, 'base64') }]);

    const link = page.getByRole('link', { name: /goods\.jpg/ });

    await expect(link).toBeVisible();

    // What the server kept, not what was picked.
    const stored = await page.evaluate(async (url) => {
        const blob = await (await fetch(url)).blob();
        const image = await createImageBitmap(blob);

        return { bytes: blob.size, width: image.width, height: image.height };
    }, await link.getAttribute('href'));

    expect(stored.width).toBe(2000);
    expect(stored.height).toBe(1500);
    expect(stored.bytes).toBeLessThan(Buffer.from(photo, 'base64').length);
    console.log(`photo: ${Buffer.from(photo, 'base64').length} bytes picked, ${stored.bytes} kept`);

    // A picture opens over the page.
    await link.click();
    await expect(page.getByRole('img', { name: 'goods.jpg' })).toBeVisible();
});
