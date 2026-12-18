<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\AcademicEvent;
use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\BillingRate;
use App\Models\BillingWaiver;
use App\Models\ClassGrade;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\GradeComponent;
use App\Models\GradeScore;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Krs;
use App\Models\Payment;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\GradeScale;
use App\Support\HolidaySync;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Data demo lengkap untuk uji manual di browser (dummy, hanya lingkungan lokal, aman dijalankan ulang).
 * Semua akun berkata sandi "password". Ringkasan skenario ada di docs/demo-data.md.
 */
class DemoSeeder extends Seeder
{
    /** [kode, nama, sks, semester kurikulum, prasyarat[]] untuk Teknik Informatika. */
    private const TI_COURSES = [
        ['UM101', 'Pancasila', 2, 1, []],
        ['UM102', 'Bahasa Indonesia', 2, 1, []],
        ['IF101', 'Algoritma dan Pemrograman', 3, 1, []],
        ['IF103', 'Matematika Diskrit', 3, 1, []],
        ['IF102', 'Struktur Data', 3, 2, ['IF101']],
        ['IF104', 'Aljabar Linear', 3, 2, []],
        ['IF105', 'Arsitektur Komputer', 3, 2, []],
        ['IF201', 'Basis Data', 3, 3, []],
        ['IF202', 'Pemrograman Berorientasi Objek', 3, 3, ['IF101']],
        ['IF203', 'Jaringan Komputer', 3, 3, []],
        ['IF204', 'Sistem Operasi', 3, 4, []],
        ['IF206', 'Rekayasa Perangkat Lunak', 3, 4, ['IF202']],
        ['IF301', 'Pemrograman Web', 3, 5, ['IF201', 'IF202']],
        ['IF302', 'Kecerdasan Buatan', 3, 5, ['IF102']],
        ['IF303', 'Pemrograman Mobile', 3, 5, ['IF202']],
        ['IF304', 'Keamanan Informasi', 3, 6, []],
        ['IF305', 'Data Mining', 3, 6, ['IF201']],
        ['IF401', 'Proyek Teknologi Informasi', 3, 7, ['IF206']],
        ['IF499', 'Skripsi', 6, 8, ['IF401']],
    ];

    private const SI_COURSES = [
        ['SI101', 'Pengantar Sistem Informasi', 3, 1, []],
        ['SI102', 'Algoritma dan Logika', 3, 1, []],
        ['SI201', 'Basis Data Sistem Informasi', 3, 3, ['SI102']],
        ['SI301', 'Enterprise Resource Planning', 3, 5, ['SI201']],
    ];

    /** Sel jadwal [hari, menit mulai] yang tidak dipakai kelas dasar (Senin sampai Rabu 08.00). */
    private const CELLS = [
        [1, 660], [1, 780], [1, 900], [2, 660], [2, 780], [2, 900], [3, 660], [3, 780], [3, 900],
        [4, 480], [4, 660], [4, 780], [4, 900], [5, 480], [5, 660], [5, 780], [5, 900],
        [6, 480], [6, 660], [6, 780], [6, 900],
    ];

    private int $cell = 0;

    public function run(): void
    {
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $si = StudyProgram::where('code', 'SI')->firstOrFail();

        $people = $this->people($ti, $si);
        $courses = $this->courses($ti, $si);
        $rooms = $this->rooms();
        // Ruang milik prodi untuk mencoba peminjaman ruang antar prodi (tidak ikut dipakai jadwal demo).
        Room::firstOrCreate(['code' => 'LAB-TI'], ['name' => 'Lab Khusus TI', 'capacity' => 30, 'type' => 'lab', 'study_program_id' => $ti->id]);
        Room::firstOrCreate(['code' => 'LAB-SI'], ['name' => 'Lab Khusus SI', 'capacity' => 30, 'type' => 'lab', 'study_program_id' => $si->id]);
        $periods = $this->periods();
        $this->classes($ti, $si, $courses, $rooms, $periods, $people);
        $this->pastGrades($courses, $periods, $people);
        $this->krs($periods['aktif'], $people);
        $this->pastKrs($periods, $people);
        $this->billing($ti, $si, $periods['aktif'], $people);
        $this->events();
        $this->call(DemoGraduationSeeder::class);
    }

