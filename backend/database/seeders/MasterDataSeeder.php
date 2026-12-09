<?php

namespace Database\Seeders;

use App\Models\AcademicPeriod;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Room;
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

        $algo = Course::create(['code' => 'IF101', 'name' => 'Algoritma dan Pemrograman', 'credits' => 3]);
        $struktur = Course::create(['code' => 'IF102', 'name' => 'Struktur Data', 'credits' => 3]);
        $struktur->prerequisites()->sync([$algo->id]);
        $basisData = Course::create(['code' => 'IF201', 'name' => 'Basis Data', 'credits' => 3]);

        Room::create(['code' => 'R101', 'name' => 'Ruang Kuliah 101', 'capacity' => 40]);
        Room::create(['code' => 'R102', 'name' => 'Ruang Kuliah 102', 'capacity' => 40]);
        Room::create(['code' => 'LAB1', 'name' => 'Laboratorium Komputer 1', 'capacity' => 30]);

        $dosen = User::where('username', 'dosen01')->first();

        if ($dosen) {
            foreach ([$algo, $struktur, $basisData] as $course) {
                ClassOffering::create([
                    'course_id' => $course->id,
                    'period_id' => $period->id,
                    'lecturer_id' => $dosen->id,
                    'name' => 'A',
                    'quota' => 40,
                ]);
            }
        }
    }
}
