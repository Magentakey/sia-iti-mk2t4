<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AuditLog;
use App\Models\ClassForumComment;
use App\Models\ClassForumPost;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Forum kelas (v1.56.0): topik dari Dosen pengampu, komentar dari Dosen dan Mahasiswa peserta. */
#[Group('stride')]
class ClassForumTest extends TestCase
{
    use RefreshDatabase;

    private AcademicPeriod $period;

    private User $dosen;

    private User $mhs;

    private ClassOffering $kelas;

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
        $this->kelas = $this->buatKelas($this->dosen, 'FR1');
        $krs = Krs::create(['student_id' => $this->mhs->id, 'period_id' => $this->period->id, 'status' => 'disetujui']);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $this->kelas->id]);
    }

    private function masuk(User|string $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function buatKelas(User $dosen, string $kode): ClassOffering
    {
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $mk = Course::create(['code' => $kode, 'name' => 'MK '.$kode, 'credits' => 3, 'study_program_id' => $ti->id]);

        return ClassOffering::create(['course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $dosen->id, 'study_program_id' => $ti->id, 'name' => 'A', 'quota' => 40]);
    }

    private function url(?ClassOffering $k = null): string
    {
        return '/api/v1/class-offerings/'.($k ?? $this->kelas)->id.'/forum';
    }

    private function topik(array $over = []): array
    {
        return $over + ['title' => 'Aturan kuis', 'body' => 'Kuis dibuka Senin pagi.'];
    }

    public function test_butuh_login(): void
    {
        $this->getJson($this->url())->assertStatus(401);
        $this->postJson($this->url(), [])->assertStatus(401);
        $this->getJson('/api/v1/forum/classes')->assertStatus(401);
        $this->deleteJson('/api/v1/class-forum/x')->assertStatus(401);
        $this->postJson('/api/v1/class-forum/x/comments', [])->assertStatus(401);
    }

    public static function selainDosenMahasiswa(): array
    {
        return [['admin'], ['stafakademik'], ['stafprodi'], ['pimpinan'], ['stafkeuangan'], ['dekan']];
    }

    #[DataProvider('selainDosenMahasiswa')]
    public function test_role_lain_ditolak(string $username): void
    {
        $this->masuk($username);

        $this->getJson('/api/v1/forum/classes')->assertStatus(403);
        $this->getJson($this->url())->assertStatus(403);
        $this->postJson($this->url(), $this->topik())->assertStatus(403);
    }

    public function test_mahasiswa_tidak_bisa_membuat_atau_menghapus_topik(): void
    {
        $post = ClassForumPost::create(['class_id' => $this->kelas->id, 'user_id' => $this->dosen->id, 'title' => 'T', 'body' => 'B']);
        $this->masuk($this->mhs);

        $this->postJson($this->url(), $this->topik())->assertStatus(403);
        $this->deleteJson("/api/v1/class-forum/{$post->id}")->assertStatus(403);
        $this->assertSame(1, ClassForumPost::count());
    }

    public function test_dosen_membuat_topik_peserta_melihat_dan_diberi_notifikasi_dan_diaudit(): void
    {
        $this->masuk($this->dosen);
        $this->postJson($this->url(), $this->topik())->assertStatus(201)
            ->assertJsonPath('data.title', 'Aturan kuis')->assertJsonPath('data.commentCount', 0);

        $notif = UserNotification::where('user_id', $this->mhs->id)->where('kind', 'pengumuman')->sole();
        $this->assertStringContainsString('/forum-kelas?classId='.$this->kelas->id, $notif->url);
        $this->assertSame(0, UserNotification::where('user_id', $this->dosen->id)->count());
        $log = AuditLog::where('action', 'class_forum.post')->sole();
        $this->assertSame($this->dosen->id, $log->user_id);

        $this->masuk($this->mhs);
        $this->getJson($this->url())->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.authorName', $this->dosen->name);
    }

    public function test_daftar_kelas_dosen_dan_mahasiswa(): void
    {
        $lain = $this->buatKelas($this->dosen, 'FR2');
        $this->masuk($this->dosen);
        $this->postJson($this->url(), $this->topik())->assertStatus(201);
        $this->getJson('/api/v1/forum/classes')->assertOk()->assertJsonCount(2, 'data.items');

        $this->masuk($this->mhs);
        $res = $this->getJson('/api/v1/forum/classes')->assertOk()->assertJsonCount(1, 'data.items');
        $res->assertJsonPath('data.items.0.id', $this->kelas->id)->assertJsonPath('data.items.0.postCount', 1);
        $this->assertNotSame($lain->id, $res->json('data.items.0.id'));
    }

    public function test_bukan_pengampu_atau_bukan_peserta_dijawab_404(): void
    {
        $post = ClassForumPost::create(['class_id' => $this->kelas->id, 'user_id' => $this->dosen->id, 'title' => 'T', 'body' => 'B']);

        $dosenLain = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosenlain']);
        $mhsLuar = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhsluar']);

        foreach ([$dosenLain, $mhsLuar] as $akun) {
            $this->masuk($akun);
            $this->getJson($this->url())->assertStatus(404);
            $this->getJson("/api/v1/class-forum/{$post->id}/comments")->assertStatus(404);
            $this->postJson("/api/v1/class-forum/{$post->id}/comments", ['body' => 'x'])->assertStatus(404);
        }
        $this->masuk($dosenLain);
        $this->postJson($this->url(), $this->topik())->assertStatus(404);
        $this->deleteJson("/api/v1/class-forum/{$post->id}")->assertStatus(404);
        $this->assertSame(1, ClassForumPost::count());
    }

    public function test_komentar_berbalas_dan_notifikasi_menurut_penulis(): void
    {
        $post = ClassForumPost::create(['class_id' => $this->kelas->id, 'user_id' => $this->dosen->id, 'title' => 'T', 'body' => 'B']);

        $this->masuk($this->mhs);
        $this->postJson("/api/v1/class-forum/{$post->id}/comments", ['body' => 'Apakah boleh terlambat?'])->assertStatus(201)->assertJsonPath('data.authorRole', 'mahasiswa');
        $this->assertSame(1, UserNotification::where('user_id', $this->dosen->id)->where('kind', 'komentar')->count());
        $this->assertSame(0, UserNotification::where('user_id', $this->mhs->id)->count());

        $this->masuk($this->dosen);
        $this->postJson("/api/v1/class-forum/{$post->id}/comments", ['body' => 'Boleh, maksimal 1 jam.'])->assertStatus(201)->assertJsonPath('data.authorRole', 'dosen');
        $this->assertSame(1, UserNotification::where('user_id', $this->mhs->id)->where('kind', 'komentar')->count());

        $this->getJson("/api/v1/class-forum/{$post->id}/comments")->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.authorRole', 'mahasiswa');
        $this->getJson($this->url())->assertJsonPath('data.0.commentCount', 2);
        $this->assertSame(2, AuditLog::where('action', 'class_forum.comment')->count());
    }

    public function test_validasi_topik_dan_komentar(): void
    {
        $post = ClassForumPost::create(['class_id' => $this->kelas->id, 'user_id' => $this->dosen->id, 'title' => 'T', 'body' => 'B']);

        $this->masuk($this->dosen);
        $this->postJson($this->url(), $this->topik(['title' => '']))->assertStatus(422);
        $this->postJson($this->url(), $this->topik(['body' => str_repeat('a', 2001)]))->assertStatus(422);
        $this->postJson($this->url(), $this->topik(['title' => str_repeat('a', 151)]))->assertStatus(422);
        $this->postJson("/api/v1/class-forum/{$post->id}/comments", ['body' => ''])->assertStatus(422);
        $this->postJson("/api/v1/class-forum/{$post->id}/comments", ['body' => str_repeat('a', 1001)])->assertStatus(422);
        $this->assertSame(1, ClassForumPost::count());
        $this->assertSame(0, ClassForumComment::count());
    }

    public function test_periode_selesai_menutup_topik_dan_komentar(): void
    {
        $post = ClassForumPost::create(['class_id' => $this->kelas->id, 'user_id' => $this->dosen->id, 'title' => 'T', 'body' => 'B']);
        $this->period->update(['status' => 'selesai']);

        $this->masuk($this->dosen);
        $this->postJson($this->url(), $this->topik())->assertStatus(422);
        $this->masuk($this->mhs);
        $this->postJson("/api/v1/class-forum/{$post->id}/comments", ['body' => 'x'])->assertStatus(422);
        $this->getJson($this->url())->assertOk();
    }

    public function test_dosen_pengampu_menghapus_topik_beserta_komentar(): void
    {
        $post = ClassForumPost::create(['class_id' => $this->kelas->id, 'user_id' => $this->dosen->id, 'title' => 'Topik hapus', 'body' => 'B']);
        ClassForumComment::create(['post_id' => $post->id, 'user_id' => $this->mhs->id, 'body' => 'k']);

        $this->masuk($this->dosen);
        $this->deleteJson("/api/v1/class-forum/{$post->id}")->assertOk();

        $this->assertSame(0, ClassForumPost::count());
        $this->assertSame(0, ClassForumComment::count());
        $log = AuditLog::where('action', 'class_forum.delete')->sole();
        $this->assertSame('Topik hapus', $log->old_values['title'] ?? null);
    }
}