    // ---- Orang ----

    private function user(string $username, string $name, Role $role, ?StudyProgram $prodi, ?string $nim = null, ?int $entryYear = null): User
    {
        $user = User::firstOrCreate(['username' => $username], [
            'name' => $name, 'email' => $username.'@contoh.ac.id', 'password' => 'password', 'role' => $role, 'status' => 'aktif',
            'study_program_id' => $prodi?->id, 'identity_number' => $nim,
        ]);
        if ($entryYear !== null) {
            $user->forceFill(['entry_year' => $entryYear])->save();
        }

        return $user;
    }

    private function advise(User $student, User $lecturer): void
    {
        if (! AdvisorAssignment::where('student_id', $student->id)->whereNull('ended_at')->exists()) {
            AdvisorAssignment::create(['student_id' => $student->id, 'lecturer_id' => $lecturer->id]);
        }
    }

    /** @return array<string, User> */
    private function people(StudyProgram $ti, StudyProgram $si): array
    {
        $p = [];
        $p['dosen01'] = User::where('username', 'dosen01')->firstOrFail();
        $p['dosen02'] = $this->user('dosen02', 'Dosen Contoh 2 (Kaprodi TI)', Role::Dosen, $ti);
        $p['dosen03'] = $this->user('dosen03', 'Dosen Contoh 3', Role::Dosen, $ti);
        $p['dosen04'] = $this->user('dosen04', 'Dosen Contoh 4 (Kaprodi SI)', Role::Dosen, $si);
        $p['dosen05'] = $this->user('dosen05', 'Dosen Contoh 5', Role::Dosen, $si);
        $si->forceFill(['head_id' => $p['dosen04']->id])->save();
        $this->user('stafprodi.si', 'Staf Prodi SI', Role::StafProdi, $si);

        // Angkatan menentukan semester: 2023 = semester 7, 2024 = 5, 2025 = 3, 2026 = 1 pada periode 2026/2027 ganjil.
        $p['m01'] = $this->user('mahasiswa01', 'Mahasiswa Contoh 1', Role::Mahasiswa, $ti, '2024010001', 2024);
        $p['m02'] = $this->user('mahasiswa02', 'Mahasiswa Contoh 2', Role::Mahasiswa, $ti, '2024010002', 2024);
        $p['m03'] = $this->user('mahasiswa03', 'Mahasiswa Contoh 3', Role::Mahasiswa, $ti, '2025010003', 2025);
        $p['m04'] = $this->user('mahasiswa04', 'Mahasiswa Contoh 4', Role::Mahasiswa, $ti, '2023010004', 2023);
        $p['m05'] = $this->user('mahasiswa05', 'Mahasiswa Contoh 5', Role::Mahasiswa, $ti, '2026010005', 2026);
        $p['m06'] = $this->user('mahasiswa06', 'Mahasiswa Contoh 6', Role::Mahasiswa, $ti, '2025010006', 2025);
        $p['m07'] = $this->user('mahasiswa07', 'Mahasiswa Contoh 7 (SI)', Role::Mahasiswa, $si, '2025020007', 2025);
        $p['m08'] = $this->user('mahasiswa08', 'Mahasiswa Contoh 8 (SI)', Role::Mahasiswa, $si, '2024020008', 2024);

        foreach (['m01', 'm02', 'm03', 'm04'] as $k) {
            $this->advise($p[$k], $p['dosen01']);
        }
        foreach (['m05', 'm06'] as $k) {
            $this->advise($p[$k], $p['dosen03']);
        }
        foreach (['m07', 'm08'] as $k) {
            $this->advise($p[$k], $p['dosen05']);
        }

        return $p;
    }

    // ---- Master ----

