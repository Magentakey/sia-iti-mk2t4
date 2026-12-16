<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Listing;
use App\Support\Registration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Registrasi ulang versi ringan (v1.34.0). Tidak ada tombol daftar ulang dan tidak ada tabel baru: status dihitung
 * dari cuti, pembayaran tagihan, dan dispensasi pada periode aktif. Staf Akademik hanya melihat status, tanpa nominal.
 */
class RegistrationController extends Controller
{
    public function mine(Request $request): JsonResponse
    {
        $period = AcademicPeriod::where('status', 'aktif')->first();

        return ApiResponse::success($period === null ? null : [
            'periodLabel' => "{$period->academic_year} {$period->semester}",
        ] + Registration::of($request->user(), $period));
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + [
            'status' => ['sometimes', Rule::in(Registration::STATUSES)],
            'studyProgramId' => ['sometimes', 'string', 'ulid'],
        ]);
        $period = AcademicPeriod::where('status', 'aktif')->first();
        $status = $request->query('status', Registration::BELUM);

        $query = User::query()->where('role', Role::Mahasiswa->value)->where('status', 'aktif')
            ->when($request->query('studyProgramId'), fn ($q, $v) => $q->where('study_program_id', $v));
        if ($period === null) {
            $query->whereRaw('1 = 0');
        } else {
            Registration::filter($query, $period, $status);
        }
        if ($term = $request->query('q')) {
            Listing::search($query, ['name', "COALESCE(identity_number, '')"], $term);
        }
        $page = $query->orderBy('name')->orderBy('id')->paginate(Listing::perPage($request));

        return Listing::respond($page, fn (User $s) => [
            'studentId' => $s->id, 'studentName' => $s->name, 'studentIdentity' => $s->identity_number,
            'studyProgramId' => $s->study_program_id,
            'periodLabel' => "{$period->academic_year} {$period->semester}",
        ] + Registration::of($s, $period));
    }
}
