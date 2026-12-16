<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\AuditLog;
use App\Models\ClassOffering;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\AcademicRelations;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\BillingRules;
use App\Support\CreditLimit;
use App\Support\InactiveStudentKrs;
use App\Support\KrsRules;
use App\Support\Listing;
use App\Support\Notifier;
use App\Support\StudentSemester;
use App\Support\StudentStatus;
use App\Support\Transcript;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * KRS dua tahap: Mahasiswa mengajukan, Dosen PA memutuskan, lalu Staf Prodi prodi mahasiswa memutuskan.
 * Status: draf, diajukan, disetujui_pa, disetujui, ditolak. Kursi kelas ditahan sejak diajukan dan dilepas
 * saat ditarik atau ditolak (kuota diambil atomik). Semua aturan dan relasi (Dosen PA, prodi Staf Prodi) dihitung server.
 *
 * Baca: Mahasiswa hanya KRS-nya sendiri (/krs/mine). Dosen hanya mahasiswa bimbingannya dan prodi yang ia pimpin.
 * Staf Prodi hanya prodinya. Staf Akademik dan Admin semua. Draf milik mahasiswa dan tidak terlihat orang lain.
 * Di luar cakupan dijawab 404.
 */
class KrsController extends Controller
{
    private const MAX_CLASSES = 15;

    // ---- Mahasiswa ----

    public function mine(Request $request): JsonResponse
    {
        $request->validate(['periodId' => ['sometimes', 'string', 'ulid']]);
        $student = $request->user();

        $period = $request->query('periodId')
            ? AcademicPeriod::findOrFail($request->query('periodId'))
            : $this->activePeriod();

        $krs = $period ? Krs::where('student_id', $student->id)->where('period_id', $period->id)->first() : null;

        return ApiResponse::success([
            'period' => $period ? $this->periodInfo($period) : null,
            'krsOpen' => $period !== null && KrsRules::isOpen($period),
            'krsChangeOpen' => $period !== null && KrsRules::isChangeOpen($period),
            'billingBlocked' => $period !== null && BillingRules::blocksKrs($student, $period),
            'creditLimit' => CreditLimit::for($student),
            'hasAdvisor' => AcademicRelations::advisorIdOf($student->id) !== null,
            'onLeave' => $period !== null && StudentStatus::onLeave($student, $period),
            'krs' => $krs ? $this->detail($krs) : null,
        ]);
    }

    /**
     * Daftar kelas yang bisa dipilih pada periode aktif untuk prodi mahasiswa, lengkap dengan prasyarat (sudah lulus
     * atau belum), batas semester, dan alasan bila belum boleh diambil. Hanya informasi; aturan tetap diperiksa saat simpan.
     */
    public function options(Request $request): JsonResponse
    {
        $student = $request->user();
        $period = $this->activePeriod();
        if ($period === null || $student->study_program_id === null) {
            return ApiResponse::success(['period' => $period ? $this->periodInfo($period) : null, 'studentSemester' => null, 'classes' => []]);
        }

        $classes = ClassOffering::with(['course', 'lecturer', 'schedules.room'])
            ->where('period_id', $period->id)->where('study_program_id', $student->study_program_id)
            ->orderBy('id')->get()->sortBy(fn ($c) => [$c->course?->code, $c->name])->values();

        $courseIds = $classes->pluck('course_id')->unique()->all();
        $prereq = DB::table('course_prerequisites as e')->join('courses as k', 'k.id', '=', 'e.prerequisite_id')
            ->whereIn('e.course_id', $courseIds)->get(['e.course_id', 'e.prerequisite_id', 'k.code', 'k.name'])->groupBy('course_id');
        $passed = array_flip(Transcript::passedCourseIds($student->id));
        $min = StudentSemester::minSemesters($student->study_program_id);
        $current = StudentSemester::for($student, $period);

        $rows = $classes->map(function (ClassOffering $c) use ($prereq, $passed, $min, $current) {
            $reqs = ($prereq[$c->course_id] ?? collect())->map(fn ($e) => [
                'code' => $e->code, 'name' => $e->name, 'passed' => isset($passed[$e->prerequisite_id]),
            ])->values()->all();
            $need = $min[$c->course_id] ?? null;
            $reasons = [];
            if ($need !== null && $current !== null && $need > $current) {
                $reasons[] = "Baru bisa diambil mulai semester {$need}";
            }
            $missing = array_filter($reqs, fn ($r) => ! $r['passed']);
            if ($missing !== []) {
                $reasons[] = 'Selesaikan dulu: '.implode(', ', array_map(fn ($r) => "{$r['code']} {$r['name']}", $missing));
            }

            return [
                'id' => $c->id, 'courseId' => $c->course_id, 'courseCode' => $c->course?->code, 'courseName' => $c->course?->name,
                'courseCredits' => $c->course?->credits, 'name' => $c->name, 'lecturerName' => $c->lecturer?->name,
                'quota' => $c->quota, 'filled' => $c->filled,
                'schedule' => $c->schedules->map(fn ($s) => ScheduleController::slot($s))->all(),
                'prerequisites' => $reqs, 'minSemester' => $need, 'eligible' => $reasons === [], 'reasons' => $reasons,
            ];
        })->all();

        return ApiResponse::success(['period' => $this->periodInfo($period), 'studentSemester' => $current, 'classes' => $rows]);
    }

