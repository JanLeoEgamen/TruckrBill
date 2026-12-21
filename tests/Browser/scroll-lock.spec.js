/**
 * The page behind an overlay stays locked until the LAST overlay is closed
 * (components/ui/modal.blade.php and drawer.blade.php): closing a modal that opened over a drawer
 * must not let the page scroll again while the drawer is still there.
 */
import { expect, signIn, test } from './support/test.js';

test('the page stays locked while another drawer or modal is still open', async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/users');
    await expect(page.locator('#users-table tbody tr button[data-row-action]').first()).toBeVisible();

    const body = page.locator('body');
    const open = (kind, name) => page.evaluate(([k, n]) => window.dispatchEvent(new CustomEvent('open-' + k, { detail: n })), [kind, name]);
    const close = (kind, name) => page.evaluate(([k, n]) => window.dispatchEvent(new CustomEvent('close-' + k, { detail: n })), [kind, name]);

    await open('drawer', 'create-user-drawer');
    await expect(body).toHaveClass(/overflow-hidden/);

    // A modal over the drawer, then closed: the drawer still holds the page.
    await open('modal', 'invite-users-modal');
    await close('modal', 'invite-users-modal');
    await expect(page.locator('[data-overlay="invite-users-modal"] > div').first()).toHaveAttribute('aria-hidden', 'true');
    await expect(body).toHaveClass(/overflow-hidden/);

    // The last one out lets the page go.
    await close('drawer', 'create-user-drawer');
    await expect(body).not.toHaveClass(/overflow-hidden/);
});
