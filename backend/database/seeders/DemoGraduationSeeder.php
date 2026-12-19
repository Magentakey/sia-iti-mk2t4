<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Http\Controllers\GraduationController;
use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\BillingRate;
use App\Models\ClassGrade;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\FinalProject;
use App\Models\FinalProjectNote;
use App\Models\FinalProjectStaff;
use App\Models\GradeComponent;
use App\Models\GradeScore;
use App\Models\GraduationRequest;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Krs;
use App\Models\Payment;
use App\Models\SkkmKind;
use App\Models\SkkmRule;
use App\Models\StudentActivity;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\GradeScale;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data demo tugas akhir dan yudisium (dummy, hanya lingkungan lokal, aman dijalankan ulang). Dipanggil dari DemoSeeder.
 * Lima mahasiswa angkatan 2023 punya riwayat nilai yang cukup, supaya datanya lolos syarat yang dipakai aplikasi:
 * 100 SKS untuk proposal tugas akhir dan 144 SKS, IPK 2,00, poin aktivitas 10 untuk yudisium (config/graduation.php).
 * Skenario ada di docs/demo-data.md.
 */
class DemoGraduationSeeder extends Seeder
{
    /** SKS dari mata kuliah wajib semester 1 sampai 6 (sama dengan riwayat mahasiswa04). */
    private const REAL_CREDITS = 49;

    /** Mata kuliah pilihan pengisi riwayat: [periode, jumlah, SKS per mata kuliah]. Tiap semester genap 24 SKS bersama mata kuliah wajibnya. */
    private const FILLERS = [['q1', 2, 4], ['q1', 2, 3], ['q2', 5, 3], ['p1', 5, 3], ['p2', 6, 3], ['p3', 5, 3], ['p4', 6, 3]];

    /** Semester kurikulum yang ditempuh per periode lampau (angkatan 2023). */
    private const PLAN = ['q1' => 1, 'q2' => 2, 'p1' => 3, 'p2' => 4, 'p3' => 5, 'p4' => 6];

    public function run(): void
    {
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->skkmRules();
        $periods = $this->periods();
        $dosen = fn (string $u) => User::where('username', $u)->firstOrFail();
        $staff = User::where('username', 'stafprodi')->firstOrFail();
        $akademik = User::where('username', 'stafakademik')->firstOrFail();
        $keu = User::where('username', 'stafkeuangan')->firstOrFail();
        $fillers = $this->fillers($ti, $periods, $dosen('dosen01'));

        // [username, nama, target SKS lulus, skor dasar]
        $students = [
            'm09' => ['mahasiswa09', 'Mahasiswa Contoh 9 (siap yudisium)', 144, 84],
            'm10' => ['mahasiswa10', 'Mahasiswa Contoh 10 (sidang menunggu hasil)', 100, 78],
            'm11' => ['mahasiswa11', 'Mahasiswa Contoh 11 (proposal diajukan)', 100, 76],
            'm12' => ['mahasiswa12', 'Mahasiswa Contoh 12 (proposal disetujui)', 100, 80],
            'm13' => ['mahasiswa13', 'Mahasiswa Contoh 13 (yudisium diajukan)', 144, 82],
        ];
        $p = [];
        foreach ($students as $key => [$username, $name, $credits, $base]) {
            $n = (int) substr($username, -2);
            $p[$key] = $this->student($username, $name, $ti, sprintf('20230100%02d', $n), $dosen('dosen03'));
            $this->history($p[$key], $credits, $base, $periods, $fillers, $dosen('dosen01'));
            $this->paidInvoice($p[$key], $periods['aktif'], $keu, strtoupper($key));
        }

        // Tugas akhir. Pembimbing dosen01 dan dosen03 (TI), penguji dosen02 (Kaprodi TI) dan dosen05; penguji tidak boleh pembimbing yang sama.
        $this->finalProject($p['m09'], $staff, 'lulus', 'Sistem Rekomendasi Mata Kuliah Pilihan Berbasis Riwayat Nilai Mahasiswa', [
            'defense_at' => now()->subDays(14)->setTime(9, 0), 'defense_room' => 'R101', 'final_score' => 88, 'with_defense' => true,
        ]);
        $this->finalProject($p['m13'], $staff, 'lulus', 'Aplikasi Presensi Kuliah dengan Pemindaian Kode QR dan Rekap Otomatis', [
            'defense_at' => now()->subDays(10)->setTime(13, 0), 'defense_room' => 'R102', 'final_score' => 82, 'with_defense' => true,
        ]);
        $this->finalProject($p['m10'], $staff, 'sidang_terjadwal', 'Pengembangan Dashboard Pemantauan Kinerja Server Kampus Secara Waktu Nyata', [
            'defense_at' => now()->subDay()->setTime(9, 0), 'defense_room' => 'LAB1', 'with_defense' => true,
        ]);
        $this->finalProject($p['m11'], $staff, 'diajukan', 'Analisis Sentimen Ulasan Mahasiswa terhadap Layanan Akademik Menggunakan Naive Bayes', []);
        $this->finalProject($p['m12'], $staff, 'disetujui', 'Perancangan Sistem Peminjaman Ruang dan Laboratorium Berbasis Web', []);

        // Poin aktivitas (dihitung seperti server: dasar kategori x pengali tingkat). Dua aktivitas disetujui (30 + 10 = 40 poin), syarat 10.
        foreach (['m09', 'm13'] as $k) {
            $this->activity($p[$k], 'lomba_juara', 'Juara 2 Lomba Pemrograman Tingkat Nasional', 'nasional', 'Peserta', '2025-10-18', $akademik);
            $this->activity($p[$k], 'organisasi', 'Pengurus Himpunan Mahasiswa Teknik Informatika', 'kampus', 'Sekretaris', '2025-03-01', $akademik);
        }

        // Yudisium: m13 sudah mengajukan dan menunggu keputusan Staf Akademik; m09 memenuhi syarat dan belum mengajukan.
        if (! GraduationRequest::where('student_id', $p['m13']->id)->exists()) {
            GraduationRequest::create(['student_id' => $p['m13']->id, 'status' => 'diajukan', 'snapshot' => GraduationController::requirements($p['m13'])]);
        }
    }

