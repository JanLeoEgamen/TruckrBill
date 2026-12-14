// The road on the signed-out pages (components/road): our truck loads at a depot, passes a checkpoint,
// unloads at a store and starts over.
// Decoration only. Those pages are always full page loads, so nothing here needs to be torn down.

const SPEED = 150; // pixels a second: how fast the road runs under the truck

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

const run = async (road) => {
    const truck = road.querySelector('[data-road-truck]');

    // Whether the truck (so the road and the city too) is standing still.
    const stand = (still) => road.classList.toggle('is-stopped', still);

    // Twice the distance over the speed: an eased move then starts (or ends) as fast as the road.
    const slide = (prop, from, to, easing) => prop.animate(
        [{ transform: `translateX(${from}px)` }, { transform: `translateX(${to}px)` }],
        { duration: ((Math.abs(from - to) * 2) / SPEED) * 1000, easing, fill: 'forwards' },
    ).finished;

    // Boxes hop from the building into the back of the trailer, or the other way round.
    const cargo = async (door, loading) => {
        const tail = truck.offsetLeft + 12;
        const [from, to] = loading ? [door, tail] : [tail, door];

        for (let i = 0; i < 5; i++) {
            const box = document.createElement('span');
            box.className = 'road-box';
            road.append(box);
            box.animate(
                [
                    { transform: `translate(${from}px, 0) rotate(0deg)` },
                    { transform: `translate(${(from + to) / 2}px, -2.75rem) rotate(180deg)` },
                    { transform: `translate(${to}px, -0.5rem) rotate(360deg)` },
                ],
                { duration: 750, easing: 'ease-in-out', fill: 'forwards' },
            ).finished.then(() => box.remove());
            await wait(420);
        }

        await wait(700);
    };

    // A place on the road: it comes up, the truck stops at it, does its business and drives on.
    // A building ends up behind the trailer, the checkpoint in front of the cab.
    const visit = async (name) => {
        const prop = road.querySelector(`[data-road-prop="${name}"]`);
        prop.style.visibility = 'visible';

        const width = prop.getBoundingClientRect().width;
        const at = name === 'checkpoint'
            ? truck.offsetLeft + truck.offsetWidth
            : Math.max(4, truck.offsetLeft - width - 12);

        await slide(prop, road.offsetWidth, at, 'cubic-bezier(0.33, 0.66, 0.66, 1)');
        stand(true);

        if (name === 'checkpoint') {
            await wait(1500);
            prop.classList.add('is-open');
            await wait(1000);
        } else {
            await cargo(at + width / 2, name === 'load');
        }

        stand(false);
        await slide(prop, at, -width, 'cubic-bezier(0.33, 0, 0.66, 0.33)');

        prop.style.visibility = '';
        prop.classList.remove('is-open');
        prop.getAnimations().forEach((animation) => animation.cancel());
    };

    await wait(1800); // the truck drives in first

    for (;;) {
        // The sign in panel is not shown on a phone.
        if (!road.offsetWidth) {
            await wait(1000);
            continue;
        }

        await visit('load');
        await wait(2000);
        await visit('checkpoint');
        await wait(2000);
        await visit('unload');
        await wait(3000);
    }
};

const initRoads = () => {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    document.querySelectorAll('[data-road]').forEach(run);
};

export default initRoads;
