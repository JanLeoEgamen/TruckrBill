/**
 * The menu (layouts/navigation).
 *
 * On a computer: the round handle collapses the sidebar to icons and expands it again, and a group's
 * chevron folds that group (its name leads to the group's overview page). The browser remembers both; they are read back before the first paint
 * (layouts/app.blade.php and layouts/navigation). Collapsed, the groups keep their state: an open one
 * shows its icons, a folded one is a single icon whose pages pop out on hover or keyboard focus (all
 * of that is CSS, in app.css).
 *
 * On a phone or a tablet: "More" opens a sheet with the pages that do not fit in the bottom bar.
 */
const COLLAPSED = 'truckrbill-sidebar-collapsed';
const STORED = 'truckrbill.sidebar.collapsed';
const CLOSED = 'truckrbill.nav.closed';

const aside = document.getElementById('app-sidebar');

const remember = (key, value) => {
    try {
        localStorage.setItem(key, value);
    } catch (error) {
        // Private mode: it still works, it is just not remembered.
    }
};

const openGroup = (group, open) => {
    group.toggleAttribute('data-closed', !open);
    group.querySelector('.nav-group-fold').setAttribute('aria-expanded', String(open));
};

/**
 * Phones and tablets: the bottom bar gets out of the way while the page is read downwards and returns on the
 * way up. Only the class is set here; app.css moves the bar, and only below `lg`.
 */
const hideWhileReading = () => {
    const root = document.documentElement;
    // Clamped: the bounce past either end (iOS) must not count as turning round.
    const place = () => Math.max(0, Math.min(window.scrollY, root.scrollHeight - window.innerHeight));
    let last = place();
    // The top bar is small as soon as the page has left the top, and full size only back there. Two marks, so
    // it does not flicker on the line between them.
    const shrink = () => root.classList.toggle('page-scrolled', window.scrollY > (root.classList.contains('page-scrolled') ? 4 : 24));

    shrink();

    window.addEventListener('scroll', () => {
        const now = place();

        shrink();

        // A shaking finger is not a direction.
        if (Math.abs(now - last) < 16) {
            return;
        }

        root.classList.toggle('nav-away', now > last && now > 64);
        last = now;
    }, { passive: true });

    document.addEventListener('soft-nav:load', () => {
        root.classList.remove('nav-away');
        last = place();
        shrink();
    });
};

if (aside) {
    hideWhileReading();

    const root = document.documentElement;
    const handle = aside.querySelector('[data-sidebar-toggle]');

    const describe = () => {
        const collapsed = root.classList.contains(COLLAPSED);
        const label = collapsed ? handle.dataset.labelExpand : handle.dataset.labelCollapse;

        handle.setAttribute('aria-label', label);
        handle.setAttribute('aria-expanded', String(!collapsed));
        handle.title = label;
    };

    const isRail = () => root.classList.contains(COLLAPSED) && window.matchMedia('(min-width: 1024px)').matches;
    let switching = 0;
    const settled = () => root.classList.remove('sidebar-switching');

    handle.addEventListener('click', () => {
        remember(STORED, root.classList.toggle(COLLAPSED) ? '1' : '0');
        describe();

        // The sidebar slides under a pointer that has not moved: no group may pop its panel open until the
        // animation is over AND the pointer moves again.
        root.classList.add('sidebar-switching');
        document.removeEventListener('mousemove', settled);
        clearTimeout(switching);
        switching = setTimeout(() => document.addEventListener('mousemove', settled, { once: true }), 350);
    });

    // A popped out panel stays while something in it has focus: Escape lets go of it.
    aside.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && isRail()) {
            document.activeElement?.blur();
        }
    });

    aside.addEventListener('click', (event) => {
        const title = event.target.closest('.nav-group-fold');

        // The name of a group is a link to its overview page; only the chevron folds. Collapsed, the chevron
        // is hidden: a group's icon leads to its overview and pops its pages out.
        if (!title || isRail()) {
            return;
        }

        const group = title.closest('[data-nav-group]');

        openGroup(group, group.hasAttribute('data-closed'));
        remember(CLOSED, JSON.stringify([...aside.querySelectorAll('[data-nav-group][data-closed]')].map((one) => one.dataset.navGroup)));
    });

    // After a soft visit the group that holds the new page opens, so the highlight is in sight.
    document.addEventListener('soft-nav:load', () => {
        aside.querySelectorAll('[data-nav-group]').forEach((group) => {
            const holdsPage = !!group.querySelector('[aria-current]');

            group.toggleAttribute('data-has-active', holdsPage);

            // Collapsed, a folded group stays folded (its icon is filled in to say you are inside it).
            if (holdsPage && !isRail()) {
                openGroup(group, true);
            }
        });

        // A page picked from a popped out panel: let the panel close.
        if (isRail() && aside.contains(document.activeElement)) {
            document.activeElement.blur();
        }
    });

    describe();

    const more = aside.querySelector('[data-nav-more]');
    const sheet = aside.querySelector('[data-nav-sheet]');

    if (more && sheet) {
        const show = (open) => {
            // Copied from the bar each time, so the highlight is on the page you are on now.
            if (open) {
                // A tablet keeps more pages in the bar than a phone, so its sheet holds fewer.
                const extra = window.matchMedia('(min-width: 640px)').matches ? 'nav a.nav-extra-md' : 'nav a.nav-extra';

                // A small heading each time the group changes (the title is on the group's inner box in the
                // menu), so a long list reads as Operations / Master Data / Access, as on a desktop.
                const items = [];
                let group = null;

                aside.querySelectorAll(extra).forEach((link) => {
                    const title = link.closest('[data-title]')?.getAttribute('data-title') || null;

                    if (title && title !== group) {
                        const heading = document.createElement('p');

                        heading.className = 'nav-sheet-heading';
                        heading.textContent = title;
                        items.push(heading);
                    }

                    group = title;

                    const copy = link.cloneNode(true);

                    copy.className = 'nav-sheet-link';
                    items.push(copy);
                });

                sheet.replaceChildren(...items);
            }

            sheet.hidden = !open;
            more.setAttribute('aria-expanded', String(open));
        };

        more.addEventListener('click', () => show(sheet.hidden));

        // A tap on a page in the sheet, or anywhere else, closes it.
        document.addEventListener('click', (event) => {
            if (!sheet.hidden && !more.contains(event.target) && (!sheet.contains(event.target) || event.target.closest('a'))) {
                show(false);
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !sheet.hidden) {
                show(false);
                more.focus();
            }
        });

        document.addEventListener('soft-nav:load', () => show(false));

        // A turned phone or a widened window has the whole bar again.
        window.matchMedia('(min-width: 640px)').addEventListener('change', () => show(false));
    }
}
