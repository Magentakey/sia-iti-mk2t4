<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\Announcement;
use App\Models\BillingRate;
use App\Models\ClassGrade;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\Krs;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\MeetingPlanner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Isi demo versi 2 untuk Teknik Informatika. Dipanggil SkDosenSeeder. */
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

        $rooms = Room::orderBy('code')->pluck('id')->all();
        foreach (AcademicPeriod::whereIn('academic_year', ['2025/2026', '2026/2027'])->get() as $period) {
            $classes = ClassOffering::where('period_id', $period->id)->where('study_program_id', $ti->id)->orderBy('id')->get();
            // Satu slot per kelas (Senin-Jumat), sehingga tidak ada bentrok antar kelas TI.
            foreach ($classes as $i => $class) {
                $start = [480, 600, 780, 900, 1020, 1140][intdiv($i, 5) % 6];
                ClassSchedule::firstOrCreate(['class_id' => $class->id], ['day' => $i % 5 + 1, 'start_minute' => $start, 'end_minute' => $start + 100, 'room_id' => $rooms[intdiv($i, 30) % count($rooms)]]);
                MeetingPlanner::sync($class);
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
            BillingRate::firstOrCreate(['study_program_id' => $ti->id, 'period_id' => $period->id, 'name' => 'SPP'], ['amount' => 4500000]);
        }

        $author = User::where('username', 'stafakademik')->firstOrFail();
        foreach (['Pengisian KRS Ganjil dibuka' => 'Ajukan KRS sebelum 3 Januari 2027.', 'Perkuliahan mulai 4 Januari' => 'Cek jadwal dan ruang di menu Jadwal.'] as $title => $body) {
            Announcement::firstOrCreate(['title' => $title], ['body' => $body, 'author_id' => $author->id]);
        }
    }
}
