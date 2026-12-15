<?php

// The colour themes an admin can pick in System Configuration -> Branding (App\Support\Theme prints
// the one that is saved as CSS variables on every page; tailwind.config.js reads them).
//
// A theme is the BRAND colour: the Tailwind `indigo` scale (links, rings, soft washes, chips: 50..950)
// plus the ACCENT, the solid fill of primary buttons and of the page you are on in the menu, with the
// text on it. The page itself (the warm paper / gray scale) never changes. Dark mode has its own accent
// (a lighter shade, so a solid button does not vanish on the dark page) and its own text on it.
//
// Every theme is a shade of GREEN: the app's colour is green and the picker offers nothing else. `emerald` is the
// default. The shade used as 600 is the first one (600..800) that keeps white text at 4.5:1 or better, so every
// button stays readable. `hero` (the big dark panels) is optional: without it
// it is the accent DEEPENED (Theme::deepen(), 45% towards black), so a panel is a rich shade of the colour, not near-black. A theme may also carry a `gradient` (from / to for the light page,
// dark_from / dark_to for the dark one; hero_from / hero_to for the big dark panels are optional and default to the two ends deepened): then every solid accent surface
// and the hero panels are painted with it, and `accent` stays its first colour for borders, rings and text. To add a theme add a block here:
// nothing else needs to change (the dropdown, the preview and the validation read this file).
return [
    'default' => 'emerald',

    'themes' => [
        'emerald' => [
            'label' => 'Emerald',
            'scale' => [50 => '#ecfdf5', 100 => '#d1fae5', 200 => '#a7f3d0', 300 => '#6ee7b7', 400 => '#34d399', 500 => '#059669', 600 => '#047857', 700 => '#065f46', 800 => '#064e3b', 900 => '#022c22', 950 => '#022c22'],
            'accent' => '#047857',
            'accent_hover' => '#065f46',
            'accent_on' => '#ffffff',
            'dark_accent' => '#34d399',
            'dark_accent_hover' => '#6ee7b7',
            'dark_accent_on' => '#141413',
        ],

        'green' => [
            'label' => 'Green',
            'scale' => [50 => '#f0fdf4', 100 => '#dcfce7', 200 => '#bbf7d0', 300 => '#86efac', 400 => '#4ade80', 500 => '#16a34a', 600 => '#15803d', 700 => '#166534', 800 => '#14532d', 900 => '#052e16', 950 => '#052e16'],
            'accent' => '#15803d',
            'accent_hover' => '#166534',
            'accent_on' => '#ffffff',
            'dark_accent' => '#4ade80',
            'dark_accent_hover' => '#86efac',
            'dark_accent_on' => '#141413',
        ],

        'lime' => [
            'label' => 'Lime',
            'scale' => [50 => '#f7fee7', 100 => '#ecfccb', 200 => '#d9f99d', 300 => '#bef264', 400 => '#a3e635', 500 => '#65a30d', 600 => '#4d7c0f', 700 => '#3f6212', 800 => '#365314', 900 => '#1a2e05', 950 => '#1a2e05'],
            'accent' => '#4d7c0f',
            'accent_hover' => '#3f6212',
            'accent_on' => '#ffffff',
            'dark_accent' => '#a3e635',
            'dark_accent_hover' => '#bef264',
            'dark_accent_on' => '#141413',
        ],

        'olive' => [
            'label' => 'Olive',
            'scale' => [50 => '#f9faf4', 100 => '#f0f4e6', 200 => '#dfe8c9', 300 => '#c7d7a2', 400 => '#b0c67b', 500 => '#7c9640', 600 => '#687d36', 700 => '#53642b', 800 => '#3e4b20', 900 => '#232b12', 950 => '#232b12'],
            'accent' => '#687d36',
            'accent_hover' => '#53642b',
            'accent_on' => '#ffffff',
            'dark_accent' => '#b0c67b',
            'dark_accent_hover' => '#c7d7a2',
            'dark_accent_on' => '#141413',
        ],

        'sage' => [
            'label' => 'Sage',
            'scale' => [50 => '#f6f9f7', 100 => '#e9f1ed', 200 => '#d0e2d9', 300 => '#adcdbd', 400 => '#8ab7a1', 500 => '#51856b', 600 => '#446f59', 700 => '#365947', 800 => '#294236', 900 => '#17261f', 950 => '#17261f'],
            'accent' => '#446f59',
            'accent_hover' => '#365947',
            'accent_on' => '#ffffff',
            'dark_accent' => '#8ab7a1',
            'dark_accent_hover' => '#adcdbd',
            'dark_accent_on' => '#141413',
        ],

        'pine' => [
            'label' => 'Pine',
            'scale' => [50 => '#f4fbf9', 100 => '#e5f5f1', 200 => '#c8eae1', 300 => '#9fdbcc', 400 => '#76cbb6', 500 => '#3b9b83', 600 => '#31816d', 700 => '#276857', 800 => '#1d4e42', 900 => '#112c25', 950 => '#112c25'],
            'accent' => '#31816d',
            'accent_hover' => '#276857',
            'accent_on' => '#ffffff',
            'dark_accent' => '#76cbb6',
            'dark_accent_hover' => '#9fdbcc',
            'dark_accent_on' => '#141413',
        ],

        'citrus' => [
            'label' => 'Citrus',
            'scale' => [50 => '#f7fee7', 100 => '#ecfccb', 200 => '#d9f99d', 300 => '#bef264', 400 => '#a3e635', 500 => '#65a30d', 600 => '#4d7c0f', 700 => '#3f6212', 800 => '#365314', 900 => '#1a2e05', 950 => '#1a2e05'],
            'accent' => '#4d7c0f',
            'accent_hover' => '#3f6212',
            'accent_on' => '#ffffff',
            'dark_accent' => '#a3e635',
            'dark_accent_hover' => '#bef264',
            'dark_accent_on' => '#141413',
            'gradient' => ['from' => '#4d7c0f', 'to' => '#047857', 'dark_from' => '#a3e635', 'dark_to' => '#34d399'],
        ],

        'woodland' => [
            'label' => 'Woodland',
            'scale' => [50 => '#f4fbf9', 100 => '#e5f5f1', 200 => '#c8eae1', 300 => '#9fdbcc', 400 => '#76cbb6', 500 => '#3b9b83', 600 => '#31816d', 700 => '#276857', 800 => '#1d4e42', 900 => '#112c25', 950 => '#112c25'],
            'accent' => '#31816d',
            'accent_hover' => '#276857',
            'accent_on' => '#ffffff',
            'dark_accent' => '#76cbb6',
            'dark_accent_hover' => '#9fdbcc',
            'dark_accent_on' => '#141413',
            'gradient' => ['from' => '#31816d', 'to' => '#687d36', 'dark_from' => '#76cbb6', 'dark_to' => '#b0c67b'],
        ],

        'meadow' => [
            'label' => 'Meadow',
            'scale' => [50 => '#f6f9f7', 100 => '#e9f1ed', 200 => '#d0e2d9', 300 => '#adcdbd', 400 => '#8ab7a1', 500 => '#51856b', 600 => '#446f59', 700 => '#365947', 800 => '#294236', 900 => '#17261f', 950 => '#17261f'],
            'accent' => '#446f59',
            'accent_hover' => '#365947',
            'accent_on' => '#ffffff',
            'dark_accent' => '#8ab7a1',
            'dark_accent_hover' => '#adcdbd',
            'dark_accent_on' => '#141413',
            // The fill is a gradient from one colour to the other (the accent above is its first colour).
            'gradient' => ['from' => '#446f59', 'to' => '#687d36', 'dark_from' => '#8ab7a1', 'dark_to' => '#b0c67b'],
        ],

        'forest' => [
            'label' => 'Forest',
            'scale' => [50 => '#f3fcf4', 100 => '#e3f7e6', 200 => '#c4eec9', 300 => '#94e09e', 400 => '#61d170', 500 => '#22772e', 600 => '#1a5b23', 700 => '#15491c', 800 => '#113916', 900 => '#0b260f', 950 => '#07190a'],
            'accent' => '#1a5b23',
            'accent_hover' => '#15491c',
            'accent_on' => '#ffffff',
            'dark_accent' => '#64c471',
            'dark_accent_hover' => '#90d599',
            'dark_accent_on' => '#141413',
        ],

        'bottle' => [
            'label' => 'Bottle',
            'scale' => [50 => '#f3fcf8', 100 => '#e3f7f0', 200 => '#c4eede', 300 => '#94e0c4', 400 => '#61d1a8', 500 => '#0f6b49', 600 => '#0b4c34', 700 => '#093d2a', 800 => '#073021', 900 => '#052016', 950 => '#03150f'],
            'accent' => '#0b4c34',
            'accent_hover' => '#093d2a',
            'accent_on' => '#ffffff',
            'dark_accent' => '#59c09a',
            'dark_accent_hover' => '#85d1b5',
            'dark_accent_on' => '#141413',
        ],

        'jade' => [
            'label' => 'Jade',
            'scale' => [50 => '#f3fcf8', 100 => '#e3f7ee', 200 => '#c4eedc', 300 => '#94e0bf', 400 => '#61d1a0', 500 => '#1b9862', 600 => '#15794e', 700 => '#11613e', 800 => '#0d4c31', 900 => '#093321', 950 => '#062216'],
            'accent' => '#15794e',
            'accent_hover' => '#11613e',
            'accent_on' => '#ffffff',
            'dark_accent' => '#51cd97',
            'dark_accent_hover' => '#81dab3',
            'dark_accent_on' => '#141413',
        ],

        'shamrock' => [
            'label' => 'Shamrock',
            'scale' => [50 => '#f3fcf5', 100 => '#e3f7e9', 200 => '#c4eecf', 300 => '#94e0a8', 400 => '#61d17f', 500 => '#1e9f40', 600 => '#188134', 700 => '#14672a', 800 => '#0f5121', 900 => '#0a3616', 950 => '#07240f'],
            'accent' => '#188134',
            'accent_hover' => '#14672a',
            'accent_on' => '#ffffff',
            'dark_accent' => '#59cf78',
            'dark_accent_hover' => '#88dd9f',
            'dark_accent_on' => '#141413',
        ],

        'kelly' => [
            'label' => 'Kelly',
            'scale' => [50 => '#f5fcf3', 100 => '#e7f7e3', 200 => '#cceec4', 300 => '#a3e094', 400 => '#77d161', 500 => '#35961d', 600 => '#2a7817', 700 => '#226012', 800 => '#1b4c0e', 900 => '#12320a', 950 => '#0c2206'],
            'accent' => '#2a7817',
            'accent_hover' => '#226012',
            'accent_on' => '#ffffff',
            'dark_accent' => '#71cf59',
            'dark_accent_hover' => '#99dd88',
            'dark_accent_on' => '#141413',
        ],

        'fern' => [
            'label' => 'Fern',
            'scale' => [50 => '#f5faf5', 100 => '#e8f3e7', 200 => '#cee6cc', 300 => '#a7d2a3', 400 => '#7cbc76', 500 => '#4b8c45', 600 => '#3e7439', 700 => '#325d2e', 800 => '#274924', 900 => '#1a3118', 950 => '#112110'],
            'accent' => '#3e7439',
            'accent_hover' => '#325d2e',
            'accent_on' => '#ffffff',
            'dark_accent' => '#84c37f',
            'dark_accent_hover' => '#acd6a8',
            'dark_accent_on' => '#141413',
        ],

        'moss' => [
            'label' => 'Moss',
            'scale' => [50 => '#f7fbf4', 100 => '#edf5e6', 200 => '#d8e9c9', 300 => '#b8d79d', 400 => '#96c46e', 500 => '#527731', 600 => '#405e26', 700 => '#344b1f', 800 => '#293b18', 900 => '#1b2810', 950 => '#121a0b'],
            'accent' => '#405e26',
            'accent_hover' => '#344b1f',
            'accent_on' => '#ffffff',
            'dark_accent' => '#91bf69',
            'dark_accent_hover' => '#b0d194',
            'dark_accent_on' => '#141413',
        ],

        'avocado' => [
            'label' => 'Avocado',
            'scale' => [50 => '#fafcf3', 100 => '#f4f7e3', 200 => '#e8eec4', 300 => '#d6e094', 400 => '#c2d161', 500 => '#788618', 600 => '#5d6812', 700 => '#4a530f', 800 => '#3a420c', 900 => '#272c08', 950 => '#1a1d05'],
            'accent' => '#5d6812',
            'accent_hover' => '#4a530f',
            'accent_on' => '#ffffff',
            'dark_accent' => '#bbcb4d',
            'dark_accent_hover' => '#cdd97d',
            'dark_accent_on' => '#141413',
        ],

        'rainforest' => [
            'label' => 'Rainforest',
            'scale' => [50 => '#f3fcf4', 100 => '#e3f7e6', 200 => '#c4eec9', 300 => '#94e09e', 400 => '#61d170', 500 => '#22772e', 600 => '#1a5b23', 700 => '#15491c', 800 => '#113916', 900 => '#0b260f', 950 => '#07190a'],
            'accent' => '#1a5b23',
            'accent_hover' => '#15491c',
            'accent_on' => '#ffffff',
            'dark_accent' => '#64c471',
            'dark_accent_hover' => '#90d599',
            'dark_accent_on' => '#141413',
            'gradient' => ['from' => '#1a5b23', 'to' => '#15794e', 'dark_from' => '#64c471', 'dark_to' => '#51cd97'],
        ],

        'evergreen' => [
            'label' => 'Evergreen',
            'scale' => [50 => '#f3fcf8', 100 => '#e3f7f0', 200 => '#c4eede', 300 => '#94e0c4', 400 => '#61d1a8', 500 => '#0f6b49', 600 => '#0b4c34', 700 => '#093d2a', 800 => '#073021', 900 => '#052016', 950 => '#03150f'],
            'accent' => '#0b4c34',
            'accent_hover' => '#093d2a',
            'accent_on' => '#ffffff',
            'dark_accent' => '#59c09a',
            'dark_accent_hover' => '#85d1b5',
            'dark_accent_on' => '#141413',
            'gradient' => ['from' => '#0b4c34', 'to' => '#047857', 'dark_from' => '#59c09a', 'dark_to' => '#34d399'],
        ],

        'lagoon' => [
            'label' => 'Lagoon',
            'scale' => [50 => '#ecfdf5', 100 => '#d1fae5', 200 => '#a7f3d0', 300 => '#6ee7b7', 400 => '#34d399', 500 => '#059669', 600 => '#047857', 700 => '#065f46', 800 => '#064e3b', 900 => '#022c22', 950 => '#022c22'],
            'accent' => '#047857',
            'accent_hover' => '#065f46',
            'accent_on' => '#ffffff',
            'dark_accent' => '#34d399',
            'dark_accent_hover' => '#6ee7b7',
            'dark_accent_on' => '#141413',
            'gradient' => ['from' => '#047857', 'to' => '#31816d', 'dark_from' => '#34d399', 'dark_to' => '#76cbb6'],
        ],

        'spring' => [
            'label' => 'Spring',
            'scale' => [50 => '#f3fcf5', 100 => '#e3f7e9', 200 => '#c4eecf', 300 => '#94e0a8', 400 => '#61d17f', 500 => '#1e9f40', 600 => '#188134', 700 => '#14672a', 800 => '#0f5121', 900 => '#0a3616', 950 => '#07240f'],
            'accent' => '#188134',
            'accent_hover' => '#14672a',
            'accent_on' => '#ffffff',
            'dark_accent' => '#59cf78',
            'dark_accent_hover' => '#88dd9f',
            'dark_accent_on' => '#141413',
            'gradient' => ['from' => '#188134', 'to' => '#4d7c0f', 'dark_from' => '#59cf78', 'dark_to' => '#a3e635'],
        ],

        'matcha' => [
            'label' => 'Matcha',
            'scale' => [50 => '#f7fbf4', 100 => '#edf5e6', 200 => '#d8e9c9', 300 => '#b8d79d', 400 => '#96c46e', 500 => '#527731', 600 => '#405e26', 700 => '#344b1f', 800 => '#293b18', 900 => '#1b2810', 950 => '#121a0b'],
            'accent' => '#405e26',
            'accent_hover' => '#344b1f',
            'accent_on' => '#ffffff',
            'dark_accent' => '#91bf69',
            'dark_accent_hover' => '#b0d194',
            'dark_accent_on' => '#141413',
            'gradient' => ['from' => '#405e26', 'to' => '#687d36', 'dark_from' => '#91bf69', 'dark_to' => '#b0c67b'],
        ],

        'eucalyptus' => [
            'label' => 'Eucalyptus',
            'scale' => [50 => '#f6f9f7', 100 => '#e9f1ed', 200 => '#d0e2d9', 300 => '#adcdbd', 400 => '#8ab7a1', 500 => '#51856b', 600 => '#446f59', 700 => '#365947', 800 => '#294236', 900 => '#17261f', 950 => '#17261f'],
            'accent' => '#446f59',
            'accent_hover' => '#365947',
            'accent_on' => '#ffffff',
            'dark_accent' => '#8ab7a1',
            'dark_accent_hover' => '#adcdbd',
            'dark_accent_on' => '#141413',
            'gradient' => ['from' => '#446f59', 'to' => '#31816d', 'dark_from' => '#8ab7a1', 'dark_to' => '#76cbb6'],
        ],
    ],
];
