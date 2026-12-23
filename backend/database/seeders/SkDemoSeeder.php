<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\Announcement;
use App\Models\BillingRate;
use App\Models\ClassAssignment;
use App\Models\ClassGrade;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\FinalProject;
use App\Models\Krs;
use App\Models\LetterRequest;
use App\Models\Room;
use App\Models\SkkmKind;
use App\Models\StudentActivity;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\MeetingPlanner;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Isi demo versi 2 untuk semua prodi. Dipanggil SkDosenSeeder. */
class SkDemoSeeder extends Seeder
{
    public function run(): void
    {
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $file = __DIR__.'/data/staf-demo.local.json';
        $names = is_file($file) ? json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) : [];
        $account = function (string $username, string $name, Role $role) use ($ti) {
            return User::firstOrCreate(['username' => $username], ['name' => $name, 'email' => $username.'@contoh.ac.id', 'password' => 'password', 'role' => $role, 'status' => 'aktif', 'study_program_id' => $ti->id]);
        };
        foreach (['stafprodi' => 'Staf Prodi TI 1', 'stafprodi02' => 'Staf Prodi TI 2'] as $username => $fallback) {
            $account($username, $fallback, Role::StafProdi)->update(['name' => $names[$username] ?? $fallback]);
        }

        $advisors = [1 => User::where('username', 'dosen01')->firstOrFail(), 0 => User::where('username', 'dosen02')->firstOrFail()];
        $students = [];
        foreach (range(1, 20) as $n) {
            $students[$n] = $account(sprintf('mahasiswa%02d', $n), "Mahasiswa Contoh {$n}", Role::Mahasiswa);
            if (! AdvisorAssignment::where('student_id', $students[$n]->id)->whereNull('ended_at')->exists()) {
                AdvisorAssignment::create(['student_id' => $students[$n]->id, 'lecturer_id' => $advisors[$n % 2]->id]);
            }
        }

        $this->term($ti, $students);
        $this->informationSystems();
        foreach (StudyProgram::where('code', '!=', 'TI')->orderBy('code')->get() as $program) {
            $this->otherProgram($program);
        }
        Model::unguarded(function () use ($students) {
            $this->records($students[1]->study_program_id, array_values($students));
        });
        $this->assignments($ti);

