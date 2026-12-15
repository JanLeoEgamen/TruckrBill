/**
 * Trips list: press Select, tick Pending trips and confirm them together. The boxes sit on the cards
 * and belong to the bar's form (`form="bulk-confirm"`); the confirm dialog (data-confirm,
 * ui/work.js) says how many and how much.
 */
const start = () => {
    const root = document.querySelector('#page-root');
    const form = root?.querySelector('#bulk-confirm');
    const toggle = root?.querySelector('[data-pick-toggle]');

    if (!form || !toggle) {
        return;
    }

    const picks = [...root.querySelectorAll('[data-pick]')];
    const all = form.querySelector('[data-pick-all]');
    // Trips on the other pages: hidden inputs, sent only while enabled ("Select all").
    const others = [...form.querySelectorAll('[data-pick-other]')];
    let picking = false;

    const count = () => {
        const away = others.filter((input) => !input.disabled);
        const chosen = [...picks.filter((box) => box.checked), ...away];
        const every = picks.length + others.length;
        const total = chosen.reduce((sum, box) => sum + Number(box.dataset.rate), 0);
        const unpriced = chosen.filter((box) => box.dataset.rate === '').length;
        const money = total.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        all.checked = chosen.length === every;
        all.indeterminate = chosen.length > 0 && chosen.length < every;
        form.querySelector('[data-pick-count]').textContent = chosen.length;
        form.querySelector('[data-pick-send]').disabled = chosen.length === 0;
        form.dataset.confirm = `${chosen.length} ${chosen.length === 1 ? 'trip' : 'trips'}, ₱${money} in total.`
            + (unpriced ? ` ${unpriced} of them ${unpriced === 1 ? 'has' : 'have'} no rate yet.` : '')
            + (away.length ? ` ${away.length} of them ${away.length === 1 ? 'is' : 'are'} on other pages.` : '');
    };

    const pickAll = (on) => {
        picks.forEach((box) => { box.checked = on; });
        others.forEach((input) => { input.disabled = !on; });
    };

    // Selecting: boxes and the bar show, each card's own button goes, cards that cannot be ticked fade.
    const show = (on) => {
        picking = on;
        toggle.setAttribute('aria-pressed', String(on));
        root.querySelectorAll('[data-pick-only]').forEach((element) => element.classList.toggle('hidden', !on));
        root.querySelectorAll('[data-browse-only]').forEach((element) => element.classList.toggle('hidden', on));
        root.querySelectorAll('[data-unpickable]').forEach((card) => {
            card.classList.toggle('opacity-50', on);
            card.classList.toggle('pointer-events-none', on);
        });

        if (!on) {
            pickAll(false);
        }

        count();
    };

    toggle.addEventListener('click', () => show(!picking));
    form.querySelector('[data-pick-cancel]').addEventListener('click', () => show(false));

    picks.forEach((box) => {
        box.addEventListener('change', count);
        // While selecting, a press anywhere on the card ticks it instead of opening the trip.
        box.closest('li').addEventListener('click', (event) => {
            if (!picking || event.target.closest('label')) {
                return;
            }

            event.preventDefault();
            box.checked = !box.checked;
            count();
        });
    });

    all.addEventListener('change', () => {
        pickAll(all.checked);
        count();
    });

    show(false);
};

// Started by resources/js/ui/soft-nav.js on every visit (see <x-page-module>).
export default start;
