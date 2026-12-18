<?php

// Turns TruckrBill.md (the SRS) into one styled HTML page for scripts/build-srs.mjs to print as a PDF.
// Usage: php scripts/srs-html.php <markdown file> <html file>
// Text between <!-- pagebreak --> markers becomes one page group; the first part is the cover.

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\MarkdownConverter;

require __DIR__ . '/../vendor/autoload.php';

[$script, $source, $target] = $argv + [null, null, null];

if (! $source || ! $target || ! is_file($source)) {
    fwrite(STDERR, "Usage: php scripts/srs-html.php <markdown file> <html file>\n");
    exit(1);
}

$environment = new Environment([
    // The SRS is our own file, so its raw HTML is trusted; ids match the table of contents links.
    'html_input' => 'allow',
    'allow_unsafe_links' => false,
    'heading_permalink' => ['insert' => 'none', 'id_prefix' => '', 'fragment_prefix' => ''],
]);
$environment->addExtension(new CommonMarkCoreExtension());
$environment->addExtension(new GithubFlavoredMarkdownExtension());
$environment->addExtension(new HeadingPermalinkExtension());
$converter = new MarkdownConverter($environment);

$parts = preg_split('/^<!--\s*pagebreak\s*-->\s*$/m', file_get_contents($source));
$body = '';

foreach ($parts as $index => $part) {
    $class = $index === 0 ? 'cover' : 'part';
    $body .= '<section class="' . $class . '">' . $converter->convert($part)->getContent() . '</section>' . "\n";
}

// A table whose first column is an identifier (ID, UC, #, Prefix, Code) keeps it on one line: "BR-01" must not wrap.
$body = preg_replace_callback('/<table>(.*?)<\/table>/s', function (array $match) {
    if (preg_match('/<th[^>]*>\s*(ID|UC|#|Prefix|Code)\s*<\/th>/', $match[1])) {
        return '<table class="idcol">' . $match[1] . '</table>';
    }

    return $match[0];
}, $body);

$css = <<<'CSS'
@page { size: A4; margin: 0; }
* { box-sizing: border-box; }
html { font-family: "Segoe UI", Calibri, Arial, sans-serif; font-size: 10pt; color: #1f2933; line-height: 1.45; }
body { margin: 0; }
section.part { page-break-before: always; }
h1, h2, h3, h4 { font-family: "Segoe UI Semibold", "Segoe UI", Calibri, Arial, sans-serif; color: #0b3d2e; page-break-after: avoid; }
h2 { font-size: 17pt; border-bottom: 2px solid #0f7a55; padding-bottom: 4px; margin: 26px 0 12px; }
h3 { font-size: 12.5pt; margin: 20px 0 8px; color: #0f5c42; }
h4 { font-size: 10.5pt; margin: 14px 0 6px; }
p { margin: 6px 0 9px; }
a { color: #0f5c42; text-decoration: none; }
code { font-family: Consolas, "Courier New", monospace; font-size: 8.6pt; background: #eef3f0; padding: 0 3px; border-radius: 3px; }
pre { background: #f4f7f5; border: 1px solid #d3ddd8; border-radius: 4px; padding: 8px 10px; overflow: hidden; page-break-inside: avoid; }
pre code { background: none; padding: 0; font-size: 7.6pt; line-height: 1.3; white-space: pre; }
table { width: 100%; border-collapse: collapse; margin: 8px 0 14px; font-size: 8.8pt; }
thead { display: table-header-group; }
tr { page-break-inside: avoid; }
th { background: #0f7a55; color: #fff; text-align: left; padding: 5px 7px; font-weight: 600; border: 1px solid #0f7a55; }
td { padding: 4px 7px; border: 1px solid #cfd9d4; vertical-align: top; }
tbody tr:nth-child(even) td { background: #f6f9f7; }
table.idcol td:first-child, table.idcol th:first-child { white-space: nowrap; }
ul, ol { margin: 6px 0 10px; padding-left: 22px; }
li { margin: 2px 0; }
em { color: #33433b; }
hr { border: 0; border-top: 1px solid #cfd9d4; margin: 16px 0; }

/* Cover */
section.cover { height: 262mm; padding: 34mm 6mm 0; position: relative; page-break-after: always; overflow: hidden;
  background: #fff; }
section.cover::before { content: ""; position: absolute; left: 0; top: 0; width: 100%; height: 12mm; background: #0f7a55; }
section.cover h1 { font-size: 30pt; margin: 0 0 6px; color: #0b3d2e; border: 0; }
section.cover h2 { font-size: 17pt; border: 0; margin: 0 0 40mm; color: #0f7a55; font-weight: 400; padding: 0; }
section.cover table { width: 100%; font-size: 10pt; margin-top: 8mm; }
section.cover thead { display: none; }
section.cover td { background: #fff !important; border: 0; border-bottom: 1px solid #d3ddd8; padding: 7px 4px; }
section.cover td:first-child { width: 34%; color: #4a5d54; }
CSS;

$html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>TruckrBill - Software Requirements Specification</title><style>' . $css . '</style></head><body>' . $body . '</body></html>';

file_put_contents($target, $html);
echo "Wrote $target (" . strlen($html) . " bytes)\n";