    /** Ganti seluruh pilihan kelas pada draf (atau KRS yang ditolak, yang kembali menjadi draf). */
    public function saveClasses(Request $request): JsonResponse
    {
        $student = $request->user();
        $input = $request->validate([
            'classIds' => ['present', 'array', 'max:'.self::MAX_CLASSES],
            'classIds.*' => ['string', 'ulid', 'distinct'],
        ]);

        $period = $this->activePeriodOrFail();
        KrsRules::assertOpen($period);
        StudentStatus::assertNotOnLeave($student, $period);
        $krs = $this->krsFor($student, $period);

        DB::transaction(function () use ($request, $student, $period, $krs, $input) {
            $locked = $this->lock($krs);
            $this->assertStatus($locked, [Krs::DRAF, Krs::DITOLAK]);

            $classes = KrsRules::classesFor($student, $period, $input['classIds']);
            KrsRules::assertSelection($student, $classes);

            $old = ['status' => $locked->status, 'classIds' => $locked->classes()->pluck('class_offerings.id')->sort()->values()->all()];
            $locked->classes()->sync($classes->pluck('id')->all());
            if ($locked->status === Krs::DITOLAK) {
                $locked->update(['status' => Krs::DRAF]);
            }

            Audit::record('krs.save', actor: $student, request: $request, objectType: 'krs', objectId: $locked->id, old: $old,
                new: ['status' => $locked->status, 'classIds' => $classes->pluck('id')->sort()->values()->all()]);
        });

        return ApiResponse::success($this->detail($krs->fresh()), 'Pilihan kelas disimpan.');
    }

    public function submit(Request $request): JsonResponse
    {
        $student = $request->user();
        $period = $this->activePeriodOrFail();
        KrsRules::assertOpen($period);
        StudentStatus::assertNotOnLeave($student, $period);

        if (AcademicRelations::advisorIdOf($student->id) === null) {
            return ApiResponse::error('Anda belum memiliki Dosen PA. Hubungi Staf Prodi.', 409, 'no_advisor');
        }

        // Tagihan periode ini harus lunas (atau berdispensasi) sebelum KRS diajukan.
        BillingRules::assertKrsAllowed($student, $period);

        $krs = Krs::where('student_id', $student->id)->where('period_id', $period->id)->first();
        if ($krs === null) {
            throw ValidationException::withMessages(['classIds' => 'Pilih minimal satu kelas.']);
        }

        DB::transaction(function () use ($request, $student, $period, $krs) {
            $locked = $this->lock($krs);
            $this->assertStatus($locked, [Krs::DRAF, Krs::DITOLAK]);

            // Pilihan divalidasi ulang pada saat diajukan: kelas bisa berubah sejak disimpan.
            $ids = $locked->classes()->pluck('class_offerings.id')->sort()->values()->all();
            if ($ids === []) {
                throw ValidationException::withMessages(['classIds' => 'Pilih minimal satu kelas.']);
            }
            $classes = KrsRules::classesFor($student, $period, $ids);
            KrsRules::assertSelection($student, $classes);

            $this->holdSeats($ids);

            $old = ['status' => $locked->status];
            $locked->update([
                'status' => Krs::DIAJUKAN, 'submitted_at' => now(),
                'pa_decided_by' => null, 'pa_decided_at' => null, 'pa_note' => null,
                'head_decided_by' => null, 'head_decided_at' => null, 'head_note' => null,
            ]);

            Audit::record('krs.submit', actor: $student, request: $request, objectType: 'krs', objectId: $locked->id, old: $old,
                new: ['status' => Krs::DIAJUKAN, 'classIds' => $ids, 'totalCredits' => KrsRules::totalCredits($classes)]);
        });

        Notifier::safely(function () use ($student) {
            Notifier::send(AcademicRelations::advisorIdOf($student->id), 'krs', 'KRS menunggu validasi Anda', "{$student->name} mengajukan KRS. Periksa dan putuskan.", '/akademik/persetujuan-krs');
        });

        return ApiResponse::success($this->detail($krs->fresh()), 'KRS diajukan ke Dosen PA.');
    }

