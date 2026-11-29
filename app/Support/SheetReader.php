<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Reads the first sheet of an .xlsx file, or a .csv file, into rows of plain strings.
 * Enough for imports: shared and inline strings, numbers, booleans, and dates (as Y-m-d). No formulas are evaluated
 * (the cached value is used), no formatting is kept.
 */
class SheetReader
{
    public const MAX_ROWS = 2000;

    /** @return list<list<string>> rows of cells; empty rows are dropped */
    public static function read(string $path, string $extension): array
    {
        $rows = match (strtolower($extension)) {
            'xlsx' => self::xlsx($path),
            'csv', 'txt' => self::csv($path),
            default => throw ValidationException::withMessages(['file' => 'الملف يجب أن يكون Excel (.xlsx) أو CSV.']),
        };
        $rows = array_values(array_filter($rows, fn ($r) => implode('', $r) !== ''));
        if (count($rows) > self::MAX_ROWS + 1) {
            throw ValidationException::withMessages(['file' => 'الملف أكبر من '.self::MAX_ROWS.' صف. قسّمه على أكثر من ملف.']);
        }

        return $rows;
    }

    /** @return list<list<string>> */
    private static function csv(string $path): array
    {
        $text = (string) file_get_contents($path);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1256');
        }
        $first = strtok($text, "\n") ?: '';
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : (substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',');
        $h = fopen('php://temp', 'r+');
        fwrite($h, $text);
        rewind($h);
        $rows = [];
        while (($r = fgetcsv($h, null, $delimiter, '"', '')) !== false) {
            $rows[] = array_map(fn ($v) => trim((string) $v), $r);
        }
        fclose($h);

        return $rows;
    }

    /** @return list<list<string>> */
    private static function xlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['file' => 'تعذّر فتح ملف Excel. احفظه بصيغة .xlsx وأعد المحاولة.']);
        }
        $xml = function (string $name) use ($zip): ?\SimpleXMLElement {
            $s = $zip->getFromName($name);

            return $s === false ? null : (simplexml_load_string($s, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT) ?: null);
        };

        // Shared strings.
        $strings = [];
        if ($sst = $xml('xl/sharedStrings.xml')) {
            foreach ($sst->si as $si) {
                $strings[] = self::text($si);
            }
        }
        // Which cell styles are dates.
        $dateStyle = [];
        if ($styles = $xml('xl/styles.xml')) {
            $custom = [];
            foreach ($styles->numFmts->numFmt ?? [] as $f) {
                $custom[(int) $f['numFmtId']] = (string) $f['formatCode'];
            }
            $i = 0;
            foreach ($styles->cellXfs->xf ?? [] as $xf) {
                $id = (int) $xf['numFmtId'];
                $code = $custom[$id] ?? '';
                $dateStyle[$i++] = ($id >= 14 && $id <= 22) || ($id >= 45 && $id <= 47)
                    || ($code !== '' && preg_match('/[dmyh]/i', preg_replace('/\[[^\]]*\]|"[^"]*"/', '', $code)) && ! preg_match('/^[#0,.%\s]*$/', $code));
            }
        }
        // The first sheet of the workbook.
        $sheetPath = 'xl/worksheets/sheet1.xml';
        if ($zip->locateName($sheetPath) === false) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                if (preg_match('#^xl/worksheets/[^/]+\.xml$#', (string) $zip->getNameIndex($i))) {
                    $sheetPath = (string) $zip->getNameIndex($i);
                    break;
                }
            }
        }
        $sheet = $xml($sheetPath);
        $zip->close();
        if (! $sheet) {
            throw ValidationException::withMessages(['file' => 'لا توجد ورقة بيانات في الملف.']);
        }

        $rows = [];
        foreach ($sheet->sheetData->row ?? [] as $row) {
            $cells = [];
            $next = 0;
            foreach ($row->c as $c) {
                $col = preg_match('/^([A-Z]+)/', (string) $c['r'], $m) ? self::colIndex($m[1]) : $next;
                $next = $col + 1;
                $type = (string) $c['t'];
                $v = isset($c->v) ? (string) $c->v : '';
                $value = match ($type) {
                    's' => $strings[(int) $v] ?? '',
                    'inlineStr' => isset($c->is) ? self::text($c->is) : '',
                    'b' => $v === '1' ? '1' : '0',
                    'str', 'e' => $v,
                    default => $v !== '' && ($dateStyle[(int) $c['s']] ?? false) && is_numeric($v) ? self::date((float) $v) : self::number($v),
                };
                $cells[$col] = trim($value);
            }
            if ($cells) {
                $out = array_fill(0, max(array_keys($cells)) + 1, '');
                foreach ($cells as $i => $v) {
                    $out[$i] = $v;
                }
                $rows[] = $out;
            }
            if (count($rows) > self::MAX_ROWS + 5) {
                break;
            }
        }

        return $rows;
    }

    /** All the text of a string item (plain or rich text runs). */
    private static function text(\SimpleXMLElement $si): string
    {
        if (isset($si->t) && ! isset($si->r)) {
            return (string) $si->t;
        }
        $s = '';
        foreach ($si->r ?? [] as $run) {
            $s .= (string) $run->t;
        }

        return $s !== '' ? $s : (string) $si->t;
    }

    private static function colIndex(string $letters): int
    {
        $n = 0;
        foreach (str_split($letters) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n - 1;
    }

    /** Excel serial day → Y-m-d (with the time when there is one). */
    private static function date(float $serial): string
    {
        $seconds = (int) round(($serial - 25569) * 86400);
        $fmt = fmod($serial, 1.0) > 0.00001 ? 'Y-m-d H:i' : 'Y-m-d';

        return gmdate($fmt, $seconds);
    }

    /** 1200.0 → "1200"; long floats lose their noise ("0.30000000000000004" → "0.3"). */
    private static function number(string $v): string
    {
        if ($v === '' || ! is_numeric($v) || ! str_contains($v, '.') && ! stripos($v, 'e')) {
            return $v;
        }
        $f = (float) $v;

        return floor($f) == $f && abs($f) < 1e15 ? (string) (int) $f : rtrim(rtrim(number_format($f, 6, '.', ''), '0'), '.');
    }
}
