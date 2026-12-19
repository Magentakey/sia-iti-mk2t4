<?php

namespace App\Http\Controllers;

use App\Models\SkkmRule;
use App\Support\ApiResponse;
use App\Support\Audit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Aturan minimal poin SKKM per angkatan dan prodi. Staf PKA mengatur (alasan wajib, masuk audit log); Staf Akademik,
 * Staf Prodi, dan Admin hanya membaca. Mahasiswa melihat minimal miliknya lewat /activities/mine dan /final-project.
 */
class SkkmRuleController extends Controller
{
    public function index(): JsonResponse
    {
        $items = SkkmRule::with(['studyProgram:id,code,name', 'updater:id,name'])->get()
            ->sortBy(fn (SkkmRule $r) => sprintf('%05d|%s', $r->entry_year ?? 0, $r->studyProgram?->code ?? ''))
            ->values()
            ->map(fn (SkkmRule $r) => self::item($r))
            ->all();

        return ApiResponse::success(['fallbackMinPoints' => (int) config('skkm.default_min_points'), 'items' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate($this->rules(true));
        $year = $input['entryYear'] ?? null;
        $program = $input['studyProgramId'] ?? null;

        try {
            $rule = DB::transaction(function () use ($input, $year, $program, $request) {
                $exists = SkkmRule::query()
                    ->when($year === null, fn ($q) => $q->whereNull('entry_year'), fn ($q) => $q->where('entry_year', $year))
                    ->when($program === null, fn ($q) => $q->whereNull('study_program_id'), fn ($q) => $q->where('study_program_id', $program))
                    ->exists();
                if ($exists) {
                    throw new HttpResponseException($this->duplicate());
                }
                $rule = SkkmRule::create([
                    'entry_year' => $year, 'study_program_id' => $program, 'min_points' => $input['minPoints'],
                    'note' => $input['note'] ?? null, 'updated_by' => $request->user()->id,
                ]);
                Audit::record('skkm.rule_create', actor: $request->user(), request: $request, objectType: 'skkm_rule', objectId: $rule->id,
                    new: ['entry_year' => $year, 'study_program_id' => $program, 'min_points' => $rule->min_points], reason: $input['reason']);

                return $rule;
            });
        } catch (UniqueConstraintViolationException) {
            return $this->duplicate();
        }

        return ApiResponse::success(self::item($rule->load(['studyProgram:id,code,name', 'updater:id,name'])), 'Aturan SKKM ditambahkan.', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $input = $request->validate($this->rules(false));
        $rule = DB::transaction(function () use ($id, $input, $request) {
            $rule = SkkmRule::whereKey($id)->lockForUpdate()->firstOrFail();
            $old = ['min_points' => $rule->min_points, 'note' => $rule->note];
            $rule->update(['min_points' => $input['minPoints'], 'note' => $input['note'] ?? null, 'updated_by' => $request->user()->id]);
            Audit::record('skkm.rule_update', actor: $request->user(), request: $request, objectType: 'skkm_rule', objectId: $rule->id,
                old: $old, new: ['min_points' => $rule->min_points, 'note' => $rule->note], reason: $input['reason']);

            return $rule;
        });

        return ApiResponse::success(self::item($rule->load(['studyProgram:id,code,name', 'updater:id,name'])), 'Aturan SKKM diperbarui.');
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $input = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']]);
        DB::transaction(function () use ($id, $input, $request) {
            $rule = SkkmRule::whereKey($id)->lockForUpdate()->firstOrFail();
            Audit::record('skkm.rule_delete', actor: $request->user(), request: $request, objectType: 'skkm_rule', objectId: $rule->id,
                old: ['entry_year' => $rule->entry_year, 'study_program_id' => $rule->study_program_id, 'min_points' => $rule->min_points], reason: $input['reason']);
            $rule->delete();
        });

        return ApiResponse::success(null, 'Aturan SKKM dihapus.');
    }

    /** @return array<string, array<int, mixed>> */
    private function rules(bool $withScope): array
    {
        $rules = [
            'minPoints' => ['required', 'integer', 'between:0,1000'],
            'note' => ['nullable', 'string', 'max:200'],
            'reason' => ['required', 'string', 'min:3', 'max:300'],
        ];
        if ($withScope) {
            $rules['entryYear'] = ['nullable', 'integer', 'between:2000,2100'];
            $rules['studyProgramId'] = ['nullable', 'string', 'exists:study_programs,id'];
        }

        return $rules;
    }

    private function duplicate(): JsonResponse
    {
        return ApiResponse::error('Aturan untuk angkatan dan prodi itu sudah ada. Ubah aturan yang sudah ada.', 409, 'already_exists');
    }

    public static function item(SkkmRule $r): array
    {
        $scope = match (true) {
            $r->entry_year === null && $r->study_program_id === null => 'Default (semua angkatan dan prodi)',
            $r->study_program_id === null => "Angkatan {$r->entry_year}",
            $r->entry_year === null => 'Prodi '.($r->studyProgram?->code ?? '-'),
            default => "Angkatan {$r->entry_year}, prodi ".($r->studyProgram?->code ?? '-'),
        };

        return [
            'id' => $r->id, 'entryYear' => $r->entry_year, 'studyProgramId' => $r->study_program_id,
            'studyProgramCode' => $r->studyProgram?->code, 'scope' => $scope, 'minPoints' => $r->min_points, 'note' => $r->note,
            'updatedByName' => $r->updater?->name, 'updatedAt' => $r->updated_at?->toIso8601String(),
        ];
    }
}
