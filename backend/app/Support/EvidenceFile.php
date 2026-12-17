<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Berkas bukti aktivitas dan kegiatan pendukung: satu berkas per data, pdf atau gambar, maksimal 5 MB. */
class EvidenceFile
{
    public const MAX_KB = 5120;

    /** Tipe respons diambil dari sini, bukan dari klien. */
    public const TYPES = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png'];

    /** Ringkasan berkas untuk respons (tanpa path), atau null bila belum ada. */
    public static function meta(Model $model): ?array
    {
        return $model->file_path ? ['name' => $model->file_name, 'size' => (int) $model->file_size, 'mime' => $model->file_mime] : null;
    }

    /** Hapus berkas dari disk setelah transaksi berhasil; aman dipanggil dengan path kosong. */
    public static function forget(?string $path): void
    {
        if ($path) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($path));
        }
    }
}
