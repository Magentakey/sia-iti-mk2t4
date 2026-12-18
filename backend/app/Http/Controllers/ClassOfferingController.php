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
        ]);

        // Mahasiswa hanya melihat kelas program studinya sendiri (I-02); role lain terbuka sebagai referensi.
        $query = ClassOffering::with(['course', 'period', 'lecturer', 'studyProgram', 'schedules.room']);
        if ($request->user()->role === Role::Mahasiswa) {
            ProgramScope::limitToOwn($request->user(), $query);
        }

        $page = $query
            ->when($request->query('periodId'), fn ($q, $v) => $q->where('period_id', $v))
            ->when($request->query('studyProgramId'), fn ($q, $v) => $q->where('study_program_id', $v))
            ->when($request->query('lecturerId'), fn ($q, $v) => $q->where('lecturer_id', $v))
            ->orderBy('course_id')
            ->orderBy('name')
            ->paginate(Listing::perPage($request));

        return Listing::respond($page, fn (ClassOffering $c) => $this->item($c));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $class = ClassOffering::with(['course', 'period', 'lecturer', 'studyProgram', 'schedules.room'])->findOrFail($id);
        if ($request->user()->role === Role::Mahasiswa) {
            ProgramScope::hideUnlessReadable($request->user(), $class->study_program_id);
        }

        return ApiResponse::success($this->item($class));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $programId = $this->resolveProgram($request, $data);
        $data['study_program_id'] = $programId;
        $this->checkUnique($data);
        $this->checkPeriodOpen($data['period_id']);

        $class = ClassOffering::create($data);

        Audit::record('class_offering.create', actor: $request->user(), request: $request, objectType: 'class_offering', objectId: $class->id, new: $data);

        return ApiResponse::success($this->item($class->refresh()->load(['course', 'period', 'lecturer', 'studyProgram', 'schedules.room'])), 'Kelas ditambahkan.', 201);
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
        if (isset($data['course_id'])) {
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
        if ($class->lecturer_id !== $oldLecturer) {
            MeetingChange::lecturerChanged($class, $oldLecturer, $class->lecturer_id);
        }

        Audit::record('class_offering.update', actor: $request->user(), request: $request, objectType: 'class_offering', objectId: $class->id, old: $old, new: $class->only(array_keys($data)));

        return ApiResponse::success($this->item($class->load(['course', 'period', 'lecturer', 'studyProgram', 'schedules.room'])), 'Kelas diperbarui.');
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
        ]);

        $map = ['courseId' => 'course_id', 'periodId' => 'period_id', 'lecturerId' => 'lecturer_id', 'name' => 'name', 'quota' => 'quota', 'studyProgramId' => 'requested_program_id'];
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
