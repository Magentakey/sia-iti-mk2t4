<?php

namespace Tests\Unit;

use App\Support\GradeCsvImport;
use PHPUnit\Framework\TestCase;

class GradeCsvImportTest extends TestCase
{
    private const KOMP = ['UTS' => 'c1', 'UAS' => 'c2'];

    private const MHS = ['111' => 's1', '222' => 's2'];

    private function baca(string $csv): array
    {
        return GradeCsvImport::parse($csv, self::KOMP, self::MHS);
    }

    public function test_format_ekspor_titik_koma_koma_desimal_dan_bom(): void
    {
        $r = $this->baca("\xEF\xBB\xBFNIM;Nama;UTS;UAS;Nilai akhir;Huruf;Bobot;Status\r\n111;Ani;85,5;90;;;;\r\n222;Budi;70;;;;;\r\n");

        $this->assertSame([], $r['errors']);
        $this->assertSame(2, $r['rows']);
        $this->assertSame([], $r['ignoredColumns']);
        $this->assertSame([['s1', 'c1', 85.5], ['s1', 'c2', 90.0], ['s2', 'c1', 70.0]], array_map(fn ($s) => [$s['studentId'], $s['componentId'], $s['score']], $r['scores']));
    }

    public function test_pemisah_koma_dan_tab_dikenali_serta_judul_tak_peka_huruf(): void
    {
        $koma = $this->baca("nim,uts,UAS\n111,80.25,90\n");
        $tab = $this->baca("NIM\tUTS\n222\t60\n");

        $this->assertSame([], $koma['errors']);
        $this->assertSame(80.25, $koma['scores'][0]['score']);
        $this->assertSame([], $tab['errors']);
        $this->assertSame('s2', $tab['scores'][0]['studentId']);
    }

    public function test_kolom_tak_dikenal_dilaporkan_dan_sel_kosong_dilewati(): void
    {
        $r = $this->baca("NIM;Catatan;UTS;UAS\n111;bagus;;75\n");

        $this->assertSame(['Catatan'], $r['ignoredColumns']);
        $this->assertCount(1, $r['scores']);
        $this->assertSame('c2', $r['scores'][0]['componentId']);
    }

    public function test_semua_kesalahan_baris_dikumpulkan_dengan_nomor_baris(): void
    {
        $r = $this->baca("NIM;UTS;UAS\n111;101;abc\n999;50;50\n222;80,123;-5\n111;60;60\n;10;10\n");

        $baris = array_map(fn ($e) => $e['row'].':'.$e['column'], $r['errors']);
        $this->assertSame(['2:UTS', '2:UAS', '3:NIM', '4:UTS', '4:UAS', '5:NIM', '6:NIM'], $baris);
        $this->assertStringContainsString('bukan peserta', $r['errors'][2]['message']);
        $this->assertStringContainsString('lebih dari sekali', $r['errors'][5]['message']);
        $this->assertSame([], $r['scores']);
    }

    public function test_batas_nilai_0_sampai_100(): void
    {
        $r = $this->baca("NIM;UTS;UAS\n111;0;100\n222;100,01;100\n");

        $this->assertCount(1, $r['errors']);
        $this->assertSame('UTS', $r['errors'][0]['column']);
        $this->assertSame([0.0, 100.0], [$r['scores'][0]['score'], $r['scores'][1]['score']]);
    }

    public function test_kesalahan_fatal_berkas(): void
    {
        $msg = fn (string $csv) => $this->baca($csv)['errors'][0]['message'];

        $this->assertSame('Berkas kosong.', $msg("  \n"));
        $this->assertStringContainsString('Kolom NIM', $msg("Nama;UTS\nAni;80\n"));
        $this->assertStringContainsString('Tidak ada kolom komponen', $msg("NIM;Nama\n111;Ani\n"));
        $this->assertStringContainsString('lebih dari sekali', $msg("NIM;UTS;uts\n111;1;2\n"));
        $this->assertStringContainsString('Tidak ada baris peserta', $msg("NIM;UTS\n;\n"));
    }

    public function test_batas_jumlah_baris(): void
    {
        $csv = "NIM;UTS\n".str_repeat("111;50\n", GradeCsvImport::MAX_ROWS + 1);

        $this->assertStringContainsString('Maksimal', $this->baca($csv)['errors'][0]['message']);
    }

    public function test_berkas_windows_1252_dibaca_sebagai_utf8(): void
    {
        $csv = mb_convert_encoding("NIM;Proyék\n111;88\n", 'Windows-1252', 'UTF-8');
        $r = GradeCsvImport::parse($csv, ['Proyék' => 'c9'], self::MHS);

        $this->assertSame([], $r['errors']);
        $this->assertSame('c9', $r['scores'][0]['componentId']);
    }
}
