<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Panduan demo browser (docs/panduan-demo/panduan-demo-sia.pdf, v1.34.2): berkasnya ada, utuh, dan dokumen demo
 * tetap memuat semua akun demo yang diizinkan config/demo.php supaya panduan tidak diam-diam usang.
 */
class DemoGuideTest extends TestCase
{
    private function docs(string $path): string
    {
        return base_path('../docs/'.$path);
    }

    public function test_pdf_panduan_ada_dan_berformat_pdf(): void
    {
        $file = $this->docs('panduan-demo/panduan-demo-sia.pdf');
        $this->assertFileExists($file);
        $this->assertSame('%PDF-', substr((string) file_get_contents($file, false, null, 0, 5), 0, 5));
        $this->assertGreaterThan(200_000, filesize($file), 'PDF berisi tangkapan layar, ukurannya tidak mungkin sekecil ini.');
    }

    public function test_pdf_memuat_halaman_yang_cukup_untuk_semua_modul(): void
    {
        $raw = (string) file_get_contents($this->docs('panduan-demo/panduan-demo-sia.pdf'));
        $pages = preg_match_all('#/Type\s*/Page[^s]#', $raw);
        $this->assertGreaterThanOrEqual(30, $pages);
    }

    public function test_dokumen_demo_memuat_semua_akun_demo(): void
    {
        $doc = (string) file_get_contents($this->docs('demo-data.md'));
        foreach (config('demo.accounts') as $username) {
            if (preg_match('/^(dosen|mahasiswa)\d+$/', $username)) {
                continue; // dosen01..05 dan mahasiswa01..13 ditulis sebagai rentang
            }
            $this->assertStringContainsString('`'.$username.'`', $doc, "Akun {$username} tidak ada di docs/demo-data.md");
        }
        $this->assertStringContainsString('`mahasiswa13`', $doc);
        $this->assertStringContainsString('`dosen01` sampai `dosen05`', $doc);
    }

    public function test_panduan_ditautkan_dari_dokumen_dan_changelog(): void
    {
        $this->assertStringContainsString('panduan-demo/panduan-demo-sia.pdf', (string) file_get_contents($this->docs('demo-data.md')));
        $this->assertStringContainsString('panduan-demo/panduan-demo-sia.pdf', (string) file_get_contents($this->docs('README.md')));
        $this->assertStringContainsString('v1.34.2', (string) file_get_contents(base_path('../CHANGELOG.md')));
    }
}
