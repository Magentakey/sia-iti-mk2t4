<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Data contoh versi 2 (SEED_VERSION=2): mata kuliah dan kelas dari SK dosen pengampu Genap 2025/2026 (185) dan
 * Ganjil 2026/2027 (501). Nama dosen di repo disamarkan; nama asli hanya dibaca dari berkas lokal yang tidak di-commit
 * (data/sk-dosen-nama.local.json). Kelas tim hanya mencatat satu dosen (sistem menyimpan satu pengampu per kelas).
 */
class SkDosenSeeder extends Seeder
{
    private const PROGRAMS = [
        'TE' => 'Teknik Elektro', 'TM' => 'Teknik Mesin', 'TS' => 'Teknik Sipil', 'AR' => 'Arsitektur', 'TK' => 'Teknik Kimia',
        'TIN' => 'Teknik Industri', 'PWK' => 'Perencanaan Wilayah dan Kota', 'TIP' => 'Teknologi Industri Pertanian',
        'TI' => 'Teknik Informatika', 'MN' => 'Manajemen', 'PSPPI' => 'Program Profesi Insinyur',
    ];

    public function run(): void
    {
        if (Course::where('code', 'IF101')->exists()) {
            throw new RuntimeException('Database berisi data versi 1. Ganti versi dengan: php artisan migrate:fresh --seed');
        }

        DB::transaction(fn () => $this->seed());
    }

