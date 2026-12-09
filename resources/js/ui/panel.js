/**
 * Opens and closes a dropdown panel (the Sort / Filter / Export panels of the table toolbar and the
 * menu) with the same motion everywhere: the panel pops in (`animate-pop`, set in its markup) and
 * pops out again (`animate-pop-out`) before it is hidden, instead of vanishing.
 *
 * The filter bar of My Orders / Audit Trail does the same with Alpine's x-transition (filter-bar.blade.php):
 * keep the three in step (scale .94 -> 1, 250 ms in, 150 ms out).
 */
const OUT = 'animate-pop-out';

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
