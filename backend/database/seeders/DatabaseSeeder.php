<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Idempoten: aman dijalankan ulang (php artisan db:seed) tanpa error duplikat.
        $ti = StudyProgram::firstOrCreate(['code' => 'TI'], ['name' => 'Teknik Informatika']);
        StudyProgram::firstOrCreate(['code' => 'SI'], ['name' => 'Sistem Informasi']);

        $accounts = [
            [Role::Admin, 'admin', 'Admin Sistem', null],
            [Role::StafAkademik, 'stafakademik', 'Staf Akademik', null],
            [Role::StafProdi, 'stafprodi', 'Staf Prodi TI', $ti->id],
            [Role::Pimpinan, 'pimpinan', 'Pimpinan', null],
            [Role::StafKeuangan, 'stafkeuangan', 'Staf Keuangan', null],
            [Role::Dekan, 'dekan', 'Dekan Fakultas', null],
            [Role::StafPka, 'stafpka', 'Staf PKA', null],
            [Role::Dosen, 'dosen01', 'Dosen Contoh 1', $ti->id],
            [Role::Mahasiswa, 'mahasiswa01', 'Mahasiswa Contoh 1', $ti->id],
        ];

        foreach ($accounts as [$role, $username, $name, $prodiId]) {
            User::firstOrCreate(['username' => $username], [
                'study_program_id' => $prodiId,
                'name' => $name,
                'email' => $username.'@contoh.ac.id',
                'password' => 'password',
                'role' => $role,
                'status' => 'aktif',
            ]);
        }

        // Data contoh (master data dan demo, termasuk data ramai) hanya untuk lingkungan lokal; tes membuat datanya sendiri.
        if (app()->environment('local')) {
            $this->call([MasterDataSeeder::class, DemoSeeder::class, DemoRamaiSeeder::class, DemoKelasSeeder::class, DemoAntreanSeeder::class]);
        }
    }
}
