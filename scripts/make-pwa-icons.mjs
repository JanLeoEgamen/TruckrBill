// Draws the app icons (public/images/pwa/*.png) from public/images/logo.svg, in the installed browser that
// `npm run test:browser` uses. Run it again when logo.svg changes:  node scripts/make-pwa-icons.mjs
// (BROWSER_CHANNEL=msedge or chrome). Phones want PNG, not SVG, for the home screen icon.
import { chromium } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

const root = path.resolve(import.meta.dirname, '..');
const svg = fs.readFileSync(path.join(root, 'public/images/logo.svg'), 'utf8');
const out = path.join(root, 'public/images/pwa');

// `inset` is the share of the square the logo may use: the maskable icon keeps it inside the 80% safe circle.
const icons = [
    ['icon-192.png', 192, 0.72],
    ['icon-512.png', 512, 0.72],
    ['icon-maskable-512.png', 512, 0.56],
    ['apple-touch-icon.png', 180, 0.72],
];

const browser = await chromium.launch({ channel: process.env.BROWSER_CHANNEL ?? 'msedge' });
const page = await browser.newPage();

for (const [file, size, inset] of icons) {
    const logo = Math.round(size * inset);
    await page.setViewportSize({ width: size, height: size });
    await page.setContent(
        '<body style="margin:0;background:#fff;display:grid;place-items:center;height:100vh">'
        + '<div style="width:' + logo + 'px;height:' + logo + 'px">' + svg.replace('<svg ', '<svg width="100%" height="100%" ') + '</div></body>'
    );
    await page.screenshot({ path: path.join(out, file), omitBackground: false });
    console.log(file, size);
}

await browser.close();
