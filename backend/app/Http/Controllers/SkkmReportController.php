<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\CsvExport;
use App\Support\Listing;
use App\Support\SkkmProgress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Rekap poin SKKM per mahasiswa aktif (v1.76.0) untuk Staf PKA, Staf Akademik, dan Staf Prodi (hanya prodinya; tanpa
 * prodi, tidak ada baris). Memuat angka saja (poin, minimal, kurang), bukan isi kegiatan. Yang paling kurang di atas.
 */
class SkkmReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $rows = $this->rows($request);
        $all = $rows->all();
        $page = max(1, (int) $request->query('page', 1));
        $per = Listing::perPage($request);

        return ApiResponse::success($rows->forPage($page, $per)->values()->all(), 'OK', 200, [
            'page' => $page, 'perPage' => $per, 'total' => count($all), 'totalPages' => (int) max(1, ceil(count($all) / $per)),
            'summary' => $this->summary($request),
        ]);
    }

    public function export(Request $request): Response
    {
        $rows = $this->rows($request);
        Audit::record('skkm.export', actor: $request->user(), request: $request, objectType: 'skkm_summary', new: ['rows' => $rows->count(), 'filter' => $request->only(['entryYear', 'studyProgramId', 'status', 'q'])]);

        return CsvExport::response('rekap-skkm', CsvExport::render(
            ['NIM', 'Nama', 'Prodi', 'Angkatan', 'Poin disetujui', 'Minimal poin', 'Kurang', 'Status', 'Pengajuan menunggu'],
            $rows->map(fn ($r) => [$r['identity'], $r['name'], $r['program'], $r['entryYear'], $r['points'], $r['minPoints'], $r['remaining'], $r['met'] ? 'Memenuhi' : 'Belum', $r['pending']])->all(),
        ));
    }

    /** Ringkasan seluruh hasil filter (tanpa filter status): total, memenuhi, belum. */
    private function summary(Request $request): array
    {
        $rows = $this->rows($request, false);

        return ['total' => $rows->count(), 'met' => $rows->where('met', true)->count(), 'notMet' => $rows->where('met', false)->count(), 'pending' => (int) $rows->sum('pending')];
    }

    /** @return Collection<int, array<string, mixed>> */
    private function rows(Request $request, bool $byStatus = true): Collection
    {
        $request->validate(Listing::rules() + [
            'entryYear' => ['sometimes', 'nullable', 'integer', 'min:2000', 'max:2100'],
            'studyProgramId' => ['sometimes', 'nullable', 'string', 'max:40'],
            'status' => ['sometimes', 'nullable', Rule::in(['memenuhi', 'belum'])],
        ]);
        $user = $request->user();
        $query = User::query()->where('role', Role::Mahasiswa->value)->where('status', 'aktif')
            ->when($user->role === Role::StafProdi, fn ($q) => $user->study_program_id === null ? $q->whereRaw('1 = 0') : $q->where('study_program_id', $user->study_program_id))
            ->when($request->query('entryYear'), fn ($q, $y) => $q->where('entry_year', (int) $y))
            ->when($request->query('studyProgramId'), fn ($q, $p) => $q->where('study_program_id', $p));
        Listing::search($query, ['name', 'identity_number'], $request->query('q'));

        $students = $query->orderBy('name')->get(['id', 'name', 'identity_number', 'entry_year', 'study_program_id']);
        $progress = SkkmProgress::for($students);
        $programs = StudyProgram::pluck('name', 'id');
        $status = $request->query('status');

        return $students->map(fn (User $s) => $progress[$s->id] + [
            'studentId' => $s->id, 'name' => $s->name, 'identity' => $s->identity_number, 'entryYear' => $s->entry_year,
            'program' => $programs[$s->study_program_id] ?? null,
        ])
            ->when($byStatus && $status, fn ($c) => $c->filter(fn ($r) => $r['met'] === ($status === 'memenuhi')))
            ->sortBy([['remaining', 'desc'], ['name', 'asc']])->values();
    }
}
