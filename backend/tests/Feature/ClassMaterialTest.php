<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AuditLog;
use App\Models\ClassAssignment;
use App\Models\ClassMaterial;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Materi dan tugas per kelas (v1.37.0): Dosen pengampu menulis, Mahasiswa peserta membaca. */
#[Group('stride')]
class ClassMaterialTest extends TestCase
{
    use RefreshDatabase;

    private AcademicPeriod $period;

    private User $dosen;

    private User $mhs;

    private ClassOffering $kelas;

    private int $seq = 0;

    private ClassMeeting $pertemuan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->kelas = $this->buatKelas($this->dosen);
        $this->ikut($this->mhs, $this->kelas);
        $this->pertemuan = $this->buatPertemuan($this->kelas, 1);
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function buatKelas(User $dosen): ClassOffering
    {
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $mk = Course::create(['code' => 'MT'.(++$this->seq), 'name' => 'MK MT'.$this->seq, 'credits' => 3, 'study_program_id' => $ti->id]);

        return ClassOffering::create(['course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $dosen->id, 'study_program_id' => $ti->id, 'name' => 'A', 'quota' => 40]);
    }

    private function buatPertemuan(ClassOffering $k, int $nomor): ClassMeeting
    {
        return ClassMeeting::create([
            'class_id' => $k->id, 'number' => $nomor, 'meeting_date' => now()->addDays($nomor * 7)->toDateString(),
            'start_minute' => 480, 'end_minute' => 600, 'is_planned' => true,
        ]);
    }

    private function ikut(User $mhs, ClassOffering $k, string $status = 'disetujui'): void
    {
        $krs = Krs::firstOrCreate(['student_id' => $mhs->id, 'period_id' => $this->period->id], ['status' => $status]);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $k->id]);
    }

    private function materi(array $over = []): array
    {
        return $over + ['meetingId' => $this->pertemuan->id, 'kind' => 'materi', 'title' => 'Pengantar basis data', 'body' => 'Baca bab 1.', 'url' => 'https://contoh.ac.id/bab1'];
    }

    private function tugas(array $over = []): array
    {
        return $over + ['meetingId' => $this->pertemuan->id, 'kind' => 'tugas', 'title' => 'Tugas ERD', 'body' => 'Buat ERD toko buku.', 'dueAt' => '2027-01-10T23:59'];
    }

    private function url(?ClassOffering $k = null): string
    {
        return '/api/v1/class-offerings/'.($k ?? $this->kelas)->id.'/materials';
    }

    public function test_butuh_login(): void
    {
        $this->getJson($this->url())->assertStatus(401);
        $this->postJson($this->url(), [])->assertStatus(401);
        $this->putJson('/api/v1/class-materials/x', [])->assertStatus(401);
        $this->deleteJson('/api/v1/class-materials/x')->assertStatus(401);
        $this->getJson('/api/v1/materials/mine')->assertStatus(401);
    }

    public static function selainDosen(): array
    {
        return [['admin'], ['stafakademik'], ['stafprodi'], ['pimpinan'], ['mahasiswa01']];
    }

    #[DataProvider('selainDosen')]
    public function test_e01_kelola_materi_hanya_dosen(string $username): void
    {
        $this->masuk($username);

        $this->getJson($this->url())->assertStatus(403);
        $this->postJson($this->url(), $this->materi())->assertStatus(403);
    }

    public function test_e01_materi_saya_hanya_mahasiswa(): void
    {
        $this->masuk($this->dosen);
        $this->getJson('/api/v1/materials/mine')->assertStatus(403);

        $this->masuk('stafakademik');
        $this->getJson('/api/v1/materials/mine')->assertStatus(403);
    }

    public function test_dosen_membuat_materi_dan_tugas_terbaru_di_atas(): void
    {
        $this->masuk($this->dosen);
        $this->postJson($this->url(), $this->materi())->assertStatus(201)
            ->assertJsonPath('data.kind', 'materi')->assertJsonPath('data.dueAt', null);
        $res = $this->postJson($this->url(), $this->tugas())->assertStatus(201)->assertJsonPath('data.kind', 'tugas');

        $this->assertStringStartsWith('2027-01-10T16:59', $res->json('data.dueAt'));   // 23:59 WIB = 16:59 UTC
        $this->getJson($this->url())->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.title', 'Tugas ERD');
    }