    /** @return array<string, Course> */
    private function courses(StudyProgram $ti, StudyProgram $si): array
    {
        $all = [];
        foreach ([[$ti, self::TI_COURSES, 'Kurikulum TI 2026'], [$si, self::SI_COURSES, 'Kurikulum SI 2026']] as [$prodi, $rows, $kurName]) {
            $kur = Curriculum::firstOrCreate(['study_program_id' => $prodi->id, 'name' => $kurName], ['year' => 2026, 'status' => 'aktif']);
            foreach ($rows as [$code, $name, $sks, $sem]) {
                $mk = Course::firstOrCreate(['code' => $code], ['name' => $name, 'credits' => $sks, 'study_program_id' => $prodi->id]);
                $kur->courses()->syncWithoutDetaching([$mk->id => ['semester' => $sem, 'type' => 'wajib']]);
                $all[$code] = $mk;
            }
        }
        foreach (array_merge(self::TI_COURSES, self::SI_COURSES) as [$code, , , , $reqs]) {
            if ($reqs !== []) {
                $all[$code]->prerequisites()->syncWithoutDetaching(array_map(fn ($r) => $all[$r]->id, $reqs));
            }
        }
        $all['UM101'] = Course::where('code', 'UM101')->first() ?? $all['UM101'];

        return $all;
    }

    /** @return array<int, Room> */
    private function rooms(): array
    {
        $rooms = [];
        foreach ([['R101', 'Ruang Kuliah 101', 40], ['R102', 'Ruang Kuliah 102', 40], ['LAB1', 'Laboratorium Komputer 1', 30], ['LAB2', 'Laboratorium Komputer 2', 30]] as [$c, $n, $cap]) {
            $rooms[] = Room::firstOrCreate(['code' => $c], ['name' => $n, 'capacity' => $cap]);
        }

        return $rooms;
    }

    /** @return array<string, AcademicPeriod> */
    private function periods(): array
    {
        $mk = fn (string $year, string $sem, string $status, array $extra = []) => AcademicPeriod::updateOrCreate(['academic_year' => $year, 'semester' => $sem], ['status' => $status] + $extra);

        return [
            'q1' => $mk('2023/2024', 'ganjil', 'selesai', ['class_start_at' => '2023-09-04', 'class_end_at' => '2023-12-22']),
            'q2' => $mk('2023/2024', 'genap', 'selesai', ['class_start_at' => '2024-02-05', 'class_end_at' => '2024-06-07']),
            'p1' => $mk('2024/2025', 'ganjil', 'selesai', ['class_start_at' => '2024-09-02', 'class_end_at' => '2024-12-20']),
            'p2' => $mk('2024/2025', 'genap', 'selesai', ['class_start_at' => '2025-02-03', 'class_end_at' => '2025-06-06']),
            'p3' => $mk('2025/2026', 'ganjil', 'selesai', ['class_start_at' => '2025-09-01', 'class_end_at' => '2025-12-19']),
            'p4' => $mk('2025/2026', 'genap', 'selesai', ['class_start_at' => '2026-02-02', 'class_end_at' => '2026-06-05']),
            'aktif' => AcademicPeriod::where('academic_year', '2026/2027')->where('semester', 'ganjil')->firstOrFail(),
        ];
    }

    // ---- Kelas ----

    private function offering(Course $mk, AcademicPeriod $period, StudyProgram $prodi, User $dosen, array $cells = [], array $rooms = [], string $name = 'A'): ClassOffering
    {
        $class = ClassOffering::firstOrCreate(
            ['course_id' => $mk->id, 'period_id' => $period->id, 'name' => $name],
            ['lecturer_id' => $dosen->id, 'study_program_id' => $prodi->id, 'quota' => 30],
        );
        if ($cells !== [] && ! ClassSchedule::where('class_id', $class->id)->exists()) {
            foreach ($cells as $i => [$day, $start]) {
                ClassSchedule::create(['class_id' => $class->id, 'day' => $day, 'start_minute' => $start, 'end_minute' => $start + 100, 'room_id' => $rooms[($this->cell + $i) % count($rooms)]->id]);
            }
        }

        return $class;
    }