        $author = User::where('username', 'stafakademik')->firstOrFail();
        foreach (['Pengisian KRS Ganjil dibuka' => 'Ajukan KRS sebelum 3 Januari 2027.', 'Perkuliahan mulai 4 Januari' => 'Cek jadwal dan ruang di menu Jadwal.'] as $title => $body) {
            Announcement::firstOrCreate(['title' => $title], ['body' => $body, 'author_id' => $author->id]);
        }
        // Antrean SKKM, surat, konsultasi, forum, jadwal UTS/UAS, biodata, kegiatan pendukung, dan notifikasi.
        $this->call(DemoAntreanSeeder::class);
    }

    /** Jadwal, pertemuan, KRS, nilai, presensi, dan tarif satu prodi untuk dua periode. @param array<int, User> $students */
    private function term(StudyProgram $program, array $students): void
    {
        $rooms = Room::orderBy('code')->pluck('id')->all();
        foreach (AcademicPeriod::whereIn('academic_year', ['2025/2026', '2026/2027'])->get() as $period) {
            $classes = ClassOffering::where('period_id', $period->id)->where('study_program_id', $program->id)->orderBy('id')->get();
            // Satu slot per kelas (Senin-Jumat), sehingga tidak ada bentrok antar kelas TI.
            foreach ($classes as $i => $class) {
                $start = [480, 600, 780, 900, 1020, 1140][intdiv($i, 5) % 6];
                ClassSchedule::firstOrCreate(['class_id' => $class->id], ['day' => $i % 5 + 1, 'start_minute' => $start, 'end_minute' => $start + 100, 'room_id' => $rooms[intdiv($i, 30) % count($rooms)]]);
                MeetingPlanner::sync($class);
                // Periode yang sudah selesai tidak dibuatkan pertemuan oleh MeetingPlanner; isi 8 pertemuan contoh.
                if ($period->status !== 'aktif') {
                    foreach (range(1, 8) as $number) {
                        DB::table('class_meetings')->insertOrIgnore(['id' => (string) Str::ulid(), 'class_id' => $class->id, 'number' => $number, 'meeting_date' => $period->class_start_at->copy()->addWeeks($number - 1)->addDays($i % 5)->toDateString(), 'start_minute' => $start, 'end_minute' => $start + 100, 'closed_at' => $period->class_end_at, 'created_at' => now(), 'updated_at' => now()]);
                    }
                }
            }

            $done = $period->status !== 'aktif';
            foreach ($students as $n => $student) {
                // mahasiswa19 dan 20 belum punya KRS aktif, supaya alur pengisian bisa didemokan.
                if (! $done && $n > 18) {
                    continue;
                }
                $status = $done || $n <= 14 ? 'disetujui' : 'diajukan';
                $krs = Krs::firstOrCreate(['student_id' => $student->id, 'period_id' => $period->id], ['status' => $status]);
                $taken = $classes->take(5);
                foreach ($taken as $k => $class) {
                    DB::table('krs_items')->insertOrIgnore(['krs_id' => $krs->id, 'class_id' => $class->id]);
                    if (! $done) {
                        continue;
                    }
                    $final = 60 + ($n * 7 + $k * 11) % 36;
                    [$letter, $points] = $final >= 80 ? ['A', 4] : ($final >= 70 ? ['B', 3] : ['C', 2]);
                    ClassGrade::firstOrCreate(['class_id' => $class->id, 'student_id' => $student->id], ['final_score' => $final, 'letter' => $letter, 'points' => $points]);
                    foreach (DB::table('class_meetings')->where('class_id', $class->id)->pluck('id', 'number') as $number => $meetingId) {
                        DB::table('attendances')->insertOrIgnore(['id' => (string) Str::ulid(), 'meeting_id' => $meetingId, 'student_id' => $student->id, 'status' => ($n + $number) % 9 === 0 ? 'izin' : 'hadir', 'created_at' => now(), 'updated_at' => now()]);
                    }
                }
            }
            DB::table('class_offerings')->whereIn('id', $classes->pluck('id'))->update(['filled' => DB::raw('(select count(*) from krs_items where krs_items.class_id = class_offerings.id)')]);
            BillingRate::firstOrCreate(['study_program_id' => $program->id, 'period_id' => $period->id, 'name' => 'SPP'], ['amount' => 4500000]);
        }
    }

    /** Sistem Informasi tidak ada di SK, jadi mata kuliah, kurikulum, dan kelasnya data contoh. */
    private function informationSystems(): void
    {
        $si = StudyProgram::firstOrCreate(['code' => 'SI'], ['name' => 'Sistem Informasi']);
        $lecturer = User::firstOrCreate(['username' => 'dosensi'], ['name' => 'Dosen Sistem Informasi', 'email' => 'dosensi@contoh.ac.id', 'password' => 'password', 'role' => Role::Dosen, 'status' => 'aktif', 'study_program_id' => $si->id]);
        $curriculum = Curriculum::firstOrCreate(['study_program_id' => $si->id, 'name' => 'Kurikulum SI (contoh)'], ['year' => 2026, 'status' => 'aktif']);
        $names = [1 => ['Pengantar Sistem Informasi', 'Algoritma dan Pemrograman'], 2 => ['Basis Data', 'Proses Bisnis'], 3 => ['Analisis Sistem', 'Pemrograman Web'], 4 => ['Perancangan Sistem', 'Manajemen Basis Data'], 5 => ['Tata Kelola TI', 'Sistem Enterprise'], 6 => ['Audit Sistem Informasi', 'Manajemen Proyek SI']];
        $n = 0;
        foreach ($names as $semester => $courses) {
            $period = AcademicPeriod::where('semester', $semester % 2 ? 'ganjil' : 'genap')->whereIn('academic_year', ['2025/2026', '2026/2027'])->firstOrFail();
            foreach ($courses as $name) {
                $course = Course::firstOrCreate(['code' => sprintf('SI-%03d', ++$n)], ['name' => $name, 'credits' => 3, 'study_program_id' => $si->id]);
                $curriculum->courses()->syncWithoutDetaching([$course->id => ['semester' => $semester, 'type' => 'wajib']]);
                ClassOffering::firstOrCreate(['course_id' => $course->id, 'period_id' => $period->id, 'name' => 'A'], ['lecturer_id' => $lecturer->id, 'study_program_id' => $si->id, 'quota' => 40]);
            }
        }
    }

    /** Akun prodiXX, lima mahasiswa dengan Dosen PA, lalu data akademik dan layanannya. */
    private function otherProgram(StudyProgram $program): void
    {
        $code = $program->code;
        $account = fn (string $username, string $name, Role $role) => User::firstOrCreate(['username' => $username], ['name' => $name, 'email' => strtolower($username).'@contoh.ac.id', 'password' => 'password', 'role' => $role, 'status' => 'aktif', 'study_program_id' => $program->id]);
        $account("prodi{$code}", "Staf Prodi {$code}", Role::StafProdi);
        // Prodi tanpa kaprodi (mis. SI) mendapat akun kaprodiXX; Dosen PA tidak boleh seorang kaprodi (BR-16).
        if ($program->head_id === null) {
            $program->forceFill(['head_id' => $account("kaprodi{$code}", "Kaprodi {$code}", Role::Dosen)->id])->save();
        }
        $advisor = User::where('role', Role::Dosen->value)->where('study_program_id', $program->id)
            ->whereNotIn('id', StudyProgram::whereNotNull('head_id')->pluck('head_id'))->orderByDesc('username')->first()
            ?? $account("dosen{$code}", "Dosen PA {$code}", Role::Dosen);
        $students = [];
        foreach (range(1, 5) as $n) {
            $students[$n] = $account(sprintf('mhs%s%02d', strtolower($code), $n), "Mahasiswa {$code} {$n}", Role::Mahasiswa);
            if (! AdvisorAssignment::where('student_id', $students[$n]->id)->whereNull('ended_at')->exists()) {
                AdvisorAssignment::create(['student_id' => $students[$n]->id, 'lecturer_id' => $advisor->id]);
            }
        }
        $this->term($program, $students);
        Model::unguarded(fn () => $this->records($program->id, array_values($students)));
    }

    /** SKKM, surat, dan tugas akhir untuk tiga mahasiswa pertama. @param list<User> $students */
    private function records(string $programId, array $students): void
    {
        $staff = User::where('role', Role::StafProdi->value)->where('study_program_id', $programId)->firstOrFail();
        foreach (['diajukan', 'disetujui', 'diajukan'] as $i => $status) {
            $student = $students[$i];
            $kind = SkkmKind::where('key', 'seminar')->firstOrFail();
            StudentActivity::firstOrCreate(['student_id' => $student->id, 'title' => 'Seminar Keprofesian'], [
                'category' => 'seminar', 'level' => 'kampus', 'role_name' => 'Peserta', 'activity_date' => '2026-10-10', 'description' => 'Data demo.',
                'status' => $status, 'points' => $status === 'disetujui' ? SkkmKind::pointsFor($kind, 'kampus') : 0,
            ]);
            LetterRequest::firstOrCreate(['student_id' => $student->id, 'type' => 'aktif_kuliah', 'purpose' => 'Persyaratan beasiswa'], ['status' => 'diproses', 'copies' => 1]);
            FinalProject::firstOrCreate(['student_id' => $student->id], [
                'title' => 'Rancangan Sistem Pemantauan Kegiatan Prodi '.($i + 1), 'abstract' => 'Data contoh untuk keperluan demo aplikasi.',
                'status' => $status, 'decided_by' => $status === 'disetujui' ? $staff->id : null, 'decided_at' => $status === 'disetujui' ? now()->subDays(30) : null,
            ]);
        }
    }

    private function assignments(StudyProgram $ti): void
    {
        $period = AcademicPeriod::where('status', 'aktif')->firstOrFail();
        foreach (ClassOffering::where('period_id', $period->id)->where('study_program_id', $ti->id)->get() as $class) {
            ClassAssignment::firstOrCreate(['class_id' => $class->id, 'title' => 'Tugas 1'], ['body' => 'Rangkum materi pertemuan pertama. (Data demo)', 'due_at' => '2027-01-18 16:00:00', 'created_by' => $class->lecturer_id]);
        }
    }
}