    public function test_tenggat_dengan_offset_dari_klien_dihormati(): void
    {
        $this->masuk($this->dosen);
        $res = $this->postJson($this->url(), $this->tugas(['dueAt' => '2027-01-10T12:00:00+00:00']))->assertStatus(201);

        $this->assertStringStartsWith('2027-01-10T12:00', $res->json('data.dueAt'));
    }

    public static function inputSalah(): array
    {
        return [
            'jenis salah' => [['kind' => 'kuis'], 'kind'],
            'judul pendek' => [['title' => 'ab'], 'title'],
            'judul kosong' => [['title' => ''], 'title'],
            'materi dengan tenggat' => [['dueAt' => '2027-01-10T10:00'], 'dueAt'],
            'url javascript' => [['url' => 'javascript:alert(1)'], 'url'],
            'url ftp' => [['url' => 'ftp://contoh.ac.id/a'], 'url'],
            'isi dan url kosong' => [['body' => null, 'url' => null], 'body'],
            'isi terlalu panjang' => [['body' => str_repeat('a', 5001)], 'body'],
        ];
    }

    #[DataProvider('inputSalah')]
    public function test_validasi_materi(array $over, string $field): void
    {
        $this->masuk($this->dosen);

        $this->postJson($this->url(), $this->materi($over))->assertStatus(422)->assertJsonValidationErrors([$field], 'error.details');
    }

    public function test_tugas_wajib_punya_tenggat(): void
    {
        $this->masuk($this->dosen);

        $this->postJson($this->url(), $this->tugas(['dueAt' => null]))->assertStatus(422)->assertJsonValidationErrors(['dueAt'], 'error.details');
        $this->postJson($this->url(), $this->tugas(['dueAt' => 'bukan tanggal']))->assertStatus(422)->assertJsonValidationErrors(['dueAt'], 'error.details');
    }

    public function test_teks_disimpan_apa_adanya_untuk_di_escape_klien(): void
    {
        $this->masuk($this->dosen);

        $this->postJson($this->url(), $this->materi(['body' => '<script>alert(1)</script>']))->assertStatus(201)
            ->assertJsonPath('data.body', '<script>alert(1)</script>');
    }

    public function test_i01_dosen_lain_tidak_bisa_menyentuh_kelas_ini(): void
    {
        $m = ClassMaterial::create($this->kolom($this->materi()));
        $lain = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosenlain']);
        $this->masuk($lain);

        $this->getJson($this->url())->assertStatus(404);
        $this->postJson($this->url(), $this->materi())->assertStatus(404);
        $this->putJson('/api/v1/class-materials/'.$m->id, $this->materi())->assertStatus(404);
        $this->deleteJson('/api/v1/class-materials/'.$m->id)->assertStatus(404);
        $this->assertSame(1, ClassMaterial::count());
    }

    public function test_ubah_dan_hapus_oleh_pengampu(): void
    {
        $this->masuk($this->dosen);
        $id = $this->postJson($this->url(), $this->tugas())->json('data.id');

        $this->putJson('/api/v1/class-materials/'.$id, $this->tugas(['title' => 'Tugas ERD revisi', 'dueAt' => '2027-01-17T23:59']))
            ->assertOk()->assertJsonPath('data.title', 'Tugas ERD revisi');
        $this->deleteJson('/api/v1/class-materials/'.$id)->assertOk();
        $this->assertSame(0, ClassAssignment::count());
        $this->putJson('/api/v1/class-materials/'.$id, $this->tugas())->assertStatus(404);
    }

    public function test_mahasiswa_hanya_melihat_materi_kelas_krs_disetujuinya(): void
    {
        $milik = ClassMaterial::create($this->kolom($this->materi(['title' => 'Milik kelas saya'])));
        $lain = $this->buatKelas($this->dosen);
        ClassMaterial::create($this->kolom($this->materi(['title' => 'Kelas lain']), $lain));

        $this->masuk($this->mhs);
        $res = $this->getJson('/api/v1/materials/mine')->assertOk();

        $this->assertSame([$milik->id], collect($res->json('data.items'))->pluck('id')->all());
        $this->assertSame('MT1', $res->json('data.items.0.courseCode'));
        $this->assertArrayNotHasKey('createdBy', $res->json('data.items.0'));
    }

