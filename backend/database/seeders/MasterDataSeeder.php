<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/** Data contoh master data untuk pengembangan lokal (dummy). */
class MasterDataSeeder extends Seeder
{
    public function run(): void
    {
        // Idempoten: aman dijalankan ulang. Jendela KRS dibuat lebar agar demo bisa dicoba kapan saja.
        // Jam jendela KRS ditulis dalam jam kampus (WIB) lalu disimpan sebagai UTC; kuliah hanya memakai tanggal.
        $campus = fn (string $at) => Carbon::parse($at, config('academic.timezone'))->utc();
        $period = AcademicPeriod::updateOrCreate(['academic_year' => '2026/2027', 'semester' => 'ganjil'], [
            'status' => 'aktif',
            'krs_open_at' => $campus('2026-12-01 00:00:00'),
            'krs_close_at' => $campus('2027-01-03 23:59:00'),
            'krs_change_open_at' => $campus('2027-01-04 00:00:00'),
            'krs_change_close_at' => $campus('2027-01-17 23:59:00'),
            'class_start_at' => '2027-01-04 00:00:00',
            'class_end_at' => '2027-04-30 00:00:00',
        ]);

        $ti = StudyProgram::where('code', 'TI')->first();

        $algo = Course::firstOrCreate(['code' => 'IF101'], ['name' => 'Algoritma dan Pemrograman', 'credits' => 3, 'study_program_id' => $ti?->id]);
        $struktur = Course::firstOrCreate(['code' => 'IF102'], ['name' => 'Struktur Data', 'credits' => 3, 'study_program_id' => $ti?->id]);
        $struktur->prerequisites()->sync([$algo->id]);
        $basisData = Course::firstOrCreate(['code' => 'IF201'], ['name' => 'Basis Data', 'credits' => 3, 'study_program_id' => $ti?->id]);
        // Mata kuliah umum (tanpa prodi): dipakai lintas prodi.
        $pancasila = Course::firstOrCreate(['code' => 'UM101'], ['name' => 'Pancasila', 'credits' => 2]);

        if ($ti) {
            $kurikulum = Curriculum::firstOrCreate(['study_program_id' => $ti->id, 'name' => 'Kurikulum TI 2026'], ['year' => 2026, 'status' => 'aktif']);
            $kurikulum->courses()->syncWithoutDetaching([
                $algo->id => ['semester' => 1, 'type' => 'wajib'],
                $pancasila->id => ['semester' => 1, 'type' => 'wajib'],
                $struktur->id => ['semester' => 2, 'type' => 'wajib'],
                $basisData->id => ['semester' => 3, 'type' => 'wajib'],
            ]);
        }

        Room::firstOrCreate(['code' => 'R101'], ['name' => 'Ruang Kuliah 101', 'capacity' => 40]);
        Room::firstOrCreate(['code' => 'R102'], ['name' => 'Ruang Kuliah 102', 'capacity' => 40]);
        Room::firstOrCreate(['code' => 'LAB1'], ['name' => 'Laboratorium Komputer 1', 'capacity' => 30, 'type' => 'lab']);

        $dosen = User::where('username', 'dosen01')->first();
        $mahasiswa = User::where('username', 'mahasiswa01')->first();

        // Untuk mencoba KRS dua tahap di lokal: dosen01 Dosen PA mahasiswa01, dosen02 Kaprodi TI (BR-16: dua dosen berbeda).
        if ($ti && $dosen && $mahasiswa) {
            $kaprodi = User::firstOrCreate(['username' => 'dosen02'], [
                'study_program_id' => $ti->id, 'name' => 'Dosen Contoh 2 (Kaprodi TI)',
                'email' => 'dosen02@contoh.ac.id', 'password' => 'password', 'role' => Role::Dosen, 'status' => 'aktif',
            ]);
            $ti->forceFill(['head_id' => $kaprodi->id])->save();
            if (! AdvisorAssignment::where('student_id', $mahasiswa->id)->whereNull('ended_at')->exists()) {
                AdvisorAssignment::create(['student_id' => $mahasiswa->id, 'lecturer_id' => $dosen->id]);
            }
        }

        if ($dosen) {
            $rooms = Room::orderBy('code')->get()->values();
            foreach ([$algo, $struktur, $basisData] as $i => $course) {
                $class = ClassOffering::firstOrCreate(
                    ['course_id' => $course->id, 'period_id' => $period->id, 'name' => 'A'],
                    ['lecturer_id' => $dosen->id, 'study_program_id' => $ti?->id ?? $dosen->study_program_id, 'quota' => 30],
                );
                // Jadwal contoh: tiap kelas satu hari berbeda, jam 08.00-10.30, ruang bergantian (tidak bentrok).
                if (! ClassSchedule::where('class_id', $class->id)->exists()) {
                    ClassSchedule::create(['class_id' => $class->id, 'day' => $i + 1, 'start_minute' => 480, 'end_minute' => 630, 'room_id' => $rooms[$i % $rooms->count()]->id]);
                }
            }
        }
    }
}
