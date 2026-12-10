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
        $ti = StudyProgram::create(['code' => 'TI', 'name' => 'Teknik Informatika']);
        StudyProgram::create(['code' => 'SI', 'name' => 'Sistem Informasi']);

        $accounts = [
            [Role::Admin, 'admin', 'Admin Sistem', null],
            [Role::StafAkademik, 'stafakademik', 'Staf Akademik', null],
            [Role::StafProdi, 'stafprodi', 'Staf Prodi TI', $ti->id],
            [Role::Pimpinan, 'pimpinan', 'Pimpinan', null],
            [Role::StafKeuangan, 'stafkeuangan', 'Staf Keuangan', null],
            [Role::Dosen, 'dosen01', 'Dosen Contoh 1', $ti->id],
            [Role::Mahasiswa, 'mahasiswa01', 'Mahasiswa Contoh 1', $ti->id],
        ];

        foreach ($accounts as [$role, $username, $name, $prodiId]) {
            User::create([
                'study_program_id' => $prodiId,
                'username' => $username,
                'name' => $name,
                'email' => $username.'@contoh.ac.id',
                'password' => 'password',
                'role' => $role,
                'status' => 'aktif',
            ]);
        }

        // Data contoh master data hanya untuk lingkungan lokal; tes membuat datanya sendiri.
        if (app()->environment('local')) {
            $this->call(MasterDataSeeder::class);
        }
    }
}
