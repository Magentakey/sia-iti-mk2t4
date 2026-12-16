<?php

namespace App\Http\Controllers;

use App\Models\LetterRequest;
use App\Models\LetterType;
use App\Support\ApiResponse;
use App\Support\Audit;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Jenis surat. Semua peran staf membaca; hanya Staf Akademik menambah atau mengubah. Jenis tidak dihapus (pengajuan lama
 * merujuknya), cukup dinonaktifkan. Jenis tambahan memakai templat umum; aturan khusus hanya untuk jenis bawaan.
 */
class LetterTypeController extends Controller
{
    public function index(): JsonResponse
    {
        $used = LetterRequest::query()->select('type', DB::raw('COUNT(*) as n'))->groupBy('type')->pluck('n', 'type');

        return ApiResponse::success(LetterType::orderBy('position')->orderBy('label')->get()->map(fn (LetterType $t) => self::item($t, (int) ($used[$t->code] ?? 0)))->all());
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate(['label' => ['required', 'string', 'min:3', 'max:80'], 'prodiCanProcess' => ['sometimes', 'boolean']]);
        $label = trim($input['label']);

        $t = DB::transaction(function () use ($request, $input, $label) {
            DB::select('select pg_advisory_xact_lock(?)', [91002]);
            if (LetterType::whereRaw('LOWER(label) = ?', [mb_strtolower($label)])->exists()) {
                throw ValidationException::withMessages(['label' => 'Jenis surat dengan nama itu sudah ada.']);
            }
            $base = Str::limit(Str::slug($label, '_') ?: 'jenis', 26, '');
            $code = $base;
            for ($i = 2; LetterType::where('code', $code)->exists(); $i++) {
                $code = $base.'_'.$i;
            }
            $t = LetterType::create([
                'code' => $code, 'label' => $label, 'active' => true, 'builtin' => false,
                'prodi_can_process' => (bool) ($input['prodiCanProcess'] ?? false), 'position' => (int) LetterType::max('position') + 1,
            ]);
            Audit::record('letter.type.create', actor: $request->user(), request: $request, objectType: 'letter_type', objectId: $t->id, new: ['code' => $t->code, 'label' => $t->label]);

            return $t;
        });

        return ApiResponse::success(self::item($t, 0), 'Jenis surat ditambahkan.', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'label' => ['sometimes', 'string', 'min:3', 'max:80'],
            'active' => ['sometimes', 'boolean'],
            'prodiCanProcess' => ['sometimes', 'boolean'],
        ]);

        $t = DB::transaction(function () use ($request, $id, $input) {
            $t = LetterType::whereKey($id)->lockForUpdate()->firstOrFail();
            $old = ['label' => $t->label, 'active' => $t->active, 'prodiCanProcess' => $t->prodi_can_process];
            if (isset($input['label']) && LetterType::whereRaw('LOWER(label) = ?', [mb_strtolower(trim($input['label']))])->whereKeyNot($t->id)->exists()) {
                throw ValidationException::withMessages(['label' => 'Jenis surat dengan nama itu sudah ada.']);
            }
            if (($input['active'] ?? true) === false && ! LetterType::where('active', true)->whereKeyNot($t->id)->exists()) {
                throw new HttpResponseException(ApiResponse::error('Minimal satu jenis surat harus aktif.', 409, 'last_active'));
            }
            $t->update(array_filter([
                'label' => isset($input['label']) ? trim($input['label']) : null,
                'active' => $input['active'] ?? null,
                'prodi_can_process' => $input['prodiCanProcess'] ?? null,
            ], fn ($v) => $v !== null));
            Audit::record('letter.type.update', actor: $request->user(), request: $request, objectType: 'letter_type', objectId: $t->id,
                old: $old, new: ['label' => $t->label, 'active' => $t->active, 'prodiCanProcess' => $t->prodi_can_process]);

            return $t;
        });

        return ApiResponse::success(self::item($t, LetterRequest::where('type', $t->code)->count()), 'Jenis surat diperbarui.');
    }

    public static function item(LetterType $t, int $used): array
    {
        return ['id' => $t->id, 'code' => $t->code, 'label' => $t->label, 'active' => $t->active, 'builtin' => $t->builtin, 'prodiCanProcess' => $t->prodi_can_process, 'usedCount' => $used];
    }
}
