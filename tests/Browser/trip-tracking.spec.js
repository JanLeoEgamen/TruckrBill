/**
 * The tracking link of a trip: made and turned off on the trip page (background form posts),
 * copied by resources/js/pages/trip.js, and opened by someone who is not signed in.
 */
import { expect, fixtures, signIn, test } from './support/test.js';

test('a trip is shared by a link that works without signing in, until it is turned off', async ({ page, context, browser, baseURL }) => {
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await signIn(page, 'test@example.com');
    await page.goto(`/trips/${fixtures().trip}`);

    await page.getByRole('button', { name: 'Create link' }).click();

    const link = await page.locator('[data-share-url]').inputValue();
    expect(link).toMatch(/\/track\/[A-Za-z0-9]{40}$/);

    // The page module started again on the redrawn page.
    await page.getByRole('button', { name: 'Copy link' }).click();
    await expect(page.getByText('Link copied.')).toBeVisible();
    expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(link);

    const guest = await (await browser.newContext({ baseURL, viewport: { width: 390, height: 760 } })).newPage();
    await guest.goto(link);
    await expect(guest.getByRole('heading', { name: 'BRW 1000' })).toBeVisible();
    await expect(guest.getByText('This page refreshes every minute.')).toBeVisible();
    await expect(guest.locator('body')).not.toContainText('₱');

    if (process.env.TRACK_SHOTS) {
        await guest.screenshot({ path: `${process.env.TRACK_SHOTS}/track-guest.png`, fullPage: true });
        await page.screenshot({ path: `${process.env.TRACK_SHOTS}/track-card.png`, fullPage: true });
    }

    await page.getByRole('button', { name: 'Turn off link' }).click();
    await page.getByRole('button', { name: 'Turn off', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Create link' })).toBeVisible();

    expect((await guest.goto(link)).status()).toBe(404);
    await guest.context().close();
});
