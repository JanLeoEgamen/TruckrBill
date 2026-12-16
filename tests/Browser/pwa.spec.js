/**
 * The installable app: the browser reads the manifest, the service worker takes control, a page that cannot
 * be reached shows the offline page, and the "Install app" row appears only when the browser offers it.
 */
import { test, expect, signIn } from './support/test.js';

test('the manifest is linked and the browser can read it', async ({ page, request }) => {
    await page.goto('/login');

    const href = await page.locator('link[rel="manifest"]').getAttribute('href');
    const manifest = await (await request.get(href)).json();

    expect(manifest.display).toBe('standalone');
    expect(manifest.icons.length).toBeGreaterThan(1);

    // Every icon it names can be fetched.
    for (const icon of manifest.icons) {
        expect((await request.get(icon.src)).status(), icon.src).toBe(200);
    }
});

test('the service worker shows the offline page when there is no network, and keeps no page', async ({ page, context }) => {
    await page.goto('/login');

    // It takes control of the page, then the network goes away.
    await page.evaluate(() => navigator.serviceWorker.ready);
    await page.reload();
    await expect.poll(() => page.evaluate(() => !!navigator.serviceWorker.controller)).toBe(true);

    await context.setOffline(true);
    await page.goto('/login').catch(() => {});
    await expect(page.getByRole('heading', { name: 'You are offline' })).toBeVisible();

    // The only things it stores are the offline page and the built assets, never a page of the app.
    const stored = await page.evaluate(async () => {
        const urls = [];

        for (const name of await caches.keys()) {
            for (const request of await (await caches.open(name)).keys()) {
                urls.push(new URL(request.url).pathname);
            }
        }

        return urls;
    });
    expect(stored.every((path) => path === '/offline' || path.startsWith('/build/')), stored.join(', ')).toBe(true);

    await context.setOffline(false);
    await page.getByRole('button', { name: 'Try again' }).click();
    await expect(page.locator('input[name="email"]')).toBeVisible();
});

test('the Install app row shows only when the browser offers the install', async ({ page }) => {
    await signIn(page, 'test@example.com');

    const row = page.locator('[data-pwa-install]:visible');
    // Nothing is offered yet: the row is in the page but hidden.
    await expect(page.locator('[data-pwa-install]:visible')).toHaveCount(0);

    // What Chrome sends when the app can be installed (a script cannot make the real one).
    await page.evaluate(() => {
        const offer = new Event('beforeinstallprompt', { cancelable: true });

        offer.prompt = () => { window.promptCalled = true; };
        offer.userChoice = Promise.resolve({ outcome: 'accepted' });
        window.dispatchEvent(offer);
    });

    await page.getByRole('button', { name: 'Account menu' }).locator('visible=true').click();
    await expect(row.first()).toBeVisible();
    await row.first().click();

    await expect.poll(() => page.evaluate(() => window.promptCalled)).toBe(true);
    // Once asked it goes away, until the browser offers it again.
    await expect(page.locator('[data-pwa-install]:visible')).toHaveCount(0);
});

test('the floating install banner on the landing page waits for the browser, and Not now keeps it away', async ({ page }) => {
    const offerInstall = () => page.evaluate(() => {
        const offer = new Event('beforeinstallprompt', { cancelable: true });

        offer.prompt = () => { window.promptCalled = true; };
        offer.userChoice = Promise.resolve({ outcome: 'accepted' });
        window.dispatchEvent(offer);
    });
    const banner = page.locator('[data-pwa-banner]');

    await page.goto('/');
    await expect(banner).toBeHidden();

    await offerInstall();
    await expect(banner).toBeVisible();
    await expect(banner.getByRole('button', { name: 'Install', exact: true })).toBeVisible();

    // Not now: gone, and still gone on the next visit even when the browser offers the install again.
    await banner.getByRole('button', { name: 'Not now' }).click();
    await expect(banner).toBeHidden();
    await page.reload();
    await offerInstall();
    await expect(banner).toBeHidden();

    // Clearing the choice brings it back; Install runs the browser's prompt and the banner leaves.
    await page.evaluate(() => localStorage.removeItem('truckrbill.pwa.dismissed'));
    await page.reload();
    await offerInstall();
    await banner.getByRole('button', { name: 'Install', exact: true }).click();
    await expect.poll(() => page.evaluate(() => window.promptCalled)).toBe(true);
    await expect(banner).toBeHidden();
});
