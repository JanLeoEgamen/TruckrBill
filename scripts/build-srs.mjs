// Builds TruckrBill.pdf (the SRS) from TruckrBill.md.
//   node scripts/build-srs.mjs            (BROWSER_CHANNEL=msedge by default; chrome also works)
// Steps: php scripts/srs-html.php turns the Markdown into one styled HTML page, then an installed
// browser (Playwright, no download) prints it to A4 with a page number footer.
// Rerun it whenever TruckrBill.md changes, so the two files never disagree.

import { chromium } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const source = join(root, 'TruckrBill.md');
const target = join(root, 'TruckrBill.pdf');
const work = mkdtempSync(join(tmpdir(), 'truckrbill-srs-'));
const html = join(work, 'srs.html');

try {
    execFileSync('php', [join(root, 'scripts', 'srs-html.php'), source, html], { stdio: 'inherit' });

    const browser = await chromium.launch({ channel: process.env.BROWSER_CHANNEL || 'msedge' });
    const page = await browser.newPage();
    await page.goto(pathToFileURL(html).href);

    const footer = '<div style="width:100%;font-family:Segoe UI,Arial,sans-serif;font-size:7.5pt;color:#667;padding:0 16mm;display:flex;justify-content:space-between;">'
        + '<span>TruckrBill — Software Requirements Specification · TB-SRS-001 · v1.0 · Internal</span>'
        + '<span>Page <span class="pageNumber"></span> of <span class="totalPages"></span></span></div>';

    await page.pdf({
        path: target,
        format: 'A4',
        printBackground: true,
        displayHeaderFooter: true,
        headerTemplate: '<div></div>',
        footerTemplate: footer,
        margin: { top: '16mm', bottom: '16mm', left: '16mm', right: '16mm' },
    });

    await browser.close();
    console.log('Wrote ' + target);
} finally {
    rmSync(work, { recursive: true, force: true });
}
