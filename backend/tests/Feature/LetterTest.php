<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AuditLog;
use App\Models\ClassGrade;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Krs;
use App\Models\LetterRequest;
use App\Models\LetterType;
use App\Models\StudentStatusRequest;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Pengajuan surat v2: batal, kelayakan, isian, templat cetak, cakupan Staf Prodi, SLA, jenis surat, nomor berurutan (T-01, E-01, E-02, I-01, R-02). */
#[Group('stride')]
class LetterTest extends TestCase
{
    use RefreshDatabase;

    private AcademicPeriod $period;

    private User $mhs;

    private StudyProgram $ti;

    private StudyProgram $si;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->period = AcademicPeriod::create(['academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif']);
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->si = StudyProgram::where('code', 'SI')->firstOrFail();
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function kelas(string $kode, ?StudyProgram $prodi = null): ClassOffering
    {
        $prodi ??= $this->ti;
        $dosen = User::where('username', 'dosen01')->firstOrFail();
        $mk = Course::create(['code' => $kode, 'name' => 'MK '.$kode, 'credits' => 3, 'study_program_id' => $prodi->id]);

        return ClassOffering::create(['course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $dosen->id, 'study_program_id' => $prodi->id, 'name' => 'A', 'quota' => 40]);
    }

    /** KRS periode aktif disetujui (syarat surat aktif kuliah). */
    private function aktifkan(?User $mhs = null): void
    {
        $mhs ??= $this->mhs;
        $krs = Krs::firstOrCreate(['student_id' => $mhs->id, 'period_id' => $this->period->id], ['status' => Krs::DISETUJUI]);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $this->kelas('K'.Str::upper(Str::random(5)))->id]);
    }

    private function beriNilai(User $mhs, bool $isiEdom): ClassOffering
    {
        $k = $this->kelas('N'.Str::upper(Str::random(5)));
        ClassGrade::create(['class_id' => $k->id, 'student_id' => $mhs->id, 'final_score' => 80, 'letter' => 'B', 'points' => 3.0]);
        if ($isiEdom) {
            DB::table('evaluation_responses')->insert(['id' => (string) Str::ulid(), 'student_id' => $mhs->id, 'class_id' => $k->id, 'answers' => json_encode(['materi' => 5])]);
        }

        return $k;
    }

    private function mahasiswaSi(string $username = 'mhs.si.x'): User
    {
        return User::factory()->create(['role' => Role::Mahasiswa, 'username' => $username, 'study_program_id' => $this->si->id]);
    }

    private function ajukan(string $type = 'kelakuan_baik', array $extra = []): string
    {
        return $this->postJson('/api/v1/letters', ['type' => $type, 'purpose' => 'Keperluan beasiswa'] + $extra)->assertCreated()->json('data.id');
    }

    private function magang(array $o = []): array
    {
        return ['type' => 'pengantar_magang', 'purpose' => 'Kerja praktik semester ini', 'copies' => 2, 'details' => $o + [
            'institution' => 'PT Contoh Teknologi', 'address' => 'Jl. Contoh No. 1', 'startDate' => '2027-02-01', 'endDate' => '2027-04-30',
        ]];
    }

    // ---- Membatalkan ----

    public function test_mahasiswa_membatalkan_pengajuan_yang_masih_diproses(): void
    {
        $this->masuk($this->mhs);
        $ids = [$this->ajukan(), $this->ajukan(), $this->ajukan()];
        $this->postJson('/api/v1/letters', ['type' => 'kelakuan_baik', 'purpose' => 'Keempat kali'])->assertStatus(422);

        $this->postJson("/api/v1/letters/{$ids[0]}/cancel")->assertOk()->assertJsonPath('data.status', 'dibatalkan');
        $this->postJson("/api/v1/letters/{$ids[0]}/cancel")->assertStatus(409);
        $this->ajukan();   // slot kembali
        $this->assertSame(1, AuditLog::where('action', 'letter.cancel')->count());

        $this->masuk('stafakademik');
        $this->postJson("/api/v1/letters/{$ids[0]}/decision", ['action' => 'selesai'])->assertStatus(409);
    }

