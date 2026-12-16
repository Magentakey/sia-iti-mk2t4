<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AdvisorAssignment;
use App\Models\ClassOffering;
use App\Models\User;
use App\Support\AcademicRelations;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\InactiveStudentKrs;
use App\Support\Listing;
use App\Support\Sessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Pengelolaan akun (izin user.manage, hanya Admin). */
class UserController extends Controller
{
    private const STATUSES = ['aktif', 'nonaktif'];

    /** Role yang wajib punya program studi. */
    private const NEEDS_PRODI = [Role::StafProdi, Role::Dosen, Role::Mahasiswa];

    /** Kolom yang dicatat di audit log (password tidak pernah ikut). */
    private const AUDITED = ['username', 'name', 'email', 'role', 'status', 'study_program_id', 'identity_number', 'phone', 'entry_year'];

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + [
            'role' => ['sometimes', Rule::enum(Role::class)],
            'status' => ['sometimes', Rule::in(self::STATUSES)],
            'studyProgramId' => ['sometimes', 'string', 'max:26'],
        ]);

        $query = User::query();

        foreach (['role' => 'role', 'status' => 'status', 'studyProgramId' => 'study_program_id'] as $param => $column) {
            if ($request->filled($param)) {
                $query->where($column, $request->query($param));
            }
        }

        $page = Listing::search($query, ['username', 'name', 'email', 'identity_number'], $request->query('q'))
            ->orderBy('username')
            ->paginate(Listing::perPage($request));

        return Listing::respond($page, fn (User $u) => $this->item($u));
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::success($this->item(User::findOrFail($id)));
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'username' => ['required', 'string', 'regex:/^[a-z0-9._-]{3,50}$/', 'unique:users,username'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::enum(Role::class)],
            'status' => ['sometimes', Rule::in(self::STATUSES)],
            'studyProgramId' => ['nullable', 'exists:study_programs,id'],
            'identityNumber' => ['nullable', 'string', 'regex:/^[A-Za-z0-9.-]{3,30}$/', 'unique:users,identity_number'],
            'phone' => ['nullable', 'string', 'regex:/^[0-9+ -]{5,20}$/'],
            'entryYear' => ['nullable', 'integer', 'between:2000,2100'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
        ]);

        $this->requireProdi(Role::from($input['role']), $input['studyProgramId'] ?? null);

        $user = User::create([
            'username' => $input['username'],
            'name' => $input['name'],
            'email' => $input['email'] ?? null,
            'role' => $input['role'],
            'status' => $input['status'] ?? 'aktif',
            'study_program_id' => $input['studyProgramId'] ?? null,
            'identity_number' => $input['identityNumber'] ?? null,
            'phone' => $input['phone'] ?? null,
            'entry_year' => ($input['role'] === Role::Mahasiswa->value) ? ($input['entryYear'] ?? null) : null,
            'password' => $input['password'],
        ]);

        Audit::record('user.create', actor: $request->user(), request: $request, objectType: 'user', objectId: $user->id, new: $this->audited($user));

        return ApiResponse::success($this->item($user), 'Akun ditambahkan.', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $user = User::findOrFail($id);

        $input = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['sometimes', Rule::enum(Role::class)],
            'status' => ['sometimes', Rule::in(self::STATUSES)],
            'studyProgramId' => ['sometimes', 'nullable', 'exists:study_programs,id'],
            'identityNumber' => ['sometimes', 'nullable', 'string', 'regex:/^[A-Za-z0-9.-]{3,30}$/', Rule::unique('users', 'identity_number')->ignore($user->id)],
            'phone' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9+ -]{5,20}$/'],
            'entryYear' => ['sometimes', 'nullable', 'integer', 'between:2000,2100'],
        ]);

        $newRole = isset($input['role']) ? Role::from($input['role']) : $user->role;
        $newStatus = $input['status'] ?? $user->status;
        $newProdi = array_key_exists('studyProgramId', $input) ? $input['studyProgramId'] : $user->study_program_id;
        $roleChanged = $newRole !== $user->role;
        $deactivated = $newStatus !== 'aktif' && $user->status === 'aktif';

        // Admin tidak boleh mengubah role atau menonaktifkan akunnya sendiri (cegah terkunci dan eskalasi diam-diam).
        if ($user->id === $request->user()->id) {
            if ($roleChanged) {
                throw ValidationException::withMessages(['role' => 'Role akun sendiri tidak bisa diubah.']);
            }
            if ($newStatus !== $user->status) {
                throw ValidationException::withMessages(['status' => 'Akun sendiri tidak bisa dinonaktifkan.']);
            }
        }

        $this->requireProdi($newRole, $newProdi);

        if ($roleChanged && $user->role === Role::Dosen && ClassOffering::where('lecturer_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['role' => 'Dosen masih mengampu kelas. Pindahkan kelasnya dulu.']);
        }

        $wasStudent = $user->role === Role::Mahasiswa;
        $prodiChanged = $newProdi !== $user->study_program_id;
        if ($user->role === Role::Dosen && ($roleChanged || $deactivated || $prodiChanged)) {
            if (AcademicRelations::isKaprodi($user)) {
                throw ValidationException::withMessages([$roleChanged ? 'role' : ($deactivated ? 'status' : 'studyProgramId') => 'Dosen ini Kaprodi. Lepaskan jabatan Kaprodi dulu.']);
            }
            if (AcademicRelations::isDosenPa($user)) {
                throw ValidationException::withMessages([$roleChanged ? 'role' : ($deactivated ? 'status' : 'studyProgramId') => 'Dosen ini masih Dosen PA. Akhiri penugasannya dulu.']);
            }
        }

        $old = $this->audited($user);

        $user->update(array_filter([
            'name' => $input['name'] ?? null,
            'role' => $input['role'] ?? null,
            'status' => $input['status'] ?? null,
        ], fn ($v) => $v !== null) + $this->nullable($input, [
            'email' => 'email', 'studyProgramId' => 'study_program_id',
            'identityNumber' => 'identity_number', 'phone' => 'phone', 'entryYear' => 'entry_year',
        ]));

        // Mahasiswa yang dinonaktifkan atau berganti role tidak lagi punya Dosen PA aktif.
        if ($wasStudent && ($roleChanged || $deactivated)) {
            AdvisorAssignment::where('student_id', $user->id)->whereNull('ended_at')->update(['ended_at' => now()]);
            // KRS yang menunggu keputusan ditarik menjadi draf: kursi dilepas dan antrean Dosen PA dan Staf Prodi bersih.
            InactiveStudentKrs::withdrawFor($user, $request->user(), $request);
        }

        // Role berubah atau akun dinonaktifkan: semua token dicabut agar berlaku seketika.
        if ($roleChanged || $deactivated) {
            Sessions::revokeAll($user);
        }

        Audit::record('user.update', actor: $request->user(), request: $request, objectType: 'user', objectId: $user->id, old: $old, new: $this->audited($user));

        return ApiResponse::success($this->item($user), 'Akun diperbarui.');
    }

    public function resetPassword(Request $request, string $id): JsonResponse
    {
        $user = User::findOrFail($id);

        $data = $request->validate(['password' => ['required', 'string', 'min:8', 'max:255']]);

        $user->update(['password' => $data['password']]);
        Sessions::revokeAll($user);

        Audit::record('user.password_reset', actor: $request->user(), request: $request, objectType: 'user', objectId: $user->id);

        return ApiResponse::success(null, 'Password diatur ulang.');
    }

    private function requireProdi(Role $role, ?string $prodiId): void
    {
        if (in_array($role, self::NEEDS_PRODI, true) && $prodiId === null) {
            throw ValidationException::withMessages(['studyProgramId' => 'Program studi wajib untuk role ini.']);
        }
    }

    /** Field opsional yang boleh diisi null; hanya yang dikirim yang dipetakan. */
    private function nullable(array $input, array $map): array
    {
        $out = [];
        foreach ($map as $param => $column) {
            if (array_key_exists($param, $input)) {
                $out[$column] = $input[$param];
            }
        }

        return $out;
    }

    private function audited(User $user): array
    {
        $values = $user->only(self::AUDITED);
        $values['role'] = $user->role->value;

        return $values;
    }

    private function item(User $u): array
    {
        return [
            'id' => $u->id,
            'username' => $u->username,
            'name' => $u->name,
            'role' => $u->role->value,
            'status' => $u->status,
            'identityNumber' => $u->identity_number,
            'email' => $u->email,
            'googleEmail' => $u->google_email,
            'phone' => $u->phone,
            'studyProgramId' => $u->study_program_id,
            'entryYear' => $u->entry_year,
            'createdAt' => $u->created_at?->toIso8601String(),
        ];
    }
}