    // ---- Orang ----

    private function student(string $username, string $name, StudyProgram $prodi, string $nim, User $advisor): User
    {
        $user = User::firstOrCreate(['username' => $username], [
            'name' => $name, 'email' => $username.'@contoh.ac.id', 'password' => 'password', 'role' => Role::Mahasiswa, 'status' => 'aktif',
            'study_program_id' => $prodi->id, 'identity_number' => $nim,
        ]);
        $user->forceFill(['entry_year' => 2023])->save();
        if (! AdvisorAssignment::where('student_id', $user->id)->whereNull('ended_at')->exists()) {
            AdvisorAssignment::create(['student_id' => $user->id, 'lecturer_id' => $advisor->id]);
        }

        return $user;
    }

    // ---- Riwayat nilai ----

    /** @return array<string, AcademicPeriod> */
    private function periods(): array
    {
        $by = fn (string $year, string $sem) => AcademicPeriod::where('academic_year', $year)->where('semester', $sem)->firstOrFail();

        return [
            'q1' => $by('2023/2024', 'ganjil'), 'q2' => $by('2023/2024', 'genap'), 'p1' => $by('2024/2025', 'ganjil'),
            'p2' => $by('2024/2025', 'genap'), 'p3' => $by('2025/2026', 'ganjil'), 'p4' => $by('2025/2026', 'genap'),
            'aktif' => $by('2026/2027', 'ganjil'),
        ];
    }

    /**
     * Mata kuliah pilihan pengisi (IFP01 dan seterusnya) beserta kelasnya di periode lampau.
     *
     * @return array<int, array{class: ClassOffering, period: string, credits: int}> urut dari periode paling awal
     */
    private function fillers(StudyProgram $ti, array $periods, User $dosen): array
    {
        $rows = [];
        $n = 0;
        foreach (self::FILLERS as [$key, $count, $credits]) {
            for ($i = 0; $i < $count; $i++) {
                $code = sprintf('IFP%02d', ++$n);
                $course = Course::firstOrCreate(['code' => $code], ['name' => sprintf('Mata Kuliah Pilihan %02d', $n), 'credits' => $credits, 'study_program_id' => $ti->id]);
                $class = ClassOffering::firstOrCreate(
                    ['course_id' => $course->id, 'period_id' => $periods[$key]->id, 'name' => 'A'],
                    ['lecturer_id' => $dosen->id, 'study_program_id' => $ti->id, 'quota' => 30],
                );
                $rows[] = ['class' => $class, 'period' => $key, 'credits' => $credits];
            }
        }

        return $rows;
    }