    private function nextCell(): array
    {
        return self::CELLS[$this->cell++ % count(self::CELLS)];
    }

    private function classes(StudyProgram $ti, StudyProgram $si, array $c, array $rooms, array $periods, array $people): void
    {
        $tiLect = [$people['dosen01'], $people['dosen02'], $people['dosen03']];
        $siLect = [$people['dosen04'], $people['dosen05']];

        // Periode lalu: kelas tanpa jadwal (hanya untuk riwayat nilai). Angkatan 2024 dan 2023 menempuh semester 1 sampai 4 lebih dulu.
        $past = ['q1' => [1], 'q2' => [2], 'p1' => [1, 3], 'p2' => [2, 4], 'p3' => [3, 1, 5], 'p4' => [4, 2, 6]];
        foreach ($past as $key => $semesters) {
            foreach (self::TI_COURSES as $i => [$code, , , $sem]) {
                if (in_array($sem, $semesters, true)) {
                    $this->offering($c[$code], $periods[$key], $ti, $tiLect[$i % 3]);
                }
            }
        }
        foreach (['p1', 'p3'] as $key) {
            foreach (['SI101', 'SI102'] as $i => $code) {
                $this->offering($c[$code], $periods[$key], $si, $siLect[$i % 2]);
            }
        }
        $this->offering($c['SI201'], $periods['p3'], $si, $siLect[0]);

        // Periode aktif: semester ganjil ditambah satu mata kuliah semester 2 untuk uji prasyarat. Kelas dasar sudah ada dari MasterDataSeeder.
        $active = ['UM101', 'UM102', 'IF101', 'IF103', 'IF102', 'IF201', 'IF202', 'IF203', 'IF301', 'IF302', 'IF303', 'IF401'];
        foreach ($active as $i => $code) {
            $exists = ClassOffering::where('course_id', $c[$code]->id)->where('period_id', $periods['aktif']->id)->exists();
            $cells = [];
            if (! $exists) {
                // Satu mata kuliah satu hari per minggu: satu slot per kelas.
                $cells = [$this->nextCell()];
            }
            $this->offering($c[$code], $periods['aktif'], $ti, $tiLect[$i % 3], $cells, $rooms);
        }
        // Mata kuliah dengan banyak peminat punya kelas A dan B (jadwal dan dosen berbeda). Mahasiswa hanya boleh satu kelas per mata kuliah.
        foreach (['UM101', 'IF101', 'IF301', 'IF302'] as $i => $code) {
            $b = ClassOffering::where('course_id', $c[$code]->id)->where('period_id', $periods['aktif']->id)->where('name', 'B')->exists();
            $this->offering($c[$code], $periods['aktif'], $ti, $tiLect[($i + 1) % 3], $b ? [] : [$this->nextCell()], $rooms, 'B');
        }
        foreach (['SI101', 'SI102', 'SI201', 'SI301'] as $i => $code) {
            $exists = ClassOffering::where('course_id', $c[$code]->id)->where('period_id', $periods['aktif']->id)->exists();
            $this->offering($c[$code], $periods['aktif'], $si, $siLect[$i % 2], $exists ? [] : [$this->nextCell()], $rooms);
        }
    }

    // ---- Nilai periode lalu ----

