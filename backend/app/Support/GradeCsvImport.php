<?php

namespace App\Support;

/**
 * Pembaca CSV nilai mentah (v1.78.0). Murni: tidak menyentuh database. Format sama dengan unduhan rekap kelas
 * (kolom NIM, Nama, lalu satu kolom per komponen). Pemisah titik koma, koma, atau tab; desimal titik atau koma.
 * Sel kosong dilewati (nilai lama tidak dihapus). Semua kesalahan dikumpulkan agar dosen memperbaiki sekaligus.
 */
class GradeCsvImport
{
    public const MAX_ROWS = 250;

    /** Kolom hasil ekspor rekap yang bukan nilai mentah; diabaikan tanpa peringatan. */
    private const KNOWN_EXTRA = ['nama', 'nilai akhir', 'huruf', 'bobot', 'status'];

    /**
     * @param  array<string, string>  $components  nama komponen => id
     * @param  array<string, string>  $students  NIM peserta => id mahasiswa
     * @return array{scores: array<int, array<string, mixed>>, errors: array<int, array<string, mixed>>, ignoredColumns: array<int, string>, rows: int}
     */
    public static function parse(string $text, array $components, array $students): array
    {
        $out = ['scores' => [], 'errors' => [], 'ignoredColumns' => [], 'rows' => 0];
        $text = self::utf8($text);
        if (trim($text) === '') {
            return self::fail($out, 'Berkas kosong.');
        }

        $first = strtok($text, "\n") ?: '';
        $delimiter = collect([';', ',', "\t"])->sortByDesc(fn ($d) => substr_count($first, $d))->first();

        $fh = fopen('php://memory', 'r+');
        fwrite($fh, $text);
        rewind($fh);
        $table = [];
        while (($cells = fgetcsv($fh, 0, $delimiter, '"', '')) !== false) {
            $table[] = $cells;
            if (count($table) > self::MAX_ROWS + 1) {
                fclose($fh);

                return self::fail($out, 'Maksimal '.self::MAX_ROWS.' baris peserta per berkas.');
            }
        }
        fclose($fh);

        $titles = array_map(fn ($h) => trim((string) $h), array_shift($table) ?? []);
        $header = array_map(fn ($h) => mb_strtolower($h), $titles);
        $nimCol = array_search('nim', $header, true);
        if ($nimCol === false) {
            return self::fail($out, 'Kolom NIM tidak ditemukan di baris judul.');
        }

        $byName = [];
        foreach ($components as $name => $id) {
            $byName[mb_strtolower(trim($name))] = [$name, $id];
        }
        $cols = [];
        foreach ($header as $i => $h) {
            if ($i === $nimCol || $h === '' || in_array($h, self::KNOWN_EXTRA, true)) {
                continue;
            }
            if (! isset($byName[$h])) {
                $out['ignoredColumns'][] = $titles[$i];

                continue;
            }
            if (in_array($byName[$h][1], array_column($cols, 'id'), true)) {
                return self::fail($out, "Kolom {$byName[$h][0]} muncul lebih dari sekali.");
            }
            $cols[$i] = ['id' => $byName[$h][1], 'name' => $byName[$h][0]];
        }
        if ($cols === []) {
            return self::fail($out, 'Tidak ada kolom komponen yang cocok. Pakai nama komponen persis seperti di halaman nilai.');
        }

        $seen = [];
        foreach ($table as $n => $cells) {
            $row = $n + 2; // baris berkas, judul = baris 1
            if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $out['rows']++;
            $nim = trim((string) ($cells[$nimCol] ?? ''));
            if ($nim === '' || ! isset($students[$nim])) {
                $out['errors'][] = ['row' => $row, 'column' => 'NIM', 'message' => $nim === '' ? 'NIM kosong.' : "NIM $nim bukan peserta kelas ini (KRS belum disetujui)."];

                continue;
            }
            if (isset($seen[$nim])) {
                $out['errors'][] = ['row' => $row, 'column' => 'NIM', 'message' => "NIM $nim muncul lebih dari sekali (baris {$seen[$nim]})."];

                continue;
            }
            $seen[$nim] = $row;

            foreach ($cols as $i => $c) {
                $raw = trim((string) ($cells[$i] ?? ''));
                if ($raw === '') {
                    continue;
                }
                if (! preg_match('/^\d{1,3}([.,]\d{1,2})?$/', $raw) || (float) str_replace(',', '.', $raw) > 100) {
                    $out['errors'][] = ['row' => $row, 'column' => $c['name'], 'message' => "Nilai \"$raw\" harus angka 0 sampai 100 dengan maksimal 2 desimal."];

                    continue;
                }
                $out['scores'][] = ['studentId' => $students[$nim], 'componentId' => $c['id'], 'score' => (float) str_replace(',', '.', $raw), 'row' => $row, 'nim' => $nim, 'component' => $c['name']];
            }
        }
        if ($out['rows'] === 0) {
            return self::fail($out, 'Tidak ada baris peserta di berkas.');
        }

        return $out;
    }

    /** Hapus BOM; berkas bukan UTF-8 (CSV Excel biasa) dibaca sebagai Windows-1252. */
    private static function utf8(string $text): string
    {
        $text = str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }

        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    private static function fail(array $out, string $message): array
    {
        $out['errors'][] = ['row' => null, 'column' => null, 'message' => $message];

        return $out;
    }
}