    /**
     * Nilai terkunci semester 1 sampai 6 seperti mahasiswa04 ditambah mata kuliah pilihan sampai SKS lulus mencapai target,
     * lalu KRS disetujui per periode supaya riwayat KRS cocok dengan nilainya.
     */
    private function history(User $student, int $targetCredits, int $base, array $periods, array $fillers, User $locker): void
    {
        $classes = [];
        // Mata kuliah wajib menurut kurikulum prodi (termasuk mata kuliah umum yang tidak terikat prodi).
        foreach (self::PLAN as $key => $semester) {
            $courseIds = DB::table('curriculum_courses as cc')->join('curricula as k', 'k.id', '=', 'cc.curriculum_id')
                ->where('k.study_program_id', $student->study_program_id)->where('cc.semester', $semester)->pluck('cc.course_id');
            foreach (ClassOffering::whereIn('course_id', $courseIds)->where('period_id', $periods[$key]->id)->where('name', 'A')->get() as $class) {
                $classes[$key][] = $class;
            }
        }

        $credits = self::REAL_CREDITS;
        foreach ($fillers as $f) {
            if ($credits >= $targetCredits) {
                break;
            }
            $classes[$f['period']][] = $f['class'];
            $credits += $f['credits'];
        }

        foreach ($classes as $key => $list) {
            foreach ($list as $class) {
                $score = min(100, $base + (crc32($class->course_id.$student->username) % 9) - 4);
                $this->grade($class, $student, $score, $locker);
            }
            $this->pastKrs($student, $periods[$key], collect($list)->pluck('id')->all());
        }
    }

    /** Komponen UTS 30, UAS 40, Tugas 30 dan nilai akhir terkunci (sama dengan DemoSeeder). */
    private function grade(ClassOffering $class, User $student, int $score, User $locker): void
    {
        $components = [];
        foreach ([['UTS', 30, 1], ['UAS', 40, 2], ['Tugas', 30, 3]] as [$name, $weight, $pos]) {
            $components[$name] = GradeComponent::firstOrCreate(['class_id' => $class->id, 'name' => $name], ['weight' => $weight, 'position' => $pos]);
        }
        $parts = [];
        foreach ($components as $name => $comp) {
            $value = max(0, min(100, $score + ($name === 'UTS' ? -3 : ($name === 'UAS' ? 2 : 1))));
            GradeScore::firstOrCreate(['component_id' => $comp->id, 'student_id' => $student->id], ['score' => $value]);
            $parts[] = ['score' => $value, 'weight' => $comp->weight];
        }
        $final = GradeScale::final($parts);
        [$letter, $points] = GradeScale::for($final);
        ClassGrade::firstOrCreate(['class_id' => $class->id, 'student_id' => $student->id], ['final_score' => $final, 'letter' => $letter, 'points' => $points]);
        if ($class->grades_locked_at === null) {
            $class->forceFill(['grades_locked_at' => now(), 'grades_locked_by' => $locker->id])->save();
        }
    }

    private function pastKrs(User $student, AcademicPeriod $period, array $classIds): void
    {
        $at = $period->class_start_at->copy()->subWeeks(2);
        $advisorId = AdvisorAssignment::where('student_id', $student->id)->whereNull('ended_at')->value('lecturer_id');
        $headId = User::where('role', Role::StafProdi->value)->where('study_program_id', $student->study_program_id)->value('id');
        $krs = Krs::firstOrCreate(['student_id' => $student->id, 'period_id' => $period->id], [
            'status' => Krs::DISETUJUI, 'submitted_at' => $at, 'pa_decided_by' => $advisorId, 'pa_decided_at' => $at,
            'head_decided_by' => $headId, 'head_decided_at' => $at,
        ]);
        if ($krs->wasRecentlyCreated) {
            $krs->classes()->sync($classIds);
            DB::table('class_offerings')->whereIn('id', $classIds)->update(['filled' => DB::raw('(SELECT COUNT(*) FROM krs_items i WHERE i.class_id = class_offerings.id)')]);
        }
    }

    // ---- Tagihan ----

