<?php

namespace App\Http\Controllers;

use App\Models\AcademicPeriod;
use App\Models\ClassMaterial;
use App\Models\ClassOffering;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\AttendanceStats;
use App\Support\Notifier;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Materi dan tugas per kelas. Dosen pengampu menulis dan membaca kelasnya (kelas lain dijawab 404); Mahasiswa membaca
 * milik kelas yang KRS-nya disetujui lewat /materials/mine. Hanya teks dan tautan http(s); tenggat hanya untuk tugas
 * dan dibaca sebagai jam WIB bila klien tidak mengirim offset. Kelas di periode selesai terkunci.
 */
class ClassMaterialController extends Controller
{
    private const MAX_PER_CLASS = 200;

    public function index(Request $request, string $id): JsonResponse
    {
        $class = $this->ownClass($request, $id);

        return ApiResponse::success(
            ClassMaterial::where('class_id', $class->id)->orderByDesc('created_at')->orderByDesc('id')->get()
                ->map(fn (ClassMaterial $m) => $this->present($m))->all(),
        );
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $class = $this->ownClass($request, $id);
        $this->assertOpen($class);
        $data = $this->validated($request);

        if (ClassMaterial::where('class_id', $class->id)->count() >= self::MAX_PER_CLASS) {
            throw ValidationException::withMessages(['title' => 'Jumlah materi dan tugas kelas ini sudah mencapai batas '.self::MAX_PER_CLASS.'.']);
        }

        $material = DB::transaction(function () use ($request, $class, $data) {
            $m = ClassMaterial::create($data + ['class_id' => $class->id, 'created_by' => $request->user()->id]);
            Audit::record('class_material.create', actor: $request->user(), request: $request, objectType: 'class_material', objectId: $m->id, new: $this->audit($m));
            $this->notify($class, $m, 'baru');

            return $m;
        });

        return ApiResponse::success($this->present($material), 'Dibuat', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $material = ClassMaterial::findOrFail($id);
        $class = $this->ownClass($request, $material->class_id);
        $this->assertOpen($class);
        $data = $this->validated($request);
        $old = $this->audit($material);

        DB::transaction(function () use ($request, $material, $data, $old, $class) {
            $dueChanged = ($data['due_at']?->getTimestamp()) !== $material->due_at?->getTimestamp();
            $material->update($data);
            Audit::record('class_material.update', actor: $request->user(), request: $request, objectType: 'class_material', objectId: $material->id, old: $old, new: $this->audit($material->refresh()));
            if ($dueChanged && $material->kind === 'tugas') {
                $this->notify($class, $material, 'tenggat diubah');
            }
        });

        return ApiResponse::success($this->present($material->refresh()));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $material = ClassMaterial::findOrFail($id);
        $class = $this->ownClass($request, $material->class_id);
        $this->assertOpen($class);
        $old = $this->audit($material);

        DB::transaction(function () use ($request, $material, $old) {
            $material->delete();
            Audit::record('class_material.delete', actor: $request->user(), request: $request, objectType: 'class_material', objectId: $material->id, old: $old);
        });

        return ApiResponse::success(null, 'Dihapus');
    }

    /** Materi dan tugas dari kelas milik Mahasiswa (KRS disetujui) pada periode aktif. */
    public function mine(Request $request): JsonResponse
    {
        $period = AcademicPeriod::where('status', 'aktif')->first();
        if ($period === null) {
            return ApiResponse::success(['period' => null, 'items' => []]);
        }

        $classIds = DB::table('krs_items')->join('krs', 'krs.id', '=', 'krs_items.krs_id')
            ->where('krs.student_id', $request->user()->id)->where('krs.status', 'disetujui')->where('krs.period_id', $period->id)
            ->pluck('krs_items.class_id');

        $classes = ClassOffering::with('course', 'lecturer')->whereIn('id', $classIds)->get()->keyBy('id');
        $items = ClassMaterial::whereIn('class_id', $classIds)->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(function (ClassMaterial $m) use ($classes) {
                $c = $classes[$m->class_id];

                return $this->present($m) + [
                    'courseCode' => $c->course?->code, 'courseName' => $c->course?->name, 'className' => $c->name, 'lecturerName' => $c->lecturer?->name,
                ];
            })->all();

        return ApiResponse::success(['period' => ['id' => $period->id, 'label' => "{$period->academic_year} {$period->semester}"], 'items' => $items]);
    }

    private function ownClass(Request $request, string $classId): ClassOffering
    {
        $class = ClassOffering::with('course', 'period')->findOrFail($classId);
        if ($class->lecturer_id !== $request->user()->id) {
            throw new ModelNotFoundException;
        }

        return $class;
    }

    private function assertOpen(ClassOffering $class): void
    {
        if ($class->period?->status === 'selesai') {
            throw ValidationException::withMessages(['classId' => 'Periode kelas ini sudah selesai, materi dan tugas terkunci.']);
        }
    }

    /** @return array{kind:string,title:string,body:?string,url:?string,due_at:?Carbon} */
    private function validated(Request $request): array
    {
        $in = $request->validate([
            'kind' => ['required', Rule::in(ClassMaterial::KINDS)],
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'body' => ['nullable', 'string', 'max:5000'],
            'url' => ['nullable', 'string', 'max:500', 'url:http,https'],
            'dueAt' => ['nullable', 'date'],
        ]);
        if ($in['kind'] === 'materi' && ! empty($in['dueAt'])) {
            throw ValidationException::withMessages(['dueAt' => 'Tenggat hanya untuk tugas.']);
        }
        if ($in['kind'] === 'tugas' && empty($in['dueAt'])) {
            throw ValidationException::withMessages(['dueAt' => 'Tugas wajib punya tenggat.']);
        }
        if (empty($in['body']) && empty($in['url'])) {
            throw ValidationException::withMessages(['body' => 'Isi keterangan atau tautan.']);
        }

        return [
            'kind' => $in['kind'],
            'title' => trim($in['title']),
            'body' => isset($in['body']) && trim($in['body']) !== '' ? $in['body'] : null,
            'url' => $in['url'] ?? null,
            'due_at' => empty($in['dueAt']) ? null : Carbon::parse($in['dueAt'], 'Asia/Jakarta')->utc(),
        ];
    }

    private function notify(ClassOffering $class, ClassMaterial $m, string $what): void
    {
        $students = AttendanceStats::participantIds($class);
        $label = $m->kind === 'tugas' ? 'Tugas' : 'Materi';
        $code = $class->course?->code;
        $url = '/materi-kelas';
        DB::afterCommit(fn () => Notifier::safely(fn () => Notifier::send($students, 'pembelajaran', "{$label} {$what}: {$code}", "{$m->title} ({$class->course?->name} kelas {$class->name}).", $url)));
    }

    private function audit(ClassMaterial $m): array
    {
        return ['kind' => $m->kind, 'title' => $m->title, 'url' => $m->url, 'dueAt' => $m->due_at?->toIso8601String(), 'classId' => $m->class_id];
    }

    private function present(ClassMaterial $m): array
    {
        return [
            'id' => $m->id, 'classId' => $m->class_id, 'kind' => $m->kind, 'title' => $m->title, 'body' => $m->body, 'url' => $m->url,
            'dueAt' => $m->due_at?->toIso8601String(), 'createdAt' => $m->created_at?->toIso8601String(), 'updatedAt' => $m->updated_at?->toIso8601String(),
        ];
    }
}
