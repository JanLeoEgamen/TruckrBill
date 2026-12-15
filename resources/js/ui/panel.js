/**
 * Opens and closes a dropdown panel (the Sort / Filter / Export panels of the table toolbar and the
 * menu) with the same motion everywhere: the panel pops in (`animate-pop`, set in its markup) and
 * pops out again (`animate-pop-out`) before it is hidden, instead of vanishing.
 *
 * The filter bar of My Orders / Audit Trail does the same with Alpine's x-transition (filter-bar.blade.php):
 * keep the three in step (scale .94 -> 1, 250 ms in, 150 ms out).
 */
const OUT = 'animate-pop-out';

/**
 * The way out for a popup that closes by being removed or hidden (calendar, time list, dropdown, row
 * menu): call this just BEFORE closing it. A copy pops out in its place, so the popup itself still closes
 * at once and none of its state has to wait for an animation.
 */
export function popAway(panel) {
    if (!panel.offsetWidth || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    const ghost = panel.cloneNode(true);
    const originals = [panel, ...panel.querySelectorAll('*')];
    const copies = [ghost, ...ghost.querySelectorAll('*')];

    // Nothing may take the copy for the real thing: no id, no role, none of the panel's own marks.
    for (const copy of copies) {
        copy.removeAttribute('id');
        copy.removeAttribute('role');
    }

    for (const name of ghost.getAttributeNames().filter((attribute) => attribute.startsWith('data-'))) {
        ghost.removeAttribute(name);
    }

    ghost.classList.remove('animate-pop');
    ghost.classList.add(OUT, 'pointer-events-none');
    ghost.inert = true;
    ghost.setAttribute('aria-hidden', 'true');
    document.body.append(ghost);

    // A copy starts at the top of anything that was scrolled.
    originals.forEach((original, index) => {
        if (original.scrollTop) {
            copies[index].scrollTop = original.scrollTop;
        }
    });

    setTimeout(() => ghost.remove(), 160);
}

export const panelIsOpen = (panel) => !panel.classList.contains('hidden') && !panel.classList.contains(OUT);

export function setPanel(panel, open) {
    if (open) {
        panel.classList.remove(OUT, 'hidden');
        panel.classList.add('animate-pop');

        return;
    }

    if (!panelIsOpen(panel)) {
        return;
    }

    const hide = () => {
        panel.classList.remove(OUT);
        panel.classList.add('hidden');
    };

    panel.classList.remove('animate-pop');
    panel.classList.add(OUT);
    panel.addEventListener('animationend', hide, { once: true });
    // Reduced motion or a hidden tab can swallow animationend: never leave the panel half closed.
    setTimeout(() => { if (panel.classList.contains(OUT)) { hide(); } }, 300);
}
