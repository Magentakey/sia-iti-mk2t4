<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\StudentProfile;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\Listing;
use App\Support\Notifier;
use App\Support\ProgramScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Biodata mahasiswa (data pribadi). NIK disimpan terenkripsi dan hanya dikirim tersamar. Mahasiswa mengisi sendiri;
 * perubahan apa pun membatalkan status valid sampai Staf Akademik memvalidasi lagi. Admin sengaja tanpa akses.
 * Audit mencatat nama field yang berubah, tidak pernah nilainya (R-01, I-01).
 */
class BiodataController extends Controller
{
    /** nama API => kolom */
    private const FIELDS = [
        'birthPlace' => 'birth_place', 'birthDate' => 'birth_date', 'gender' => 'gender', 'religion' => 'religion',
        'address' => 'address', 'city' => 'city', 'province' => 'province', 'postalCode' => 'postal_code', 'nik' => 'nik',
        'motherName' => 'mother_name', 'fatherName' => 'father_name', 'parentPhone' => 'parent_phone',
        'guardianName' => 'guardian_name', 'guardianPhone' => 'guardian_phone',
        'emergencyName' => 'emergency_name', 'emergencyPhone' => 'emergency_phone',
        'schoolName' => 'school_name', 'schoolYear' => 'school_year',
    ];

    /** Wajib lengkap sebelum bisa divalidasi. */
    private const REQUIRED = ['birthPlace', 'birthDate', 'gender', 'address', 'city', 'motherName', 'emergencyName', 'emergencyPhone'];

    public function mine(Request $request): JsonResponse
    {
        return ApiResponse::success(self::payload($request->user()));
    }

    public function update(Request $request): JsonResponse
    {
        $phone = ['nullable', 'string', 'regex:/^[0-9+\-\s]{6,30}$/'];
        $input = $request->validate([
            'birthPlace' => ['sometimes', 'nullable', 'string', 'max:80'],
            'birthDate' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before:today', 'after:1940-01-01'],
            'gender' => ['sometimes', 'nullable', Rule::in(['L', 'P'])],
            'religion' => ['sometimes', 'nullable', 'string', 'max:30'],
            'address' => ['sometimes', 'nullable', 'string', 'max:300'],
            'city' => ['sometimes', 'nullable', 'string', 'max:80'],
            'province' => ['sometimes', 'nullable', 'string', 'max:80'],
            'postalCode' => ['sometimes', 'nullable', 'digits:5'],
            'nik' => ['sometimes', 'nullable', 'digits:16'],
            'motherName' => ['sometimes', 'nullable', 'string', 'max:120'],
            'fatherName' => ['sometimes', 'nullable', 'string', 'max:120'],
            'parentPhone' => ['sometimes'] + $phone,
            'guardianName' => ['sometimes', 'nullable', 'string', 'max:120'],
            'guardianPhone' => ['sometimes'] + $phone,
            'emergencyName' => ['sometimes', 'nullable', 'string', 'max:120'],
            'emergencyPhone' => ['sometimes'] + $phone,
            'schoolName' => ['sometimes', 'nullable', 'string', 'max:120'],
            'schoolYear' => ['sometimes', 'nullable', 'integer', 'between:1990,'.now()->year],
        ]);
        $student = $request->user();

        $changed = DB::transaction(function () use ($request, $student, $input) {
            $profile = StudentProfile::where('student_id', $student->id)->lockForUpdate()->first() ?? new StudentProfile(['student_id' => $student->id]);
            $changed = [];
            foreach (self::FIELDS as $api => $col) {
                if (! array_key_exists($api, $input)) {
                    continue;
                }
                $new = is_string($input[$api]) && trim($input[$api]) === '' ? null : $input[$api];
                $old = $profile->{$col};
                $oldCmp = $old instanceof \DateTimeInterface ? $old->format('Y-m-d') : $old;
                if ((string) $oldCmp !== (string) $new) {
                    $profile->{$col} = $new;
                    $changed[] = $api;
                }
            }
            if ($changed !== []) {
                $profile->validated_at = null;
                $profile->validated_by = null;
                $profile->save();
                Audit::record('biodata.update', actor: $student, request: $request, objectType: 'student_profile', objectId: $student->id, new: ['fields' => $changed]);
            }

            return $changed;
        });

        return ApiResponse::success(self::payload($student->fresh()) + ['changed' => $changed], $changed === [] ? 'Tidak ada perubahan.' : 'Biodata disimpan. Status valid menunggu validasi Staf Akademik.');
    }

