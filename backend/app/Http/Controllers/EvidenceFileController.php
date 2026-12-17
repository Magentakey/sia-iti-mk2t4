<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\FinalProject;
use App\Models\FinalProjectStaff;
use App\Models\StudentActivity;
use App\Models\SupportActivity;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\EvidenceFile;
use App\Support\ProgramScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Berkas untuk aktivitas dan prestasi (kind=activity), kegiatan pendukung (kind=support), dan proposal atau naskah
 * tugas akhir (kind=final). Mahasiswa pemilik mengunggah, mengganti, atau menghapus selagi data belum selesai diputuskan;
 * pembaca: pemilik, Staf Akademik, Staf Prodi (prodi mahasiswa), Dosen pembimbing (kegiatan pendukung) atau Dosen yang
 * ditugaskan (tugas akhir), dan Admin serta Dekan (tugas akhir). Selain itu 404. Berkas selalu diunduh, tidak dibuka.
 */
class EvidenceFileController extends Controller
{
    public function upload(Request $request, string $id, string $kind): JsonResponse
    {
        [$row, $prefix] = $this->ownEditable($request->user(), $id, $kind);
        $request->validate(['file' => ['required', 'file', 'max:'.EvidenceFile::MAX_KB, 'mimes:'.implode(',', array_keys(EvidenceFile::TYPES)).',jpeg']]);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $ext = strtolower((string) $file->guessExtension());
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;
        if (! isset(EvidenceFile::TYPES[$ext])) {
            throw ValidationException::withMessages(['file' => 'Jenis berkas tidak diterima.']);
        }

        $old = $row->file_path;
        $dir = "evidence/{$kind}/{$row->student_id}";
        $name = Str::ulid().'.'.$ext;
        Storage::disk('local')->putFileAs($dir, $file, $name);
        $shown = Str::limit(trim((string) preg_replace('/[^\p{L}\p{N}\-_. ()]/u', '_', basename($file->getClientOriginalName()))), 150, '');

        DB::transaction(function () use ($request, $row, $prefix, $dir, $name, $ext, $shown, $file, $old) {
            $row->update(['file_path' => "{$dir}/{$name}", 'file_name' => $shown !== '' ? $shown : "berkas.{$ext}", 'file_mime' => EvidenceFile::TYPES[$ext], 'file_size' => (int) $file->getSize()]);
            Audit::record("{$prefix}.file_upload", actor: $request->user(), request: $request, objectType: $row->getTable(), objectId: $row->id,
                new: ['fileName' => $row->file_name, 'fileSize' => $row->file_size], old: $old ? ['replaced' => true] : null);
            EvidenceFile::forget($old);
        });

        return ApiResponse::success(['file' => EvidenceFile::meta($row->refresh())], 'Berkas tersimpan');
    }

    public function delete(Request $request, string $id, string $kind): JsonResponse
    {
        [$row, $prefix] = $this->ownEditable($request->user(), $id, $kind);
        $path = $row->file_path;
        if (! $path) {
            throw new ModelNotFoundException;
        }

        DB::transaction(function () use ($request, $row, $prefix, $path) {
            Audit::record("{$prefix}.file_delete", actor: $request->user(), request: $request, objectType: $row->getTable(), objectId: $row->id, old: ['fileName' => $row->file_name]);
            $row->update(['file_path' => null, 'file_name' => null, 'file_mime' => null, 'file_size' => null]);
            EvidenceFile::forget($path);
        });

        return ApiResponse::success(['file' => null], 'Berkas dihapus');
    }

    public function download(Request $request, string $id, string $kind)
    {
        $user = $request->user();
        $row = $this->model($kind)::findOrFail($id);
        $student = User::whereKey($row->student_id)->first(['id', 'study_program_id']);
        $allowed = match ($user->role) {
            Role::Mahasiswa => $row->student_id === $user->id,
            Role::StafAkademik, Role::StafProdi => true,
            Role::Admin, Role::Dekan => $kind === 'final',
            Role::Dosen => match ($kind) {
                'support' => $row->supervisor_id === $user->id,
                'final' => FinalProjectStaff::where('project_id', $row->id)->where('lecturer_id', $user->id)->exists(),
                default => false,
            },
            default => false,
        };
        if (! $allowed || ! $row->file_path || ! Storage::disk('local')->exists($row->file_path)) {
            throw new ModelNotFoundException;
        }
        if (in_array($user->role, [Role::StafAkademik, Role::StafProdi], true)) {
            ProgramScope::hideUnlessManageable($user, $student?->study_program_id);
        }

        return Storage::disk('local')->download($row->file_path, $row->file_name, ['Content-Type' => $row->file_mime, 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Milik sendiri dan masih bisa diubah: aktivitas selain yang disetujui, kegiatan hanya yang diajukan, tugas akhir selama belum lulus atau tidak lulus sidang. */
    private function ownEditable(User $user, string $id, string $kind): array
    {
        $row = $this->model($kind)::where('student_id', $user->id)->findOrFail($id);
        $open = match ($kind) {
            'activity' => $row->status !== 'disetujui',
            'final' => ! in_array($row->status, ['lulus', 'tidak_lulus'], true),
            default => $row->status === 'diajukan',
        };
        if (! $open) {
            throw new HttpResponseException(ApiResponse::error('Berkas tidak bisa diubah karena data sudah diputuskan.', 409, 'locked'));
        }

        return [$row, $kind];
    }

    /** @return class-string<Model> */
    private function model(string $kind): string
    {
        return match ($kind) {
            'support' => SupportActivity::class,
            'final' => FinalProject::class,
            default => StudentActivity::class,
        };
    }
}