    private function pastGrades(array $courses, array $periods, array $people): void
    {
        // [mahasiswa, periode, semester kurikulum yang ditempuh, skor dasar]. m02 gagal Aljabar Linear (E) untuk uji mengulang.
        $plan = [
            ['m01', 'p1', 1, 86], ['m01', 'p2', 2, 82], ['m01', 'p3', 3, 78], ['m01', 'p4', 4, 84],
            ['m02', 'p1', 1, 74], ['m02', 'p2', 2, 70], ['m02', 'p3', 3, 68], ['m02', 'p4', 4, 72],
            // Angkatan 2023: semester 1 sampai 6 pada 2023/2024 sampai 2025/2026 (sekarang semester 7).
            ['m04', 'q1', 1, 66], ['m04', 'q2', 2, 75], ['m04', 'p1', 3, 80], ['m04', 'p2', 4, 77], ['m04', 'p3', 5, 79], ['m04', 'p4', 6, 83],
            ['m08', 'p1', 1, 77], ['m08', 'p3', 3, 81],
            ['m03', 'p3', 1, 88], ['m03', 'p4', 2, 81],
            ['m06', 'p3', 1, 72], ['m06', 'p4', 2, 69],
            ['m07', 'p3', 1, 79],
        ];
        // Mengulang: m02 gagal IF104 (E) pada p2, mengulang dan lulus pada p4. IPK memakai nilai terbaik, IPS tetap memakai semua baris periode.
        $retakes = [['m02', 'p4', 'IF104', 72]];
        $courseSem = [];
        foreach (self::TI_COURSES as [$code, , , $sem]) {
            $courseSem[$code] = $sem;
        }
        foreach (self::SI_COURSES as [$code, , , $sem]) {
            $courseSem[$code] = $sem;
        }

        foreach ($plan as [$who, $pk, $sem, $base]) {
            $student = $people[$who];
            foreach ($courseSem as $code => $s) {
                $isSi = str_starts_with($code, 'SI');
                if ($s !== $sem || $isSi !== ($student->study_program_id === StudyProgram::where('code', 'SI')->value('id'))) {
                    continue;
                }
                $class = ClassOffering::where('course_id', $courses[$code]->id)->where('period_id', $periods[$pk]->id)->first();
                if ($class === null) {
                    continue;
                }
                $score = $who === 'm02' && $code === 'IF104' ? 30 : min(100, $base + (crc32($code.$who) % 9) - 4);
                $this->grade($class, $student, $score, $people['dosen01']);
            }
        }
        foreach ($retakes as [$who, $pk, $code, $score]) {
            $class = ClassOffering::where('course_id', $courses[$code]->id)->where('period_id', $periods[$pk]->id)->firstOrFail();
            $this->grade($class, $people[$who], $score, $people['dosen01']);
        }
    }

    /** Komponen UTS 30, UAS 40, Tugas 30 dan nilai akhir terkunci (nilai terkunci dihitung seperti server). */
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

    // ---- KRS periode aktif ----

    private function krs(AcademicPeriod $period, array $people): void
    {
        $classOf = fn (string $code) => ClassOffering::whereHas('course', fn ($q) => $q->where('code', $code))->where('period_id', $period->id)->where('name', 'A')->firstOrFail();
        $make = function (string $who, string $status, array $codes, array $extra = []) use ($period, $people, $classOf) {
            $krs = Krs::firstOrCreate(['student_id' => $people[$who]->id, 'period_id' => $period->id], ['status' => $status] + $extra);
            if ($krs->wasRecentlyCreated) {
                $krs->classes()->sync(array_map(fn ($c) => $classOf($c)->id, $codes));
            }
        };

        // m01 draf (3 kelas tersimpan, belum diajukan); m02 menunggu Dosen PA; m03 menunggu Staf Prodi; m04 disetujui; m06 ditolak.
        $make('m01', Krs::DRAF, ['IF301', 'IF302', 'IF303']);
        $make('m02', Krs::DIAJUKAN, ['IF301', 'IF303'], ['submitted_at' => now()]);
        $make('m03', Krs::DISETUJUI_PA, ['IF201', 'IF202', 'IF203'], ['submitted_at' => now(), 'pa_decided_by' => $people['dosen01']->id, 'pa_decided_at' => now(), 'pa_note' => 'Sesuai rencana studi.']);
        $make('m04', Krs::DISETUJUI, ['IF401'], ['submitted_at' => now(), 'pa_decided_by' => $people['dosen01']->id, 'pa_decided_at' => now(),
            'head_decided_by' => User::where('username', 'stafprodi')->value('id'), 'head_decided_at' => now()]);
        $make('m06', Krs::DITOLAK, ['IF202', 'IF203'], ['submitted_at' => now(), 'pa_decided_by' => $people['dosen03']->id, 'pa_decided_at' => now(), 'pa_note' => 'Kurangi beban, ambil Basis Data dulu.']);

        // Kursi terpakai harus sama dengan jumlah KRS yang menahan kursi.
        DB::statement("UPDATE class_offerings c SET filled = (SELECT COUNT(*) FROM krs_items i JOIN krs k ON k.id = i.krs_id WHERE i.class_id = c.id AND k.status IN ('diajukan','disetujui_pa','disetujui')) WHERE c.period_id = ?", [$period->id]);
    }