    /** Log perubahan biodata saya: waktu dan nama field, tanpa nilai. */
    public function log(Request $request): JsonResponse
    {
        $logs = AuditLog::where('object_type', 'student_profile')->where('object_id', $request->user()->id)->where('action', 'biodata.update')->orderByDesc('created_at')->limit(50)->get();

        return ApiResponse::success($logs->map(fn (AuditLog $l) => ['id' => $l->id, 'fields' => $l->new_values['fields'] ?? [], 'at' => $l->created_at?->toIso8601String()])->all());
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + ['status' => ['sometimes', Rule::in(['kosong', 'perlu_validasi', 'valid'])]]);
        $user = $request->user();
        $q = DB::table('users as u')->leftJoin('student_profiles as p', 'p.student_id', '=', 'u.id')
            ->where('u.role', Role::Mahasiswa->value)->where('u.status', 'aktif')
            ->when($user->role === Role::StafProdi, fn ($x) => $user->study_program_id === null ? $x->whereRaw('1 = 0') : $x->where('u.study_program_id', $user->study_program_id))
            ->when($request->query('status') === 'kosong', fn ($x) => $x->whereNull('p.id'))
            ->when($request->query('status') === 'perlu_validasi', fn ($x) => $x->whereNotNull('p.id')->whereNull('p.validated_at'))
            ->when($request->query('status') === 'valid', fn ($x) => $x->whereNotNull('p.validated_at'))
            ->when($request->query('q'), function ($x, $term) {
                $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
                $x->where(fn ($w) => $w->whereRaw("LOWER(u.name) LIKE ? ESCAPE '\\'", [$like])->orWhereRaw("LOWER(u.identity_number) LIKE ? ESCAPE '\\'", [$like]));
            })
            ->select('u.id', 'u.name', 'u.identity_number', 'p.id as profile_id', 'p.validated_at')->orderBy('u.name')->orderBy('u.id');
        $page = $q->paginate(Listing::perPage($request));

        return Listing::respond($page, fn ($r) => [
            'studentId' => $r->id, 'studentName' => $r->name, 'studentIdentity' => $r->identity_number,
            'status' => $r->profile_id === null ? 'kosong' : ($r->validated_at === null ? 'perlu_validasi' : 'valid'),
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $student = $this->student($request->user(), $id);
        Audit::record('biodata.view', actor: $request->user(), request: $request, objectType: 'student_profile', objectId: $student->id);

        return ApiResponse::success(['studentName' => $student->name, 'studentIdentity' => $student->identity_number] + self::payload($student));
    }

    public function validateProfile(Request $request, string $id): JsonResponse
    {
        $student = $this->student($request->user(), $id);
        $payload = self::payload($student);
        if (! $payload['complete']) {
            throw ValidationException::withMessages(['biodata' => 'Biodata belum lengkap: '.implode(', ', $payload['missing']).'.']);
        }
        DB::transaction(function () use ($request, $student) {
            $p = StudentProfile::where('student_id', $student->id)->lockForUpdate()->firstOrFail();
            $p->forceFill(['validated_at' => now(), 'validated_by' => $request->user()->id])->save();
            Audit::record('biodata.validate', actor: $request->user(), request: $request, objectType: 'student_profile', objectId: $student->id);
        });
        Notifier::safely(fn () => Notifier::send($student->id, 'biodata', 'Biodata Anda tervalidasi', 'Staf Akademik telah memvalidasi biodata Anda.', '/biodata'));

        return ApiResponse::success(['studentName' => $student->name, 'studentIdentity' => $student->identity_number] + self::payload($student->fresh()), 'Biodata divalidasi.');
    }

    private function student(User $viewer, string $id): User
    {
        $student = User::where('role', Role::Mahasiswa->value)->findOrFail($id);
        ProgramScope::hideUnlessManageable($viewer, $student->study_program_id);

        return $student;
    }

    public static function payload(User $student): array
    {
        $p = StudentProfile::where('student_id', $student->id)->first();
        $out = [];
        foreach (self::FIELDS as $api => $col) {
            $v = $p?->{$col};
            $out[$api] = match (true) {
                $v === null => null,
                $api === 'nik' => str_repeat('•', 12).substr((string) $v, -4),   // tersamar; nilai penuh tidak pernah dikirim
                $v instanceof \DateTimeInterface => $v->format('Y-m-d'),
                default => $v,
            };
        }
        $missing = array_values(array_filter(self::REQUIRED, fn ($k) => $out[$k] === null));
        $labels = ['birthPlace' => 'tempat lahir', 'birthDate' => 'tanggal lahir', 'gender' => 'jenis kelamin', 'address' => 'alamat', 'city' => 'kota', 'motherName' => 'nama ibu', 'emergencyName' => 'kontak darurat', 'emergencyPhone' => 'telepon darurat'];

        return $out + [
            'status' => $p === null ? 'kosong' : ($p->validated_at === null ? 'perlu_validasi' : 'valid'),
            'validatedAt' => $p?->validated_at?->toIso8601String(),
            'complete' => $missing === [], 'missing' => array_map(fn ($k) => $labels[$k], $missing),
        ];
    }
}