    public function test_batal_hanya_milik_sendiri_dan_tidak_setelah_diputuskan(): void
    {
        $this->masuk($this->mhs);
        $id = $this->ajukan();
        $lain = $this->mahasiswaSi();
        $this->masuk($lain);
        $this->postJson("/api/v1/letters/$id/cancel")->assertStatus(404);

        $this->masuk('stafakademik');
        $this->postJson("/api/v1/letters/$id/decision", ['action' => 'selesai'])->assertOk();
        $this->masuk($this->mhs);
        $this->postJson("/api/v1/letters/$id/cancel")->assertStatus(409);

        foreach (['stafakademik', 'stafprodi', 'admin', 'dosen01'] as $u) {
            $this->masuk($u);
            $this->postJson("/api/v1/letters/$id/cancel")->assertStatus(403);
        }
    }

    // ---- Nomor surat ----

    public function test_nomor_berurutan_tidak_bentrok_walau_surat_lama_diambil_di_tahun_berikutnya(): void
    {
        $tahun = now()->year;
        $lain = $this->mahasiswaSi();
        // Dua surat bernomor tahun ini, salah satunya baru ditandai diambil pada tahun berikutnya (decided_at berubah).
        foreach ([1, 2] as $n) {
            LetterRequest::create(['student_id' => $lain->id, 'type' => 'kelakuan_baik', 'purpose' => 'Surat lama', 'status' => 'diambil',
                'letter_number' => sprintf('%03d/SKET/ITI/01/%d', $n, $tahun), 'decided_at' => now()->addYear(), 'issued_at' => now()]);
        }
        $this->masuk($this->mhs);
        $id = $this->ajukan();
        $this->masuk('stafakademik');
        $nomor = $this->postJson("/api/v1/letters/$id/decision", ['action' => 'selesai'])->assertOk()->json('data.letterNumber');
        $this->assertMatchesRegularExpression('#^003/SKET/ITI/\d{2}/'.$tahun.'$#', $nomor);
    }

    // ---- Kelayakan ----

    public function test_surat_aktif_kuliah_butuh_krs_disetujui_dan_tidak_cuti(): void
    {
        $this->masuk($this->mhs);
        $res = $this->postJson('/api/v1/letters', ['type' => 'aktif_kuliah', 'purpose' => 'Beasiswa kampus'])->assertStatus(422);
        $this->assertNotEmpty($res->json('error.details.type'));
        $opsi = collect($this->getJson('/api/v1/letters/mine')->assertOk()->json('data.typeOptions'))->firstWhere('code', 'aktif_kuliah');
        $this->assertSame('KRS periode aktif belum disetujui.', $opsi['unavailableReason']);

        $this->aktifkan();
        $this->postJson('/api/v1/letters', ['type' => 'aktif_kuliah', 'purpose' => 'Beasiswa kampus'])->assertCreated();

        StudentStatusRequest::create(['student_id' => $this->mhs->id, 'period_id' => $this->period->id, 'type' => 'cuti', 'reason' => 'Alasan keluarga mendesak.', 'status' => 'disetujui']);
        $this->postJson('/api/v1/letters', ['type' => 'aktif_kuliah', 'purpose' => 'Beasiswa kedua'])->assertStatus(422);
    }

    public function test_penerbitan_aktif_kuliah_dicek_ulang_saat_diputuskan(): void
    {
        $this->aktifkan();
        $this->masuk($this->mhs);
        $id = $this->ajukan('aktif_kuliah');
        // Setelah diajukan, mahasiswa cuti: surat tidak boleh terbit.
        StudentStatusRequest::create(['student_id' => $this->mhs->id, 'period_id' => $this->period->id, 'type' => 'cuti', 'reason' => 'Alasan keluarga mendesak.', 'status' => 'disetujui']);
        $this->masuk('stafakademik');
        $this->postJson("/api/v1/letters/$id/decision", ['action' => 'selesai'])->assertStatus(409)->assertJsonPath('error.type', 'not_eligible');
        $this->assertNull(LetterRequest::find($id)->letter_number);
    }

