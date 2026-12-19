<?php

namespace App\Enums;

enum Role: string
{
    case Mahasiswa = 'mahasiswa';
    case Dosen = 'dosen';
    case StafAkademik = 'staf_akademik';
    case StafProdi = 'staf_prodi';
    case Admin = 'admin';
    case Pimpinan = 'pimpinan';
    case StafKeuangan = 'staf_keuangan';
    case Dekan = 'dekan';
    case StafPka = 'staf_pka';
}
