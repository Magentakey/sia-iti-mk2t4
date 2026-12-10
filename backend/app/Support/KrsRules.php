<?php

namespace App\Support;

use App\Models\AcademicPeriod;
use App\Models\ClassOffering;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Aturan KRS yang diputuskan server (T-01). Urutan validasi saat mengajukan (docs/domain.md):
 * jendela periode dan status aktif, duplikasi, prasyarat, bentrok, batas SKS, kuota.
 *
 * Belum ada, menunggu modul lain (lihat CHANGELOG): prasyarat dan batas SKS dari IPK (modul nilai),
 * bentrok jadwal (modul jadwal), blokir tagihan (modul tagihan). Tempatnya di assertSelection.
 * Kuota tidak dicek di sini karena harus atomik: lihat KrsController::holdSeats.
 */
class KrsRules
{
    /** Jendela KRS terbuka bila kedua batasnya diisi dan jam server berada di antaranya. */
    public static function isOpen(AcademicPeriod $period): bool
    {
        $now = now();

        return $period->status === 'aktif'
            && $period->krs_open_at !== null
            && $period->krs_close_at !== null
            && $now->greaterThanOrEqualTo($period->krs_open_at)
            && $now->lessThanOrEqualTo($period->krs_close_at);
    }

    public static function assertOpen(AcademicPeriod $period): void
    {
        if (! self::isOpen($period)) {
            throw new HttpResponseException(ApiResponse::error('Jendela pengisian KRS sedang tidak dibuka.', 409, 'krs_closed'));
        }
    }

    /**
     * Muat kelas pilihan dan pastikan semuanya milik periode ini dan program studi mahasiswa.
     * Kesalahan dikunci per indeks: classIds.N.
     *
     * @param  array<int, string>  $ids
     * @return Collection<int, ClassOffering> urut sesuai $ids
     */
    public static function classesFor(User $student, AcademicPeriod $period, array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }
        if ($student->study_program_id === null) {
            throw ValidationException::withMessages(['classIds' => 'Akun Anda belum memiliki program studi. Hubungi Staf Prodi.']);
        }

        $found = ClassOffering::with('course')->whereIn('id', $ids)->get()->keyBy('id');

        $errors = [];
        $classes = collect();
        foreach (array_values($ids) as $i => $id) {
            $class = $found->get($id);
            if ($class === null || $class->period_id !== $period->id) {
                $errors["classIds.$i"] = 'Kelas tidak tersedia pada periode ini.';
            } elseif ($class->study_program_id !== $student->study_program_id) {
                $errors["classIds.$i"] = 'Kelas ini bukan untuk program studi Anda.';
            } else {
                $classes->push($class);
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $classes;
    }

    /** Duplikasi mata kuliah, lalu batas SKS. (Prasyarat dan bentrok: belum, lihat catatan di atas.) */
    public static function assertSelection(User $student, Collection $classes): void
    {
        $seen = [];
        $errors = [];
        foreach ($classes->values() as $i => $class) {
            if (isset($seen[$class->course_id])) {
                $errors["classIds.$i"] = 'Mata kuliah ini sudah dipilih pada kelas lain.';
            }
            $seen[$class->course_id] = true;
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $total = self::totalCredits($classes);
        $limit = CreditLimit::for($student);
        if ($total > $limit) {
            throw ValidationException::withMessages(['classIds' => "Total SKS {$total} melebihi batas {$limit} SKS."]);
        }
    }

    public static function totalCredits(Collection $classes): int
    {
        return (int) $classes->sum(fn (ClassOffering $c) => $c->course?->credits ?? 0);
    }
}
