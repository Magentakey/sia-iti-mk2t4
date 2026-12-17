<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AuditLog;
use App\Models\ClassAssignment;
use App\Models\ClassComment;
use App\Models\ClassMaterial;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Komentar pada materi dan tugas (v1.40.0). */
#[Group('stride')]
class ClassCommentTest extends TestCase
{
    use RefreshDatabase;

    private AcademicPeriod $period;

    private User $dosen;

    private User $mhs;

    private ClassOffering $kelas;

    private ClassMaterial $materi;

    private ClassAssignment $tugas;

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
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $mk = Course::create(['code' => 'KM1', 'name' => 'MK Komentar', 'credits' => 3, 'study_program_id' => $ti->id]);
        $this->kelas = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $this->dosen->id, 'study_program_id' => $ti->id, 'name' => 'A', 'quota' => 40]);
        $krs = Krs::create(['student_id' => $this->mhs->id, 'period_id' => $this->period->id, 'status' => 'disetujui']);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $this->kelas->id]);
        $this->materi = ClassMaterial::create(['class_id' => $this->kelas->id, 'kind' => 'materi', 'title' => 'Materi satu', 'body' => 'x']);
        $this->tugas = ClassAssignment::create(['class_id' => $this->kelas->id, 'title' => 'Tugas satu', 'body' => 'x', 'due_at' => now()->addWeek()]);
    }

    private function masuk(User|string $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function url(ClassMaterial $item): string
    {
        return "/api/v1/class-materials/{$item->id}/comments";
    }

    public function test_butuh_login(): void
    {
        $this->getJson($this->url($this->materi))->assertStatus(401);
        $this->postJson($this->url($this->materi), ['body' => 'a'])->assertStatus(401);
    }

    public function test_dosen_dan_mahasiswa_berbalas_dan_tiap_item_terpisah(): void
    {
        $this->masuk($this->dosen);
        $this->postJson($this->url($this->materi), ['body' => 'Sudah dibaca?'])->assertStatus(201)->assertJsonPath('data.authorRole', 'dosen');
        $this->masuk($this->mhs);
        $this->postJson($this->url($this->materi), ['body' => 'Sudah, Pak.'])->assertStatus(201);
        $this->postJson($this->url($this->tugas), ['body' => 'Soal nomor 2?'])->assertStatus(201);

        $this->getJson($this->url($this->materi))->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($this->url($this->tugas))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.body', 'Soal nomor 2?');

        $hitung = collect($this->getJson('/api/v1/materials/mine')->json('data.items'))->pluck('commentCount', 'id');
        $this->assertSame(2, $hitung[$this->materi->id]);
        $this->assertSame(1, $hitung[$this->tugas->id]);
    }

    public function test_i01_bukan_peserta_dan_dosen_lain_404_dan_staf_403(): void
    {
        $luar = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhsluar']);
        $lain = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosenlain']);
        foreach ([$luar, $lain] as $u) {
            $this->masuk($u);
            $this->getJson($this->url($this->materi))->assertStatus(404);
            $this->postJson($this->url($this->tugas), ['body' => 'halo'])->assertStatus(404);
        }
        foreach (['admin', 'stafakademik', 'stafprodi', 'pimpinan'] as $u) {
            $this->masuk($u);
            $this->getJson($this->url($this->materi))->assertStatus(403);
        }
        $this->assertSame(0, ClassComment::count());
    }

    public function test_isi_kosong_atau_terlalu_panjang_ditolak_dan_teks_apa_adanya(): void
    {
        $this->masuk($this->mhs);
        foreach (['', '   ', str_repeat('a', 1001)] as $body) {
            $this->postJson($this->url($this->materi), ['body' => $body])->assertStatus(422)->assertJsonValidationErrors(['body'], 'error.details');
        }
        $this->postJson($this->url($this->materi), ['body' => '<b>x</b>'])->assertStatus(201)->assertJsonPath('data.body', '<b>x</b>');
    }

    public function test_notifikasi_sesuai_arah(): void
    {
        $this->masuk($this->mhs);
        $this->postJson($this->url($this->materi), ['body' => 'tanya'])->assertStatus(201);
        $this->assertSame(1, UserNotification::where('user_id', $this->dosen->id)->where('kind', 'komentar')->count());
        $this->assertSame(0, UserNotification::where('user_id', $this->mhs->id)->count());

        $this->masuk($this->dosen);
        $this->postJson($this->url($this->materi), ['body' => 'jawab'])->assertStatus(201);
        $this->assertSame(1, UserNotification::where('user_id', $this->mhs->id)->where('kind', 'komentar')->count());
    }

    public function test_periode_selesai_hanya_bisa_dibaca(): void
    {
        $this->period->update(['status' => 'selesai']);
        $this->masuk($this->mhs);
        $this->getJson($this->url($this->materi))->assertOk();
        $this->postJson($this->url($this->materi), ['body' => 'telat'])->assertStatus(422);
    }

    public function test_r01_tercatat_di_audit_tanpa_isi_dan_ikut_terhapus_bersama_induk(): void
    {
        $this->masuk($this->dosen);
        $this->postJson($this->url($this->tugas), ['body' => 'rahasia'])->assertStatus(201);
        $log = AuditLog::where('action', 'class_material.comment')->sole();
        $this->assertStringNotContainsString('rahasia', json_encode($log->new_values));

        $this->deleteJson("/api/v1/class-materials/{$this->tugas->id}")->assertOk();
        $this->assertSame(0, ClassComment::count());
    }
}
