<?php

namespace App\Support;

use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Ekspor CSV untuk Excel berlokal Indonesia: pemisah titik koma, desimal koma, BOM UTF-8.
 * Sel yang diawali = + - @ diberi awalan apostrof agar tidak dibaca sebagai rumus (CSV injection).
 */
class CsvExport
{
    public const DELIMITER = ';';

    public static function cell(mixed $v): string
    {
        if ($v === null) {
            return '';
        }
        $s = is_float($v) ? self::num($v) : str_replace(["\r", "\n"], ' ', (string) $v);
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t"], true) && ! preg_match('/^-?\d+(,\d+)?$/', $s)) {
            $s = "'".$s;
        }
        if (str_contains($s, self::DELIMITER) || str_contains($s, '"')) {
            $s = '"'.str_replace('"', '""', $s).'"';
        }

        return $s;
    }

    /** Angka dengan koma desimal, tanpa nol di belakang (86,5). */
    public static function num(?float $v): string
    {
        return $v === null ? '' : str_replace('.', ',', rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.'));
    }

    /** @param  array<int, mixed>  $header  @param  array<int, array<int, mixed>>  $rows */
    public static function render(array $header, array $rows): string
    {
        $lines = [implode(self::DELIMITER, array_map([self::class, 'cell'], $header))];
        foreach ($rows as $row) {
            $lines[] = implode(self::DELIMITER, array_map([self::class, 'cell'], $row));
        }

        return "\xEF\xBB\xBF".implode("\r\n", $lines)."\r\n";
    }

    public static function response(string $name, string $content): Response
    {
        $file = Str::slug($name).'.csv';

        return response($content, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$file.'"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
