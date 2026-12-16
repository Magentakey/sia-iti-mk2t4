<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\BillingWaiver;
use App\Models\Invoice;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\BillingRules;
use App\Support\Transcript;
use Database\Seeders\DemoSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Menjaga data demo (DemoSeeder) tetap sesuai docs/demo-data.md. DemoSeeder hanya jalan di APP_ENV=local,
 * jadi tanpa tes ini perubahan yang merusak data demo baru ketahuan saat uji manual di browser.
 */
class DemoSeedTest extends TestCase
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

    private function periodeAktif(): AcademicPeriod
    {
        return AcademicPeriod::where('academic_year', '2026/2027')->where('semester', 'ganjil')->firstOrFail();
    }

    public function test_seeder_demo_idempoten(): void
    {
        $tables = ['users', 'advisor_assignments', 'class_offerings', 'class_schedules', 'class_grades', 'krs', 'krs_items', 'invoices', 'payments', 'academic_events'];
        $before = array_map(fn ($t) => DB::table($t)->count(), $tables);

        $this->seed(DemoSeeder::class);

        $this->assertSame($before, array_map(fn ($t) => DB::table($t)->count(), $tables));
    }

    public function test_delapan_mahasiswa_dan_lima_dosen_demo_ada(): void
    {
        foreach (range(1, 8) as $i) {
            $u = $this->user(sprintf('mahasiswa%02d', $i));
            $this->assertSame('mahasiswa', $u->role->value);
            $this->assertSame('aktif', $u->status);
            $this->assertNotNull($u->entry_year);
        }
        foreach (range(1, 5) as $i) {
            $this->assertSame('dosen', $this->user(sprintf('dosen%02d', $i))->role->value);
        }
        $this->assertSame('staf_prodi', $this->user('stafprodi.si')->role->value);
    }

    public function test_prodi_dan_angkatan_mahasiswa_sesuai_dokumen(): void
    {
        $ti = StudyProgram::where('code', 'TI')->value('id');
        $si = StudyProgram::where('code', 'SI')->value('id');

        // mahasiswa07 berprodi SI (Dosen PA-nya dosen05 dari SI); dokumen lama menulis TI.
        $expected = [
            1 => [$ti, 2024], 2 => [$ti, 2024], 3 => [$ti, 2025], 4 => [$ti, 2023],
            5 => [$ti, 2026], 6 => [$ti, 2025], 7 => [$si, 2025], 8 => [$si, 2024],
        ];
        foreach ($expected as $n => [$prodi, $angkatan]) {
            $u = $this->user(sprintf('mahasiswa%02d', $n));
            $this->assertSame($prodi, $u->study_program_id, "prodi mahasiswa$n");
            $this->assertSame($angkatan, (int) $u->entry_year, "angkatan mahasiswa$n");
        }
    }

    public function test_dosen_pa_dan_kaprodi_sesuai_dokumen_dan_br16(): void
    {
        $pa = ['dosen01' => [1, 2, 3, 4], 'dosen03' => [5, 6], 'dosen05' => [7, 8]];
        foreach ($pa as $dosen => $mahasiswa) {
            foreach ($mahasiswa as $n) {
                $student = $this->user(sprintf('mahasiswa%02d', $n));
                $aktif = AdvisorAssignment::where('student_id', $student->id)->whereNull('ended_at')->get();
                $this->assertCount(1, $aktif, "mahasiswa$n harus punya tepat satu Dosen PA aktif");
                $this->assertSame($this->user($dosen)->id, $aktif->first()->lecturer_id);
                $this->assertSame($student->study_program_id, $this->user($dosen)->study_program_id, 'Dosen PA harus satu prodi dengan mahasiswa');
            }
        }

        $this->assertSame($this->user('dosen02')->id, StudyProgram::where('code', 'TI')->value('head_id'));
        $this->assertSame($this->user('dosen04')->id, StudyProgram::where('code', 'SI')->value('head_id'));
        // BR-16: Kaprodi tidak boleh sekaligus Dosen PA.
        foreach (['dosen02', 'dosen04'] as $kaprodi) {
            $this->assertFalse(AdvisorAssignment::where('lecturer_id', $this->user($kaprodi)->id)->whereNull('ended_at')->exists(), "$kaprodi Kaprodi tidak boleh jadi Dosen PA");
        }
    }

    public function test_status_krs_demo_sesuai_skenario(): void
    {
        $period = $this->periodeAktif();
        $expected = [1 => Krs::DRAF, 2 => Krs::DIAJUKAN, 3 => Krs::DISETUJUI_PA, 4 => Krs::DISETUJUI, 6 => Krs::DITOLAK];
        foreach ($expected as $n => $status) {
            $krs = Krs::where('student_id', $this->user(sprintf('mahasiswa%02d', $n))->id)->where('period_id', $period->id)->first();
            $this->assertNotNull($krs, "mahasiswa$n harus punya KRS");
            $this->assertSame($status, $krs->status, "status KRS mahasiswa$n");
        }
        foreach ([5, 7, 8] as $n) {
            $this->assertFalse(Krs::where('student_id', $this->user(sprintf('mahasiswa%02d', $n))->id)->where('period_id', $period->id)->exists(), "mahasiswa$n KRS harus kosong");
        }

        // mahasiswa01: draf berisi IF301, IF302, IF303.
        $kode = DB::table('krs_items as i')->join('krs as k', 'k.id', '=', 'i.krs_id')->join('class_offerings as c', 'c.id', '=', 'i.class_id')
            ->join('courses as m', 'm.id', '=', 'c.course_id')->where('k.student_id', $this->user('mahasiswa01')->id)->where('k.period_id', $period->id)
            ->orderBy('m.code')->pluck('m.code')->all();
        $this->assertSame(['IF301', 'IF302', 'IF303'], $kode);
    }

    public function test_kursi_terpakai_sama_dengan_krs_yang_menahan_kursi(): void
    {
        $period = $this->periodeAktif();
        $offerings = DB::table('class_offerings')->where('period_id', $period->id)->get(['id', 'filled', 'quota']);
        $this->assertNotEmpty($offerings);
        foreach ($offerings as $c) {
            $holding = DB::table('krs_items as i')->join('krs as k', 'k.id', '=', 'i.krs_id')
                ->where('i.class_id', $c->id)->whereIn('k.status', Krs::HOLDING)->count();
            $this->assertSame($holding, (int) $c->filled, "kursi terpakai kelas {$c->id}");
            $this->assertLessThanOrEqual((int) $c->quota, (int) $c->filled);
        }
    }

    public function test_tagihan_demo_dan_blokir_krs(): void
    {
        $period = $this->periodeAktif();
        $state = function (string $username) use ($period) {
            $inv = Invoice::where('student_id', $this->user($username)->id)->where('period_id', $period->id)->first();

            return $inv === null ? null : [$inv->status, BillingRules::state((int) $inv->total, BillingRules::paid($inv->id)), (int) $inv->total];
        };

        // Tarif TI 4.500.000 + 750.000, SI 4.000.000 + 500.000.
        foreach (['mahasiswa01', 'mahasiswa02', 'mahasiswa03', 'mahasiswa04'] as $u) {
            $this->assertSame([Invoice::TERBIT, 'lunas', 5250000], $state($u), $u);
        }
        $this->assertSame([Invoice::TERBIT, 'sebagian', 5250000], $state('mahasiswa05'));
        $this->assertSame(2000000, BillingRules::paid(Invoice::where('student_id', $this->user('mahasiswa05')->id)->value('id')));
        $this->assertSame([Invoice::TERBIT, 'belum_bayar', 5250000], $state('mahasiswa06'));
        $this->assertSame('draf', $state('mahasiswa07')[0]);
        $this->assertSame([Invoice::TERBIT, 'belum_bayar', 4500000], $state('mahasiswa08'));

        // Yang memblokir KRS: m05 (sebagian) dan m08 (belum bayar). m06 berdispensasi, m07 tagihannya masih draf.
        $blocked = fn (string $u) => BillingRules::blocksKrs($this->user($u), $period);
        $this->assertTrue($blocked('mahasiswa05'));
        $this->assertTrue($blocked('mahasiswa08'));
        foreach (['mahasiswa01', 'mahasiswa02', 'mahasiswa03', 'mahasiswa04', 'mahasiswa06', 'mahasiswa07'] as $u) {
            $this->assertFalse($blocked($u), "$u tidak boleh diblokir");
        }
        $this->assertTrue(BillingWaiver::where('student_id', $this->user('mahasiswa06')->id)->where('period_id', $period->id)->exists());
    }

    public function test_pembayaran_mahasiswa01_dibalik_lalu_dicatat_ulang(): void
    {
        $invoice = Invoice::where('student_id', $this->user('mahasiswa01')->id)->where('period_id', $this->periodeAktif()->id)->firstOrFail();
        $payments = DB::table('payments')->where('invoice_id', $invoice->id)->get();

        $this->assertCount(3, $payments);
        $this->assertSame(1, $payments->where('kind', 'pembalikan')->count());
        $pembalikan = $payments->firstWhere('kind', 'pembalikan');
        $this->assertNotNull($pembalikan->reverses_id);
        $this->assertSame((int) $invoice->total, BillingRules::paid($invoice->id), 'setelah dibalik dan dicatat ulang, tagihan lunas tepat sekali');
    }

    public function test_riwayat_nilai_demo(): void
    {
        // mahasiswa04: enam semester, IPK 3,12 dengan 49 SKS (docs/demo-data.md).
        $t = Transcript::for($this->user('mahasiswa04'));
        $this->assertCount(6, $t['semesters']);
        $this->assertEqualsWithDelta(3.12, (float) $t['gpa'], 0.01);
        $this->assertSame(49, $t['passedCredits']);
        $this->assertEqualsWithDelta(2.55, (float) $t['semesters'][0]['cumulativeGpa'], 0.01);

        // mahasiswa02 mengulang IF104: dua percobaan, nilai terbaik lulus.
        $if104 = collect(Transcript::for($this->user('mahasiswa02'))['transcript'])->firstWhere('courseCode', 'IF104');
        $this->assertNotNull($if104);
        $this->assertSame(2, $if104['attempts']);
        $this->assertTrue($if104['passed']);

        // mahasiswa08 (SI) punya dua semester.
        $this->assertCount(2, Transcript::for($this->user('mahasiswa08'))['semesters']);
        // mahasiswa05 (angkatan baru) belum punya nilai.
        $this->assertNull(Transcript::for($this->user('mahasiswa05'))['gpa']);
    }

    public function test_jadwal_kelas_periode_aktif_satu_slot_dan_tidak_bentrok(): void
    {
        $rows = DB::table('class_schedules as s')->join('class_offerings as c', 'c.id', '=', 's.class_id')
            ->where('c.period_id', $this->periodeAktif()->id)
            ->get(['s.class_id', 's.day', 's.start_minute', 's.end_minute', 's.room_id', 'c.lecturer_id']);
        $this->assertNotEmpty($rows);

        // Satu hari per mata kuliah: satu slot mingguan per kelas.
        foreach ($rows->groupBy('class_id') as $slots) {
            $this->assertCount(1, $slots);
        }

        $bentrok = fn ($a, $b) => $a->day === $b->day && $a->start_minute < $b->end_minute && $b->start_minute < $a->end_minute;
        $list = $rows->values();
        for ($i = 0; $i < $list->count(); $i++) {
            for ($j = $i + 1; $j < $list->count(); $j++) {
                if ($bentrok($list[$i], $list[$j])) {
                    $this->assertNotSame($list[$i]->room_id, $list[$j]->room_id, 'dua kelas bentrok di ruang yang sama');
                    $this->assertNotSame($list[$i]->lecturer_id, $list[$j]->lecturer_id, 'satu dosen bentrok di dua kelas');
                }
            }
        }
    }

    public function test_cakupan_prodi_staf_prodi_pada_data_demo(): void
    {
        $ids = fn (string $username) => (function () use ($username) {
            $this->app['auth']->forgetGuards();
            Sanctum::actingAs($this->user($username));

            return collect($this->getJson('/api/v1/students?perPage=100')->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
        })();

        $si = collect(['mahasiswa07', 'mahasiswa08'])->map(fn ($u) => $this->user($u)->id)->sort()->values()->all();
        $this->assertSame($si, $ids('stafprodi.si'), 'Staf Prodi SI hanya melihat mahasiswa SI');

        $ti = $ids('stafprodi');
        foreach ($si as $id) {
            $this->assertNotContains($id, $ti, 'Staf Prodi TI tidak boleh melihat mahasiswa SI');
        }
        foreach (range(1, 6) as $n) {
            $this->assertContains($this->user(sprintf('mahasiswa%02d', $n))->id, $ti);
        }
    }

    public function test_riwayat_krs_demo_cocok_dengan_nilai_dan_bisa_dibuka(): void
    {
        $m01 = $this->user('mahasiswa01');
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($m01);
        $res = $this->getJson('/api/v1/krs/mine/semesters')->assertOk()->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.periodLabel', '2026/2027 ganjil')->assertJsonPath('data.0.status', Krs::DRAF)
            ->assertJsonPath('data.1.periodLabel', '2025/2026 genap')->assertJsonPath('data.1.status', Krs::DISETUJUI)
            ->assertJsonPath('data.4.periodLabel', '2024/2025 ganjil');

        $diKrs = collect($res->json('data'))->slice(1)->flatMap(fn ($s) => array_column($s['classes'], 'classId'))->sort()->values()->all();
        $bernilai = DB::table('class_grades')->where('student_id', $m01->id)->pluck('class_id')->sort()->values()->all();
        $this->assertSame($bernilai, $diKrs);
        foreach ($res->json('data') as $s) {
            $this->assertLessThanOrEqual(24, $s['totalCredits']);
        }
    }
}