    public function test_surat_keterangan_nilai_butuh_nilai_dan_edom_terisi(): void
    {
        $this->masuk($this->mhs);
        $this->postJson('/api/v1/letters', ['type' => 'keterangan_nilai', 'purpose' => 'Daftar beasiswa'])->assertStatus(422);

        $k = $this->beriNilai($this->mhs, false);
        $krs = Krs::firstOrCreate(['student_id' => $this->mhs->id, 'period_id' => $this->period->id], ['status' => Krs::DISETUJUI]);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $k->id]);
        $this->postJson('/api/v1/letters', ['type' => 'keterangan_nilai', 'purpose' => 'Daftar beasiswa'])->assertStatus(422);

        DB::table('evaluation_responses')->insert(['id' => (string) Str::ulid(), 'student_id' => $this->mhs->id, 'class_id' => $k->id, 'answers' => json_encode(['materi' => 5])]);
        $this->postJson('/api/v1/letters', ['type' => 'keterangan_nilai', 'purpose' => 'Daftar beasiswa'])->assertCreated();
    }

    // ---- Isian tambahan ----

    public function test_pengantar_magang_butuh_isian_dan_membuang_kunci_liar(): void
    {
        $this->masuk($this->mhs);
        $this->postJson('/api/v1/letters', ['type' => 'pengantar_magang', 'purpose' => 'Kerja praktik semester ini'])->assertStatus(422);
        $this->postJson('/api/v1/letters', $this->magang(['institution' => '']))->assertStatus(422);
        $this->postJson('/api/v1/letters', $this->magang(['endDate' => '2027-01-01']))->assertStatus(422);
        $this->postJson('/api/v1/letters', $this->magang(['startDate' => '01-02-2027']))->assertStatus(422);
        $this->postJson('/api/v1/letters', ['copies' => 6] + $this->magang())->assertStatus(422);
        $this->postJson('/api/v1/letters', ['copies' => 0] + $this->magang())->assertStatus(422);

        $res = $this->postJson('/api/v1/letters', ['copies' => 2] + array_replace_recursive($this->magang(), ['details' => ['hack' => '<script>']]))->assertCreated();
        $res->assertJsonPath('data.copies', 2)->assertJsonPath('data.details.institution', 'PT Contoh Teknologi');
        $this->assertArrayNotHasKey('hack', $res->json('data.details'));
    }

    public function test_jenis_lain_mengabaikan_isian_dan_default_satu_salinan(): void
    {
        $this->masuk($this->mhs);
        $res = $this->postJson('/api/v1/letters', ['type' => 'kelakuan_baik', 'purpose' => 'Melamar kerja', 'details' => ['institution' => 'X']])->assertCreated();
        $res->assertJsonPath('data.copies', 1)->assertJsonPath('data.details', null);
    }

    // ---- Templat cetak ----

    public function test_templat_hanya_setelah_terbit_dan_isinya_dibekukan(): void
    {
        $this->masuk($this->mhs);
        $id = $this->ajukan('kelakuan_baik');
        $this->getJson("/api/v1/letters/mine/$id/document")->assertStatus(409)->assertJsonPath('error.type', 'not_ready');

        $this->masuk('stafakademik');
        $nomor = $this->postJson("/api/v1/letters/$id/decision", ['action' => 'selesai'])->assertOk()->json('data.letterNumber');

        $this->masuk($this->mhs);
        $doc = $this->getJson("/api/v1/letters/mine/$id/document")->assertOk();
        $doc->assertJsonPath('data.letterNumber', $nomor)->assertJsonPath('data.content.title', 'SURAT KETERANGAN KELAKUAN BAIK');
        $namaAsli = $this->mhs->name;
        $this->assertSame($namaAsli, collect($doc->json('data.content.fields'))->firstWhere(0, 'Nama')[1]);

        $this->mhs->forceFill(['name' => 'Nama Sudah Diganti'])->save();
        $lagi = $this->getJson("/api/v1/letters/mine/$id/document")->assertOk();
        $this->assertSame($namaAsli, collect($lagi->json('data.content.fields'))->firstWhere(0, 'Nama')[1]);
    }

    public function test_templat_pengantar_magang_dan_keterangan_nilai_memuat_datanya(): void
    {
        $this->beriNilai($this->mhs, true);
        $this->masuk($this->mhs);
        $a = $this->postJson('/api/v1/letters', $this->magang())->assertCreated()->json('data.id');
        $b = $this->ajukan('keterangan_nilai');
        $this->masuk('stafprodi');
        $this->postJson("/api/v1/letters/$a/decision", ['action' => 'selesai'])->assertOk();
        $this->postJson("/api/v1/letters/$b/decision", ['action' => 'selesai'])->assertOk();

        $docA = $this->getJson("/api/v1/letters/$a/document")->assertOk();
        $labels = array_column($docA->json('data.content.fields'), 0);
        $this->assertContains('Instansi tujuan', $labels);
        $this->assertContains('Rencana pelaksanaan', $labels);
        $docA->assertJsonPath('data.copies', 2);

        $docB = $this->getJson("/api/v1/letters/$b/document")->assertOk();
        $this->assertContains('IPK', array_column($docB->json('data.content.fields'), 0));
        $docB->assertJsonPath('data.content.table.rows.0.3', '3')->assertJsonPath('data.content.table.rows.0.4', 'B');
    }

    public function test_templat_dibatasi_pemilik_dan_cakupan(): void
    {
        $this->masuk($this->mhs);
        $id = $this->ajukan();
        $this->masuk('stafakademik');
        $this->postJson("/api/v1/letters/$id/decision", ['action' => 'selesai'])->assertOk();

        $lain = $this->mahasiswaSi();
        $this->masuk($lain);
        $this->getJson("/api/v1/letters/mine/$id/document")->assertStatus(404);
        $this->getJson("/api/v1/letters/$id/document")->assertStatus(403);
        foreach (['admin', 'dosen01', 'pimpinan', 'dekan'] as $u) {
            $this->masuk($u);
            $this->getJson("/api/v1/letters/$id/document")->assertStatus(403);
        }
        $this->masuk('stafprodi');   // kelakuan_baik bukan wewenang prodi
        $this->getJson("/api/v1/letters/$id/document")->assertStatus(404);
        $this->masuk('stafakademik');
        $this->getJson("/api/v1/letters/$id/document")->assertOk();
    }

    // ---- Staf Prodi dan Admin ----

    public function test_staf_prodi_hanya_jenis_prodi_dan_mahasiswa_prodinya(): void
    {
        $this->beriNilai($this->mhs, true);
        $si = $this->mahasiswaSi();
        $this->beriNilai($si, true);

        $this->masuk($this->mhs);
        $ti1 = $this->postJson('/api/v1/letters', $this->magang())->assertCreated()->json('data.id');
        $ti2 = $this->ajukan('kelakuan_baik');
        $this->masuk($si);
        $si1 = $this->postJson('/api/v1/letters', $this->magang())->assertCreated()->json('data.id');

        $this->masuk('stafprodi');   // TI
        $ids = collect($this->getJson('/api/v1/letters')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertSame([$ti1], $ids);
        $this->postJson("/api/v1/letters/$ti2/decision", ['action' => 'selesai'])->assertStatus(404);   // jenis bukan wewenang prodi
        $this->postJson("/api/v1/letters/$si1/decision", ['action' => 'selesai'])->assertStatus(404);   // prodi lain
        $this->postJson("/api/v1/letters/$ti1/decision", ['action' => 'selesai'])->assertOk();
    }

    public function test_staf_prodi_tanpa_prodi_tidak_melihat_apa_pun(): void
    {
        $this->masuk($this->mhs);
        $this->ajukan('kelakuan_baik');
        $tanpa = User::factory()->create(['role' => Role::StafProdi, 'username' => 'sp.tanpa', 'study_program_id' => null]);
        $this->masuk($tanpa);
        $this->getJson('/api/v1/letters')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_admin_hanya_membaca(): void
    {
        $this->masuk($this->mhs);
        $id = $this->ajukan();
        $this->masuk('admin');
        $this->getJson('/api/v1/letters')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/letter-types')->assertOk();
        $this->postJson("/api/v1/letters/$id/decision", ['action' => 'selesai'])->assertStatus(403);
        $this->postJson('/api/v1/letter-types', ['label' => 'Surat baru'])->assertStatus(403);
    }

    public function test_staf_prodi_dinotifikasi_untuk_jenis_wewenangnya(): void
    {
        $this->beriNilai($this->mhs, true);
        $this->masuk($this->mhs);
        $this->postJson('/api/v1/letters', $this->magang())->assertCreated();
        $this->ajukan('kelakuan_baik');
        $sp = User::where('username', 'stafprodi')->value('id');
        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $sp)->where('kind', 'surat')->count());
    }

    // ---- SLA, filter, urutan ----

    public function test_sla_filter_dan_urutan_terlama_dulu(): void
    {
        $this->masuk($this->mhs);
        $baru = $this->ajukan('kelakuan_baik');
        $lama = $this->ajukan('lainnya');
        LetterRequest::whereKey($lama)->update(['created_at' => now()->subDays(5)]);

        $this->masuk('stafakademik');
        $rows = $this->getJson('/api/v1/letters')->assertOk()->json('data');
        $this->assertSame([$lama, $baru], array_column($rows, 'id'));
        $this->assertTrue($rows[0]['overdue']);
        $this->assertSame(5, $rows[0]['waitingDays']);
        $this->assertFalse($rows[1]['overdue']);

        $this->getJson('/api/v1/letters?overdue=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $lama);
        $this->getJson('/api/v1/letters?type=kelakuan_baik')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $baru);
        $this->getJson('/api/v1/letters?from='.now()->subDay()->toDateString())->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $baru);
        $this->getJson('/api/v1/letters?to='.now()->subDays(2)->toDateString())->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $lama);
        $this->getJson('/api/v1/letters?from=bukan-tanggal')->assertStatus(422);
        $this->getJson('/api/v1/letters?status=dibatalkan')->assertOk()->assertJsonCount(0, 'data');

        $this->postJson("/api/v1/letters/$lama/decision", ['action' => 'selesai'])->assertOk()->assertJsonPath('data.waitingDays', null)->assertJsonPath('data.overdue', false);
    }

    // ---- Jenis surat ----

    public function test_jenis_surat_dikelola_staf_akademik(): void
    {
        foreach (['mahasiswa01', 'dosen01', 'stafprodi', 'admin', 'dekan'] as $u) {
            $this->masuk($u);
            $this->postJson('/api/v1/letter-types', ['label' => 'Surat tidak boleh'])->assertStatus(403);
        }
        $this->masuk('dosen01');
        $this->getJson('/api/v1/letter-types')->assertStatus(403);

        $this->masuk('stafakademik');
        $this->assertCount(5, $this->getJson('/api/v1/letter-types')->assertOk()->json('data'));
        $baru = $this->postJson('/api/v1/letter-types', ['label' => 'Surat keterangan domisili'])->assertCreated();
        $baru->assertJsonPath('data.code', 'surat_keterangan_domisili')->assertJsonPath('data.builtin', false)->assertJsonPath('data.prodiCanProcess', false);
        $this->postJson('/api/v1/letter-types', ['label' => 'surat keterangan DOMISILI'])->assertStatus(422);
        $this->postJson('/api/v1/letter-types', ['label' => 'ab'])->assertStatus(422);
        $this->assertSame(1, AuditLog::where('action', 'letter.type.create')->count());

        $this->masuk($this->mhs);
        $opsi = $this->getJson('/api/v1/letters/mine')->assertOk()->json('data.types');
        $this->assertSame('Surat keterangan domisili', $opsi['surat_keterangan_domisili']);
        $id = $this->postJson('/api/v1/letters', ['type' => 'surat_keterangan_domisili', 'purpose' => 'Untuk keperluan bank'])->assertCreated()->json('data.id');
        $this->masuk('stafakademik');
        $this->postJson("/api/v1/letters/$id/decision", ['action' => 'selesai'])->assertOk();
        $this->getJson("/api/v1/letters/$id/document")->assertOk()->assertJsonPath('data.content.title', 'SURAT KETERANGAN DOMISILI');
    }

    public function test_menonaktifkan_jenis_menutup_pengajuan_baru_tetapi_riwayat_tetap_terbaca(): void
    {
        $this->masuk($this->mhs);
        $lama = $this->ajukan('lainnya');
        $this->masuk('stafakademik');
        $id = LetterType::where('code', 'lainnya')->value('id');
        $this->patchJson("/api/v1/letter-types/$id", ['active' => false])->assertOk()->assertJsonPath('data.active', false)->assertJsonPath('data.usedCount', 1);

        $this->masuk($this->mhs);
        $this->postJson('/api/v1/letters', ['type' => 'lainnya', 'purpose' => 'Setelah dinonaktifkan'])->assertStatus(422);
        $this->assertArrayNotHasKey('lainnya', $this->getJson('/api/v1/letters/mine')->json('data.types'));
        $this->assertSame('Lainnya', collect($this->getJson('/api/v1/letters/mine')->json('data.items'))->firstWhere('id', $lama)['typeLabel']);
        $this->assertSame(1, AuditLog::where('action', 'letter.type.update')->count());
    }

    public function test_jenis_terakhir_yang_aktif_tidak_bisa_dinonaktifkan_dan_prodi_bisa_diubah(): void
    {
        $this->masuk('stafakademik');
        $semua = LetterType::orderBy('position')->get();
        foreach ($semua->slice(1) as $t) {
            $this->patchJson("/api/v1/letter-types/{$t->id}", ['active' => false])->assertOk();
        }
        $this->patchJson("/api/v1/letter-types/{$semua[0]->id}", ['active' => false])->assertStatus(409)->assertJsonPath('error.type', 'last_active');
        $this->patchJson("/api/v1/letter-types/{$semua[0]->id}", ['prodiCanProcess' => true, 'label' => 'Aktif kuliah (baru)'])->assertOk()
            ->assertJsonPath('data.prodiCanProcess', true)->assertJsonPath('data.label', 'Aktif kuliah (baru)');
        $this->patchJson('/api/v1/letter-types/tidak-ada', ['active' => true])->assertStatus(404);
    }

    public function test_basis_data_menolak_jenis_yang_tidak_dikenal(): void
    {
        $this->expectException(QueryException::class);
        DB::table('letter_requests')->insert(['id' => (string) Str::ulid(), 'student_id' => $this->mhs->id, 'type' => 'sembarang', 'purpose' => 'Tidak sah', 'status' => 'diproses']);
    }

    public function test_basis_data_menolak_jumlah_salinan_di_luar_batas(): void
    {
        $this->expectException(QueryException::class);
        DB::table('letter_requests')->insert(['id' => (string) Str::ulid(), 'student_id' => $this->mhs->id, 'type' => 'lainnya', 'purpose' => 'Salinan banyak', 'status' => 'diproses', 'copies' => 9]);
    }
}
