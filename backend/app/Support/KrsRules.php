<?php

namespace App\Support;

use App\Models\AcademicPeriod;
use App\Models\ClassOffering;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aturan KRS yang diputuskan server (T-01). Urutan validasi saat mengajukan (docs/domain.md):
 * jendela periode dan status aktif, duplikasi, prasyarat, bentrok, batas SKS, kuota.
 *
 * Belum ada, menunggu modul lain (lihat CHANGELOG): blokir tagihan (modul tagihan). Tempatnya di assertSelection.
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

    /** Jendela perubahan KRS (krs_change_open_at sampai krs_change_close_at) terbuka menurut jam server. */
    public static function isChangeOpen(AcademicPeriod $period): bool
    {
        $now = now();

        return $period->status === 'aktif'
            && $period->krs_change_open_at !== null
            && $period->krs_change_close_at !== null
            && $now->greaterThanOrEqualTo($period->krs_change_open_at)
            && $now->lessThanOrEqualTo($period->krs_change_close_at);
    }

    /** Apakah mahasiswa sudah punya presensi atau nilai pada kelas ini (kelas sudah berjalan untuknya). */
    public static function classInUse(string $studentId, string $classId): bool
    {
        return DB::table('class_grades')->where('class_id', $classId)->where('student_id', $studentId)->exists()
            || DB::table('attendances')->join('class_meetings', 'class_meetings.id', '=', 'attendances.meeting_id')
                ->where('class_meetings.class_id', $classId)->where('attendances.student_id', $studentId)->exists();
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

        $found = ClassOffering::with(['course', 'schedules', 'participantPrograms'])->whereIn('id', $ids)->get()->keyBy('id');

        $errors = [];
        $classes = collect();
        foreach (array_values($ids) as $i => $id) {
            $class = $found->get($id);
            if ($class === null || $class->period_id !== $period->id) {
                $errors["classIds.$i"] = 'Kelas tidak tersedia pada periode ini.';
            } elseif (! $class->isOpenTo($student->study_program_id)) {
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

    /** Duplikasi mata kuliah, prasyarat, bentrok jadwal, lalu batas SKS. */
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

        self::assertSemester($student, $classes);
        self::assertPrerequisites($student, $classes);
        self::assertNoConflicts($classes);

        $total = self::totalCredits($classes);
        $limit = CreditLimit::for($student);
        if ($total > $limit) {
            throw ValidationException::withMessages(['classIds' => "Total SKS {$total} melebihi batas {$limit} SKS."]);
        }
    }

    /**
     * Batas semester: mata kuliah yang di kurikulum aktif prodi berada di semester N tidak boleh diambil mahasiswa
     * yang masih di semester kurang dari N. Tanpa angkatan, batas tidak diterapkan (lihat StudentSemester).
     */
    public static function assertSemester(User $student, Collection $classes): void
    {
        $first = $classes->first();
        $period = $first ? AcademicPeriod::find($first->period_id) : null;
        $current = $period ? StudentSemester::for($student, $period) : null;
        if ($current === null) {
            return;
        }
        $min = StudentSemester::minSemesters($student->study_program_id);
        $errors = [];
        foreach ($classes->values() as $i => $class) {
            $need = $min[$class->course_id] ?? null;
            if ($need !== null && $need > $current) {
                $errors["classIds.$i"] = "Mata kuliah ini baru bisa diambil mulai semester {$need}. Anda di semester {$current}.";
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Prasyarat: setiap prasyarat mata kuliah harus sudah lulus (nilai terkunci, minimal D) sebelumnya. Mata kuliah
     * yang dipilih bersamaan di KRS yang sama tidak dihitung. Kesalahan dikunci pada kelas yang bersangkutan.
     */
    public static function assertPrerequisites(User $student, Collection $classes): void
    {
        $classes = $classes->values();
        $courseIds = $classes->pluck('course_id')->all();
        $edges = DB::table('course_prerequisites as e')
            ->join('courses as k', 'k.id', '=', 'e.prerequisite_id')
            ->whereIn('e.course_id', $courseIds)
            ->get(['e.course_id', 'e.prerequisite_id', 'k.code', 'k.name']);
        if ($edges->isEmpty()) {
            return;
        }

        $passed = array_flip(Transcript::passedCourseIds($student->id));
        $errors = [];
        foreach ($classes as $i => $class) {
            $missing = $edges->where('course_id', $class->course_id)->reject(fn ($e) => isset($passed[$e->prerequisite_id]));
            if ($missing->isNotEmpty()) {
                $errors["classIds.$i"] = 'Prasyarat belum lulus: '.$missing->map(fn ($e) => "{$e->code} {$e->name}")->implode(', ').'.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Bentrok jadwal antar kelas pilihan (hari sama dan jam beririsan). Kesalahan dikunci pada kelas yang
     * muncul belakangan. Kelas tanpa jadwal tidak bisa bentrok.
     */
    public static function assertNoConflicts(Collection $classes): void
    {
        $classes = $classes->values()->each->loadMissing(['schedules', 'course']);
        $errors = [];
        foreach ($classes as $j => $b) {
            foreach ($classes as $i => $a) {
                if ($i >= $j || isset($errors["classIds.$j"])) {
                    continue;
                }
                foreach ($a->schedules as $x) {
                    foreach ($b->schedules as $y) {
                        if ($x->overlaps($y)) {
                            $errors["classIds.$j"] = "Jadwal bentrok dengan {$a->course?->code} kelas {$a->name} ({$x->label()}).";
                            break 2;
                        }
                    }
                }
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    public static function totalCredits(Collection $classes): int
    {
        return (int) $classes->sum(fn (ClassOffering $c) => $c->course?->credits ?? 0);
    }
}
