<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\ClassGrade;
use App\Models\ClassOffering;
use App\Models\GradeScore;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\GradeFixtures;
use Tests\TestCase;

/** Impor nilai mentah dari CSV (v1.78.0): hak akses (E-01), atomik (T-01), audit (R-02). */
class GradeCsvImportTest extends TestCase
{
    use GradeFixtures;
    use RefreshDatabase;

    private ClassOffering $kelas;

    private array $komp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanNilai();
        $this->m1->forceFill(['identity_number' => $this->m1->identity_number ?? '2026000001'])->save();
        $this->m2->forceFill(['identity_number' => '2026000002'])->save();
        [$this->kelas, $this->komp] = $this->kelasKomponen([['UTS', 40], ['UAS', 60]]);
        $this->masuk($this->dosen);
    }

    private function csv(array $rows, string $judul = 'NIM;Nama;UTS;UAS'): string
    {
        return $judul."\r\n".implode("\r\n", $rows)."\r\n";
    }

    private function impor(string $isi, bool $terapkan, string $nama = 'nilai.csv', ?ClassOffering $k = null)
    {
        $file = UploadedFile::fake()->createWithContent($nama, $isi);

        return $this->withHeader('Accept', 'application/json')
            ->post('/api/v1/class-offerings/'.($k ?? $this->kelas)->id.'/grades/import', ['file' => $file, 'apply' => $terapkan ? '1' : '0']);
    }

    private function baris(): array
    {
        return [
            "{$this->m1->identity_number};Satu;85,5;90",
            "{$this->m2->identity_number};Dua;70;",
        ];
    }

    public function test_pratinjau_menghitung_tanpa_menulis(): void
    {
        $this->isiNilai($this->m1, $this->komp, ['UTS' => 85.5]);

        $this->impor($this->csv($this->baris()), false)->assertOk()
            ->assertJsonPath('data.applied', false)
            ->assertJsonPath('data.rows', 2)
            ->assertJsonPath('data.created', 2)
            ->assertJsonPath('data.changed', 0)
            ->assertJsonPath('data.unchanged', 1)
            ->assertJsonPath('data.errorCount', 0);

        $this->assertSame(1, GradeScore::count());
        $this->assertSame(0, AuditLog::where('action', 'grade.import')->count());
    }

    public function test_terapkan_menulis_nilai_melewati_sel_kosong_dan_tercatat_di_audit(): void
    {
        $this->isiNilai($this->m2, $this->komp, ['UAS' => 55]);

        $this->impor($this->csv($this->baris()), true)->assertOk()
            ->assertJsonPath('data.applied', true)
            ->assertJsonPath('data.created', 3);

        $skor = fn ($m, $k) => (float) GradeScore::where('student_id', $m->id)->where('component_id', $this->komp[$k])->value('score');
        $this->assertSame(85.5, $skor($this->m1, 'UTS'));
        $this->assertSame(90.0, $skor($this->m1, 'UAS'));
        $this->assertSame(70.0, $skor($this->m2, 'UTS'));
        $this->assertSame(55.0, $skor($this->m2, 'UAS'));

        $log = AuditLog::where('action', 'grade.import')->where('object_id', $this->kelas->id)->sole();
        $this->assertSame($this->dosen->id, $log->user_id);
        $this->assertSame(3, $log->new_values['created']);
    }

    public function test_hasil_impor_bisa_langsung_dikunci_dan_dihitung_server(): void
    {
        $isi = $this->csv(["{$this->m1->identity_number};Satu;40;80", "{$this->m2->identity_number};Dua;90;90"]);
        $this->impor($isi, true)->assertOk();

        $this->kunciKelas($this->kelas)->assertOk();
        $this->assertSame(64.0, (float) ClassGrade::where('student_id', $this->m1->id)->value('final_score'));
    }

    public function test_satu_baris_salah_menggagalkan_semua_dan_pratinjau_melaporkannya(): void
    {
        $isi = $this->csv(["{$this->m1->identity_number};Satu;80;90", "{$this->m2->identity_number};Dua;150;70", '999999;Hantu;10;10']);

        $this->impor($isi, false)->assertOk()
            ->assertJsonPath('data.errorCount', 2)
            ->assertJsonPath('data.errors.0.row', 3)
            ->assertJsonPath('data.errors.0.column', 'UTS')
            ->assertJsonPath('data.errors.1.column', 'NIM');

        $this->impor($isi, true)->assertStatus(422)->assertJsonPath('error.type', 'import_invalid');
        $this->assertSame(0, GradeScore::count());
        $this->assertSame(0, AuditLog::where('action', 'grade.import')->count());
    }

    public function test_nim_ganda_ditolak(): void
    {
        $nim = $this->m1->identity_number;

        $this->impor($this->csv(["$nim;Satu;80;90", "$nim;Satu lagi;70;70"]), false)->assertOk()
            ->assertJsonPath('data.errorCount', 1)
            ->assertJsonPath('data.errors.0.row', 3);
    }

    public function test_kelas_terkunci_ditolak(): void
    {
        $this->impor($this->csv(["{$this->m1->identity_number};Satu;80;90", "{$this->m2->identity_number};Dua;70;70"]), true)->assertOk();
        $this->kunciKelas($this->kelas)->assertOk();

        $this->impor($this->csv(["{$this->m1->identity_number};Satu;10;10"]), true)->assertStatus(409)->assertJsonPath('error.type', 'grades_locked');
        $this->assertSame(80.0, (float) GradeScore::where('student_id', $this->m1->id)->where('component_id', $this->komp['UTS'])->value('score'));
    }

    public function test_hanya_dosen_pengampu_yang_boleh(): void
    {
        $isi = $this->csv($this->baris());
        $lain = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-lain']);

        $this->masuk($lain);
        $this->impor($isi, true)->assertNotFound();
        $this->masuk($this->m1);
        $this->impor($isi, true)->assertForbidden();
        $this->masuk('stafakademik');
        $this->impor($isi, true)->assertForbidden();
        $this->assertSame(0, GradeScore::count());
    }

    public function test_berkas_wajib_dan_hanya_csv_atau_txt(): void
    {
        $url = "/api/v1/class-offerings/{$this->kelas->id}/grades/import";

        $this->withHeader('Accept', 'application/json')->post($url, [])->assertStatus(422);
        $this->impor($this->csv($this->baris()), false, 'nilai.pdf')->assertStatus(422);
        $this->impor($this->csv($this->baris()), false, 'nilai.txt')->assertOk();
    }

    public function test_kelas_tanpa_komponen_ditolak(): void
    {
        [$k] = $this->kelasKomponen([]);

        $this->impor($this->csv($this->baris()), false, 'nilai.csv', $k)->assertStatus(422);
    }
}
