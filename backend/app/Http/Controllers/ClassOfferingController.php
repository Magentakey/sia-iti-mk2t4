<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\ClassDuration;
use App\Support\Listing;
use App\Support\MeetingChange;
use App\Support\ProgramScope;
use App\Support\ScheduleRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClassOfferingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + [
            'periodId' => ['sometimes', 'string', 'ulid'],
            'studyProgramId' => ['sometimes', 'string', 'ulid'],
            'lecturerId' => ['sometimes', 'string', 'ulid'],
            'gradesLocked' => ['sometimes', 'boolean'],
        ]);

        // Mahasiswa hanya melihat kelas prodinya dan kelas gabungan yang mengikutsertakannya (I-02); role lain terbuka sebagai referensi.
        $query = ClassOffering::with(['course', 'period', 'lecturer', 'studyProgram', 'participantPrograms', 'schedules.room']);
        if ($request->user()->role === Role::Mahasiswa) {
            $query->openToProgram($request->user()->study_program_id);
        }

        $page = $query
            ->when($request->query('periodId'), fn ($q, $v) => $q->where('period_id', $v))
            ->when($request->query('studyProgramId'), fn ($q, $v) => $q->openToProgram($v))
            ->when($request->query('lecturerId'), fn ($q, $v) => $q->where('lecturer_id', $v))
            ->when($request->boolean('gradesLocked'), fn ($q) => $q->whereNotNull('grades_locked_at'))
            ->orderBy('course_id')
            ->orderBy('name')
            ->paginate(Listing::perPage($request));

        return Listing::respond($page, fn (ClassOffering $c) => $this->item($c));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $class = ClassOffering::with(['course', 'period', 'lecturer', 'studyProgram', 'participantPrograms', 'schedules.room'])->findOrFail($id);
        if ($request->user()->role === Role::Mahasiswa) {
            $class->hideUnlessOpenTo($request->user()->study_program_id);
        }

        return ApiResponse::success($this->item($class));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $programIds = $data['program_ids'] ?? null;
        unset($data['program_ids']);
        if ($data['is_joint'] ?? false) {
            $this->resolveJoint($request, $data, $programIds);
            $data['study_program_id'] = null;
        } else {
            if ($programIds !== null) {
                throw ValidationException::withMessages(['programIds' => 'Daftar prodi peserta hanya untuk kelas gabungan.']);
            }
            $data['is_joint'] = false;
            $data['study_program_id'] = $this->resolveProgram($request, $data);
        }
        $this->checkUnique($data);
        $this->checkPeriodOpen($data['period_id']);

        $class = DB::transaction(function () use ($data, $programIds) {
            $created = ClassOffering::create($data);
            if ($programIds !== null) {
                $created->participantPrograms()->sync($programIds);
            }

            return $created;
        });

        Audit::record('class_offering.create', actor: $request->user(), request: $request, objectType: 'class_offering', objectId: $class->id, new: $data + ['program_ids' => $programIds]);

        return ApiResponse::success($this->item($class->refresh()->load(['course', 'period', 'lecturer', 'studyProgram', 'participantPrograms', 'schedules.room'])), 'Kelas ditambahkan.', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $class = ClassOffering::with('period')->findOrFail($id);
        // Staf Prodi hanya mengubah kelas prodinya; selain itu dijawab 404.
        ProgramScope::hideUnlessManageable($request->user(), $class->study_program_id);

        // Periode yang sudah selesai terkunci: kelas di dalamnya tidak bisa diubah lagi.
        if ($class->period->status === 'selesai') {
            return ApiResponse::error('Periode sudah selesai, kelas tidak dapat diubah.', 409, 'period_closed');
        }

        $data = $this->validated($request, $class);
        $programIds = $data['program_ids'] ?? null;
        unset($data['program_ids']);
        $currentIds = $class->is_joint ? $class->participantPrograms()->pluck('study_programs.id')->all() : [];
        if ($programIds !== null) {
            if (! $class->is_joint) {
                throw ValidationException::withMessages(['programIds' => 'Daftar prodi peserta hanya untuk kelas gabungan.']);
            }
            $this->assertCanDropPrograms($class, $currentIds, $programIds);
        }

        // Nilai sudah dikunci: mata kuliah, periode, dan dosen pengampu tidak boleh berpindah (R-02).
        if ($class->grades_locked_at !== null
            && (isset($data['course_id']) && $data['course_id'] !== $class->course_id
                || isset($data['period_id']) && $data['period_id'] !== $class->period_id
                || isset($data['lecturer_id']) && $data['lecturer_id'] !== $class->lecturer_id)) {
            return ApiResponse::error('Nilai kelas sudah dikunci, mata kuliah, periode, dan dosen pengampunya tidak dapat diubah.', 409, 'grades_locked');
        }

        // Kelas yang sudah dipilih di KRS: periode dan mata kuliahnya tidak boleh berpindah (T-01).
        if ((isset($data['period_id']) && $data['period_id'] !== $class->period_id || isset($data['course_id']) && $data['course_id'] !== $class->course_id)
            && DB::table('krs_items')->where('class_id', $class->id)->exists()) {
            return ApiResponse::error('Kelas sudah dipilih dalam KRS, periode dan mata kuliahnya tidak dapat diubah.', 409, 'class_in_use');
        }

        if (isset($data['period_id'])) {
            $this->checkPeriodOpen($data['period_id']);
        }
        if ($class->is_joint) {
            if (isset($data['course_id']) || $programIds !== null) {
                $this->assertJointCourse($data['course_id'] ?? $class->course_id, $programIds ?? $currentIds);
            }
        } elseif (isset($data['course_id'])) {
            $this->assertCourseFits($data['course_id'], $class->study_program_id);
        }

        $this->checkUnique(array_merge($class->only(['course_id', 'period_id', 'name']), $data), $class);

        // Kuota tidak boleh di bawah jumlah kursi yang sudah terisi (BR kuota).
        if (isset($data['quota']) && $data['quota'] < $class->filled) {
            throw ValidationException::withMessages(['quota' => "Kuota tidak boleh kurang dari jumlah terisi ({$class->filled})."]);
        }

        // Jadwal sudah ada: kuota harus muat di ruangnya dan dosen pengganti tidak boleh bentrok (diperiksa dalam kunci periode).
        if (isset($data['quota']) || isset($data['lecturer_id'])) {
            ScheduleRules::lockPeriod($class->period_id);
            if (isset($data['quota'])) {
                ScheduleRules::assertQuotaFits($class, $data['quota']);
            }
            if (isset($data['lecturer_id']) && $data['lecturer_id'] !== $class->lecturer_id) {
                ScheduleRules::assertLecturerFree($class, $data['lecturer_id']);
            }
        }

        $old = $class->only(array_keys($data));
        $oldLecturer = $class->lecturer_id;
        $class->update($data);
        if ($programIds !== null) {
            $class->participantPrograms()->sync($programIds);
            $old['program_ids'] = $currentIds;
            $data['program_ids'] = $programIds;
        }
        if ($class->lecturer_id !== $oldLecturer) {
            MeetingChange::lecturerChanged($class, $oldLecturer, $class->lecturer_id);
        }

        Audit::record('class_offering.update', actor: $request->user(), request: $request, objectType: 'class_offering', objectId: $class->id, old: $old, new: $data);

        return ApiResponse::success($this->item($class->load(['course', 'period', 'lecturer', 'studyProgram', 'participantPrograms', 'schedules.room'])), 'Kelas diperbarui.');
    }

    private function validated(Request $request, ?ClassOffering $current = null): array
    {
        $required = $current ? 'sometimes' : 'required';

        $input = $request->validate([
            'courseId' => [$required, 'string', 'ulid', Rule::exists('courses', 'id')],
            'periodId' => [$required, 'string', 'ulid', Rule::exists('academic_periods', 'id')],
            // Satu dosen per kelas; hanya akun Dosen yang aktif.
            'lecturerId' => [$required, 'string', 'ulid', Rule::exists('users', 'id')->where(
                fn ($q) => $q->where('role', Role::Dosen->value)->where('status', 'aktif')
            )],
            'name' => [$required, 'string', 'regex:/^[A-Za-z0-9 _-]{1,20}$/'],
            'quota' => [$required, 'integer', 'min:1', 'max:500'],
            // Hanya dipakai saat membuat kelas; prodi kelas tidak berubah setelahnya.
            'studyProgramId' => [$current ? 'prohibited' : 'sometimes', 'nullable', 'string', 'ulid', Rule::exists('study_programs', 'id')],
            // Kelas gabungan (hanya saat membuat): peserta dari beberapa prodi. Daftar pesertanya boleh diubah kemudian.
            'isJoint' => [$current ? 'prohibited' : 'sometimes', 'boolean'],
            'programIds' => ['sometimes', 'array', 'min:2', 'max:10'],
            'programIds.*' => ['string', 'ulid', 'distinct', Rule::exists('study_programs', 'id')],
        ]);

        $map = ['courseId' => 'course_id', 'periodId' => 'period_id', 'lecturerId' => 'lecturer_id', 'name' => 'name', 'quota' => 'quota', 'studyProgramId' => 'requested_program_id', 'isJoint' => 'is_joint', 'programIds' => 'program_ids'];
        $data = [];
        foreach ($input as $key => $value) {
            $data[$map[$key]] = $value;
        }

        return $data;
    }

    /**
     * Prodi kelas: Staf Prodi selalu prodinya sendiri (meminta prodi lain ditolak 403); role lain memakai
     * studyProgramId, lalu prodi mata kuliah, lalu prodi dosen. Kelas tanpa prodi tidak boleh ada.
     */
    private function resolveProgram(Request $request, array &$data): string
    {
        $hasRequested = array_key_exists('requested_program_id', $data);
        $requested = $data['requested_program_id'] ?? null;
        unset($data['requested_program_id']);

        $programId = ProgramScope::forCreate($request->user(), $hasRequested, $requested)
            ?? Course::whereKey($data['course_id'])->value('study_program_id')
            ?? User::whereKey($data['lecturer_id'])->value('study_program_id');

        if ($programId === null) {
            throw ValidationException::withMessages(['studyProgramId' => 'Program studi kelas wajib diisi.']);
        }

        $this->assertCourseFits($data['course_id'], $programId);

        return $programId;
    }

    /** Kelas gabungan hanya dibuat Staf Akademik atau Admin, tanpa prodi tunggal, dengan prodi peserta (minimal 2). */
    private function resolveJoint(Request $request, array &$data, ?array $programIds): void
    {
        if ($request->user()->role === Role::StafProdi) {
            throw new AuthorizationException('Kelas gabungan lintas prodi hanya dibuat Staf Akademik.');
        }
        if (($data['requested_program_id'] ?? null) !== null) {
            throw ValidationException::withMessages(['studyProgramId' => 'Kelas gabungan tidak punya prodi tunggal.']);
        }
        unset($data['requested_program_id']);
        if ($programIds === null) {
            throw ValidationException::withMessages(['programIds' => 'Pilih minimal dua prodi peserta kelas gabungan.']);
        }
        $this->assertJointCourse($data['course_id'], $programIds);
    }

    /** Mata kuliah kelas gabungan: umum, atau milik salah satu prodi peserta. */
    private function assertJointCourse(string $courseId, array $programIds): void
    {
        $owner = Course::whereKey($courseId)->value('study_program_id');

        if ($owner !== null && ! in_array($owner, $programIds, true)) {
            throw ValidationException::withMessages(['courseId' => 'Mata kuliah ini milik prodi yang bukan peserta kelas gabungan.']);
        }
    }

    /** Prodi yang sudah punya KRS aktif di kelas ini tidak boleh dikeluarkan dari daftar peserta. */
    private function assertCanDropPrograms(ClassOffering $class, array $current, array $new): void
    {
        $removed = array_values(array_diff($current, $new));
        if ($removed === []) {
            return;
        }
        $inUse = DB::table('krs_items as i')->join('krs as k', 'k.id', '=', 'i.krs_id')->join('users as u', 'u.id', '=', 'k.student_id')
            ->where('i.class_id', $class->id)->whereIn('k.status', ['diajukan', 'disetujui_pa', 'disetujui'])
            ->whereIn('u.study_program_id', $removed)->exists();
        if ($inUse) {
            throw ValidationException::withMessages(['programIds' => 'Prodi yang mahasiswanya sudah mengambil kelas ini tidak dapat dikeluarkan.']);
        }
    }

    /** Mata kuliah milik prodi lain tidak boleh dibuka sebagai kelas prodi ini; mata kuliah umum boleh. */
    private function assertCourseFits(string $courseId, string $programId): void
    {
        $owner = Course::whereKey($courseId)->value('study_program_id');

        if ($owner !== null && $owner !== $programId) {
            throw ValidationException::withMessages(['courseId' => 'Mata kuliah ini milik program studi lain.']);
        }
    }

    private function checkPeriodOpen(string $periodId): void
    {
        if (AcademicPeriod::whereKey($periodId)->where('status', 'selesai')->exists()) {
            throw ValidationException::withMessages(['periodId' => 'Periode sudah selesai, tidak dapat dipakai untuk kelas.']);
        }
    }

    private function checkUnique(array $data, ?ClassOffering $current = null): void
    {
        $exists = ClassOffering::where('course_id', $data['course_id'])
            ->where('period_id', $data['period_id'])
            ->where('name', $data['name'])
            ->when($current, fn ($q) => $q->where('id', '!=', $current->id))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['name' => 'Nama kelas sudah dipakai untuk mata kuliah dan periode ini.']);
        }
    }

    private function item(ClassOffering $c): array
    {
        return [
            'id' => $c->id,
            'courseId' => $c->course_id,
            'periodId' => $c->period_id,
            'lecturerId' => $c->lecturer_id,
            'courseCode' => $c->course?->code,
            'courseName' => $c->course?->name,
            'courseCredits' => $c->course?->credits,
            'defaultMinutes' => ClassDuration::minutes($c->course?->credits),
            'periodLabel' => $c->period ? "{$c->period->academic_year} {$c->period->semester}" : null,
            'lecturerName' => $c->lecturer?->name,
            'studyProgramId' => $c->study_program_id,
            'studyProgramCode' => $c->studyProgram?->code,
            'isJoint' => $c->is_joint,
            'programIds' => $c->is_joint && $c->relationLoaded('participantPrograms') ? $c->participantPrograms->pluck('id')->sort()->values()->all() : [],
            'programCodes' => $c->is_joint && $c->relationLoaded('participantPrograms') ? $c->participantPrograms->pluck('code')->sort()->values()->all() : [],
            'name' => $c->name,
            'quota' => $c->quota,
            'filled' => $c->filled,
            'gradesLocked' => $c->grades_locked_at !== null,
            'schedule' => $c->relationLoaded('schedules')
                ? $c->schedules->map(fn ($s) => ScheduleController::slot($s))->all()
                : [],
        ];
    }
}
