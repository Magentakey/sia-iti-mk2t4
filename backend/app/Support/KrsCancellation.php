<?php

namespace App\Support;

use App\Models\ClassOffering;
use App\Models\Krs;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pembatalan KRS yang sudah diajukan. Mahasiswa tidak bisa membatalkan sendiri: hanya Staf Akademik (mis. berdasarkan
 * surat halangan) atau otomatis saat cuti disetujui. Kursi dilepas, persetujuan dihapus, KRS kembali menjadi draf.
 */
class KrsCancellation
{
    /** Baris KRS harus sudah terkunci di dalam transaksi pemanggil. KRS yang kelasnya sudah bernilai tidak dibatalkan. */
    public static function cancel(Krs $krs, User $actor, Request $request, string $reason): void
    {
        $ids = $krs->classes()->pluck('class_offerings.id')->sort()->values()->all();
        if (DB::table('class_grades')->where('student_id', $krs->student_id)->whereIn('class_id', $ids)->exists()
            || DB::table('grade_deferrals')->where('student_id', $krs->student_id)->whereIn('class_id', $ids)->exists()) {
            throw new HttpResponseException(ApiResponse::error('Sudah ada nilai pada kelas di KRS ini, KRS tidak bisa dibatalkan.', 409, 'krs_in_use'));
        }
        foreach ($ids as $classId) {
            ClassOffering::whereKey($classId)->where('filled', '>', 0)->decrement('filled');
        }
        $old = ['status' => $krs->status, 'classIds' => $ids];
        $krs->update([
            'status' => Krs::DRAF, 'submitted_at' => null,
            'pa_decided_by' => null, 'pa_decided_at' => null, 'pa_note' => null,
            'head_decided_by' => null, 'head_decided_at' => null, 'head_note' => null,
        ]);
        Audit::record('krs.cancel', actor: $actor, request: $request, objectType: 'krs', objectId: $krs->id, old: $old,
            new: ['status' => Krs::DRAF], reason: $reason);
    }
}
