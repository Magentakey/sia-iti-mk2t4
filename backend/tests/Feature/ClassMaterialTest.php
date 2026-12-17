<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AuditLog;
use App\Models\ClassMaterial;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    private function ikut(User $mhs, ClassOffering $k, string $status = 'disetujui'): void
    {
        $krs = Krs::firstOrCreate(['student_id' => $mhs->id, 'period_id' => $this->period->id], ['status' => $status]);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $k->id]);
    }

    private function materi(array $over = []): array
    {
        return $over + ['kind' => 'materi', 'title' => 'Pengantar basis data', 'body' => 'Baca bab 1.', 'url' => 'https://contoh.ac.id/bab1'];
    }

    private function tugas(array $over = []): array
    {
        return $over + ['kind' => 'tugas', 'title' => 'Tugas ERD', 'body' => 'Buat ERD toko buku.', 'dueAt' => '2027-01-10T23:59'];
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

        $this->postJson($this->url(), $this->materi($over))->assertStatus(422)->assertJsonValidationErrors($field);
    }

    public function test_tugas_wajib_punya_tenggat(): void
    {
        $this->masuk($this->dosen);

        $this->postJson($this->url(), $this->tugas(['dueAt' => null]))->assertStatus(422)->assertJsonValidationErrors('dueAt');
        $this->postJson($this->url(), $this->tugas(['dueAt' => 'bukan tanggal']))->assertStatus(422)->assertJsonValidationErrors('dueAt');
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
        $this->assertSame(0, ClassMaterial::count());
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
        $this->postJson($this->url(), $this->materi())->assertStatus(422)->assertJsonValidationErrors('classId');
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

    /** Kolom tabel untuk membuat baris langsung (melewati API). */
    private function kolom(array $in, ?ClassOffering $k = null): array
    {
        return [
            'class_id' => ($k ?? $this->kelas)->id, 'kind' => $in['kind'], 'title' => $in['title'],
            'body' => $in['body'] ?? null, 'url' => $in['url'] ?? null, 'due_at' => $in['dueAt'] ?? null, 'created_by' => $this->dosen->id,
        ];
    }
}
