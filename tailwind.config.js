import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    // Dark mode is a class on <html> (set before paint by layouts/theme-script, flipped
    // by the switch in resources/js/ui/theme.js). Until someone uses the switch the
    // class follows the OS setting, so the default behaviour is unchanged.
    darkMode: 'class',

    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        // Shared cell renderers (badge / row action markup) live here.
        './resources/js/**/*.js',
        // The table cells' class names are built in the controllers
        // (Controller::statusBadge / rowActions), so they must be scanned too.
        './app/Http/Controllers/**/*.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
            },

            /*
             * THE THEME. A warm gray palette (tokens read from tokenharbor.ai): a
             * paper page, near-black "ink", and soft grays. The page never changes; the
             * BRAND colour does: by default it is ink (no colour accent, the emphasis is
             * the contrast between ink and paper), and an admin can pick a colour in
             * System Configuration -> Branding (see docs/frontend.md, Theme).
             *
             * Two Tailwind scales are REMAPPED instead of renamed, so the hundreds
             * of existing classes pick the new look up without being edited:
             *
             *   gray   -> warm neutrals. 50 is the paper (#f7f6f2), 900 the dark page
             *             (#141413), 500 the muted text (#6b6a64). Cards stay white.
             *   indigo -> the BRAND (CSS variables, see below); by default INK plus grays. 600 is ink (primary
             *             buttons, links), 300 / 400 the light grays that carry text
             *             and rings on the dark page, 50 / 100 the washes used for
             *             hover and active backgrounds. In dark mode a solid ink
             *             button would vanish, so resources/css/app.css turns
             *             `bg-indigo-600` into the theme's dark accent (mist for ink) there.
             *
             * New code should prefer the names below (paper, ink, mist).
             */
            colors: {
                paper: '#f7f6f2',
                ink: '#17170f',
                // The foreground of the dark theme (#e8e6e1): ink's counterpart.
                mist: {
                    DEFAULT: '#e8e6e1',
                    deep: '#d8d5cc',
                },

                // The solid fill of a primary action and of the page you are on in the menu, and the text on
                // it: `bg-accent text-accent-on` (hover:bg-accent-hover). Unlike the old `bg-gray-900 ... dark:bg-mist
                // dark:text-ink` pair it follows the theme AND the dark switch from one class, because the
                // variables themselves change under `html.dark` (the Theme class in app/Support).
                // The big dark panels (the welcome hero, the sign in panel, the dashboard card): ink by default,
                // a deep shade of the theme's colour otherwise.
                hero: 'rgb(var(--hero) / <alpha-value>)',

                accent: {
                    DEFAULT: 'rgb(var(--accent) / <alpha-value>)',
                    hover: 'rgb(var(--accent-hover) / <alpha-value>)',
                    on: 'rgb(var(--accent-on) / <alpha-value>)',
                },

                // Cool, near-neutral grays: the page is a pale wash of the THEME colour (app.css, body::before), so the
                // neutrals underneath must not fight it with a warm cast.
                gray: {
                    50: '#f5f7fa',
                    100: '#edf0f4',
                    200: '#e0e5eb',
                    300: '#cbd2db',
                    400: '#98a2b0',
                    500: '#677282',
                    600: '#4f5967',
                    700: '#353d49',
                    800: '#1f252e',
                    900: '#131820',
                    950: '#0b0e13',
                },

                // The BRAND scale. Its values are CSS variables printed on every page by the Theme class (app/Support)
                // (System Configuration -> Branding, config/themes.php), so an admin's colour reaches every
                // existing `indigo-*` class. The built-in fallback (app.css) is the original ink look.
                indigo: {
                    50: 'rgb(var(--brand-50) / <alpha-value>)',
                    100: 'rgb(var(--brand-100) / <alpha-value>)',
                    200: 'rgb(var(--brand-200) / <alpha-value>)',
                    300: 'rgb(var(--brand-300) / <alpha-value>)',
                    400: 'rgb(var(--brand-400) / <alpha-value>)',
                    500: 'rgb(var(--brand-500) / <alpha-value>)',
                    600: 'rgb(var(--brand-600) / <alpha-value>)',
                    700: 'rgb(var(--brand-700) / <alpha-value>)',
                    800: 'rgb(var(--brand-800) / <alpha-value>)',
                    900: 'rgb(var(--brand-900) / <alpha-value>)',
                    950: 'rgb(var(--brand-950) / <alpha-value>)',
                },
            },

            // Rounder cards with a thin edge in the THEME colour (--brand-500) and a faint tinted drop, so the colour
            // picked in System Configuration shows on the borders.
            borderRadius: {
                '2xl': '1.25rem',
                '3xl': '1.5rem',
            },

            boxShadow: {
                card: '0 0 0 1px rgb(var(--brand-500) / 0.24), 0 12px 30px -22px rgb(var(--brand-600) / 0.3)',
                'card-lift': '0 0 0 1px rgb(var(--brand-500) / 0.55), 0 20px 40px -24px rgb(var(--brand-600) / 0.35)',
            },

            /*
             * Motion. Short, soft and purposeful: things arrive (fade-up), pop when
             * they open (pop), and answer a tap (cart-bump). All of it is switched
             * off for people who ask for reduced motion (resources/css/app.css).
             * `backwards` fill mode: the element holds its FIRST frame during a
             * delay, but afterwards is back under its normal styles, so a hover
             * transform is not frozen out by the animation.
             */
            keyframes: {
                'fade-up': {
                    '0%': { opacity: '0', transform: 'translateY(12px)' },
                    '100%': { opacity: '1', transform: 'translateY(0)' },
                },
                'fade-in': {
                    '0%': { opacity: '0' },
                    '100%': { opacity: '1' },
                },
                pop: {
                    '0%': { opacity: '0', transform: 'scale(0.94)' },
                    '100%': { opacity: '1', transform: 'scale(1)' },
                },
                // The way out of a pop (resources/js/ui/panel.js): quicker than the way in.
                'pop-out': {
                    '0%': { opacity: '1', transform: 'scale(1)' },
                    '100%': { opacity: '0', transform: 'scale(0.94)' },
                },
                // A toast glides in from the right edge, a little slower than a pop.
                'toast-in': {
                    '0%': { opacity: '0', transform: 'translateX(28px)' },
                    '100%': { opacity: '1', transform: 'translateX(0)' },
                },
                'cart-bump': {
                    '0%, 100%': { transform: 'scale(1)' },
                    '35%': { transform: 'scale(1.18)' },
                    '65%': { transform: 'scale(0.96)' },
                },
                shake: {
                    '0%, 100%': { transform: 'translateX(0)' },
                    '20%, 60%': { transform: 'translateX(-6px)' },
                    '40%, 80%': { transform: 'translateX(6px)' },
                },
                // The sign-in collage: a column holds its tiles twice, so moving it up by
                // half its height lands exactly where it started and the loop has no seam.
                'marquee-up': {
                    '0%': { transform: 'translateY(0)' },
                    '100%': { transform: 'translateY(-50%)' },
                },
                'live-dot': {
                    '0%, 100%': { opacity: '1', transform: 'scale(1)' },
                    '50%': { opacity: '0.35', transform: 'scale(0.7)' },
                },
                // The bell swings from its top when a notification arrives.
                'bell-ring': {
                    '0%, 100%': { transform: 'rotate(0)' },
                    '15%': { transform: 'rotate(16deg)' },
                    '30%': { transform: 'rotate(-14deg)' },
                    '45%': { transform: 'rotate(10deg)' },
                    '60%': { transform: 'rotate(-8deg)' },
                    '75%': { transform: 'rotate(4deg)' },
                },
            },
            animation: {
                'fade-up': 'fade-up 0.5s cubic-bezier(0.22, 1, 0.36, 1) backwards',
                'fade-in': 'fade-in 0.25s ease-out backwards',
                pop: 'pop 0.25s cubic-bezier(0.22, 1, 0.36, 1) backwards',
                'pop-out': 'pop-out 0.15s ease-in forwards',
                'toast-in': 'toast-in 0.35s cubic-bezier(0.22, 1, 0.36, 1) backwards',
                'cart-bump': 'cart-bump 0.45s ease-out',
                'live-dot': 'live-dot 1.6s ease-in-out infinite',
                'marquee-up': 'marquee-up 60s linear infinite',
                shake: 'shake 0.4s ease-in-out',
                'bell-ring': 'bell-ring 0.9s ease-in-out',
            },
        },
    },

    // Tailwind's own form reset. Flowbite is gone: every component in this app
    // (drawer, modal, toggle, notification) is hand-written Tailwind + Alpine.
    plugins: [forms],
};
