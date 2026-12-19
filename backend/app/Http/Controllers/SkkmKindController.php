<?php

namespace App\Http\Controllers;

use App\Models\SkkmKind;
use App\Support\ApiResponse;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Katalog jenis kegiatan SKKM: dasar poin, dosen wajib, batas total, penanda wajib diikuti. Staf PKA mengatur
 * (alasan wajib, masuk audit log); Staf Akademik, Staf Prodi, dan Admin hanya membaca. Jenis tidak dihapus, hanya
 * dinonaktifkan, supaya data lama tetap terbaca. Perubahan tidak menghitung ulang poin yang sudah disetujui.
 */
class SkkmKindController extends Controller
{
    public function index(): JsonResponse
    {
        return ApiResponse::success([
            'levelMultipliers' => config('activities.levels'),
            'items' => SkkmKind::catalog()->values()->map(fn (SkkmKind $k) => self::item($k))->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate(['key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{1,28}$/', Rule::unique('skkm_kinds', 'key')]] + $this->rules());

        $kind = DB::transaction(function () use ($input, $request) {
            $kind = SkkmKind::create($this->payload($input) + ['key' => $input['key'], 'sort' => (int) SkkmKind::max('sort') + 1, 'updated_by' => $request->user()->id]);
            Audit::record('skkm.kind_create', actor: $request->user(), request: $request, objectType: 'skkm_kind', objectId: $kind->id, new: $this->snapshot($kind), reason: $input['reason']);

            return $kind;
        });

        return ApiResponse::success(self::item($kind), 'Jenis kegiatan ditambahkan.', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $input = $request->validate($this->rules());

        $kind = DB::transaction(function () use ($id, $input, $request) {
            $kind = SkkmKind::whereKey($id)->lockForUpdate()->firstOrFail();
            $old = $this->snapshot($kind);
            $kind->update($this->payload($input) + ['updated_by' => $request->user()->id]);
            Audit::record('skkm.kind_update', actor: $request->user(), request: $request, objectType: 'skkm_kind', objectId: $kind->id, old: $old, new: $this->snapshot($kind), reason: $input['reason']);

            return $kind;
        });

        return ApiResponse::success(self::item($kind), 'Jenis kegiatan diperbarui.');
    }

    /** @return array<string, array<int, mixed>> */
    private function rules(): array
    {
        return [
            'label' => ['required', 'string', 'min:3', 'max:80'],
            'basePoints' => ['required', 'integer', 'between:0,1000'],
            'lecturerRequired' => ['required', 'boolean'],
            'maxPoints' => ['nullable', 'integer', 'between:1,1000'],
            'required' => ['required', 'boolean'],
            'active' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'min:3', 'max:300'],
        ];
    }

    private function payload(array $input): array
    {
        return [
            'label' => $input['label'], 'base_points' => $input['basePoints'], 'lecturer_required' => $input['lecturerRequired'],
            'max_points' => $input['maxPoints'] ?? null, 'required' => $input['required'], 'active' => $input['active'],
        ];
    }

    private function snapshot(SkkmKind $k): array
    {
        return $k->only(['label', 'base_points', 'lecturer_required', 'max_points', 'required', 'active']);
    }

    public static function item(SkkmKind $k): array
    {
        return [
            'id' => $k->id, 'key' => $k->key, 'label' => $k->label, 'basePoints' => $k->base_points, 'lecturerRequired' => $k->lecturer_required,
            'maxPoints' => $k->max_points, 'required' => $k->required, 'active' => $k->active, 'updatedAt' => $k->updated_at?->toIso8601String(),
        ];
    }
}
