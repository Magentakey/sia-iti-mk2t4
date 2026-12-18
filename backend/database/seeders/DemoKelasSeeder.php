<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AssignmentSubmission;
use App\Models\AssignmentSubmissionLog;
use App\Models\ClassAssignment;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\MeetingPlanner;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Meramaikan setiap kelas periode aktif (dummy, aman dijalankan ulang, tanpa tes):
 *  - paling sedikit 6 peserta per kelas (akun mhsklsti01-12 dan mhsklssi01-12, sandi "password", KRS disetujui);
 *  - 10 tugas per kelas yang tersebar di pertemuan 1 sampai 15, dengan bobot 0-10 (dua tugas terakhir berbobot 0);
 *  - kiriman tugas dengan enam kondisi peserta: rajin, sering telat, setengah-setengah, tidak pernah kirim,
 *    kirim belum dinilai, dan nilai campuran. Kiriman sengaja tidak penuh.
 *
 *   php artisan db:seed --class=DemoKelasSeeder     (setelah php artisan db:seed di lingkungan lokal)
 */
class DemoKelasSeeder extends Seeder
{
    public const PER_CLASS = 6;

    public const POOL = 12;

    /** Pertemuan tempat tiap tugas ditempel (dari 16 pertemuan). */
    private const MEETINGS = [1, 2, 3, 4, 6, 7, 9, 11, 13, 15];

    /** Bobot tugas (0-10). Dua tugas terakhir 0: tidak masuk nilai komponen tugas. */
    private const WEIGHTS = [3, 3, 4, 4, 5, 5, 6, 6, 0, 0];

    /** Tenggat relatif terhadap hari ini (hari). Negatif = sudah lewat. */
    private const DUE_DAYS = [-40, -33, -26, -19, -12, -6, -2, 3, 10, 24];

    private const TOPICS = ['Latihan dasar', 'Studi kasus', 'Ringkasan bacaan', 'Soal terstruktur', 'Praktikum mandiri', 'Analisis masalah', 'Presentasi singkat', 'Kuis rumah', 'Proyek kecil', 'Refleksi akhir'];

    private const FIRST = ['Ayu', 'Bayu', 'Cahya', 'Dimas', 'Elsa', 'Farhan', 'Gilang', 'Hilda', 'Ivan', 'Jihan', 'Kevin', 'Laras'];

    private const LAST = ['Ramadhan', 'Puspita', 'Kurniawan', 'Salsabila', 'Hakim', 'Maharani', 'Prasetyo', 'Zahra', 'Wibowo', 'Fauzi', 'Anjani', 'Mahendra'];

    /** @var array<string, list<User>> */
    private array $pools = [];

    public function run(): void
    {
        $period = AcademicPeriod::where('status', 'aktif')->first();
        if ($period === null || ! ClassOffering::where('period_id', $period->id)->exists()) {
            throw new RuntimeException('Data dasar belum ada. Jalankan dulu php artisan db:seed (lingkungan lokal) agar DemoSeeder terpasang.');
        }

        $classes = ClassOffering::with('course')->where('period_id', $period->id)->whereNotNull('lecturer_id')->orderBy('id')->get();
        foreach ($classes as $i => $class) {
            DB::transaction(function () use ($period, $class, $i) {
                $this->enroll($period, $class, $i);
                $this->assignments($class);
            });
        }
    }

    // ---- Peserta ----

    /** @return list<User> */
    private function pool(string $prodiId): array
    {
        if (isset($this->pools[$prodiId])) {
            return $this->pools[$prodiId];
        }
        $code = strtolower((string) StudyProgram::whereKey($prodiId)->value('code'));
        $out = [];
        for ($n = 1; $n <= self::POOL; $n++) {
            $username = sprintf('mhskls%s%02d', $code, $n);
            $user = User::firstOrCreate(['username' => $username], [
                'name' => self::FIRST[($n - 1) % 12].' '.self::LAST[($n * 5) % 12], 'email' => $username.'@contoh.ac.id', 'password' => 'password',
                'role' => Role::Mahasiswa, 'status' => 'aktif', 'study_program_id' => $prodiId,
                'identity_number' => sprintf('K24%s%03d', $code === 'ti' ? '11' : '12', $n),
            ]);
            $user->forceFill(['entry_year' => 2024])->save();
            $out[] = $user;
        }

        return $this->pools[$prodiId] = $out;
    }

    private function enroll(AcademicPeriod $period, ClassOffering $class, int $offset): void
    {
        $have = $this->participants($class);
        $prodiId = $class->study_program_id ?? StudyProgram::where('code', 'TI')->value('id');
        $pool = $this->pool($prodiId);
        $pa = User::where('username', 'dosen01')->value('id');
        $head = User::where('role', Role::StafProdi->value)->where('study_program_id', $prodiId)->value('id');

        for ($k = 0; count($have) < self::PER_CLASS && $k < self::POOL; $k++) {
            if (count($have) >= $class->quota) {
                break;
            }
            $s = $pool[($offset + $k) % self::POOL];
            if (in_array($s->id, $have, true)) {
                continue;
            }
            $krs = Krs::firstOrCreate(['student_id' => $s->id, 'period_id' => $period->id], [
                'status' => Krs::DISETUJUI, 'submitted_at' => now()->subDays(10), 'pa_decided_by' => $pa, 'pa_decided_at' => now()->subDays(9),
                'pa_note' => 'Sesuai rencana studi.', 'head_decided_by' => $head, 'head_decided_at' => now()->subDays(8),
            ]);
            if (! in_array($krs->status, Krs::HOLDING, true)) {
                continue;   // KRS milik akun ini sedang draf atau ditolak: jangan diubah
            }
            $krs->classes()->syncWithoutDetaching([$class->id]);
            $have[] = $s->id;
        }
    }

