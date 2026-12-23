/**
 * System Configuration: finding a setting, the "Jump to" chips, settings that need a switch, Discard changes.
 * PHPUnit cannot see any of it (it is all script and CSS).
 */
import { expect, signIn, test } from './support/test.js';

// The page script has started (a click or a keystroke before that does nothing).
const ready = (page) => expect(page.locator('#settings-form[data-ready]')).toBeAttached();

test.beforeEach(async ({ page }) => {
    await signIn(page, 'test@example.com');
    await page.goto('/settings');
    await ready(page);
});

test('the search finds a setting on another tab and puts the open tab back when cleared', async ({ page }) => {
    const search = page.locator('[data-settings-search]');
    const field = page.locator('#trip-archive-days');

    await expect(page.locator('#settings-panel-branding')).toBeVisible();
    await expect(field).toBeHidden();

    await search.fill('archive');
    await expect(field).toBeVisible();
    // Only what matches: the Billing tab's other settings and the other tabs are gone.
    await expect(page.locator('#bill-run-day')).toBeHidden();
    await expect(page.locator('#settings-panel-branding')).toBeHidden();
    await expect(page.locator('#app-name')).toBeHidden();

    // A group's title matches all of its settings.
    await search.fill('own trucks');
    await expect(page.locator('#internal-after-close')).toBeVisible();
    await expect(page.locator('#internal-pay-period')).toBeVisible();
    await expect(field).toBeHidden();

    await search.fill('zzzz nothing');
    await expect(page.locator('[data-settings-empty]')).toBeVisible();

    await search.press('Escape');
    await expect(search).toHaveValue('');
    await expect(page.locator('[data-settings-empty]')).toBeHidden();
    await expect(page.locator('#settings-panel-branding')).toBeVisible();
    await expect(page.locator('#settings-panel-billing')).toBeHidden();

    // The search never changed a value, so nothing counts as edited.
    await expect(page.locator('#settings-changes')).toHaveText('No unsaved changes');
});

test('a tab click ends the search', async ({ page }) => {
    await page.locator('[data-settings-search]').fill('seconds');
    await expect(page.locator('#maps-live-interval')).toBeVisible();

    await page.locator('#settings-tab-notifications').click();
    await expect(page.locator('[data-settings-search]')).toHaveValue('');
    await expect(page.locator('#settings-panel-notifications')).toBeVisible();
    await expect(page.locator('#settings-panel-maps')).toBeHidden();
});

test('a long tab has Jump to chips that scroll to the group', async ({ page }) => {
    await page.locator('#settings-tab-billing').click();

    const chips = page.locator('#settings-panel-billing [data-settings-jump] button');

    expect(await chips.count()).toBeGreaterThanOrEqual(5);

    await page.locator('#settings-panel-billing [data-settings-jump]').getByRole('button', { name: 'Old trips' }).click();
    await expect(page.locator('#section-old-trips')).toBeInViewport();

    // A short tab has none.
    await page.locator('#settings-tab-notifications').click();
    await expect(page.locator('#settings-panel-notifications [data-settings-jump]')).toHaveCount(0);
});

test('a setting that needs a switch is dimmed and says which one', async ({ page }) => {
    await page.locator('#settings-tab-maps').click();

    const interval = page.locator('#maps-live-interval').locator('xpath=ancestor::*[@data-field]');
    const note = interval.locator('[data-needs-note]');

    // Record truck position is off on a new database.
    await expect(page.locator('#maps-live')).not.toBeChecked();
    await expect(note).toContainText('Record truck position');

    await page.locator('label[for="maps-live"]').first().click();
    await expect(page.locator('#maps-live')).toBeChecked();
    await expect(note).toHaveCount(0);

    // Show maps off dims it again, and names that one.
    await page.locator('label[for="maps-enabled"]').first().click();
    await expect(note).toContainText('Show maps');

    // It only dims: the value is still there and still posted.
    await expect(page.locator('#maps-live-interval')).toBeEnabled();
});

test('Discard changes puts every edited field back', async ({ page }) => {
    const name = page.locator('#app-name');
    const original = await name.inputValue();
    const discard = page.locator('#settings-discard');

    await expect(discard).toBeHidden();

    await name.fill('Something else');
    await page.locator('#settings-tab-billing').click();
    await page.locator('#trip-archive-days').fill('30');
    await expect(page.locator('#settings-changes')).toHaveText('2 unsaved changes');
    await expect(discard).toBeVisible();

    await discard.click();
    await expect(discard).toBeHidden();
    await expect(page.locator('#trip-archive-days')).toHaveValue('0');
    await expect(name).toHaveValue(original);
    await expect(page.locator('#settings-changes')).toHaveText('No unsaved changes');
});

test('picking a tab glides the highlight and lifts the panel in, and lands; reduced motion shows it at once', async ({ page }) => {
    const pill = page.locator('#settings-tabs .settings-tab-slide');

    await page.locator('#settings-tab-maps').click();
    await expect(pill).toHaveCount(1);
    await expect(page.locator('#settings-tab-maps')).toHaveAttribute('data-arriving', '');
    await expect(page.locator('#settings-panel-maps')).toHaveClass(/settings-panel-in/);

    // Landed: the pill is gone and the tab draws its own highlight again.
    await expect(pill).toHaveCount(0);
    await expect(page.locator('#settings-tab-maps')).not.toHaveAttribute('data-arriving', '');
    await expect(page.locator('#settings-tab-maps')).toHaveAttribute('aria-selected', 'true');

    // Opening on a tab by its link does not animate.
    await page.goto('/settings#notifications');
    await ready(page);
    await expect(page.locator('#settings-panel-notifications')).toBeVisible();
    await expect(pill).toHaveCount(0);

    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.locator('#settings-tab-billing').click();
    await expect(page.locator('#settings-panel-billing')).toBeVisible();
    await expect(pill).toHaveCount(0);
    await expect(page.locator('#settings-panel-billing')).not.toHaveClass(/settings-panel-in/);
});
