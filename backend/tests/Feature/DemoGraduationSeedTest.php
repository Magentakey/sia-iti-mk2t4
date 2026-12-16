<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\FinalProject;
use App\Models\FinalProjectStaff;
use App\Models\GraduationRequest;
use App\Models\User;
use App\Support\Registration;
use App\Support\Transcript;
use Database\Seeders\DemoSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Data demo tugas akhir dan yudisium (DemoGraduationSeeder) harus lolos syarat yang dipakai aplikasi dan alurnya
 * bisa dijalankan sungguhan di browser, sesuai docs/demo-data.md.
 */
class DemoGraduationSeedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->seed(MasterDataSeeder::class);
        $this->seed(DemoSeeder::class);
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    private function as(string $username): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->user($username));
    }

    private function project(string $username): FinalProject
    {
        return FinalProject::where('student_id', $this->user($username)->id)->firstOrFail();
    }

    public function test_seeder_idempoten(): void
    {
        $tables = ['users', 'courses', 'class_offerings', 'class_grades', 'krs', 'krs_items', 'invoices', 'payments', 'final_projects', 'final_project_staff', 'final_project_notes', 'student_activities', 'graduation_requests', 'advisor_assignments'];
        $before = array_map(fn ($t) => DB::table($t)->count(), $tables);

        $this->seed(DemoSeeder::class);

        $this->assertSame($before, array_map(fn ($t) => DB::table($t)->count(), $tables));
    }

    public function test_lima_mahasiswa_baru_prodi_ti_angkatan_2023_dengan_satu_dosen_pa(): void
    {
        $ti = $this->user('dosen01')->study_program_id;
        foreach (range(9, 13) as $n) {
            $u = $this->user(sprintf('mahasiswa%02d', $n));
            $this->assertSame('mahasiswa', $u->role->value);
            $this->assertSame('aktif', $u->status);
            $this->assertSame($ti, $u->study_program_id);
            $this->assertSame(2023, (int) $u->entry_year);
            $pa = AdvisorAssignment::where('student_id', $u->id)->whereNull('ended_at')->get();
            $this->assertCount(1, $pa);
            $this->assertSame($this->user('dosen03')->id, $pa->first()->lecturer_id);
        }
    }

    public function test_sks_lulus_cukup_untuk_proposal_dan_yudisium(): void
    {
        $min = (int) config('graduation.final_project_min_credits');
        foreach (['mahasiswa10', 'mahasiswa11', 'mahasiswa12'] as $u) {
            $this->assertGreaterThanOrEqual($min, Transcript::for($this->user($u))['passedCredits'], $u);
        }
        foreach (['mahasiswa09', 'mahasiswa13'] as $u) {
            $t = Transcript::for($this->user($u));
            $this->assertGreaterThanOrEqual((int) config('graduation.min_credits'), $t['passedCredits'], $u);
            $this->assertGreaterThanOrEqual((float) config('graduation.min_gpa'), (float) $t['gpa'], $u);
            $this->assertCount(6, $t['semesters']);
        }
        // Mahasiswa lama tidak berubah.
        $this->assertSame(49, Transcript::for($this->user('mahasiswa04'))['passedCredits']);
    }

    public function test_riwayat_krs_baru_cocok_dengan_nilai_dan_tidak_lewat_24_sks(): void
    {
        foreach (['mahasiswa09', 'mahasiswa13'] as $u) {
            $this->as($u);
            $rows = $this->getJson('/api/v1/krs/mine/semesters')->assertOk()->json('data');
            $past = array_values(array_filter($rows, fn ($s) => $s['periodLabel'] !== '2026/2027 ganjil'));
            $this->assertCount(6, $past);
            foreach ($past as $s) {
                $this->assertLessThanOrEqual(24, $s['totalCredits']);
            }
            $diKrs = collect($past)->flatMap(fn ($s) => array_column($s['classes'], 'classId'))->sort()->values()->all();
            $bernilai = DB::table('class_grades')->where('student_id', $this->user($u)->id)->pluck('class_id')->sort()->values()->all();
            $this->assertSame($bernilai, $diKrs, $u);
        }
    }

    public function test_status_tugas_akhir_dan_penugasan_sesuai_dokumen(): void
    {
        $expected = ['mahasiswa09' => 'lulus', 'mahasiswa13' => 'lulus', 'mahasiswa10' => 'sidang_terjadwal', 'mahasiswa11' => 'diajukan', 'mahasiswa12' => 'disetujui'];
        foreach ($expected as $u => $status) {
            $this->assertSame($status, $this->project($u)->status, $u);
        }

        $roles = fn (string $u) => FinalProjectStaff::where('project_id', $this->project($u)->id)->pluck('lecturer_id', 'role')->all();
        $this->assertSame([], $roles('mahasiswa11'), 'proposal yang baru diajukan belum punya pembimbing');
        $this->assertSame(['pembimbing_1', 'pembimbing_2'], array_keys($roles('mahasiswa12')));
        foreach (['mahasiswa09', 'mahasiswa10', 'mahasiswa13'] as $u) {
            $staff = $roles($u);
            $this->assertCount(4, $staff, $u);
            $this->assertCount(4, array_unique($staff), "$u: satu dosen tidak boleh dua peran");
        }
        $this->assertSame($this->user('dosen01')->id, $roles('mahasiswa10')['pembimbing_1']);
        $this->assertSame($this->user('dosen02')->id, $roles('mahasiswa10')['penguji_1']);

        $this->assertEqualsWithDelta(88.0, (float) $this->project('mahasiswa09')->final_score, 0.001);
        $this->assertSame('A', $this->project('mahasiswa09')->final_letter);
        $this->assertTrue($this->project('mahasiswa10')->defense_at->isPast(), 'sidang m10 sudah lewat supaya hasilnya bisa dicatat');
    }

    public function test_pembaca_tugas_akhir_melihat_data_demo(): void
    {
        $this->as('stafprodi');
        $this->getJson('/api/v1/final-projects?perPage=100')->assertOk()->assertJsonCount(5, 'data');

        $this->as('dosen01');
        $ids = collect($this->getJson('/api/v1/final-projects?perPage=100')->assertOk()->json('data'))->pluck('studentId')->all();
        $this->assertContains($this->user('mahasiswa10')->id, $ids);
        $this->assertNotContains($this->user('mahasiswa11')->id, $ids, 'dosen01 bukan pembimbing proposal yang baru diajukan');

        $this->as('mahasiswa12');
        $mine = $this->getJson('/api/v1/final-project/mine')->assertOk();
        $mine->assertJsonPath('data.project.status', 'disetujui');
        $this->assertGreaterThanOrEqual(1, count($mine->json('data.project.notes')));
    }

    public function test_alur_proposal_sampai_lulus_bisa_dijalankan_di_data_demo(): void
    {
        // m11: Staf Prodi menyetujui dan menunjuk pembimbing.
        $this->as('stafprodi');
        $this->postJson('/api/v1/final-projects/'.$this->project('mahasiswa11')->id.'/decision', [
            'decision' => 'setuju', 'supervisor_1' => $this->user('dosen01')->id, 'supervisor_2' => $this->user('dosen03')->id,
        ])->assertOk()->assertJsonPath('data.status', 'disetujui');

        // m12: dijadwalkan sidang dengan penguji yang bukan pembimbing.
        $this->postJson('/api/v1/final-projects/'.$this->project('mahasiswa12')->id.'/schedule', [
            'defense_at' => now()->addDays(7)->format('Y-m-d H:i'), 'defense_room' => 'R101',
            'examiner_1' => $this->user('dosen02')->id, 'examiner_2' => $this->user('dosen05')->id,
        ])->assertOk()->assertJsonPath('data.status', 'sidang_terjadwal');

        // m12: penguji yang sama dengan pembimbing ditolak.
        $this->postJson('/api/v1/final-projects/'.$this->project('mahasiswa12')->id.'/schedule', [
            'defense_at' => now()->addDays(7)->format('Y-m-d H:i'), 'defense_room' => 'R101', 'examiner_1' => $this->user('dosen01')->id,
        ])->assertStatus(422);

        // m10: hasil sidang dicatat, lalu lulus.
        $this->postJson('/api/v1/final-projects/'.$this->project('mahasiswa10')->id.'/result', ['score' => 85])
            ->assertOk()->assertJsonPath('data.status', 'lulus')->assertJsonPath('data.finalLetter', 'A');
    }

    public function test_aktivitas_dan_tagihan_memenuhi_syarat_yudisium(): void
    {
        $this->as('mahasiswa09');
        $res = $this->getJson('/api/v1/graduation/mine')->assertOk();
        $res->assertJsonPath('data.requirements.eligible', true);
        foreach ($res->json('data.requirements.checks') as $c) {
            $this->assertTrue($c['ok'], $c['key']);
        }
        $this->assertNull($res->json('data.request'));

        // Mahasiswa yang TA-nya belum lulus belum memenuhi syarat.
        $this->as('mahasiswa10');
        $this->getJson('/api/v1/graduation/mine')->assertOk()->assertJsonPath('data.requirements.eligible', false);
        $this->postJson('/api/v1/graduation')->assertStatus(409)->assertJsonPath('error.type', 'not_eligible');
    }

    public function test_mahasiswa09_bisa_mengajukan_yudisium(): void
    {
        $this->as('mahasiswa09');
        $this->postJson('/api/v1/graduation')->assertCreated()->assertJsonPath('data.status', 'diajukan');
        $this->assertSame(1, GraduationRequest::where('student_id', $this->user('mahasiswa09')->id)->count());
    }

    public function test_pengajuan_yudisium_mahasiswa13_menunggu_dan_bisa_diputuskan(): void
    {
        $r = GraduationRequest::where('student_id', $this->user('mahasiswa13')->id)->firstOrFail();
        $this->assertSame('diajukan', $r->status);
        $this->assertTrue($r->snapshot['eligible']);
        $this->assertSame(1, GraduationRequest::count(), 'hanya mahasiswa13 yang sudah mengajukan');

        $this->as('stafakademik');
        $this->getJson('/api/v1/graduation?status=diajukan')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.studentIdentity', '2023010013');

        $this->postJson("/api/v1/graduation/{$r->id}/decision", ['decision' => 'setuju'])->assertOk()->assertJsonPath('data.status', 'disetujui');
        $this->assertSame('nonaktif', $this->user('mahasiswa13')->status);
    }

    public function test_pengajuan_yudisium_demo_bisa_ditolak_dengan_alasan(): void
    {
        $r = GraduationRequest::where('student_id', $this->user('mahasiswa13')->id)->firstOrFail();
        $this->as('stafakademik');
        $this->postJson("/api/v1/graduation/{$r->id}/decision", ['decision' => 'tolak'])->assertStatus(422);
        $this->postJson("/api/v1/graduation/{$r->id}/decision", ['decision' => 'tolak', 'note' => 'Berkas yudisium belum lengkap.'])->assertOk()->assertJsonPath('data.status', 'ditolak');
        $this->assertSame('aktif', $this->user('mahasiswa13')->status);
    }

    public function test_tagihan_lunas_dan_registrasi_ulang_terdaftar(): void
    {
        $period = AcademicPeriod::where('academic_year', '2026/2027')->where('semester', 'ganjil')->firstOrFail();
        foreach (range(9, 13) as $n) {
            $this->assertSame(Registration::TERDAFTAR, Registration::of($this->user(sprintf('mahasiswa%02d', $n)), $period)['status'], "mahasiswa$n");
        }
    }

    public function test_akun_baru_ada_di_daftar_pindah_akun_demo(): void
    {
        foreach (range(9, 13) as $n) {
            $this->assertContains(sprintf('mahasiswa%02d', $n), config('demo.accounts'));
        }
    }
}