    // ---- KRS periode lalu ----

    /** Setiap semester yang sudah bernilai punya KRS disetujui, supaya Riwayat KRS cocok dengan KHS. */
    private function pastKrs(array $periods, array $people): void
    {
        $byId = collect($periods)->except('aktif')->keyBy('id');
        $rows = DB::table('class_grades as g')->join('class_offerings as c', 'c.id', '=', 'g.class_id')
            ->whereIn('c.period_id', $byId->keys())->whereIn('g.student_id', collect($people)->pluck('id'))
            ->get(['g.student_id', 'g.class_id', 'c.period_id']);

        foreach ($rows->groupBy(fn ($r) => $r->student_id.'|'.$r->period_id) as $items) {
            $studentId = $items->first()->student_id;
            $at = Carbon::parse($byId[$items->first()->period_id]->class_start_at)->subWeeks(2);
            $advisorId = AdvisorAssignment::where('student_id', $studentId)->whereNull('ended_at')->value('lecturer_id');
            $headId = User::where('role', Role::StafProdi->value)->where('study_program_id', User::whereKey($studentId)->value('study_program_id'))->value('id');
            $krs = Krs::firstOrCreate(['student_id' => $studentId, 'period_id' => $items->first()->period_id], [
                'status' => Krs::DISETUJUI, 'submitted_at' => $at, 'pa_decided_by' => $advisorId, 'pa_decided_at' => $at,
                'head_decided_by' => $headId, 'head_decided_at' => $at,
            ]);
            if ($krs->wasRecentlyCreated) {
                $krs->classes()->sync($items->pluck('class_id')->all());
            }
        }

        DB::table('class_offerings')->whereIn('period_id', $byId->keys())->update(['filled' => DB::raw(
            '(SELECT COUNT(*) FROM krs_items i WHERE i.class_id = class_offerings.id)'
        )]);
    }

    // ---- Tagihan ----

