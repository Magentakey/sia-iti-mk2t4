<?php

namespace App\Http\Controllers;

use App\Models\ClassOffering;
use App\Models\GradeComponent;
use App\Models\GradeScore;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\GradeCsvImport;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Impor nilai mentah dari CSV (v1.78.0). Hanya dosen pengampu, hanya kelas yang belum dikunci. Dua langkah:
 * pratinjau (apply=false, tanpa menulis) lalu terapkan (apply=true). Atomik: satu baris salah menggagalkan semua.
 * Nilai akhir tetap dihitung server saat kunci (T-01); impor hanya mengisi nilai komponen.
 */
class GradeImportController extends Controller
{
    private const MAX_ERRORS_SHOWN = 50;

    public function store(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'file' => ['required', 'file', 'max:1024', 'extensions:csv,txt'],
            'apply' => ['sometimes', 'boolean'],
        ]);
        $apply = (bool) ($input['apply'] ?? false);
        $text = (string) file_get_contents($request->file('file')->getRealPath());

        return DB::transaction(function () use ($request, $id, $apply, $text) {
            $class = ClassOffering::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($class->lecturer_id !== $request->user()->id) {
                throw new ModelNotFoundException;
            }
            if ($class->grades_locked_at !== null) {
                return ApiResponse::error('Nilai kelas sudah dikunci. Perubahan hanya lewat koreksi nilai.', 409, 'grades_locked');
            }

            $components = GradeComponent::where('class_id', $class->id)->pluck('id', 'name')->all();
            if ($components === []) {
                throw ValidationException::withMessages(['file' => 'Atur komponen penilaian kelas dulu sebelum impor.']);
            }
            $students = DB::table('krs_items')
                ->join('krs', 'krs.id', '=', 'krs_items.krs_id')
                ->join('users', 'users.id', '=', 'krs.student_id')
                ->where('krs_items.class_id', $class->id)->where('krs.status', 'disetujui')
                ->pluck('users.id', 'users.identity_number')->all();

            $parsed = GradeCsvImport::parse($text, $components, $students);
            $existing = GradeScore::whereIn('component_id', array_values($components))->get()
                ->mapWithKeys(fn ($s) => [$s->student_id.':'.$s->component_id => (float) $s->score]);

            $created = $changed = $unchanged = 0;
            $write = [];
            foreach ($parsed['scores'] as $s) {
                $key = $s['studentId'].':'.$s['componentId'];
                if (! $existing->has($key)) {
                    $created++;
                } elseif (abs($existing[$key] - $s['score']) > 0.0001) {
                    $changed++;
                } else {
                    $unchanged++;

                    continue;
                }
                $write[] = $s;
            }
            $errors = $parsed['errors'];

            if ($apply) {
                if ($errors !== []) {
                    return ApiResponse::error('Berkas memuat kesalahan, tidak ada nilai yang disimpan.', 422, 'import_invalid', array_slice($errors, 0, self::MAX_ERRORS_SHOWN));
                }
                foreach ($write as $s) {
                    GradeScore::updateOrCreate(['component_id' => $s['componentId'], 'student_id' => $s['studentId']], ['score' => $s['score']]);
                }
                Audit::record('grade.import', actor: $request->user(), request: $request, objectType: 'class_offering', objectId: $class->id, new: ['rows' => $parsed['rows'], 'created' => $created, 'changed' => $changed, 'unchanged' => $unchanged]);
            }

            return ApiResponse::success([
                'applied' => $apply,
                'rows' => $parsed['rows'],
                'created' => $created,
                'changed' => $changed,
                'unchanged' => $unchanged,
                'ignoredColumns' => $parsed['ignoredColumns'],
                'errorCount' => count($errors),
                'errors' => array_slice($errors, 0, self::MAX_ERRORS_SHOWN),
            ], $apply ? 'Nilai diimpor.' : 'Pratinjau impor.');
        });
    }
}
