/**
 * Master Data: moving between the lists changes the list only. No browser reload, and the panel and title
 * are not faded out with it.
 */
import { expect, sidebar, signIn, test } from './support/test.js';

test('a list in the panel is opened without reloading or redrawing the page', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await sidebar(page, '/truckers');
    // Rows arrive after the first page has faded in, so its own fade is not counted below.
    await expect(page.locator('#masterlist-table tbody tr').first()).toBeVisible();
    // A row counts as visible while the page is still fading in: wait for the fade to finish.
    await expect(page.locator('#page-root')).toHaveCSS('opacity', '1');

    // Lost on a browser reload. The list counts which elements are faded.
    await page.evaluate(() => {
        window.sameDocument = true;
        window.faded = [];

        const animate = Element.prototype.animate;

        Element.prototype.animate = function (...given) {
            window.faded.push(this.id || (this.hasAttribute('data-tab-body') ? 'list' : this.tagName));

            return animate.apply(this, given);
        };
    });

    for (const pathname of ['/trucks', '/rates', '/truckers']) {
        await page.locator(`#page-root nav a[href$="${pathname}"]`).click();
        await page.waitForURL((url) => url.pathname === pathname);
        await expect(page.locator('#page-root nav a[aria-current="page"]')).toHaveAttribute('href', new RegExp(pathname + '$'));
        await expect(page.locator('#page-root [data-tab-body]')).toHaveCSS('opacity', '1');
    }

    expect(await page.evaluate(() => window.sameDocument)).toBe(true);
    expect(await page.evaluate(() => window.faded)).not.toContain('page-root');

    // Leaving Master Data still fades the whole page.
    await sidebar(page, '/roles');
    await expect.poll(() => page.evaluate(() => window.faded)).toContain('page-root');
});

test('the highlight slides to the picked list, at both widths of the panel', async ({ page }) => {
    await signIn(page, 'test@example.com');

    for (const width of [1400, 1100]) {
        await page.setViewportSize({ width, height: 800 });
        await page.goto('/truckers');
        await page.evaluate(() => {
            window.pills = 0;
            new MutationObserver((changes) => changes.forEach((change) => change.addedNodes.forEach((node) => {
                window.pills += node.classList?.contains('nav-slide') && node.closest('[data-tabs]') ? 1 : 0;
            }))).observe(document.querySelector('#page-root'), { childList: true, subtree: true });
        });

        await page.locator('#page-root nav a[href$="/depots"]').click();
        await page.waitForURL((url) => url.pathname === '/depots');
        await expect.poll(() => page.evaluate(() => window.pills)).toBe(1);

        // It lands: the pill goes and the link draws its own highlight again.
        await expect(page.locator('.nav-slide')).toHaveCount(0);
        await expect(page.locator('#page-root nav a[data-arriving]')).toHaveCount(0);
    }
});