    private function billing(StudyProgram $ti, StudyProgram $si, AcademicPeriod $period, array $people): void
    {
        $keu = User::where('username', 'stafkeuangan')->firstOrFail();
        foreach ([[$ti, 4500000, 750000], [$si, 4000000, 500000]] as [$prodi, $spp, $extra]) {
            BillingRate::firstOrCreate(['study_program_id' => $prodi->id, 'period_id' => $period->id, 'name' => 'SPP'], ['amount' => $spp]);
            BillingRate::firstOrCreate(['study_program_id' => $prodi->id, 'period_id' => $period->id, 'name' => 'Praktikum dan laboratorium'], ['amount' => $extra]);
        }

        $invoice = function (string $who, string $status, ?int $paid = null) use ($period, $people, $keu) {
            $student = $people[$who];
            $rates = BillingRate::where('study_program_id', $student->study_program_id)->where('period_id', $period->id)->orderBy('name')->get();
            $inv = Invoice::firstOrCreate(['student_id' => $student->id, 'period_id' => $period->id, 'status' => $status], [
                'total' => (int) $rates->sum('amount'), 'issued_at' => $status === 'draf' ? null : now(), 'issued_by' => $status === 'draf' ? null : $keu->id,
            ]);
            if ($inv->wasRecentlyCreated) {
                foreach ($rates as $r) {
                    InvoiceItem::create(['invoice_id' => $inv->id, 'name' => $r->name, 'amount' => $r->amount]);
                }
                if ($paid) {
                    Payment::create(['invoice_id' => $inv->id, 'kind' => 'bayar', 'amount' => $paid, 'paid_at' => now()->toDateString(), 'method' => 'transfer',
                        'reference' => 'DEMO-'.strtoupper($who).'-1', 'recorded_by' => $keu->id]);
                }
            }

            return $inv;
        };

        // m01 lunas dengan satu pembayaran yang dibalik lalu dicatat ulang; m02, m03, m04 lunas; m05 sebagian; m06 belum bayar tetapi berdispensasi;
        // m07 masih draf (belum terlihat mahasiswa); m08 terbit dan belum bayar.
        $m01 = $invoice('m01', 'terbit');
        if ($m01->wasRecentlyCreated) {
            $wrong = Payment::create(['invoice_id' => $m01->id, 'kind' => 'bayar', 'amount' => 5250000, 'paid_at' => now()->toDateString(), 'method' => 'tunai', 'reference' => 'DEMO-M01-SALAH', 'recorded_by' => $keu->id]);
            Payment::create(['invoice_id' => $m01->id, 'kind' => 'pembalikan', 'amount' => 5250000, 'paid_at' => now()->toDateString(), 'method' => 'tunai', 'reference' => 'BALIK-DEMO-M01-SALAH',
                'note' => 'Salah mahasiswa, dicatat ulang.', 'reverses_id' => $wrong->id, 'recorded_by' => $keu->id]);
            Payment::create(['invoice_id' => $m01->id, 'kind' => 'bayar', 'amount' => 5250000, 'paid_at' => now()->toDateString(), 'method' => 'transfer', 'reference' => 'DEMO-M01-2', 'recorded_by' => $keu->id]);
        }
        $invoice('m02', 'terbit', 5250000);
        $invoice('m03', 'terbit', 5250000);
        $invoice('m04', 'terbit', 5250000);
        $invoice('m05', 'terbit', 2000000);
        $invoice('m06', 'terbit');
        $invoice('m07', 'draf');
        $invoice('m08', 'terbit');
        BillingWaiver::firstOrCreate(['student_id' => $people['m06']->id, 'period_id' => $period->id], ['reason' => 'Menunggu pencairan beasiswa (data contoh).', 'granted_by' => $keu->id]);
    }

    // ---- Jadwal akademik ----

    private function events(): void
    {
        // Libur nasional dan cuti bersama resmi (SKB 3 Menteri) diisi otomatis, bukan contoh.
        HolidaySync::run();
        $by = User::where('username', 'stafakademik')->value('id');
        $rows = [
            ['Pembukaan KRS', 'kegiatan', '2026-12-01', '2026-12-01', 'Pengisian KRS periode 2026/2027 ganjil dibuka.'],
            ['Kuliah umum teknologi AI', 'seminar', '2027-01-20', '2027-01-20', 'Aula utama, terbuka untuk semua prodi.'],
            ['Seminar Nasional Teknologi Informasi', 'seminar', '2027-02-12', '2027-02-13', null],
            ['Dies Natalis kampus', 'kegiatan', '2027-02-20', '2027-02-20', null],
            ['Ujian Tengah Semester', 'ujian', '2027-03-01', '2027-03-05', null],
            ['Cuti akademik mahasiswa (contoh)', 'cuti_akademik', '2027-03-22', '2027-03-26', 'Pengajuan cuti akademik; jadwal pembelajaran tidak otomatis berubah.'],
            ['Ujian Akhir Semester', 'ujian', '2027-04-19', '2027-04-30', null],
        ];
        foreach ($rows as [$title, $kind, $start, $end, $desc]) {
            AcademicEvent::firstOrCreate(['title' => $title, 'start_date' => $start], ['kind' => $kind, 'end_date' => $end, 'description' => $desc, 'created_by' => $by]);
        }
    }
}
