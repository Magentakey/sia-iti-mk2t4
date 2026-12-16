<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\ClassOffering;
use App\Models\Krs;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * KRS yang masih menunggu keputusan (diajukan atau disetujui_pa) milik mahasiswa yang tidak lagi aktif: akunnya
 * dinonaktifkan atau rolenya bukan mahasiswa lagi. KRS itu ditarik kembali menjadi draf supaya kursinya dilepas dan
 * tidak muncul di antrean Dosen PA dan Staf Prodi. KRS yang sudah disetujui tidak diubah (itu catatan akademik).
 */
class InactiveStudentKrs
{
    public const PENDING = [Krs::DIAJUKAN, Krs::DISETUJUI_PA];

    public const REASON = 'Akun mahasiswa tidak aktif';

    /** Mahasiswa aktif: akun berstatus aktif dan rolenya mahasiswa. */
    public static function isActive(User $student): bool
    {
        return $student->status === 'aktif' && $student->role === Role::Mahasiswa;
    }

    /** KRS menunggu keputusan yang pemiliknya tidak aktif (dipakai perintah pembersih data lama). */
    public static function pendingOfInactive(): Builder
    {
        return Krs::query()->whereIn('status', self::PENDING)
            ->whereHas('student', fn (Builder $s) => $s->where('status', '!=', 'aktif')->orWhere('role', '!=', Role::Mahasiswa->value));
    }

    /**
     * Tarik semua KRS menunggu keputusan milik $student menjadi draf dan lepaskan kursinya.
     *
     * @return int jumlah KRS yang ditarik
     */
    public static function withdrawFor(User $student, ?User $actor = null, ?Request $request = null): int
    {
        return DB::transaction(function () use ($student, $actor, $request) {
            $count = 0;
            $rows = Krs::where('student_id', $student->id)->whereIn('status', self::PENDING)->orderBy('id')->lockForUpdate()->get();
            foreach ($rows as $krs) {
                self::withdraw($krs, $actor, $request);
                $count++;
            }

            return $count;
        });
    }

    /** Tarik satu KRS (baris sudah terkunci oleh pemanggil). */
    public static function withdraw(Krs $krs, ?User $actor = null, ?Request $request = null): void
    {
        $classIds = $krs->classes()->pluck('class_offerings.id')->sort()->values()->all();
        foreach ($classIds as $classId) {
            ClassOffering::whereKey($classId)->where('filled', '>', 0)->decrement('filled');
        }

        $old = ['status' => $krs->status];
        $krs->update([
            'status' => Krs::DRAF, 'submitted_at' => null,
            'pa_decided_by' => null, 'pa_decided_at' => null, 'pa_note' => null,
            'head_decided_by' => null, 'head_decided_at' => null, 'head_note' => null,
        ]);

        Audit::record('krs.auto_withdraw', actor: $actor, request: $request, username: $actor === null ? 'system' : null,
            objectType: 'krs', objectId: $krs->id, old: $old, new: ['status' => Krs::DRAF, 'classIds' => $classIds], reason: self::REASON);
    }
}
