/**
 * Files of a stop (resources/js/pages/trip.js): several are sent in the background, so a delivery
 * answer that is not saved yet stays on the page.
 */
import { expect, fixtures, signIn, test } from './support/test.js';

test('several files are added to a stop and one removed, without losing the answer', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto(`/trips/${fixtures().outTrip}`);
    // The page script attaches its buttons a moment after the load event; a click before that only ticks the radio.
    await page.waitForLoadState('networkidle');

    // Serving a store opens a window for its proof: Yes stays off until a file is chosen, and the store is marked after.
    await page.getByText('Store received it').click();

    const dialog = page.locator('[data-serve-dialog]');
    const file = (name) => ({ name, mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n%%EOF\n') });

    await expect(dialog).toBeVisible();
    await expect(dialog.getByRole('button', { name: 'Yes, served' })).toBeDisabled();
    await expect(page.getByRole('radio', { name: /Served/ })).not.toBeChecked();

    await dialog.locator('[data-serve-drop] input[type="file"]').setInputFiles([file('receipt.pdf'), file('gate-pass.pdf')]);
    await dialog.locator('[data-serve-note]').fill('Signed by the guard');
    await dialog.getByRole('button', { name: 'Yes, served' }).click();

    await expect(dialog).toBeHidden();
    await expect(page.getByRole('radio', { name: /Served/ })).toBeChecked();
    await expect(page.getByText('Signed by the guard')).toBeVisible();

    // The files are not listed on the page: the edit button only counts them, and the window shows them.
    await expect(page.getByRole('link', { name: /receipt\.pdf/ })).toBeHidden();
    const edit = page.getByRole('button', { name: /Edit files & note/ }).first();
    await expect(edit).toContainText('2 files');

    await edit.click();
    await expect(dialog).toBeVisible();
    await expect(dialog.getByText('2 files on this store')).toBeVisible();
    await expect(dialog.getByRole('link', { name: /receipt\.pdf/ })).toBeVisible();
    await expect(dialog.getByRole('link', { name: /gate-pass\.pdf/ })).toBeVisible();
    await expect(dialog.locator('[data-serve-note]')).toHaveValue('Signed by the guard');
    await dialog.locator('[data-serve-note]').fill('Signed by the manager');

    // Remove inline: the first press asks again right in the window, Keep changes nothing, Delete removes it.
    await dialog.getByRole('button', { name: 'Remove receipt.pdf' }).click();
    await dialog.getByRole('button', { name: 'Keep' }).click();
    await expect(dialog.getByRole('link', { name: /receipt\.pdf/ })).toBeVisible();
    await dialog.getByRole('button', { name: 'Remove receipt.pdf' }).click();
    await dialog.getByRole('button', { name: 'Delete', exact: true }).click();
    await expect(dialog.getByRole('link', { name: /receipt\.pdf/ })).toHaveCount(0);
    await expect(dialog.getByText('1 file on this store')).toBeVisible();
    await expect(edit).toContainText('1 file');

    // Add inline too: a large photo is made smaller before it is sent, and is saved with the Save button.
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
    await dialog.locator('[data-serve-drop] input[type="file"]').setInputFiles([{ name: 'goods.png', mimeType: 'image/png', buffer: Buffer.from(photo, 'base64') }]);
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(dialog).toBeHidden();
    await expect(page.getByText('Signed by the manager')).toBeVisible();
    await expect(page.getByRole('radio', { name: /Served/ })).toBeChecked();
    await expect(edit).toContainText('2 files');

    await edit.click();
    const link = dialog.getByRole('link', { name: /goods\.jpg/ });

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
    await dialog.getByRole('button', { name: 'Cancel', exact: true }).click();
});

test('backload opens a window that says the store goes to the waiting stops, with a note', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto(`/trips/${fixtures().outTrip}`);
    // The page script attaches its buttons a moment after the load event; a click before that only ticks the radio.
    await page.waitForLoadState('networkidle');

    const dialog = page.locator('[data-serve-dialog]');

    await page.getByText('Goods came back').first().click();
    await expect(dialog).toBeVisible();
    await expect(dialog.getByText(/goes to the waiting stops/)).toBeVisible();
    await dialog.getByRole('button', { name: 'Cancel', exact: true }).click();
    await expect(page.getByRole('radio', { name: /Backload/ }).first()).not.toBeChecked();

    // No file is needed for a backload.
    await page.getByText('Goods came back').first().click();
    await dialog.locator('[data-serve-note]').fill('Store was closed');
    await dialog.getByRole('button', { name: 'Yes, backload' }).click();
    await expect(dialog).toBeHidden();
    await expect(page.getByRole('radio', { name: /Backload/ }).first()).toBeChecked();
    await expect(page.getByText('Store was closed')).toBeVisible();
});
