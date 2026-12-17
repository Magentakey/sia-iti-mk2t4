<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\AssignmentSubmission;
use App\Models\AssignmentSubmissionLog;
use App\Models\ClassAssignment;
use App\Models\ClassMaterial;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Pengumpulan dan penilaian tugas (v1.41.0). */
#[Group('stride')]
class AssignmentSubmissionTest extends TestCase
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

    private function kumpul(array $data = ['body' => 'Jawaban saya'])
    {
        $this->masuk($this->mhs);

        return $this->postJson("/api/v1/class-assignments/{$this->tugas->id}/submission", $data);
    }

    public function test_mahasiswa_mengumpulkan_dan_mengganti_jawaban(): void
    {
        $this->kumpul()->assertOk()->assertJsonPath('data.late', false);
        $this->kumpul(['body' => 'Revisi'])->assertOk()->assertJsonPath('data.body', 'Revisi');
        $this->assertSame(1, AssignmentSubmission::count());
    }

    public function test_jawaban_kosong_ditolak(): void
    {
        $this->kumpul(['body' => ' '])->assertStatus(422);
    }

    public function test_terlambat_hanya_bila_diizinkan_dan_diberi_tanda(): void
    {
        $this->tugas->update(['due_at' => now()->subHour()]);
        $this->kumpul()->assertStatus(422);
        $this->tugas->update(['allow_late' => true]);
        $this->kumpul()->assertOk()->assertJsonPath('data.late', true);
    }

    public function test_dosen_menilai_lalu_jawaban_terkunci(): void
    {
        $id = $this->kumpul()->json('data.id');
        $this->masuk($this->dosen);
        $this->getJson("/api/v1/class-assignments/{$this->tugas->id}/submissions")->assertOk()->assertJsonCount(1, 'data.items');
        $this->putJson("/api/v1/assignment-submissions/{$id}/grade", ['score' => 101])->assertStatus(422);
        $this->putJson("/api/v1/assignment-submissions/{$id}/grade", ['score' => 85, 'feedback' => 'Bagus'])->assertOk()->assertJsonPath('data.score', 85);
        $this->kumpul(['body' => 'Ubah'])->assertStatus(422);
    }

    public function test_bukan_peserta_dan_dosen_lain_ditolak(): void
    {
        DB::table('krs_items')->delete();
        $this->kumpul()->assertNotFound();
        $this->kelas->update(['lecturer_id' => $this->mhs->id]);
        $this->masuk($this->dosen);
        $this->getJson("/api/v1/class-assignments/{$this->tugas->id}/submissions")->assertNotFound();
    }

    public function test_tugas_dengan_pengumpulan_tidak_bisa_dihapus(): void
    {
        $this->kumpul()->assertOk();
        $this->masuk($this->dosen);
        $this->deleteJson("/api/v1/class-materials/{$this->tugas->id}")->assertStatus(422);
        $this->assertNotNull($this->tugas->fresh());
    }

    public function test_kirim_ulang_tercatat_di_log_dan_hanya_untuk_dosen_pengampu(): void
    {
        $url = "/api/v1/class-assignments/{$this->tugas->id}/submissions/{$this->mhs->id}/log";
        $this->kumpul()->assertOk();
        $this->kumpul(['body' => 'Revisi'])->assertOk();
        $this->getJson($url)->assertForbidden();

        $this->masuk($this->dosen);
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.action', 'kirim')->assertJsonPath('data.items.0.entry', 'Jawaban saya')
            ->assertJsonPath('data.items.1.action', 'kirim_ulang')->assertJsonPath('data.items.1.entry', 'Revisi');

        $this->kelas->update(['lecturer_id' => $this->mhs->id]);
        $this->getJson($url)->assertNotFound();
    }

    public function test_berkas_di_log_hanya_berupa_teks(): void
    {
        Storage::fake('local');
        $this->kumpul(['file' => UploadedFile::fake()->createWithContent('jawaban.txt', 'isi')])->assertOk();
        $this->assertSame('Berkas: jawaban.txt (1 KB)', AssignmentSubmissionLog::firstOrFail()->entry);
    }

    public function test_jawaban_berformat_dibersihkan_dan_log_tetap_teks(): void
    {
        $this->kumpul(['body' => '<p><b>Tebal</b></p><script>x</script>', 'format' => 'html'])->assertOk()
            ->assertJsonPath('data.body', '<p><b>Tebal</b></p>')->assertJsonPath('data.bodyFormat', 'html');
        $this->assertSame('Tebal', AssignmentSubmissionLog::firstOrFail()->entry);
    }
}