    /** @return list<string> id mahasiswa yang memegang KRS aktif di kelas ini, urut tetap */
    private function participants(ClassOffering $class): array
    {
        return DB::table('krs_items as i')->join('krs as k', 'k.id', '=', 'i.krs_id')->join('users as u', 'u.id', '=', 'k.student_id')
            ->where('i.class_id', $class->id)->whereIn('k.status', Krs::HOLDING)->orderBy('u.username')->pluck('k.student_id')->all();
    }

    // ---- Tugas dan kiriman ----

    private function assignments(ClassOffering $class): void
    {
        MeetingPlanner::sync($class);
        $meetings = ClassMeeting::where('class_id', $class->id)->orderBy('number')->pluck('id', 'number');
        if ($meetings->count() < 16) {
            return;
        }
        $students = User::whereIn('id', $this->participants($class))->orderBy('username')->get();
        $code = $class->course?->code;

        foreach (self::MEETINGS as $t => $number) {
            $due = now()->addDays(self::DUE_DAYS[$t])->setTimezone('Asia/Jakarta')->setTime(23, 59)->utc();
            $title = sprintf('Tugas P%d: %s (%s)', $number, self::TOPICS[$t], $code);
            $task = ClassAssignment::firstOrCreate(['class_id' => $class->id, 'title' => $title], [
                'meeting_id' => $meetings[$number], 'body' => 'Kerjakan sesuai petunjuk dosen dan kumpulkan sebelum tenggat. (Data demo)',
                'due_at' => $due, 'allow_late' => $t % 2 === 1, 'weight' => self::WEIGHTS[$t], 'created_by' => $class->lecturer_id,
            ]);
            if ($task->wasRecentlyCreated) {
                $at = $due->copy()->subDays(10)->min(now()->subDay());
                $task->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
            }
            foreach ($students as $p => $s) {
                if (! AssignmentSubmission::where('assignment_id', $task->id)->where('student_id', $s->id)->exists()) {
                    $this->submit($task, $s, $p % 6, $t);
                }
            }
        }
    }

    /**
     * Enam kondisi peserta (urutan di kelas modulo 6): 0 rajin, 1 sering telat, 2 setengah-setengah,
     * 3 tidak pernah kirim, 4 kirim tapi belum dinilai, 5 nilai campuran.
     */
    private function submit(ClassAssignment $task, User $s, int $profile, int $t): void
    {
        $due = $task->due_at;
        $closed = $due->lt(now());
        $at = null;       // waktu kirim
        $score = null;    // null = belum dinilai

        switch ($profile) {
            case 0:
                $at = $due->copy()->subDay()->subHours($t);
                $score = 82 + ($t * 3) % 17;
                break;
            case 1:
                if ($task->allow_late && $closed) {
                    $at = $due->copy()->addHours(20 + $t);
                    $score = 60 + ($t * 4) % 21;
                } elseif ($t % 3 === 0) {
                    $at = $due->copy()->subHours(2);
                    $score = 70;
                }
                break;
            case 2:
                if ($t % 2 === 0) {
                    $at = $due->copy()->subHours(5 + $t);
                    $score = 75 + $t;
                }
                break;
            case 3:
                return;
            case 4:
                $at = $due->copy()->subDay();
                break;
            case 5:
                if ($t % 4 !== 3) {
                    $at = $due->copy()->subHours(8);
                    $score = 40 + ($t * 7) % 36;
                }
                break;
        }
        if ($at === null) {
            return;
        }
        $at = $this->clamp($at);
        // Nilai hanya ada bila tenggat sudah lewat (dosen menilai setelah tugas ditutup) dan kiriman sudah ada.
        $gradedAt = $closed && $score !== null ? $this->clamp($at->copy()->addDays(2)) : null;
        $score = $gradedAt ? $score : null;

        AssignmentSubmission::unguarded(fn () => AssignmentSubmission::create([
            'assignment_id' => $task->id, 'student_id' => $s->id, 'body' => "Jawaban {$s->name} untuk {$task->title}.",
            'submitted_at' => $at, 'score' => $score, 'graded_at' => $gradedAt,
            'feedback' => $score === null ? null : ($score >= 80 ? 'Bagus, pertahankan.' : 'Perlu diperdalam pada bagian analisis.'),
            'created_at' => $at, 'updated_at' => $gradedAt ?? $at,
        ]));
        AssignmentSubmissionLog::unguarded(fn () => AssignmentSubmissionLog::create([
            'assignment_id' => $task->id, 'student_id' => $s->id, 'action' => 'kirim', 'late' => $at->gt($due),
            'entry' => "Jawaban {$s->name} untuk {$task->title}.", 'created_at' => $at,
        ]));
    }

    /** Waktu kirim tidak boleh di masa depan. */
    private function clamp(CarbonInterface $at): CarbonInterface
    {
        return $at->gt(now()) ? now()->subHour() : $at;
    }
}
