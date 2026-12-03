import { animate, inView, press, scroll, stagger } from 'motion';
// The public site's movement, with Motion (motion.dev). Pages need no markup for most of it:
//  - each section of <main> rises into place as it scrolls into view;
//  - [data-reveal-stagger]: its children come in one after another (a grid of cards, a list);
//  - [data-count]: a number counts up to its value when it is first seen (Bangla digits kept);
//  - [data-bars]: the [data-bar] bars inside it grow from the left, one after another;
//  - buttons and [data-press] cards give a little spring when pressed;
//  - the photo in a page banner drifts slower than the page (parallax).
// Nothing moves for people who ask for reduced motion, and only what is still below the fold is
// hidden first, so the page never blinks and nothing is lost if this script does not run.

const EASE = [0.16, 1, 0.3, 1]; // --ease-out-expo in app.css
const SPRING_DOWN = { type: 'spring', stiffness: 600, damping: 30 };
const SPRING_UP = { type: 'spring', stiffness: 500, damping: 18 };

const belowFold = (el) => el.getBoundingClientRect().top > window.innerHeight * 0.9;

/** Hide an element until it is revealed: faded and a little lower. */
function hide(el, y) {
    el.style.opacity = '0';
    el.style.transform = `translateY(${y}px)`;
}

/** After an entrance, hand the element back to its stylesheet (hover lifts use transform too). */
const settle = (els) => () => requestAnimationFrame(() => els.forEach((el) => { el.style.opacity = ''; el.style.transform = ''; }));

function sections() {
    const groups = new Set(document.querySelectorAll('[data-reveal-stagger]'));
    // Pages with instant filters wrap everything in one [data-instant] region: its children are the sections.
    const targets = [...document.querySelectorAll('main > *, main > [data-instant] > *, [data-reveal]')]
        .filter((el) => !groups.has(el) && !el.matches('[data-instant], .banner, script, template') && belowFold(el));

    targets.forEach((el) => hide(el, 28));
    inView(targets, (el) => {
        animate(el, { opacity: [0, 1], transform: ['translateY(28px)', 'translateY(0)'] }, { duration: 0.8, ease: EASE }).then(settle([el]));
    }, { margin: '0px 0px -12% 0px' });
}

function staggered() {
    document.querySelectorAll('[data-reveal-stagger]').forEach((group) => {
        if (!belowFold(group)) return;
        const items = [...group.children].filter((el) => !el.matches('template, script'));
        if (!items.length) return;
        // A long list (a gallery year) still finishes coming in within about 0.8s.
        const step = Math.min(0.09, 0.8 / items.length);
        items.forEach((el) => hide(el, 22));
        inView(group, () => {
            animate(items, { opacity: [0, 1], transform: ['translateY(22px)', 'translateY(0)'] }, { duration: 0.7, ease: EASE, delay: stagger(step) }).then(settle(items));
        }, { margin: '0px 0px -12% 0px' });
    });
}

function counters() {
    const BN = '০১২৩৪৫৬৭৮৯';
    document.querySelectorAll('[data-count]').forEach((el) => {
        const to = Number.parseInt(el.dataset.count, 10);
        if (!Number.isFinite(to) || to <= 0) return;
        const bangla = /[০-৯]/.test(el.textContent);
        const grouping = new Intl.NumberFormat('en-IN'); // the same grouping as Bangla::number()
        const show = (n) => {
            const text = grouping.format(Math.round(n));
            el.textContent = bangla ? text.replace(/\d/g, (d) => BN[d]) : text;
        };
        const final = el.textContent;

        inView(el, () => {
            show(0);
            animate(0, to, { duration: 1.6, ease: EASE, onUpdate: show }).then(() => { el.textContent = final; });
        });
    });
}

function bars() {
    document.querySelectorAll('[data-bars]').forEach((group) => {
        const items = [...group.querySelectorAll('[data-bar]')];
        if (!items.length) return;
        items.forEach((el) => { el.style.transformOrigin = 'left center'; el.style.transform = 'scaleX(0)'; });
        inView(group, () => {
            animate(items, { transform: ['scaleX(0)', 'scaleX(1)'] }, { duration: 1, ease: EASE, delay: stagger(0.07, { startDelay: 0.15 }) }).then(settle(items));
        }, { amount: 0.4 });
    });
}

function presses() {
    press('.site .btn, [data-press]', (el) => {
        animate(el, { scale: 0.96 }, SPRING_DOWN);
        return () => animate(el, { scale: 1 }, SPRING_UP);
    });
}

function parallax() {
    document.querySelectorAll('.banner').forEach((banner) => {
        const media = banner.querySelector(':scope > .banner-media');
        if (!media) return;
        // The banner clips its photo, and its top has scrolled away before any gap could show.
        scroll(animate(media, { y: [0, 90] }, { ease: 'linear' }), { target: banner, offset: ['start start', 'end start'] });
    });
}

export function motionFx() {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    sections();
    staggered();
    counters();
    bars();
    presses();
    parallax();
}
