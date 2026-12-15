<?php

namespace App\Support;

use XMLReader;
use ZipArchive;

// Just enough of the .xlsx format for this app, with no library: read the rows of a named sheet
// (the master data import) and write one sheet (the BOS upload file).
class Xlsx
{
    // The sheet's rows as [header => value], read from its first row of headers.
    public static function rows(string $path, string $sheet): iterable
    {
        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            throw new RuleViolation('Cannot open ' . basename($path) . '.');
        }

        $strings = self::sharedStrings($zip);
        $xml = $zip->getFromName(self::sheetPath($zip, $sheet));
        $zip->close();

        $reader = new XMLReader();
        $reader->XML($xml);
        $header = null;

        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'row') {
                continue;
            }

            $cells = [];

            foreach (simplexml_load_string($reader->readOuterXml())->c as $cell) {
                $column = preg_replace('/\d+$/', '', (string) $cell['r']);
                $type = (string) $cell['t'];

                $cells[$column] = match ($type) {
                    's' => $strings[(int) $cell->v] ?? '',
                    'inlineStr' => (string) $cell->is->t,
                    default => (string) $cell->v,
                };
            }

            if ($header === null) {
                $header = array_map('trim', $cells);

                continue;
            }

            $row = [];

            foreach ($header as $column => $name) {
                if ($name !== '') {
                    $row[$name] = trim($cells[$column] ?? '');
                }
            }

            if (implode('', $row) !== '') {
                yield $row;
            }
        }
    }

    // The first sheet as it is laid out: row number => [column number (A = 1) => text], empty cells left out.
    public static function grid(string $path): array
    {
        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            throw new RuleViolation('Cannot open ' . basename($path) . '.');
        }

        $strings = self::sharedStrings($zip);
        $name = (string) simplexml_load_string($zip->getFromName('xl/workbook.xml'))->sheets->sheet[0]['name'];
        $sheet = simplexml_load_string($zip->getFromName(self::sheetPath($zip, $name)));
        $zip->close();

        $grid = [];

        foreach ($sheet->sheetData->row as $row) {
            foreach ($row->c as $cell) {
                preg_match('/^([A-Z]+)(\d+)$/', (string) $cell['r'], $at);
                $column = 0;

                foreach (str_split($at[1]) as $letter) {
                    $column = $column * 26 + ord($letter) - ord('A') + 1;
                }

                $value = match ((string) $cell['t']) {
                    's' => $strings[(int) $cell->v] ?? '',
                    'inlineStr' => (string) $cell->is->t,
                    default => (string) $cell->v,
                };

                if (trim($value) !== '') {
                    $grid[(int) $at[2]][$column] = trim($value);
                }
            }
        }

        return $grid;
    }

    private static function sharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        $strings = [];

        if ($xml !== false) {
            foreach (simplexml_load_string($xml)->si as $item) {
                $text = (string) $item->t;

                foreach ($item->r as $run) {
                    $text .= (string) $run->t;
                }

                $strings[] = $text;
            }
        }

        return $strings;
    }

    private static function sheetPath(ZipArchive $zip, string $name): string
    {
        $targets = [];

        foreach (simplexml_load_string($zip->getFromName('xl/_rels/workbook.xml.rels'))->Relationship as $relation) {
            $targets[(string) $relation['Id']] = (string) $relation['Target'];
        }

        foreach (simplexml_load_string($zip->getFromName('xl/workbook.xml'))->sheets->sheet as $sheet) {
            if ((string) $sheet['name'] === $name) {
                $id = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')->id;

                return 'xl/' . ltrim(preg_replace('~^/?xl/~', '', $targets[$id]), '/');
            }
        }

        throw new RuleViolation('The file has no sheet called "' . $name . '".');
    }

    // Write one sheet to a temporary file and return its path. Numbers stay numbers; everything else
    // is stored as text, so a value starting with "=" is never run as a formula.
    public static function write(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);

        $data = '';

        foreach ($rows as $row) {
            $data .= '<row>';

            foreach ($row as $value) {
                $data .= is_int($value) || is_float($value)
                    ? '<c><v>' . $value . '</v></c>'
                    : '<c t="inlineStr"><is><t xml:space="preserve">' . htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $value), ENT_XML1) . '</t></is></c>';
            }

            $data .= '</row>';
        }

        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $package = 'http://schemas.openxmlformats.org/package/2006';
        $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml';

        $zip->addFromString('[Content_Types].xml', $head . '<Types xmlns="' . $package . '/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="' . $type . '.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="' . $type . '.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', $head . '<Relationships xmlns="' . $package . '/relationships"><Relationship Id="rId1" Type="' . $office . '/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', $head . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="' . $office . '"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $head . '<Relationships xmlns="' . $package . '/relationships"><Relationship Id="rId1" Type="' . $office . '/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $head . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $data . '</sheetData></worksheet>');
        $zip->close();

        return $path;
    }
}
