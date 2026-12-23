import './bootstrap';

import Alpine from 'alpinejs';
// Registers Alpine.data('passwordField') for <x-password-input>. Imports run before the lines
// below, so it is registered before Alpine.start() walks the page.
import './ui/password-field';
// Registers Alpine.data('profileForm' / 'passwordForm'): the inline checks of the Profile page.
import './ui/profile-form';

window.Alpine = Alpine;

Alpine.start();

/*
 * That is all this entry point does.
 *
 * Each CRUD page is a self contained module in resources/js/pages/ (loaded by
 * its own view with @vite), and shares only the toast (resources/js/ui/toast.js).
 * DataTables is imported by those page modules, so it is only downloaded on
 * pages that render a table.
 */

/*
 * The image viewer is the one other thing loaded on every page: it listens for
 * clicks on anything marked `data-zoom` (see resources/js/ui/image-viewer.js).
 */
import './ui/image-viewer';
// Ask before typed input is thrown away (close, cancel, leaving the page).
import './ui/unsaved-guard';
import './ui/theme';
// Installable app: the service worker and the "Install app" row of the account menu.
import './ui/pwa';
// A field that fails validation shakes and turns red.
import './ui/field-errors';
// Log out in one tab, every other tab leaves too (and any 401 sends the tab to the login page).
import './ui/session-guard';
// The notification bell's badge and toasts (a small poll; see the file).
import './ui/notifications';
// The floating stickers of what needs the person's action (ui/action-stickers.js).
import './ui/action-stickers';
// Spinner on a form being sent, the file drop zones and the filter chips of the work screens.
import './ui/work';
// The desktop sidebar's collapse handle and folding groups.
import './ui/sidebar';
// The animated delivery trip on the landing and sign in pages.
import initRoads from './ui/road';
// Sidebar links swap only the page area (no browser reload) and start / stop each page's module.
// Imported last: it starts the current page's module, which may use anything above.
import './ui/soft-nav';

/*
 * Every <select> gets the app's own dropdown (resources/js/ui/select-menu.js), the
 * same panel as the toolbar's sort menu, instead of the browser's list.
 */
import { autoEnhanceSelects } from './ui/select-menu';
// Every date input gets the matching calendar (resources/js/ui/date-picker.js).
import { autoEnhanceDatePickers } from './ui/date-picker';
// And every time input the matching time list.
import { autoEnhanceTimePickers } from './ui/time-picker';

initRoads();

const enhanceFields = () => {
    autoEnhanceSelects();
    autoEnhanceDatePickers();
    autoEnhanceTimePickers();
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', enhanceFields);
} else {
    enhanceFields();
}