    /** Tarik KRS selama belum diputuskan Dosen PA: kursi dilepas dan KRS kembali menjadi draf. */
    public function withdraw(Request $request): JsonResponse
    {
        $student = $request->user();
        $period = $this->activePeriodOrFail();
        $krs = Krs::where('student_id', $student->id)->where('period_id', $period->id)->firstOrFail();

        DB::transaction(function () use ($request, $student, $krs) {
            $locked = $this->lock($krs);
            $this->assertStatus($locked, [Krs::DIAJUKAN]);

            $this->releaseSeats($locked);
            $locked->update(['status' => Krs::DRAF, 'submitted_at' => null]);

            Audit::record('krs.withdraw', actor: $student, request: $request, objectType: 'krs', objectId: $locked->id,
                old: ['status' => Krs::DIAJUKAN], new: ['status' => Krs::DRAF]);
        });

        return ApiResponse::success($this->detail($krs->fresh()), 'KRS ditarik.');
    }

    /**
     * Batalkan KRS yang sudah disetujui (Mahasiswa sendiri). Hanya pada jendela KRS atau jendela perubahan KRS, dengan
     * alasan. Kursi dilepas, persetujuan dihapus, KRS kembali menjadi draf supaya bisa disusun dan diajukan ulang.
     * Ditolak bila sudah ada presensi atau nilai pada salah satu kelasnya (kelas sudah berjalan).
     */
    public function cancel(Request $request): JsonResponse
    {
        $input = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $student = $request->user();
        $period = $this->activePeriodOrFail();
        if (! KrsRules::isOpen($period) && ! KrsRules::isChangeOpen($period)) {
            return ApiResponse::error('Pembatalan KRS hanya pada jendela KRS atau jendela perubahan KRS.', 409, 'krs_closed');
        }
        $krs = Krs::where('student_id', $student->id)->where('period_id', $period->id)->firstOrFail();

        DB::transaction(function () use ($request, $student, $krs, $input) {
            $locked = $this->lock($krs);
            $this->assertStatus($locked, [Krs::DISETUJUI_PA, Krs::DISETUJUI]);
            $ids = $locked->classes()->pluck('class_offerings.id')->sort()->values()->all();
            foreach ($ids as $classId) {
                if (KrsRules::classInUse($student->id, $classId)) {
                    throw new HttpResponseException(ApiResponse::error('Salah satu kelas sudah berjalan (ada presensi atau nilai), KRS tidak bisa dibatalkan. Hubungi Staf Akademik.', 409, 'krs_in_use'));
                }
            }

            $this->releaseSeats($locked);
            $old = ['status' => $locked->status, 'classIds' => $ids];
            $locked->update([
                'status' => Krs::DRAF, 'submitted_at' => null,
                'pa_decided_by' => null, 'pa_decided_at' => null, 'pa_note' => null,
                'head_decided_by' => null, 'head_decided_at' => null, 'head_note' => null,
            ]);
            Audit::record('krs.cancel', actor: $student, request: $request, objectType: 'krs', objectId: $locked->id, old: $old,
                new: ['status' => Krs::DRAF], reason: $input['reason']);
        });

        return ApiResponse::success($this->detail($krs->fresh()), 'KRS dibatalkan. Susun dan ajukan lagi bila perlu.');
    }