    private function seed(): void
    {
        $data = json_decode(file_get_contents(__DIR__.'/data/sk-dosen.json'), true, flags: JSON_THROW_ON_ERROR);
        $local = __DIR__.'/data/sk-dosen-nama.local.json';
        $names = is_file($local) ? json_decode(file_get_contents($local), true, flags: JSON_THROW_ON_ERROR) : [];

        $programs = [];
        foreach (self::PROGRAMS as $code => $name) {
            $programs[$code] = StudyProgram::firstOrCreate(['code' => $code], ['name' => $name]);
        }

        $periods = $this->periods();
        $courses = [];
        $curricula = [];
        $programsOf = [];
        foreach ($data['courses'] as $c) {
            $single = count($c['programs']) === 1 ? $programs[$c['programs'][0]]->id : null;
            $course = Course::firstOrCreate(['code' => $c['code']], ['name' => $c['name'], 'credits' => $c['credits'], 'study_program_id' => $single]);
            $courses[$c['code']] = $course;
            $programsOf[$c['code']] = $c['programs'];
            foreach ($c['programs'] as $p) {
                $curricula[$p][$course->id] = ['semester' => $c['semester'], 'type' => 'wajib'];
            }
        }
        foreach ($curricula as $p => $rows) {
            Curriculum::firstOrCreate(['study_program_id' => $programs[$p]->id, 'name' => "Kurikulum {$p} (SK)"], ['year' => 2026, 'status' => 'aktif'])
                ->courses()->syncWithoutDetaching($rows);
        }

        // dosen01 = pengampu dengan kelas Informatika terbanyak pada periode aktif, supaya akun demo langsung terisi.
        $load = [];
        foreach ($data['classes'] as $c) {
            if ($c['semester'] === 'ganjil') {
                foreach ($programsOf[$c['course']] as $p) {
                    $load[$p][$c['lecturer']] = ($load[$p][$c['lecturer']] ?? 0) + 1;
                }
            }
        }
        arsort($load['TI']);
        // Tiga dosen Informatika untuk demo, dikenali dari mata kuliahnya (nama asli tidak ada di repo).
        $byName = array_column(array_filter($data['courses'], fn ($c) => $c['programs'] === ['TI']), 'code', 'name');
        $teaches = fn (string $course) => collect($data['classes'])->firstWhere('course', $byName[$course])['lecturer'];
        $demo = [$teaches('Manajemen Proyek TI') => 'dosen01', $teaches('Ethical Hacking') => 'dosen02', $teaches('Penulisan Ilmiah') => 'kaprodi',
            $teaches('Computational Thinking') => 'dosen03', $teaches('Pemrograman Dasar') => 'dosen04', $teaches('Malware Analysis') => 'dosen05',
            $teaches('Proyek Teknologi Informasi') => 'dosen06', $teaches('Statistika') => 'dosen07', $teaches('Sistem Operasi') => 'dosen08'];
        $demoCode = array_search('dosen01', $demo, true);

        // Kaprodi prodi lain (akun kaprodiXX): pengampu terbanyak yang memang berprodi di situ.
        $home = [];
        foreach ($load as $p => $byLecturer) {
            foreach ($byLecturer as $code => $count) {
                if (! isset($home[$code]) || $count > $load[$home[$code]][$code]) {
                    $home[$code] = $p;
                }
            }
        }
        $heads = [];
        foreach ($load as $p => $byLecturer) {
            arsort($byLecturer);
            $own = array_filter($byLecturer, fn ($code) => $home[$code] === $p && ! isset($demo[$code]), ARRAY_FILTER_USE_KEY);
            if ($p !== 'TI' && $own !== []) {
                $heads[$p] = array_key_first($own);
                $demo[$heads[$p]] = "kaprodi{$p}";
            }
        }

        $lecturers = [];
        foreach (array_unique(array_column($data['classes'], 'lecturer')) as $code) {
            $number = (int) substr($code, 1);
            $username = $demo[$code] ?? sprintf('sk%03d', $number);
            $program = 'TI';
            $best = 0;
            foreach ($load as $p => $byLecturer) {
                if (($byLecturer[$code] ?? 0) > $best) {
                    [$program, $best] = [$p, $byLecturer[$code]];
                }
            }
            $lecturers[$code] = User::updateOrCreate(['username' => $username], [
                'name' => $names[$code] ?? sprintf('Dosen %02d', $number),
                'email' => $username.'@contoh.ac.id', 'role' => Role::Dosen, 'status' => 'aktif',
                'study_program_id' => $programs[$program]->id,
            ] + (User::where('username', $username)->exists() ? [] : ['password' => 'password']));
        }

        foreach ($heads as $p => $code) {
            $programs[$p]->forceFill(['head_id' => $lecturers[$code]->id])->save();
        }
        $programs['TI']->forceFill(['head_id' => $lecturers[array_search('kaprodi', $demo, true)]->id])->save();

        foreach ($data['classes'] as $c) {
            $of = $programsOf[$c['course']];
            $joint = count($of) > 1;
            $class = ClassOffering::firstOrCreate(
                ['course_id' => $courses[$c['course']]->id, 'period_id' => $periods[$c['semester']]->id, 'name' => $c['name']],
                ['lecturer_id' => $lecturers[$c['lecturer']]->id, 'study_program_id' => $joint ? null : $programs[$of[0]]->id, 'is_joint' => $joint, 'quota' => 40],
            );
            if ($joint) {
                $class->participantPrograms()->sync(array_map(fn ($p) => $programs[$p]->id, $of));
            }
        }

        Room::firstOrCreate(['code' => 'R101'], ['name' => 'Ruang Kuliah 101', 'capacity' => 40]);
        Room::firstOrCreate(['code' => 'R102'], ['name' => 'Ruang Kuliah 102', 'capacity' => 40]);
        Room::firstOrCreate(['code' => 'LAB1'], ['name' => 'Laboratorium Komputer 1', 'capacity' => 30, 'type' => 'lab']);

        $this->call(SkDemoSeeder::class);
    }

    /** @return array<string, AcademicPeriod> Jendela waktu sama dengan data versi 1 agar demo bisa dicoba. */
    private function periods(): array
    {
        $campus = fn (string $at) => Carbon::parse($at, config('academic.timezone'))->utc();

        return [
            'genap' => AcademicPeriod::updateOrCreate(['academic_year' => '2025/2026', 'semester' => 'genap'], [
                'status' => 'selesai', 'class_start_at' => '2026-03-02 00:00:00', 'class_end_at' => '2026-06-30 00:00:00',
            ]),
            'ganjil' => AcademicPeriod::updateOrCreate(['academic_year' => '2026/2027', 'semester' => 'ganjil'], [
                'status' => 'aktif',
                'krs_open_at' => $campus('2026-12-01 00:00:00'), 'krs_close_at' => $campus('2027-01-03 23:59:00'),
                'krs_change_open_at' => $campus('2027-01-04 00:00:00'), 'krs_change_close_at' => $campus('2027-01-17 23:59:00'),
                'class_start_at' => '2027-01-04 00:00:00', 'class_end_at' => '2027-04-30 00:00:00',
            ]),
        ];
    }
}
