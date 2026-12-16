<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class LetterType extends Model
{
    use HasUlids;

    // Jenis bawaan yang punya aturan khusus (kelayakan, isian, isi surat). Jenis tambahan memakai templat umum.
    public const AKTIF_KULIAH = 'aktif_kuliah';

    public const KELAKUAN_BAIK = 'kelakuan_baik';

    public const PENGANTAR_MAGANG = 'pengantar_magang';

    public const KETERANGAN_NILAI = 'keterangan_nilai';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'builtin' => 'boolean', 'prodi_can_process' => 'boolean'];
    }

    /** @return array<string, string> kode => label, semua jenis (untuk menamai pengajuan lama yang jenisnya sudah dinonaktifkan) */
    public static function labels(): array
    {
        return static::query()->orderBy('position')->orderBy('label')->pluck('label', 'code')->all();
    }
}