    /**
     * Override Staf Akademik pada KRS yang sudah disetujui: tambah atau lepas satu kelas, alasan wajib dan tercatat.
     * Menambah boleh melewati jendela KRS, prasyarat, dan kuota penuh (kuota kelas naik satu), tetapi tidak pernah melewati 24 SKS, bentrok
     * jadwal, duplikasi mata kuliah, atau prodi mahasiswa. Melepas ditolak bila sudah ada presensi atau nilai.
     */
    public function override(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'action' => ['required', Rule::in(['add', 'remove'])],
            'classId' => ['required', 'string', 'ulid'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        return DB::transaction(function () use ($request, $id, $input) {
            $krs = Krs::with('student')->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($krs->status !== Krs::DISETUJUI) {
                return ApiResponse::error('Override hanya untuk KRS yang sudah disetujui.', 409, 'invalid_status');
            }
            $period = AcademicPeriod::findOrFail($krs->period_id);
            if ($period->status !== 'aktif') {
                return ApiResponse::error('Periode tidak aktif, KRS tidak bisa diubah.', 409, 'period_closed');
            }
            $student = $krs->student;
            if ($input['action'] === 'add' && ! InactiveStudentKrs::isActive($student)) {
                return ApiResponse::error('Mahasiswa ini sudah tidak aktif, kelas tidak bisa ditambahkan.', 409, 'student_inactive');
            }
            $current = $krs->classes()->with(['course', 'schedules'])->get();
            $oldIds = $current->pluck('id')->sort()->values()->all();
            $new = ['action' => $input['action'], 'classId' => $input['classId']];

            if ($input['action'] === 'add') {
                if ($current->contains('id', $input['classId'])) {
                    throw ValidationException::withMessages(['classId' => 'Kelas sudah ada di KRS ini.']);
                }
                $added = KrsRules::classesFor($student, $period, [$input['classId']])->first();
                $all = $current->push($added);
                $dup = $all->pluck('course_id')->duplicates();
                if ($dup->isNotEmpty()) {
                    throw ValidationException::withMessages(['classId' => 'Mata kuliah ini sudah dipilih pada kelas lain.']);
                }
                KrsRules::assertNoConflicts($all);
                $total = KrsRules::totalCredits($all);
                if ($total > CreditLimit::CEILING) {
                    throw ValidationException::withMessages(['classId' => "Total SKS {$total} melebihi batas mutlak ".CreditLimit::CEILING.' SKS.']);
                }
                $before = ClassOffering::whereKey($added->id)->lockForUpdate()->first();
                // Database menjaga filled <= quota: kelas penuh dinaikkan kuotanya satu dan itu dicatat di audit.
                $new['overQuota'] = $before->filled >= $before->quota;
                if ($new['overQuota']) {
                    $new['quotaBefore'] = $before->quota;
                    ClassOffering::whereKey($added->id)->increment('quota');
                }
                $new['creditLimit'] = CreditLimit::for($student);
                $new['totalCredits'] = $total;
                $new['prerequisitesMet'] = true;
                try {
                    KrsRules::assertPrerequisites($student, collect([$added]));
                } catch (ValidationException) {
                    $new['prerequisitesMet'] = false;
                }
                $krs->classes()->attach($added->id);
                ClassOffering::whereKey($added->id)->increment('filled');
            } else {
                $class = $current->firstWhere('id', $input['classId']);
                if ($class === null) {
                    throw ValidationException::withMessages(['classId' => 'Kelas tidak ada di KRS ini.']);
                }
                if ($current->count() === 1) {
                    throw ValidationException::withMessages(['classId' => 'KRS harus tetap memuat minimal satu kelas.']);
                }
                if (KrsRules::classInUse($student->id, $class->id)) {
                    return ApiResponse::error('Kelas sudah berjalan untuk mahasiswa ini (ada presensi atau nilai), tidak bisa dilepas.', 409, 'krs_in_use');
                }
                $krs->classes()->detach($class->id);
                ClassOffering::whereKey($class->id)->where('filled', '>', 0)->decrement('filled');
            }

            $newIds = $krs->classes()->pluck('class_offerings.id')->sort()->values()->all();
            Audit::record('krs.override', actor: $request->user(), request: $request, objectType: 'krs', objectId: $krs->id,
                old: ['classIds' => $oldIds, 'studentId' => $student->id], new: $new + ['classIds' => $newIds], reason: $input['reason']);

            return ApiResponse::success($this->detail($krs->fresh()), $input['action'] === 'add' ? 'Kelas ditambahkan ke KRS.' : 'Kelas dilepas dari KRS.');
        });
    }

    // ---- Dosen, Staf, Admin ----

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + [
            'status' => ['sometimes', Rule::in(array_diff(Krs::STATUSES, [Krs::DRAF]))],
            'periodId' => ['sometimes', 'string', 'ulid'],
            'studyProgramId' => ['sometimes', 'string', 'ulid'],
            'needsAction' => ['sometimes', Rule::in(['0', '1', 'true', 'false'])],
        ]);
        $user = $request->user();

