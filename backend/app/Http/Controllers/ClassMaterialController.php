<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AssignmentSubmission;
use App\Models\ClassAssignment;
use App\Models\ClassMaterial;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Support\ApiResponse;
use App\Support\AttendanceStats;
use App\Support\Audit;
use App\Support\Notifier;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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

    private const MAX_FILE_KB = 5120;

    /** Jenis lampiran yang diterima. Tipe respons diambil dari sini, bukan dari klien. */
    private const FILE_TYPES = [
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'ppt' => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'zip' => 'application/zip',
        'txt' => 'text/plain',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
    ];

    public function index(Request $request, string $id): JsonResponse
    {
        $class = $this->ownClass($request, $id);

        return ApiResponse::success(
            $this->itemsOf([$class->id])
                ->map(fn (ClassMaterial $m) => $this->present($m))->all(),
        );
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $class = $this->ownClass($request, $id);
        $this->assertOpen($class);
        $data = $this->validated($request, $class);
        // Tugas baru tanpa bobot = 0: tidak masuk nilai komponen tugas.
        $data += $data['kind'] === 'tugas' ? ['weight' => 0] : [];

        if (ClassMaterial::where('class_id', $class->id)->count() + ClassAssignment::where('class_id', $class->id)->count() >= self::MAX_PER_CLASS) {
            throw ValidationException::withMessages(['title' => 'Jumlah materi dan tugas kelas ini sudah mencapai batas '.self::MAX_PER_CLASS.'.']);
        }

        $material = DB::transaction(function () use ($request, $class, $data) {
            $model = $data['kind'] === 'tugas' ? ClassAssignment::class : ClassMaterial::class;
            $m = $model::create($data + ['class_id' => $class->id, 'created_by' => $request->user()->id]);
            Audit::record('class_material.create', actor: $request->user(), request: $request, objectType: 'class_material', objectId: $m->id, new: $this->audit($m));
            $this->notify($class, $m, 'baru');

            return $m;
        });

        return ApiResponse::success($this->present($material), 'Dibuat', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $material = $this->find($id);
        $class = $this->ownClass($request, $material->class_id);
        $this->assertOpen($class);
        $data = $this->validated($request, $class);
        if ($data['kind'] !== $material->kind) {
            throw ValidationException::withMessages(['kind' => 'Jenis tidak bisa diubah. Hapus lalu buat baru.']);
        }
        $old = $this->audit($material);

        DB::transaction(function () use ($request, $material, $data, $old, $class) {
            $dueChanged = ($data['due_at']?->getTimestamp()) !== $material->due_at?->getTimestamp();
            $material->update($data);
            $material->unsetRelation('meeting');
            Audit::record('class_material.update', actor: $request->user(), request: $request, objectType: 'class_material', objectId: $material->id, old: $old, new: $this->audit($material->refresh()));
            if ($dueChanged && $material->kind === 'tugas') {
                $this->notify($class, $material, 'tenggat diubah');
            }
        });

        return ApiResponse::success($this->present($material->refresh()));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $material = $this->find($id);
        $class = $this->ownClass($request, $material->class_id);
        $this->assertOpen($class);
        if ($material->kind === 'tugas' && AssignmentSubmission::where('assignment_id', $material->id)->exists()) {
            throw ValidationException::withMessages(['title' => 'Tugas yang sudah ada pengumpulannya tidak bisa dihapus.']);
        }
        $old = $this->audit($material);

        $path = $material->file_path;
        DB::transaction(function () use ($request, $material, $old, $path) {
            $material->delete();
            Audit::record('class_material.delete', actor: $request->user(), request: $request, objectType: 'class_material', objectId: $material->id, old: $old);
            if ($path) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($path));
            }
        });

        return ApiResponse::success(null, 'Dihapus');
    }

    /** Unggah atau ganti lampiran (satu per materi). Maksimal 5 MB; jenis dibatasi daftar FILE_TYPES. */
    public function uploadFile(Request $request, string $id): JsonResponse
    {
        $material = $this->find($id);
        $class = $this->ownClass($request, $material->class_id);
        $this->assertOpen($class);
        $request->validate(['file' => ['required', 'file', 'max:'.self::MAX_FILE_KB, 'mimes:'.implode(',', array_keys(self::FILE_TYPES))]]);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $ext = strtolower((string) $file->guessExtension());
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;
        if (! isset(self::FILE_TYPES[$ext])) {
            throw ValidationException::withMessages(['file' => 'Jenis berkas tidak diterima.']);
        }

        $old = $material->file_path;
        $dir = "class-materials/{$class->id}";
        $name = Str::ulid().'.'.$ext;
        Storage::disk('local')->putFileAs($dir, $file, $name);
        $shown = Str::limit(trim((string) preg_replace('/[^\p{L}\p{N}\-_. ()]/u', '_', basename($file->getClientOriginalName()))), 150, '');

        DB::transaction(function () use ($request, $material, $dir, $name, $ext, $shown, $file, $old) {
            $material->update([
                'file_path' => "{$dir}/{$name}", 'file_name' => $shown !== '' ? $shown : "berkas.{$ext}",
                'file_mime' => self::FILE_TYPES[$ext], 'file_size' => (int) $file->getSize(),
            ]);
            Audit::record('class_material.file_upload', actor: $request->user(), request: $request, objectType: 'class_material', objectId: $material->id,
                new: ['fileName' => $material->file_name, 'fileSize' => $material->file_size], old: $old ? ['replaced' => true] : null);
            if ($old) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($old));
            }
        });

        return ApiResponse::success($this->present($material->refresh()), 'Berkas tersimpan');
    }

    public function deleteFile(Request $request, string $id): JsonResponse
    {
        $material = $this->find($id);
        $class = $this->ownClass($request, $material->class_id);
        $this->assertOpen($class);
        $path = $material->file_path;
        if (! $path) {
            throw new ModelNotFoundException;
        }

        DB::transaction(function () use ($request, $material, $path) {
            Audit::record('class_material.file_delete', actor: $request->user(), request: $request, objectType: 'class_material', objectId: $material->id, old: ['fileName' => $material->file_name]);
            $material->update(['file_path' => null, 'file_name' => null, 'file_mime' => null, 'file_size' => null]);
            DB::afterCommit(fn () => Storage::disk('local')->delete($path));
        });

        return ApiResponse::success($this->present($material->refresh()), 'Berkas dihapus');
    }

    /** Unduh lampiran: Dosen pengampu atau Mahasiswa peserta (KRS disetujui). Selalu sebagai unduhan, tidak dibuka di peramban. */
    public function downloadFile(Request $request, string $id)
    {
        $material = $this->find($id);
        $user = $request->user();
        $class = ClassOffering::findOrFail($material->class_id);
        $allowed = $user->role === Role::Dosen
            ? $class->lecturer_id === $user->id
            : AttendanceStats::participantIds($class)->contains($user->id);
        if (! $allowed || ! $material->file_path || ! Storage::disk('local')->exists($material->file_path)) {
            throw new ModelNotFoundException;
        }

        return Storage::disk('local')->download($material->file_path, $material->file_name, [
            'Content-Type' => $material->file_mime, 'X-Content-Type-Options' => 'nosniff',
        ]);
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
        $items = $this->itemsOf($classIds->all())
            ->map(function (ClassMaterial $m) use ($classes) {
                $c = $classes[$m->class_id];

                return $this->present($m) + [
                    'courseCode' => $c->course?->code, 'courseName' => $c->course?->name, 'className' => $c->name, 'lecturerName' => $c->lecturer?->name,
                ];
            })->all();

        return ApiResponse::success(['period' => ['id' => $period->id, 'label' => "{$period->academic_year} {$period->semester}"], 'items' => $items]);
    }

    /** Materi (class_materials) atau tugas (class_assignments) menurut id. */
    private function find(string $id): ClassMaterial
    {
        return ClassMaterial::find($id) ?? ClassAssignment::findOrFail($id);
    }

    /** Gabungan materi dan tugas beberapa kelas, terbaru di atas. */
    private function itemsOf(array $classIds): Collection
    {
        $get = fn (string $model) => $model::with('meeting')->withCount('comments')->whereIn('class_id', $classIds)->get()->toBase();

        return $get(ClassMaterial::class)->concat($get(ClassAssignment::class))
            ->sortByDesc(fn (ClassMaterial $m) => $m->created_at?->format('Y-m-d H:i:s.u').$m->id)->values();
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

    /** @return array{meeting_id:string,kind:string,title:string,body:?string,url:?string,due_at:?Carbon} */
    private function validated(Request $request, ClassOffering $class): array
    {
        $in = $request->validate([
            'meetingId' => ['required', 'string', 'ulid'],
            'kind' => ['required', Rule::in(ClassMaterial::KINDS)],
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'body' => ['nullable', 'string', 'max:5000'],
            'url' => ['nullable', 'string', 'max:500', 'url:http,https'],
            'dueAt' => ['nullable', 'date'],
            'allowLate' => ['nullable', 'boolean'],
            'weight' => ['nullable', 'integer', 'between:0,10'],
        ]);
        if (! ClassMeeting::where('class_id', $class->id)->whereKey($in['meetingId'])->exists()) {
            throw ValidationException::withMessages(['meetingId' => 'Pertemuan tidak ditemukan di kelas ini.']);
        }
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
            'meeting_id' => $in['meetingId'],
            'kind' => $in['kind'],
            'title' => trim($in['title']),
            'body' => isset($in['body']) && trim($in['body']) !== '' ? $in['body'] : null,
            'url' => $in['url'] ?? null,
            'due_at' => empty($in['dueAt']) ? null : Carbon::parse($in['dueAt'], 'Asia/Jakarta')->utc(),
        ] + ($in['kind'] === 'tugas' && array_key_exists('allowLate', $in) ? ['allow_late' => (bool) $in['allowLate']] : [])
          + ($in['kind'] === 'tugas' && isset($in['weight']) ? ['weight' => (int) $in['weight']] : []);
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
        return ['kind' => $m->kind, 'title' => $m->title, 'url' => $m->url, 'dueAt' => $m->due_at?->toIso8601String(), 'classId' => $m->class_id, 'meetingId' => $m->meeting_id];
    }

    private function present(ClassMaterial $m): array
    {
        return [
            'id' => $m->id, 'classId' => $m->class_id, 'meetingId' => $m->meeting_id, 'meetingNumber' => $m->meeting?->number, 'commentCount' => (int) ($m->comments_count ?? $m->comments()->count()), 'kind' => $m->kind, 'title' => $m->title, 'body' => $m->body, 'url' => $m->url,
            'dueAt' => $m->due_at?->toIso8601String(), 'createdAt' => $m->created_at?->toIso8601String(), 'updatedAt' => $m->updated_at?->toIso8601String(),
            'allowLate' => (bool) $m->allow_late,
            'weight' => $m->weight,
            'file' => $m->file_path ? ['name' => $m->file_name, 'size' => $m->file_size, 'mime' => $m->file_mime] : null,
        ];
    }
}
