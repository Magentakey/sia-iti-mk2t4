<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\ActivityEvidence;
use App\Models\StudentActivity;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\EvidenceFile;
use App\Support\ProgramScope;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Berkas bukti pengajuan SKKM: maksimal 3 per pengajuan (sertifikat, foto kegiatan, surat tugas), pdf atau gambar,
 * 5 MB. Mahasiswa pemilik mengunggah dan menghapus selagi belum disetujui. Pembaca: pemilik, Staf PKA, Staf Akademik,
 * Staf Prodi (prodi mahasiswa), dan Dosen terkait; selain itu 404. Berkas selalu diunduh, tidak dibuka.
 */
class ActivityEvidenceController extends Controller
{
    public const MAX_FILES = 3;

    public function upload(Request $request, string $id): JsonResponse
    {
        $a = $this->ownEditable($request->user(), $id);
        $request->validate(['file' => ['required', 'file', 'max:'.EvidenceFile::MAX_KB, 'mimes:'.implode(',', array_keys(EvidenceFile::TYPES)).',jpeg']]);

        $file = $request->file('file');
        $ext = strtolower((string) $file->guessExtension());
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;
        if (! isset(EvidenceFile::TYPES[$ext])) {
            throw ValidationException::withMessages(['file' => 'Jenis berkas tidak diterima.']);
        }

        $dir = "evidence/activity/{$a->student_id}";
        $name = Str::ulid().'.'.$ext;
        Storage::disk('local')->putFileAs($dir, $file, $name);
        $shown = Str::limit(trim((string) preg_replace('/[^\p{L}\p{N}\-_. ()]/u', '_', basename($file->getClientOriginalName()))), 150, '');

        try {
            $e = DB::transaction(function () use ($request, $a, $dir, $name, $ext, $shown, $file) {
                $locked = StudentActivity::whereKey($a->id)->lockForUpdate()->firstOrFail();
                $this->assertOpen($locked);
                if (ActivityEvidence::where('activity_id', $a->id)->count() >= self::MAX_FILES) {
                    throw ValidationException::withMessages(['file' => 'Maksimal '.self::MAX_FILES.' berkas bukti per kegiatan.']);
                }
                $e = ActivityEvidence::create([
                    'activity_id' => $a->id, 'file_path' => "{$dir}/{$name}", 'file_name' => $shown !== '' ? $shown : "berkas.{$ext}",
                    'file_mime' => EvidenceFile::TYPES[$ext], 'file_size' => (int) $file->getSize(),
                ]);
                Audit::record('activity.file_upload', actor: $request->user(), request: $request, objectType: 'student_activities', objectId: $a->id,
                    new: ['fileName' => $e->file_name, 'fileSize' => $e->file_size]);

                return $e;
            });
        } catch (Throwable $t) {
            Storage::disk('local')->delete("{$dir}/{$name}");
            throw $t;
        }

        return ApiResponse::success(['file' => self::meta($e), 'files' => self::files($a->id)], 'Berkas tersimpan', 201);
    }

    public function delete(Request $request, string $id, string $evidenceId): JsonResponse
    {
        $a = $this->ownEditable($request->user(), $id);
        $e = ActivityEvidence::where('activity_id', $a->id)->findOrFail($evidenceId);

        DB::transaction(function () use ($request, $a, $e) {
            Audit::record('activity.file_delete', actor: $request->user(), request: $request, objectType: 'student_activities', objectId: $a->id, old: ['fileName' => $e->file_name]);
            $e->delete();
            EvidenceFile::forget($e->file_path);
        });

        return ApiResponse::success(['files' => self::files($a->id)], 'Berkas dihapus');
    }

    public function download(Request $request, string $id, string $evidenceId)
    {
        $user = $request->user();
        $a = StudentActivity::findOrFail($id);
        $e = ActivityEvidence::where('activity_id', $a->id)->findOrFail($evidenceId);
        $allowed = match ($user->role) {
            Role::Mahasiswa => $a->student_id === $user->id,
            Role::StafPka, Role::StafAkademik, Role::StafProdi => true,
            Role::Dosen => $a->lecturer_id === $user->id,
            default => false,
        };
        if (! $allowed || ! Storage::disk('local')->exists($e->file_path)) {
            throw new ModelNotFoundException;
        }
        if ($user->role === Role::StafProdi) {
            ProgramScope::hideUnlessManageable($user, User::whereKey($a->student_id)->value('study_program_id'));
        }

        return Storage::disk('local')->download($e->file_path, $e->file_name, ['Content-Type' => $e->file_mime, 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Daftar berkas satu pengajuan tanpa path penyimpanan. */
    public static function files(string $activityId): array
    {
        return ActivityEvidence::where('activity_id', $activityId)->orderBy('created_at')->orderBy('id')->get()->map(fn ($e) => self::meta($e))->all();
    }

    public static function meta(ActivityEvidence $e): array
    {
        return ['id' => $e->id, 'name' => $e->file_name, 'size' => (int) $e->file_size, 'mime' => $e->file_mime];
    }

    /** Milik sendiri dan belum disetujui; milik orang lain 404. */
    private function ownEditable(User $user, string $id): StudentActivity
    {
        $a = StudentActivity::where('student_id', $user->id)->findOrFail($id);
        $this->assertOpen($a);

        return $a;
    }

    private function assertOpen(StudentActivity $a): void
    {
        if ($a->status === 'disetujui') {
            throw new HttpResponseException(ApiResponse::error('Berkas tidak bisa diubah karena data sudah diputuskan.', 409, 'locked'));
        }
    }
}