        $query = $this->scoped($user)
            ->with(['student', 'period', 'paDecider', 'headDecider'])
            ->withCount('classes')
            ->addSelect(['total_credits' => DB::table('krs_items')
                ->join('class_offerings', 'class_offerings.id', '=', 'krs_items.class_id')
                ->join('courses', 'courses.id', '=', 'class_offerings.course_id')
                ->whereColumn('krs_items.krs_id', 'krs.id')
                ->selectRaw('COALESCE(SUM(courses.credits), 0)')])
            ->when($request->query('status'), fn ($q, $v) => $q->where('krs.status', $v))
            ->when($request->query('periodId'), fn ($q, $v) => $q->where('krs.period_id', $v))
            ->when($request->query('studyProgramId'), fn ($q, $v) => $q->whereHas('student', fn ($s) => $s->where('study_program_id', $v)))
            ->when(in_array($user->role, [Role::Dosen, Role::StafProdi], true) && filter_var($request->query('needsAction', false), FILTER_VALIDATE_BOOLEAN), function ($q) use ($user) {
                if ($user->role === Role::StafProdi) {
                    // Tahap kedua: KRS disetujui PA di prodi Staf Prodi (scoped() sudah membatasi prodinya).
                    $q->where('krs.status', Krs::DISETUJUI_PA)->whereHas('student', fn ($s) => $s->where('status', 'aktif'));

                    return;
                }
                [$advisees] = $this->dosenScope($user);
                $q->where('krs.status', Krs::DIAJUKAN)->whereIn('krs.student_id', $advisees)->whereHas('student', fn ($s) => $s->where('status', 'aktif'));
            });

        if ($term = $request->query('q')) {
            $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
            $query->whereHas('student', fn (Builder $s) => $s->where(fn (Builder $w) => $w
                ->whereRaw("LOWER(name) LIKE ? ESCAPE '\\'", [$like])
                ->orWhereRaw("LOWER(COALESCE(identity_number, '')) LIKE ? ESCAPE '\\'", [$like])));
        }

        $page = $query->orderByDesc('krs.submitted_at')->orderByDesc('krs.id')->paginate(Listing::perPage($request));
        $ctx = $user->role === Role::Dosen ? $this->dosenScope($user) : null;

