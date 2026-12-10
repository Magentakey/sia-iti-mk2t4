<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AdvisorAssignment;
use App\Models\User;
use App\Support\Listing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Daftar mahasiswa aktif beserta Dosen PA-nya, untuk halaman penugasan Dosen PA.
 * Staf Prodi dibatasi ke prodinya sendiri (I-02). Hanya field yang disepakati yang keluar.
 */
class StudentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + [
            'studyProgramId' => ['sometimes', 'string'],
            'advisor' => ['sometimes', Rule::in(['ada', 'tanpa'])],
        ]);

        $user = $request->user();
        $query = User::where('role', Role::Mahasiswa->value)->where('status', 'aktif');

        if ($user->role === Role::StafProdi) {
            // Staf Prodi tanpa prodi tidak melihat siapa pun (bukan "mahasiswa tanpa prodi").
            $user->study_program_id === null
                ? $query->whereRaw('1 = 0')
                : $query->where('study_program_id', $user->study_program_id);
        }
        if ($request->query('studyProgramId')) {
            $query->where('study_program_id', $request->query('studyProgramId'));
        }
        if ($request->query('advisor')) {
            $active = AdvisorAssignment::query()->select('student_id')->whereNull('ended_at');
            $request->query('advisor') === 'ada' ? $query->whereIn('id', $active) : $query->whereNotIn('id', $active);
        }

        $page = Listing::search($query, ['name', 'identity_number'], $request->query('q'))
            ->orderBy('name')->orderBy('id')->paginate(Listing::perPage($request));

        $current = AdvisorAssignment::with('lecturer')
            ->whereIn('student_id', $page->getCollection()->pluck('id'))
            ->whereNull('ended_at')->get()->keyBy('student_id');

        return Listing::respond($page, fn (User $s) => [
            'id' => $s->id,
            'name' => $s->name,
            'identityNumber' => $s->identity_number,
            'studyProgramId' => $s->study_program_id,
            'advisorAssignmentId' => $current->get($s->id)?->id,
            'advisorId' => $current->get($s->id)?->lecturer_id,
            'advisorName' => $current->get($s->id)?->lecturer?->name,
        ]);
    }
}
