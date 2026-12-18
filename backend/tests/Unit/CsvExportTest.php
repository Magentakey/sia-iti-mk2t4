<?php

namespace Tests\Unit;

use App\Support\CsvExport;
use PHPUnit\Framework\TestCase;

class CsvExportTest extends TestCase
{
    public function test_angka_memakai_koma_desimal_tanpa_nol_belakang(): void
    {
        $this->assertSame('86', CsvExport::num(86.0));
        $this->assertSame('85,5', CsvExport::num(85.5));
        $this->assertSame('3,67', CsvExport::num(3.666));
        $this->assertSame('0', CsvExport::num(0.0));
        $this->assertSame('', CsvExport::num(null));
    }

    public function test_sel_berawalan_rumus_diberi_apostrof(): void
    {
        $this->assertSame("'=1+1", CsvExport::cell('=1+1'));
        $this->assertSame("'@SUM(A1)", CsvExport::cell('@SUM(A1)'));
        $this->assertSame("'-cmd", CsvExport::cell('-cmd'));
        $this->assertSame('-5', CsvExport::cell('-5'));
    }

    public function test_sel_dengan_pemisah_atau_kutip_dibungkus(): void
    {
        $this->assertSame('"a;b"', CsvExport::cell('a;b'));
        $this->assertSame('"ia berkata ""ya"""', CsvExport::cell('ia berkata "ya"'));
        $this->assertSame('a b', CsvExport::cell("a\nb"));
    }

    public function test_render_memakai_bom_titik_koma_dan_crlf(): void
    {
        $csv = CsvExport::render(['A', 'B'], [[1, null], ['x', 2.5]]);

        $this->assertSame("\xEF\xBB\xBFA;B\r\n1;\r\nx;2,5\r\n", $csv);
    }
}