    public function test_krs_draf_tidak_melihat_materi(): void
    {
        ClassMaterial::create($this->kolom($this->materi()));
        $m2 = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhsdraf']);
        $this->ikut($m2, $this->kelas, 'draf');

        $this->masuk($m2);
        $this->getJson('/api/v1/materials/mine')->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_tanpa_periode_aktif_daftar_kosong(): void
    {
        $this->period->update(['status' => 'selesai']);

        $this->masuk($this->mhs);
        $this->getJson('/api/v1/materials/mine')->assertOk()->assertJsonPath('data.period', null)->assertJsonCount(0, 'data.items');
    }

    public function test_periode_selesai_mengunci_materi(): void
    {
        $m = ClassMaterial::create($this->kolom($this->materi()));
        $this->period->update(['status' => 'selesai']);

        $this->masuk($this->dosen);
        $this->postJson($this->url(), $this->materi())->assertStatus(422)->assertJsonValidationErrors(['classId'], 'error.details');
        $this->putJson('/api/v1/class-materials/'.$m->id, $this->materi())->assertStatus(422);
        $this->deleteJson('/api/v1/class-materials/'.$m->id)->assertStatus(422);
        $this->getJson($this->url())->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_peserta_diberi_tahu_dan_bukan_peserta_tidak(): void
    {
        $luar = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhsluar']);

        $this->masuk($this->dosen);
        $this->postJson($this->url(), $this->tugas())->assertStatus(201);

        $this->assertSame(1, UserNotification::where('user_id', $this->mhs->id)->where('kind', 'pembelajaran')->where('title', 'like', 'Tugas baru:%')->count());
        $this->assertSame(0, UserNotification::where('user_id', $luar->id)->count());
    }

    public function test_ubah_tenggat_memberi_tahu_tetapi_ubah_judul_saja_tidak(): void
    {
        $this->masuk($this->dosen);
        $id = $this->postJson($this->url(), $this->tugas())->json('data.id');
        UserNotification::query()->delete();

        $this->putJson('/api/v1/class-materials/'.$id, $this->tugas(['title' => 'Judul baru']))->assertOk();
        $this->assertSame(0, UserNotification::count());

        $this->putJson('/api/v1/class-materials/'.$id, $this->tugas(['dueAt' => '2027-02-01T23:59']))->assertOk();
        $this->assertSame(1, UserNotification::where('user_id', $this->mhs->id)->where('title', 'like', 'Tugas tenggat diubah:%')->count());
    }

    public function test_r01_perubahan_tercatat_di_audit(): void
    {
        $this->masuk($this->dosen);
        $id = $this->postJson($this->url(), $this->tugas())->json('data.id');
        $this->putJson('/api/v1/class-materials/'.$id, $this->tugas(['title' => 'Tugas ERD v2']))->assertOk();
        $this->deleteJson('/api/v1/class-materials/'.$id)->assertOk();

        foreach (['class_material.create', 'class_material.update', 'class_material.delete'] as $aksi) {
            $this->assertSame(1, AuditLog::where('action', $aksi)->where('object_id', $id)->where('actor_username', 'dosen01')->count(), $aksi);
        }
        $update = AuditLog::where('action', 'class_material.update')->firstOrFail();
        $this->assertSame('Tugas ERD', $update->old_values['title']);
        $this->assertSame('Tugas ERD v2', $update->new_values['title']);
    }

    public function test_field_asing_diabaikan(): void
    {
        $lain = $this->buatKelas($this->dosen);
        $this->masuk($this->dosen);

        $res = $this->postJson($this->url(), $this->materi(['class_id' => $lain->id, 'created_by' => $this->mhs->id]))->assertStatus(201);

        $this->assertSame($this->kelas->id, $res->json('data.classId'));
        $this->assertSame($this->dosen->id, ClassMaterial::findOrFail($res->json('data.id'))->created_by);
    }

    public function test_database_menolak_jenis_liar_dan_tenggat_pada_materi(): void
    {
        $this->expectException(QueryException::class);
        ClassMaterial::create($this->kolom(['kind' => 'materi', 'title' => 'Materi bertenggat', 'body' => 'x', 'dueAt' => '2027-01-10 10:00:00']));
    }

    public function test_database_menolak_jenis_tidak_dikenal(): void
    {
        $this->expectException(QueryException::class);
        ClassMaterial::create($this->kolom(['kind' => 'kuis', 'title' => 'Jenis liar', 'body' => 'x']));
    }

    // ---- Terikat pertemuan (v1.39.0) ----

    public function test_materi_wajib_menempel_pada_pertemuan(): void
    {
        $this->masuk($this->dosen);

        foreach ([null, '', 'bukan-ulid'] as $nilai) {
            $this->postJson($this->url(), $this->materi(['meetingId' => $nilai]))->assertStatus(422)->assertJsonValidationErrors(['meetingId'], 'error.details');
        }
        $this->assertSame(0, ClassMaterial::count());
    }

    public function test_e01_pertemuan_kelas_lain_ditolak(): void
    {
        $asing = $this->buatPertemuan($this->buatKelas($this->dosen), 1);
        $this->masuk($this->dosen);

        $this->postJson($this->url(), $this->tugas(['meetingId' => $asing->id]))->assertStatus(422)->assertJsonValidationErrors(['meetingId'], 'error.details');
    }

    public function test_respons_memuat_nomor_pertemuan_dan_bisa_dipindah(): void
    {
        $lima = $this->buatPertemuan($this->kelas, 5);
        $this->masuk($this->dosen);
        $id = $this->postJson($this->url(), $this->materi())->assertStatus(201)->assertJsonPath('data.meetingNumber', 1)->json('data.id');

        $this->putJson('/api/v1/class-materials/'.$id, $this->materi(['meetingId' => $lima->id]))->assertOk()->assertJsonPath('data.meetingNumber', 5);

        $this->masuk($this->mhs);
        $this->getJson('/api/v1/materials/mine')->assertOk()->assertJsonPath('data.items.0.meetingNumber', 5);
    }

    public function test_tugas_dan_materi_disimpan_di_tabel_terpisah(): void
    {
        $this->masuk($this->dosen);
        $materi = $this->postJson($this->url(), $this->materi())->assertStatus(201)->json('data.id');
        $tugas = $this->postJson($this->url(), $this->tugas())->assertStatus(201)->json('data.id');

        $this->assertSame([$materi], ClassMaterial::pluck('id')->all());
        $this->assertSame([$tugas], ClassAssignment::pluck('id')->all());
        $this->assertFalse(ClassAssignment::findOrFail($tugas)->allow_late);
    }

    public function test_jenis_tidak_bisa_diubah(): void
    {
        $this->masuk($this->dosen);
        $id = $this->postJson($this->url(), $this->materi())->json('data.id');

        $this->putJson('/api/v1/class-materials/'.$id, $this->tugas())->assertStatus(422)->assertJsonValidationErrors(['kind'], 'error.details');
        $this->assertSame(0, ClassAssignment::count());
    }

    public function test_lampiran_tugas_bisa_diunggah_dan_diunduh_peserta(): void
    {
        Storage::fake('local');
        $this->masuk($this->dosen);
        $id = $this->postJson($this->url(), $this->tugas())->json('data.id');
        $this->post('/api/v1/class-materials/'.$id.'/file', ['file' => UploadedFile::fake()->create('soal.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.kind', 'tugas');

        $this->masuk($this->mhs);
        $this->get('/api/v1/class-materials/'.$id.'/file')->assertOk();
    }

    // ---- Lampiran berkas (v1.38.0) ----

    private function unggah(ClassMaterial $m, UploadedFile $f)
    {
        return $this->post('/api/v1/class-materials/'.$m->id.'/file', ['file' => $f], ['Accept' => 'application/json']);
    }

    private function materiTersimpan(): ClassMaterial
    {
        return ClassMaterial::create($this->kolom($this->materi()));
    }

    public function test_pengampu_mengunggah_lampiran_dan_nama_di_disk_dibuat_server(): void
    {
        Storage::fake('local');
        $m = $this->materiTersimpan();
        $this->masuk($this->dosen);

        $res = $this->unggah($m, UploadedFile::fake()->create('Modul Bab 1 (revisi).pdf', 100, 'application/pdf'))->assertOk()
            ->assertJsonPath('data.file.name', 'Modul Bab 1 (revisi).pdf')->assertJsonPath('data.file.mime', 'application/pdf')
            ->assertJsonPath('data.file.size', 102400);

        $this->assertArrayNotHasKey('path', $res->json('data.file'));
        $path = $m->refresh()->file_path;
        $this->assertStringStartsWith('class-materials/'.$this->kelas->id.'/', $path);
        $this->assertStringEndsWith('.pdf', $path);
        $this->assertStringNotContainsString('Modul', $path);
        Storage::disk('local')->assertExists($path);
    }

    public function test_mengganti_lampiran_menghapus_berkas_lama_dan_menghapus_materi_menghapus_berkas(): void
    {
        Storage::fake('local');
        $m = $this->materiTersimpan();
        $this->masuk($this->dosen);

        $this->unggah($m, UploadedFile::fake()->create('lama.pdf', 10, 'application/pdf'))->assertOk();
        $lama = $m->refresh()->file_path;
        $this->unggah($m, UploadedFile::fake()->create('baru.pdf', 10, 'application/pdf'))->assertOk()->assertJsonPath('data.file.name', 'baru.pdf');
        $baru = $m->refresh()->file_path;

        Storage::disk('local')->assertMissing($lama);
        Storage::disk('local')->assertExists($baru);

        $this->deleteJson('/api/v1/class-materials/'.$m->id)->assertOk();
        Storage::disk('local')->assertMissing($baru);
    }

    public function test_hapus_lampiran_saja(): void
    {
        Storage::fake('local');
        $m = $this->materiTersimpan();
        $this->masuk($this->dosen);
        $this->unggah($m, UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'))->assertOk();
        $path = $m->refresh()->file_path;

        $this->deleteJson('/api/v1/class-materials/'.$m->id.'/file')->assertOk()->assertJsonPath('data.file', null);
        Storage::disk('local')->assertMissing($path);
        $this->deleteJson('/api/v1/class-materials/'.$m->id.'/file')->assertStatus(404);
        $this->assertSame(1, ClassMaterial::count());
    }

    public static function berkasDitolak(): array
    {
        return [
            'php' => ['pintu.php', 'text/x-php'],
            'html' => ['halaman.html', 'text/html'],
            'svg' => ['gambar.svg', 'image/svg+xml'],
            'exe' => ['pasang.exe', 'application/x-msdownload'],
            'sh' => ['skrip.sh', 'application/x-sh'],
        ];
    }

    #[DataProvider('berkasDitolak')]
    public function test_jenis_berkas_berbahaya_ditolak(string $nama, string $mime): void
    {
        Storage::fake('local');
        $m = $this->materiTersimpan();
        $this->masuk($this->dosen);

        $this->unggah($m, UploadedFile::fake()->create($nama, 10, $mime))->assertStatus(422)->assertJsonValidationErrors(['file'], 'error.details');
        $this->assertNull($m->refresh()->file_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_berkas_di_atas_5_mb_ditolak_dan_tanpa_berkas_ditolak(): void
    {
        Storage::fake('local');
        $m = $this->materiTersimpan();
        $this->masuk($this->dosen);

        $this->unggah($m, UploadedFile::fake()->create('besar.pdf', 5121, 'application/pdf'))->assertStatus(422)->assertJsonValidationErrors(['file'], 'error.details');
        $this->unggah($m, UploadedFile::fake()->create('pas.pdf', 5120, 'application/pdf'))->assertOk();
        $this->postJson('/api/v1/class-materials/'.$m->id.'/file', [])->assertStatus(422)->assertJsonValidationErrors(['file'], 'error.details');
    }

    public function test_peserta_mengunduh_sebagai_lampiran_dengan_tipe_dari_server(): void
    {
        Storage::fake('local');
        $m = $this->materiTersimpan();
        $this->masuk($this->dosen);
        $this->unggah($m, UploadedFile::fake()->createWithContent('modul.pdf', '%PDF-1.4 isi contoh'))->assertOk();

        $this->masuk($this->mhs);
        $res = $this->get('/api/v1/class-materials/'.$m->id.'/file')->assertOk();

        $this->assertStringContainsString('attachment', $res->headers->get('content-disposition'));
        $this->assertStringContainsString('modul.pdf', $res->headers->get('content-disposition'));
        $this->assertSame('nosniff', $res->headers->get('x-content-type-options'));
        $this->assertSame('application/pdf', $res->headers->get('content-type'));
        $this->assertSame('%PDF-1.4 isi contoh', $res->streamedContent());
    }

    public function test_i01_hanya_pengampu_dan_peserta_yang_bisa_mengunduh(): void
    {
        Storage::fake('local');
        $m = $this->materiTersimpan();
        $this->masuk($this->dosen);
        $this->unggah($m, UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'))->assertOk();
        $url = '/api/v1/class-materials/'.$m->id.'/file';

        $this->get($url)->assertOk();   // pengampu

        $luar = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhsluar2']);
        $draf = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhsdraf2']);
        $this->ikut($draf, $this->kelas, 'draf');
        $lain = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosenlain2']);
        foreach ([$luar, $draf, $lain] as $u) {
            $this->masuk($u);
            $this->getJson($url)->assertStatus(404);
        }
        foreach (['admin', 'stafakademik', 'stafprodi', 'pimpinan'] as $u) {
            $this->masuk($u);
            $this->getJson($url)->assertStatus(403);
        }
    }

    public function test_unduh_tanpa_lampiran_404_dan_butuh_login(): void
    {
        $m = $this->materiTersimpan();
        $this->getJson('/api/v1/class-materials/'.$m->id.'/file')->assertStatus(401);

        $this->masuk($this->mhs);
        $this->getJson('/api/v1/class-materials/'.$m->id.'/file')->assertStatus(404);
    }

    public function test_hanya_dosen_pengampu_mengelola_lampiran(): void
    {
        Storage::fake('local');
        $m = $this->materiTersimpan();
        $berkas = fn () => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf');

        $this->masuk($this->mhs);
        $this->unggah($m, $berkas())->assertStatus(403);
        $this->deleteJson('/api/v1/class-materials/'.$m->id.'/file')->assertStatus(403);

        $lain = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosenlain3']);
        $this->masuk($lain);
        $this->unggah($m, $berkas())->assertStatus(404);
        $this->deleteJson('/api/v1/class-materials/'.$m->id.'/file')->assertStatus(404);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_periode_selesai_mengunci_lampiran(): void
    {
        Storage::fake('local');
        $m = $this->materiTersimpan();
        $this->period->update(['status' => 'selesai']);

        $this->masuk($this->dosen);
        $this->unggah($m, UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'))->assertStatus(422)->assertJsonValidationErrors(['classId'], 'error.details');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_lampiran_tampil_di_materi_saya_dan_audit_tanpa_path(): void
    {
        Storage::fake('local');
        $m = $this->materiTersimpan();
        $this->masuk($this->dosen);
        $this->unggah($m, UploadedFile::fake()->create('slide.pptx', 20, 'application/vnd.openxmlformats-officedocument.presentationml.presentation'))->assertOk();

        $this->masuk($this->mhs);
        $this->getJson('/api/v1/materials/mine')->assertOk()->assertJsonPath('data.items.0.file.name', 'slide.pptx');

        $log = AuditLog::where('action', 'class_material.file_upload')->firstOrFail();
        $this->assertSame('slide.pptx', $log->new_values['fileName']);
        $this->assertStringNotContainsString('class-materials/', json_encode($log->new_values));
    }

    /** Kolom tabel untuk membuat baris langsung (melewati API). */
    private function kolom(array $in, ?ClassOffering $k = null): array
    {
        return [
            'class_id' => ($k ?? $this->kelas)->id, 'meeting_id' => $k === null ? $this->pertemuan->id : null, 'kind' => $in['kind'], 'title' => $in['title'],
            'body' => $in['body'] ?? null, 'url' => $in['url'] ?? null, 'due_at' => $in['dueAt'] ?? null, 'created_by' => $this->dosen->id,
        ];
    }

    public function test_bobot_tugas_bawaan_nol_dan_batas_nol_sampai_sepuluh(): void
    {
        $this->masuk($this->dosen);
        $this->postJson($this->url(), $this->tugas())->assertStatus(201)->assertJsonPath('data.weight', 0);
        $this->postJson($this->url(), $this->tugas(['weight' => 10]))->assertStatus(201)->assertJsonPath('data.weight', 10);
        $this->postJson($this->url(), $this->tugas(['weight' => 0]))->assertStatus(201)->assertJsonPath('data.weight', 0);
        $this->postJson($this->url(), $this->tugas(['weight' => 11]))->assertStatus(422)->assertJsonValidationErrors(['weight'], 'error.details');
        $this->postJson($this->url(), $this->tugas(['weight' => -1]))->assertStatus(422)->assertJsonValidationErrors(['weight'], 'error.details');
    }
}