        return Listing::respond($page, fn (Krs $k) => $this->item($k, $user, $ctx));
    }

    /** Riwayat perubahan KRS saya (dari audit log), periode aktif atau ?periodId. */
    public function historyMine(Request $request): JsonResponse
    {
        $request->validate(['periodId' => ['sometimes', 'string', 'ulid']]);
        $period = $request->query('periodId') ? AcademicPeriod::findOrFail($request->query('periodId')) : $this->activePeriod();
        $krs = $period ? Krs::where('student_id', $request->user()->id)->where('period_id', $period->id)->first() : null;

        return ApiResponse::success($this->historyOf($krs));
    }

    /** KRS saya di semua periode (terbaru dulu) beserta mata kuliahnya. */
    public function semestersMine(Request $request): JsonResponse
    {
        $rows = Krs::with(['period', 'classes.course', 'classes.lecturer:id,name'])
            ->where('student_id', $request->user()->id)->get()
            ->sortByDesc(fn (Krs $k) => [$k->period?->academic_year, $k->period?->semester === 'genap' ? 2 : 1])
            ->values()
            ->map(function (Krs $k) {
                $classes = $k->classes->sortBy(fn ($c) => $c->course?->code)->values()->map(fn ($c) => [
                    'classId' => $c->id, 'courseCode' => $c->course?->code, 'courseName' => $c->course?->name, 'className' => $c->name,
                    'credits' => (int) $c->course?->credits, 'lecturerName' => $c->lecturer?->name,
                ]);

                return [
                    'krsId' => $k->id, 'periodLabel' => $k->period ? "{$k->period->academic_year} {$k->period->semester}" : null,
                    'status' => $k->status, 'totalCredits' => $classes->sum('credits'), 'classes' => $classes->all(),
                ];
            })->all();

        return ApiResponse::success($rows);
    }

    /** Riwayat perubahan satu KRS untuk peninjau yang berhak (cakupan sama dengan detail KRS). */
    public function history(Request $request, string $id): JsonResponse
    {
        $krs = $this->scoped($request->user())->whereKey($id)->firstOrFail();

        return ApiResponse::success($this->historyOf($krs));
    }

    /** Hanya field aman dari audit: aksi, pelaku, status asal dan tujuan, jumlah kelas, alasan, waktu. */
    private function historyOf(?Krs $krs): array
    {
        if ($krs === null) {
            return [];
        }
        $labels = ['krs.save' => 'Pilihan kelas disimpan', 'krs.submit' => 'KRS diajukan', 'krs.withdraw' => 'Pengajuan ditarik', 'krs.cancel' => 'KRS dibatalkan setelah disetujui',
            'krs.override' => 'Diubah Staf Akademik', 'krs.pa_decision' => 'Keputusan Dosen PA', 'krs.head_decision' => 'Keputusan Staf Prodi',
            'krs.auto_withdraw' => 'Ditarik otomatis (akun tidak aktif)'];
        $logs = AuditLog::where('object_type', 'krs')->where('object_id', $krs->id)->whereIn('action', array_keys($labels))->orderBy('created_at')->orderBy('id')->get();
        $names = User::whereIn('id', $logs->pluck('user_id')->filter()->unique())->pluck('name', 'id');

        return $logs->map(fn (AuditLog $l) => [
            'id' => $l->id, 'action' => $l->action, 'label' => $labels[$l->action], 'actorName' => $names[$l->user_id] ?? $l->actor_username,
            'fromStatus' => $l->old_values['status'] ?? null, 'toStatus' => $l->new_values['status'] ?? null,
            'classCount' => isset($l->new_values['classIds']) ? count($l->new_values['classIds']) : null,
            'reason' => $l->reason, 'at' => $l->created_at?->toIso8601String(),
        ])->all();
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $krs = $this->scoped($request->user())->whereKey($id)->firstOrFail();

        return ApiResponse::success($this->detail($krs, $request->user()));
    }

    /**
     * Keputusan satu tahap. Tahapnya ditentukan relasi pemutus: Dosen PA mahasiswa itu memutuskan KRS yang
     * diajukan; Staf Prodi prodi mahasiswa itu memutuskan KRS yang disetujui PA. Bukan keduanya: 404.
     */
    public function decision(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $input = $request->validate([
            'decision' => ['required', Rule::in(['setuju', 'tolak'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $note = isset($input['note']) ? trim($input['note']) : null;
        if ($input['decision'] === 'tolak' && ($note === null || $note === '')) {
            throw ValidationException::withMessages(['note' => 'Alasan penolakan wajib diisi.']);
        }
        $note = $note === '' ? null : $note;

        $krs = DB::transaction(function () use ($request, $user, $id, $input, $note) {
            $krs = Krs::with('student')->whereKey($id)->where('status', '!=', Krs::DRAF)->lockForUpdate()->first();
            if ($krs === null) {
                throw new ModelNotFoundException;
            }

            $approve = $input['decision'] === 'setuju';
            if (AcademicRelations::isAdvisorOf($user, $krs->student_id)) {
                $stage = 'pa';
                $this->assertStatus($krs, [Krs::DIAJUKAN]);
                $values = ['status' => $approve ? Krs::DISETUJUI_PA : Krs::DITOLAK, 'pa_decided_by' => $user->id, 'pa_decided_at' => now(), 'pa_note' => $note];
            } elseif ($user->role === Role::StafProdi && $user->study_program_id !== null && $user->study_program_id === $krs->student->study_program_id) {
                $stage = 'prodi';
                $this->assertStatus($krs, [Krs::DISETUJUI_PA]);
                $values = ['status' => $approve ? Krs::DISETUJUI : Krs::DITOLAK, 'head_decided_by' => $user->id, 'head_decided_at' => now(), 'head_note' => $note];
            } else {
                throw new ModelNotFoundException;
            }

            // Mahasiswa yang tidak lagi aktif tidak punya KRS yang bisa diputuskan (data lama sebelum v1.30.4).
            if (! InactiveStudentKrs::isActive($krs->student)) {
                throw new HttpResponseException(ApiResponse::error('Mahasiswa ini sudah tidak aktif, KRS tidak bisa diputuskan.', 409, 'student_inactive'));
            }

            $old = ['status' => $krs->status];
            if (! $approve) {
                $this->releaseSeats($krs);
            }
            $krs->update($values);

            Audit::record($stage === 'pa' ? 'krs.pa_decision' : 'krs.head_decision', actor: $user, request: $request, objectType: 'krs', objectId: $krs->id,
                old: $old, new: ['status' => $krs->status, 'decision' => $input['decision']], reason: $note);

            return $krs;
        });

        Notifier::safely(function () use ($krs, $input, $note) {
            $headStage = $krs->head_decided_by !== null;
            $by = $headStage ? 'Staf Prodi' : 'Dosen PA';
            if ($input['decision'] === 'tolak') {
                Notifier::send($krs->student_id, 'krs', "KRS ditolak {$by}", "Alasan: {$note}. Perbarui pilihan kelas lalu ajukan kembali.", '/krs');
            } elseif ($headStage) {
                Notifier::send($krs->student_id, 'krs', 'KRS disetujui', 'KRS Anda disetujui Staf Prodi. Jadwal kuliah sudah final.', '/krs');
            } else {
                Notifier::send($krs->student_id, 'krs', 'KRS divalidasi Dosen PA', 'Menunggu validasi Staf Prodi.', '/krs');
                $prodiStaff = User::where('role', Role::StafProdi->value)->where('study_program_id', $krs->student->study_program_id)->pluck('id');
                Notifier::send($prodiStaff, 'krs', 'KRS menunggu validasi Staf Prodi', "KRS {$krs->student->name} sudah divalidasi Dosen PA.", '/akademik/persetujuan-krs');
            }
        });

        return ApiResponse::success($this->detail($krs->fresh(), $user), 'Keputusan KRS disimpan.');
    }

    // ---- Kuota, kunci, dan status ----

    /**
     * Ambil kursi atomik: UPDATE bersyarat (filled < quota) per kelas, urut id supaya dua pengajuan bersamaan
     * tidak saling mengunci. Bila ada yang penuh, seluruh transaksi dibatalkan (tidak ada kursi setengah terambil).
     *
     * @param  array<int, string>  $classIds
     */
    private function holdSeats(array $classIds): void
    {
        sort($classIds);
        $full = [];
        foreach ($classIds as $classId) {
            $taken = ClassOffering::whereKey($classId)->whereColumn('filled', '<', 'quota')->increment('filled');
            if ($taken === 0) {
                $full[] = $classId;
            }
        }
        if ($full !== []) {
            throw new HttpResponseException(ApiResponse::error('Kuota kelas penuh.', 409, 'quota_full', ['classIds' => $full]));
        }
    }

    private function releaseSeats(Krs $krs): void
    {
        $ids = $krs->classes()->pluck('class_offerings.id')->sort()->values()->all();
        foreach ($ids as $classId) {
            ClassOffering::whereKey($classId)->where('filled', '>', 0)->decrement('filled');
        }
    }

    /** Kunci baris KRS (dan dengan itu mahasiswanya) selama transaksi: dua permintaan bersamaan berurutan. */
    private function lock(Krs $krs): Krs
    {
        return Krs::whereKey($krs->id)->lockForUpdate()->firstOrFail();
    }

    /** @param  array<int, string>  $allowed */
    private function assertStatus(Krs $krs, array $allowed): void
    {
        if (! in_array($krs->status, $allowed, true)) {
            throw new HttpResponseException(ApiResponse::error("Status KRS saat ini ({$krs->status}) tidak memungkinkan aksi ini.", 409, 'invalid_status'));
        }
    }

    private function krsFor(User $student, AcademicPeriod $period): Krs
    {
        $find = fn () => Krs::where('student_id', $student->id)->where('period_id', $period->id)->first();

        if ($existing = $find()) {
            return $existing;
        }

        try {
            return Krs::create(['student_id' => $student->id, 'period_id' => $period->id, 'status' => Krs::DRAF]);
        } catch (UniqueConstraintViolationException) {
            return $find();
        }
    }

    private function activePeriod(): ?AcademicPeriod
    {
        return AcademicPeriod::where('status', 'aktif')->first();
    }

    private function activePeriodOrFail(): AcademicPeriod
    {
        return $this->activePeriod()
            ?? throw new HttpResponseException(ApiResponse::error('Tidak ada periode akademik yang aktif.', 409, 'no_active_period'));
    }

    // ---- Cakupan baca ----

    /** KRS yang boleh dibaca $user; draf tidak pernah (hanya pemiliknya lewat /krs/mine). */
    private function scoped(User $user): Builder
    {
        $query = Krs::query()->select('krs.*')->where('krs.status', '!=', Krs::DRAF);

        return match ($user->role) {
            Role::Admin, Role::StafAkademik => $query,
            Role::StafProdi => $user->study_program_id === null
                ? $query->whereRaw('1 = 0')
                : $query->whereHas('student', fn ($s) => $s->where('study_program_id', $user->study_program_id)),
            Role::Dosen => $this->scopeDosen($query, $user),
            default => $query->whereRaw('1 = 0'),
        };
    }

    private function scopeDosen(Builder $query, User $user): Builder
    {
        [$advisees, $headed] = $this->dosenScope($user);

        return $query->where(fn ($w) => $w
            ->whereIn('krs.student_id', $advisees)
            ->orWhereHas('student', fn ($s) => $s->whereIn('study_program_id', $headed)));
    }

    /** @return array{0: array<int, string>, 1: array<int, string>} id mahasiswa bimbingan aktif, id prodi yang dipimpin */
    private function dosenScope(User $user): array
    {
        return [
            AdvisorAssignment::where('lecturer_id', $user->id)->whereNull('ended_at')->pluck('student_id')->all(),
            StudyProgram::where('head_id', $user->id)->pluck('id')->all(),
        ];
    }

    // ---- Bentuk respons (field eksplisit, I-03) ----

    private function periodInfo(AcademicPeriod $p): array
    {
        return [
            'id' => $p->id,
            'label' => "{$p->academic_year} {$p->semester}",
            'status' => $p->status,
            'krsOpenAt' => $p->krs_open_at?->toIso8601String(),
            'krsCloseAt' => $p->krs_close_at?->toIso8601String(),
        ];
    }

    /** @param  array{0: array<int, string>, 1: array<int, string>}|null  $ctx  cakupan Dosen yang sudah dihitung */
    private function item(Krs $k, ?User $viewer = null, ?array $ctx = null): array
    {
        $student = $k->student;

        return [
            'id' => $k->id,
            'studentId' => $k->student_id,
            'studentName' => $student?->name,
            'studentIdentity' => $student?->identity_number,
            'studyProgramId' => $student?->study_program_id,
            'periodId' => $k->period_id,
            'periodLabel' => $k->period ? "{$k->period->academic_year} {$k->period->semester}" : null,
            'status' => $k->status,
            'classCount' => $k->classes_count ?? $k->classes()->count(),
            'totalCredits' => $this->totalCredits($k),
            'submittedAt' => $k->submitted_at?->toIso8601String(),
            'pa' => $this->decisionInfo($k->paDecider?->name, $k->pa_decided_at, $k->pa_note),
            'head' => $this->decisionInfo($k->headDecider?->name, $k->head_decided_at, $k->head_note),
            'myStage' => $viewer ? $this->myStage($k, $viewer, $ctx) : null,
        ];
    }

    private function detail(Krs $k, ?User $viewer = null): array
    {
        $k->loadMissing(['student', 'period', 'paDecider', 'headDecider']);
        $k->load(['classes.course', 'classes.lecturer', 'classes.schedules.room']);

        return array_merge($this->item($k, $viewer, $viewer?->role === Role::Dosen ? $this->dosenScope($viewer) : null), [
            'studentGpa' => Transcript::gpa($k->student_id),
            'advisorName' => ($id = AcademicRelations::advisorIdOf($k->student_id)) ? User::whereKey($id)->value('name') : null,
            'classes' => $k->classes->sortBy(fn (ClassOffering $c) => $c->course?->code)->values()->map(fn (ClassOffering $c) => [
                'id' => $c->id,
                'courseCode' => $c->course?->code,
                'courseName' => $c->course?->name,
                'credits' => $c->course?->credits,
                'name' => $c->name,
                'lecturerName' => $c->lecturer?->name,
                'quota' => $c->quota,
                'filled' => $c->filled,
                'schedule' => $c->schedules->map(fn ($s) => ScheduleController::slot($s))->all(),
            ])->all(),
        ]);
    }

    /** Dari subkueri daftar (total_credits), dari relasi yang sudah dimuat (detail), atau satu kueri. */
    private function totalCredits(Krs $k): int
    {
        if (isset($k->total_credits)) {
            return (int) $k->total_credits;
        }
        if ($k->relationLoaded('classes')) {
            return KrsRules::totalCredits($k->classes);
        }

        return (int) $k->classes()->join('courses', 'courses.id', '=', 'class_offerings.course_id')->sum('courses.credits');
    }

    private function decisionInfo(?string $byName, $at, ?string $note): array
    {
        return [
            'decidedByName' => $byName,
            'decidedAt' => $at?->toIso8601String(),
            'note' => $note,
        ];
    }

    /** 'pa' atau 'prodi' bila $viewer bisa memutuskan KRS ini sekarang, selain itu null. */
    private function myStage(Krs $k, User $viewer, ?array $ctx): ?string
    {
        if ($viewer->role === Role::StafProdi) {
            return $k->status === Krs::DISETUJUI_PA && $viewer->study_program_id !== null
                && $k->student?->study_program_id === $viewer->study_program_id ? 'prodi' : null;
        }
        if ($viewer->role !== Role::Dosen) {
            return null;
        }
        [$advisees] = $ctx ?? $this->dosenScope($viewer);

        return $k->status === Krs::DIAJUKAN && in_array($k->student_id, $advisees, true) ? 'pa' : null;
    }
}
