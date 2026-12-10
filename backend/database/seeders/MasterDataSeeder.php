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

/** Data contoh master data untuk pengembangan lokal (dummy). */
class MasterDataSeeder extends Seeder
{
    public function run(): void
    {
        $period = AcademicPeriod::create([
            'academic_year' => '2026/2027',
            'semester' => 'ganjil',
            'status' => 'aktif',
            'krs_open_at' => '2026-12-01 00:00:00',
            'krs_close_at' => '2026-12-15 23:59:00',
            'class_start_at' => '2027-01-04 00:00:00',
            'class_end_at' => '2027-04-30 00:00:00',
        ]);

        $ti = StudyProgram::where('code', 'TI')->first();

        $algo = Course::create(['code' => 'IF101', 'name' => 'Algoritma dan Pemrograman', 'credits' => 3, 'study_program_id' => $ti?->id]);
        $struktur = Course::create(['code' => 'IF102', 'name' => 'Struktur Data', 'credits' => 3, 'study_program_id' => $ti?->id]);
        $struktur->prerequisites()->sync([$algo->id]);
        $basisData = Course::create(['code' => 'IF201', 'name' => 'Basis Data', 'credits' => 3, 'study_program_id' => $ti?->id]);
        // Mata kuliah umum (tanpa prodi): dipakai lintas prodi.
        $pancasila = Course::create(['code' => 'UM101', 'name' => 'Pancasila', 'credits' => 2]);

        if ($ti) {
            $kurikulum = Curriculum::create(['study_program_id' => $ti->id, 'name' => 'Kurikulum TI 2026', 'year' => 2026, 'status' => 'aktif']);
            $kurikulum->courses()->sync([
                $algo->id => ['semester' => 1, 'type' => 'wajib'],
                $pancasila->id => ['semester' => 1, 'type' => 'wajib'],
                $struktur->id => ['semester' => 2, 'type' => 'wajib'],
                $basisData->id => ['semester' => 3, 'type' => 'wajib'],
            ]);
        }

        Room::create(['code' => 'R101', 'name' => 'Ruang Kuliah 101', 'capacity' => 40]);
        Room::create(['code' => 'R102', 'name' => 'Ruang Kuliah 102', 'capacity' => 40]);
        Room::create(['code' => 'LAB1', 'name' => 'Laboratorium Komputer 1', 'capacity' => 30]);

        $dosen = User::where('username', 'dosen01')->first();
        $mahasiswa = User::where('username', 'mahasiswa01')->first();

        // Untuk mencoba KRS dua tahap di lokal: dosen01 Dosen PA mahasiswa01, dosen02 Kaprodi TI (BR-16: dua dosen berbeda).
        if ($ti && $dosen && $mahasiswa) {
            $kaprodi = User::create([
                'study_program_id' => $ti->id, 'username' => 'dosen02', 'name' => 'Dosen Contoh 2 (Kaprodi TI)',
                'email' => 'dosen02@contoh.ac.id', 'password' => 'password', 'role' => Role::Dosen, 'status' => 'aktif',
            ]);
            $ti->forceFill(['head_id' => $kaprodi->id])->save();
            AdvisorAssignment::create(['student_id' => $mahasiswa->id, 'lecturer_id' => $dosen->id]);
        }

        if ($dosen) {
            $rooms = Room::orderBy('code')->get()->values();
            foreach ([$algo, $struktur, $basisData] as $i => $course) {
                $class = ClassOffering::create([
                    'course_id' => $course->id,
                    'period_id' => $period->id,
                    'lecturer_id' => $dosen->id,
                    'study_program_id' => $ti?->id ?? $dosen->study_program_id,
                    'name' => 'A',
                    'quota' => 30,
                ]);
                // Jadwal contoh: tiap kelas satu hari berbeda, jam 08.00-10.30, ruang bergantian (tidak bentrok).
                ClassSchedule::create(['class_id' => $class->id, 'day' => $i + 1, 'start_minute' => 480, 'end_minute' => 630, 'room_id' => $rooms[$i % $rooms->count()]->id]);
            }
        }
    }
}