    /** Tagihan periode aktif lunas, supaya status registrasi ulang Terdaftar dan syarat "tidak ada tagihan belum lunas" terpenuhi. */
    private function paidInvoice(User $student, AcademicPeriod $period, User $keu, string $tag): void
    {
        $rates = BillingRate::where('study_program_id', $student->study_program_id)->where('period_id', $period->id)->orderBy('name')->get();
        $invoice = Invoice::firstOrCreate(['student_id' => $student->id, 'period_id' => $period->id, 'status' => Invoice::TERBIT], [
            'total' => (int) $rates->sum('amount'), 'issued_at' => now(), 'issued_by' => $keu->id,
        ]);
        if ($invoice->wasRecentlyCreated) {
            foreach ($rates as $r) {
                InvoiceItem::create(['invoice_id' => $invoice->id, 'name' => $r->name, 'amount' => $r->amount]);
            }
            Payment::create(['invoice_id' => $invoice->id, 'kind' => 'bayar', 'amount' => $invoice->total, 'paid_at' => now()->toDateString(), 'method' => 'transfer',
                'reference' => "DEMO-$tag-1", 'recorded_by' => $keu->id]);
        }
    }

    // ---- Tugas akhir dan aktivitas ----

    /** @param array{defense_at?: mixed, defense_room?: string, final_score?: int, with_defense?: bool} $extra */
    private function finalProject(User $student, User $staff, string $status, string $title, array $extra): void
    {
        if (FinalProject::where('student_id', $student->id)->exists()) {
            return;
        }
        $abstract = 'Penelitian ini merancang dan membangun sistem sebagai bagian dari tugas akhir program studi Teknik Informatika. Data yang dipakai adalah data contoh (dummy) untuk keperluan demo aplikasi.';
        $values = ['student_id' => $student->id, 'title' => $title, 'abstract' => $abstract, 'status' => $status];
        if ($status !== 'diajukan') {
            $values += ['decided_by' => $staff->id, 'decided_at' => now()->subDays(60)];
        }
        if (isset($extra['defense_at'])) {
            $values += ['defense_at' => $extra['defense_at'], 'defense_room' => $extra['defense_room']];
        }
        if (isset($extra['final_score'])) {
            [$letter] = GradeScale::for((float) $extra['final_score']);
            $values += ['final_score' => $extra['final_score'], 'final_letter' => $letter, 'decided_at' => $extra['defense_at']];
        }
        $project = FinalProject::create($values);

        if ($status === 'diajukan') {
            return;
        }
        $team = ['pembimbing_1' => 'dosen01', 'pembimbing_2' => 'dosen03'];
        if (! empty($extra['with_defense'])) {
            $team += ['penguji_1' => 'dosen02', 'penguji_2' => 'dosen05'];
        }
        foreach ($team as $role => $username) {
            FinalProjectStaff::create(['project_id' => $project->id, 'lecturer_id' => User::where('username', $username)->value('id'), 'role' => $role]);
        }
        $notes = [
            [$student->id, 'Bab 1 dan 2 sudah saya kirim lewat email. Mohon arahan untuk rumusan masalah.', 40],
            [User::where('username', 'dosen01')->value('id'), 'Rumusan masalah masih terlalu luas, batasi pada satu proses bisnis. Lanjutkan ke bab 3.', 38],
            [User::where('username', 'dosen01')->value('id'), 'Metode sudah sesuai. Siapkan data uji sebelum bimbingan berikutnya.', 20],
        ];
        foreach ($notes as [$author, $body, $daysAgo]) {
            FinalProjectNote::create(['project_id' => $project->id, 'author_id' => $author, 'body' => $body, 'created_at' => now()->subDays($daysAgo)]);
        }
    }

    /** Aturan SKKM demo: default 10 supaya skenario yudisium (poin 11) tetap berlaku; angkatan 2026 lebih tinggi sebagai contoh. */
    private function skkmRules(): void
    {
        SkkmRule::firstOrCreate(['entry_year' => null, 'study_program_id' => null], ['min_points' => 10, 'note' => 'Aturan demo']);
        SkkmRule::firstOrCreate(['entry_year' => 2026, 'study_program_id' => null], ['min_points' => 20, 'note' => 'Contoh angkatan dengan minimal berbeda']);
    }

    private function activity(User $student, string $category, string $title, string $level, string $role, string $date, User $validator): void
    {
        $points = SkkmKind::pointsFor(SkkmKind::where('key', $category)->firstOrFail(), $level);
        StudentActivity::firstOrCreate(['student_id' => $student->id, 'title' => $title], [
            'category' => $category, 'level' => $level, 'role_name' => $role, 'activity_date' => $date, 'points' => $points,
            'status' => 'disetujui', 'decided_by' => $validator->id, 'decided_at' => now()->subDays(30),
        ]);
    }
}
