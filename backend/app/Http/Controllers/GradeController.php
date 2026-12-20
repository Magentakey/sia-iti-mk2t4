<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\ClassGrade;
use App\Models\ClassOffering;
use App\Models\GradeComponent;
use App\Models\GradeCorrection;
use App\Models\GradeDeferral;
use App\Models\GradeRemedial;
use App\Models\GradeScore;
use App\Models\User;
use App\Support\AcademicRelations;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\CsvExport;
use App\Support\GradeFinalizer;
use App\Support\GradeScale;
use App\Support\Notifier;
use App\Support\ProgramScope;
use App\Support\Transcript;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Nilai (BR-09, BR-11, T-01, E-01, I-01, R-02). Hanya dosen pengampu yang mengelola komponen dan nilai kelasnya.
 * Peserta kelas hanya mahasiswa yang KRS-nya sudah disetujui penuh. Setelah dikunci, nilai akhir berubah
 * hanya lewat koreksi (GradeCorrectionController).
 */
class GradeController extends Controller
{
    private const MAX_COMPONENTS = 8;

    private const MAX_SCORES = 2000;

    /** Hari melengkapi nilai tunda (T) sejak nilai dikunci. */
    private const DEFERRAL_DAYS = 14;

    /** Komponen yang boleh diremedial (nama komponen, huruf kecil). */
    private const REMEDIAL_COMPONENTS = ['uts', 'uas'];

    /** Roster, komponen, dan nilai satu kelas. Dosen hanya kelasnya, Staf Prodi hanya prodinya, Staf Akademik dan Admin semua. */
    public function show(Request $request, string $id): JsonResponse
    {
        $class = ClassOffering::with(['course', 'lockedBy'])->findOrFail($id);
        $this->assertCanSee($request->user(), $class);

        return ApiResponse::success($this->payload($class, $request->user()));
    }

    /** Ganti seluruh komponen. Bobot bulat dan totalnya 100. Komponen dengan `id` dipertahankan (beserta nilainya). */
    public function saveComponents(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'components' => ['required', 'array', 'min:1', 'max:'.self::MAX_COMPONENTS],
            'components.*.id' => ['sometimes', 'nullable', 'string', 'ulid'],
            'components.*.name' => ['required', 'string', 'max:60'],
            'components.*.weight' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $names = array_map(fn ($c) => mb_strtolower(trim($c['name'])), $input['components']);
        $errors = [];
        foreach ($names as $i => $n) {
            if ($n === '') {
                $errors["components.$i.name"] = 'Nama komponen wajib diisi.';
            } elseif (array_search($n, $names, true) !== $i) {
                $errors["components.$i.name"] = 'Nama komponen tidak boleh kembar.';
            }
        }
        if (array_sum(array_column($input['components'], 'weight')) !== 100) {
            $errors['components'] = 'Total bobot harus 100.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($request, $id, $input) {
            $class = ClassOffering::whereKey($id)->lockForUpdate()->firstOrFail();
            $this->assertOwner($request->user(), $class);
            if ($class->grades_locked_at !== null) {
                return $this->locked();
            }

            $existing = GradeComponent::where('class_id', $class->id)->get()->keyBy('id');
            $keep = [];
            foreach ($input['components'] as $i => $c) {
                if (! empty($c['id'])) {
                    if (! $existing->has($c['id'])) {
                        throw ValidationException::withMessages(["components.$i.id" => 'Komponen bukan milik kelas ini.']);
                    }
                    $keep[] = $c['id'];
                }
            }

            // Hapus yang tidak ada lagi, beri nama sementara pada yang dipertahankan (nama bisa bertukar tempat dan
            // menabrak indeks unik), lalu isi nama dan bobot sebenarnya dan tambah yang baru.
            $removed = $existing->keys()->diff($keep)->values();
            $droppedScores = GradeScore::whereIn('component_id', $removed)->count();
            GradeComponent::whereIn('id', $removed)->delete();
            foreach ($keep as $cid) {
                GradeComponent::whereKey($cid)->update(['name' => '~'.$cid]);
            }
            foreach ($input['components'] as $i => $c) {
                $row = ['name' => trim($c['name']), 'weight' => $c['weight'], 'position' => $i];
                if (empty($c['id'])) {
                    GradeComponent::create($row + ['class_id' => $class->id]);
                } else {
                    GradeComponent::whereKey($c['id'])->update($row);
                }
            }

            $fresh = GradeComponent::where('class_id', $class->id)->orderBy('position')->get();
            Audit::record(
                'grade.components', actor: $request->user(), request: $request, objectType: 'class_offering', objectId: $class->id,
                old: ['components' => $existing->map(fn ($c) => "{$c->name}:{$c->weight}")->values()->all()],
                new: ['components' => $fresh->map(fn ($c) => "{$c->name}:{$c->weight}")->all(), 'droppedScores' => $droppedScores],
            );

            return ApiResponse::success($this->payload($class->refresh()->load(['course', 'lockedBy']), $request->user()), 'Komponen disimpan.');
        });
    }

    /** Simpan nilai mentah (boleh sebagian). `score: null` menghapus nilai. Atomik: satu baris salah menggagalkan semua. */
    public function saveScores(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'scores' => ['required', 'array', 'min:1', 'max:'.self::MAX_SCORES],
            'scores.*.studentId' => ['required', 'string', 'ulid'],
            'scores.*.componentId' => ['required', 'string', 'ulid'],
            'scores.*.score' => ['present', 'nullable', 'numeric', 'between:0,100', 'decimal:0,2'],
        ]);

        return DB::transaction(function () use ($request, $id, $input) {
            $class = ClassOffering::whereKey($id)->lockForUpdate()->firstOrFail();
            $this->assertOwner($request->user(), $class);
            if ($class->grades_locked_at !== null) {
                return $this->locked();
            }

            $componentIds = GradeComponent::where('class_id', $class->id)->pluck('id')->flip();
            $students = $this->participantIds($class)->flip();

            $errors = [];
            foreach ($input['scores'] as $i => $s) {
                if (! $students->has($s['studentId'])) {
                    $errors["scores.$i.studentId"] = 'Mahasiswa bukan peserta kelas ini (KRS belum disetujui).';
                }
                if (! $componentIds->has($s['componentId'])) {
                    $errors["scores.$i.componentId"] = 'Komponen bukan milik kelas ini.';
                }
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $changed = 0;
            foreach ($input['scores'] as $s) {
                $where = ['component_id' => $s['componentId'], 'student_id' => $s['studentId']];
                if ($s['score'] === null) {
                    $changed += GradeScore::where($where)->delete();
                } else {
                    GradeScore::updateOrCreate($where, ['score' => $s['score']]);
                    $changed++;
                }
            }

            Audit::record('grade.save', actor: $request->user(), request: $request, objectType: 'class_offering', objectId: $class->id, new: ['rows' => count($input['scores']), 'changed' => $changed]);

            return ApiResponse::success($this->payload($class->refresh()->load(['course', 'lockedBy']), $request->user()), 'Nilai disimpan.');
        });
    }

    /** Kunci nilai: butuh bobot 100 dan semua komponen terisi untuk semua peserta. Membuat nilai akhir. Dibuka lagi lewat unlock() oleh Staf Akademik. */
    public function lock(Request $request, string $id): JsonResponse
    {
        // `deferred`: id mahasiswa bernilai belum lengkap yang ditandai T (tunda), dilengkapi dalam DEFERRAL_DAYS hari.
        $deferInput = $request->validate([
            'deferred' => ['sometimes', 'array', 'max:'.self::MAX_SCORES],
            'deferred.*' => ['string', 'ulid'],
        ])['deferred'] ?? [];

        return DB::transaction(function () use ($request, $id, $deferInput) {
            $class = ClassOffering::whereKey($id)->lockForUpdate()->firstOrFail();
            $this->assertOwner($request->user(), $class);
            if ($class->grades_locked_at !== null) {
                return $this->locked();
            }

            $components = GradeComponent::where('class_id', $class->id)->orderBy('position')->get();
            if ($components->isEmpty() || $components->sum('weight') !== 100) {
                throw ValidationException::withMessages(['components' => 'Komponen penilaian belum lengkap (total bobot harus 100).']);
            }
            $studentIds = $this->participantIds($class);
            if ($studentIds->isEmpty()) {
                throw ValidationException::withMessages(['students' => 'Belum ada peserta kelas.']);
            }

            $scores = GradeScore::whereIn('component_id', $components->pluck('id'))->get()->groupBy('student_id');
            $names = User::whereIn('id', $studentIds)->pluck('name', 'id');
            $incomplete = [];
            $toDefer = [];
            foreach ($studentIds as $sid) {
                if (($scores->get($sid)?->count() ?? 0) < $components->count()) {
                    if (in_array($sid, $deferInput, true)) {
                        $toDefer[] = $sid;
                    } else {
                        $incomplete[] = $names[$sid] ?? $sid;
                    }
                }
            }
            if ($incomplete !== []) {
                throw ValidationException::withMessages(['students' => 'Nilai belum lengkap untuk: '.implode(', ', $incomplete).'.']);
            }
            if (array_diff($deferInput, $toDefer) !== []) {
                throw ValidationException::withMessages(['deferred' => 'Hanya peserta bernilai belum lengkap yang boleh ditandai T.']);
            }

            $weights = $components->pluck('weight', 'id');
            foreach ($studentIds as $sid) {
                if (in_array($sid, $toDefer, true)) {
                    continue;
                }
                $final = GradeScale::final($scores->get($sid)->map(fn ($s) => ['score' => $s->score, 'weight' => $weights[$s->component_id]]));
                [$letter, $points] = GradeScale::for($final);
                ClassGrade::create(['class_id' => $class->id, 'student_id' => $sid, 'final_score' => $final, 'letter' => $letter, 'points' => $points]);
            }
            $class->forceFill(['grades_locked_at' => now(), 'grades_locked_by' => $request->user()->id])->save();
            $deadline = now()->addDays(self::DEFERRAL_DAYS);
            foreach ($toDefer as $sid) {
                GradeDeferral::create(['class_id' => $class->id, 'student_id' => $sid, 'deadline_at' => $deadline]);
            }

            Audit::record('grade.lock', actor: $request->user(), request: $request, objectType: 'class_offering', objectId: $class->id, old: ['locked' => false], new: ['locked' => true, 'students' => $studentIds->count(), 'deferred' => count($toDefer)]);

            if ($toDefer !== []) {
                Notifier::safely(fn () => Notifier::send(
                    $toDefer, 'nilai', "Nilai {$class->course->name} ditunda (T)",
                    "Nilai {$class->course->name} kelas {$class->name} ditunda (T). Dosen melengkapinya sampai {$deadline->format('d/m/Y')}; setelah itu komponen yang kosong dihitung 0.", '/nilai',
                ));
            }
            Notifier::safely(fn () => Notifier::send(
                $studentIds->diff($toDefer)->values()->all(), 'nilai', "Nilai {$class->course->name} terbit",
                "Nilai akhir {$class->course->name} kelas {$class->name} sudah terbit. Isi kuesioner EDOM kelas ini agar nilai terbuka di KHS dan transkrip.", '/evaluasi',
            ));

            return ApiResponse::success($this->payload($class->refresh()->load(['course', 'lockedBy']), $request->user()), 'Nilai dikunci.');
        });
    }

    /**
     * Buka kunci nilai (Staf Akademik, alasan wajib). Nilai akhir dihapus sehingga KHS, IPK, dan laporan tidak
     * lagi memakainya; nilai mentah komponen tetap. Dosen pengampu mengubah lalu mengunci ulang.
     * Ditolak bila periode kelas sudah selesai atau pernah ada koreksi nilai (jalur koreksi sudah dipakai).
     */
    public function unlock(Request $request, string $id): JsonResponse
    {
        $input = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $reason = trim($input['reason']);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => 'Alasan minimal 5 karakter.']);
        }

        return DB::transaction(function () use ($request, $id, $reason) {
            $class = ClassOffering::with('period')->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($class->grades_locked_at === null) {
                return ApiResponse::error('Nilai kelas belum dikunci.', 409, 'grades_not_locked');
            }
            if ($class->period?->status === 'selesai') {
                return ApiResponse::error('Periode sudah selesai, kunci nilai tidak dapat dibuka.', 409, 'period_closed');
            }
            $gradeIds = ClassGrade::where('class_id', $class->id)->pluck('id');
            if (GradeCorrection::whereIn('class_grade_id', $gradeIds)->exists()) {
                return ApiResponse::error('Kelas ini sudah pernah dikoreksi, kunci tidak dapat dibuka.', 409, 'correction_exists');
            }

            if (GradeRemedial::where('class_id', $class->id)->exists()) {
                return ApiResponse::error('Kelas ini sudah ada remedial, kunci tidak dapat dibuka.', 409, 'remedial_exists');
            }

            $studentIds = ClassGrade::where('class_id', $class->id)->pluck('student_id');
            ClassGrade::where('class_id', $class->id)->delete();
            GradeDeferral::where('class_id', $class->id)->delete();
            $class->forceFill(['grades_locked_at' => null, 'grades_locked_by' => null])->save();

            Audit::record('grade.unlock', actor: $request->user(), request: $request, objectType: 'class_offering', objectId: $class->id,
                old: ['locked' => true], new: ['locked' => false, 'students' => $gradeIds->count()], reason: $reason);

            $studentIds = $studentIds->values()->all();
            if ($studentIds !== []) {
                $class->loadMissing('course');
                Notifier::safely(fn () => Notifier::send(
                    $studentIds, 'nilai', "Nilai {$class->course->name} ditinjau ulang",
                    "Nilai akhir {$class->course->name} kelas {$class->name} sedang ditinjau ulang dan sementara tidak tampil di KHS dan transkrip. Kamu akan diberi tahu lagi saat nilai terbit.", '/nilai',
                ));
            }

            return ApiResponse::success($this->payload($class->refresh()->load(['course', 'lockedBy']), $request->user()), 'Kunci nilai dibuka.');
        });
    }

    /** Lengkapi nilai mahasiswa bernilai tunda (T) selama batas waktu. Begitu semua komponen terisi, nilai akhir terbit. */
    public function saveDeferred(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'scores' => ['required', 'array', 'min:1', 'max:'.self::MAX_SCORES],
            'scores.*.studentId' => ['required', 'string', 'ulid'],
            'scores.*.componentId' => ['required', 'string', 'ulid'],
            'scores.*.score' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
        ]);

        return DB::transaction(function () use ($request, $id, $input) {
            $class = ClassOffering::with('course')->whereKey($id)->lockForUpdate()->firstOrFail();
            $this->assertOwner($request->user(), $class);
            if ($class->grades_locked_at === null) {
                return ApiResponse::error('Nilai kelas belum dikunci.', 409, 'grades_not_locked');
            }

            $open = GradeDeferral::where('class_id', $class->id)->whereNull('resolved_at')->get()->keyBy('student_id');
            $components = GradeComponent::where('class_id', $class->id)->get();
            $componentIds = $components->pluck('id')->flip();
            $errors = [];
            $expired = false;
            foreach ($input['scores'] as $i => $s) {
                if (! $open->has($s['studentId'])) {
                    $errors["scores.$i.studentId"] = 'Mahasiswa tidak memiliki nilai tunda (T) di kelas ini.';
                } elseif ($open[$s['studentId']]->deadline_at->isPast()) {
                    $expired = true;
                }
                if (! $componentIds->has($s['componentId'])) {
                    $errors["scores.$i.componentId"] = 'Komponen bukan milik kelas ini.';
                }
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
            if ($expired) {
                return ApiResponse::error('Batas waktu melengkapi nilai tunda (T) sudah lewat.', 409, 'deferral_expired');
            }

            foreach ($input['scores'] as $s) {
                GradeScore::updateOrCreate(['component_id' => $s['componentId'], 'student_id' => $s['studentId']], ['score' => $s['score']]);
            }

            $completed = [];
            foreach (array_unique(array_column($input['scores'], 'studentId')) as $sid) {
                if (GradeScore::whereIn('component_id', $components->pluck('id'))->where('student_id', $sid)->count() === $components->count()) {
                    GradeFinalizer::finalize($class->id, $sid, 'selesai');
                    $completed[] = $sid;
                }
            }

            Audit::record('grade.deferred', actor: $request->user(), request: $request, objectType: 'class_offering', objectId: $class->id, new: ['rows' => count($input['scores']), 'completed' => count($completed)]);

            if ($completed !== []) {
                Notifier::safely(fn () => Notifier::send(
                    $completed, 'nilai', "Nilai {$class->course->name} dilengkapi",
                    "Nilai T {$class->course->name} kelas {$class->name} sudah dilengkapi. Isi kuesioner EDOM kelas ini agar nilai terbuka di KHS dan transkrip.", '/evaluasi',
                ));
            }

            return ApiResponse::success($this->payload($class->refresh()->load(['course', 'lockedBy']), $request->user()), 'Nilai tunda disimpan.');
        });
    }

    /**
     * Remedial UTS atau UAS (Dosen pengampu, kelas terkunci, periode belum selesai). Nilai komponen diganti oleh nilai remedial
     * (`ganti`), rata-rata nilai lama dan remedial (`rata`), atau nilai yang dihitung dosen sendiri (`manual`, `appliedScore`).
     * Nilai akhir dihitung ulang. Satu kali per mahasiswa per komponen; selebihnya lewat koreksi nilai.
     */
    public function storeRemedial(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'studentId' => ['required', 'string', 'ulid'],
            'componentId' => ['required', 'string', 'ulid'],
            'score' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
            'mode' => ['required', 'in:ganti,rata,manual'],
            'appliedScore' => ['required_if:mode,manual', 'nullable', 'numeric', 'between:0,100', 'decimal:0,2'],
        ]);

        return DB::transaction(function () use ($request, $id, $input) {
            $class = ClassOffering::with(['course', 'period'])->whereKey($id)->lockForUpdate()->firstOrFail();
            $this->assertOwner($request->user(), $class);
            if ($class->grades_locked_at === null) {
                return ApiResponse::error('Remedial dilakukan setelah nilai dikunci.', 409, 'grades_not_locked');
            }
            if ($class->period?->status === 'selesai') {
                return ApiResponse::error('Periode sudah selesai, remedial tidak dapat ditambahkan.', 409, 'period_closed');
            }

            $component = GradeComponent::where('class_id', $class->id)->find($input['componentId']);
            if ($component === null || ! in_array(mb_strtolower(trim($component->name)), self::REMEDIAL_COMPONENTS, true)) {
                throw ValidationException::withMessages(['componentId' => 'Remedial hanya untuk komponen UTS atau UAS kelas ini.']);
            }
            $grade = ClassGrade::where('class_id', $class->id)->where('student_id', $input['studentId'])->first();
            if ($grade === null) {
                throw ValidationException::withMessages(['studentId' => 'Mahasiswa belum memiliki nilai akhir di kelas ini (bukan peserta atau nilai masih tunda T).']);
            }
            if (GradeCorrection::where('class_grade_id', $grade->id)->exists()) {
                return ApiResponse::error('Nilai ini sudah pernah dikoreksi, remedial tidak dapat diterapkan.', 409, 'correction_exists');
            }
            if (GradeRemedial::where('student_id', $grade->student_id)->where('component_id', $component->id)->exists()) {
                return ApiResponse::error('Mahasiswa ini sudah menjalani remedial untuk komponen tersebut.', 409, 'remedial_exists');
            }

            $row = GradeScore::where('component_id', $component->id)->where('student_id', $grade->student_id)->firstOrFail();
            $original = (float) $row->score;
            $remedial = (float) $input['score'];
            $applied = match ($input['mode']) {
                'ganti' => $remedial,
                'rata' => round(($original + $remedial) / 2, 2),
                default => (float) $input['appliedScore'],
            };

            $oldFinal = (float) $grade->final_score;
            $row->update(['score' => $applied]);
            [$final, $letter, $points] = GradeFinalizer::compute($class->id, $grade->student_id);
            $grade->update(['final_score' => $final, 'letter' => $letter, 'points' => $points]);

            GradeRemedial::create([
                'class_id' => $class->id, 'student_id' => $grade->student_id, 'component_id' => $component->id,
                'original_score' => $original, 'remedial_score' => $remedial, 'mode' => $input['mode'], 'applied_score' => $applied,
                'old_final' => $oldFinal, 'new_final' => $final, 'created_by' => $request->user()->id,
            ]);
            Audit::record('grade.remedial', actor: $request->user(), request: $request, objectType: 'class_offering', objectId: $class->id,
                old: ['score' => $original, 'final' => $oldFinal], new: ['student' => $grade->student_id, 'component' => $component->name, 'mode' => $input['mode'], 'score' => $applied, 'final' => $final]);

            Notifier::safely(fn () => Notifier::send(
                $grade->student_id, 'nilai', "Remedial {$component->name} {$class->course->name}",
                "Nilai {$component->name} {$class->course->name} menjadi {$applied} setelah remedial. Nilai akhir sekarang {$final} ({$letter}).", '/nilai',
            ));

            return ApiResponse::success($this->payload($class->refresh()->load(['course', 'lockedBy']), $request->user()), 'Remedial disimpan.');
        });
    }

    /** KHS saya: hanya nilai yang sudah dikunci dan yang kuesioner EDOM-nya sudah diisi (nilai lain tertahan). */
    public function mine(Request $request): JsonResponse
    {
        return ApiResponse::success(Transcript::for($request->user(), true));
    }

    /** KHS satu mahasiswa untuk peninjau yang berhak (Dosen PA, Kaprodi, Staf Prodi prodinya, Staf Akademik, Admin). */
    public function transcript(Request $request, string $id): JsonResponse
    {
        $student = $this->viewableStudent($request->user(), $id);

        return ApiResponse::success(['studentId' => $student->id, 'studentName' => $student->name, 'studentIdentity' => $student->identity_number] + Transcript::for($student));
    }

    /** Unduh KHS saya (CSV). Isinya sama dengan tampilan: nilai tertahan EDOM tidak ikut. */
    public function mineExport(Request $request)
    {
        $user = $request->user();

        return CsvExport::response("khs-{$user->identity_number}", $this->khsCsv(Transcript::for($user, true)));
    }

    /** Unduh KHS satu mahasiswa (CSV) untuk peninjau yang berhak; cakupannya sama dengan transcript(). */
    public function transcriptExport(Request $request, string $id)
    {
        $student = $this->viewableStudent($request->user(), $id);
        Audit::record('grade.export', actor: $request->user(), request: $request, objectType: 'user', objectId: $student->id, new: ['kind' => 'khs']);

        return CsvExport::response("khs-{$student->identity_number}", $this->khsCsv(Transcript::for($student)));
    }

    /** Unduh rekap nilai satu kelas (CSV). Cakupannya sama dengan show(). */
    public function exportClass(Request $request, string $id)
    {
        $class = ClassOffering::with(['course', 'lockedBy'])->findOrFail($id);
        $this->assertCanSee($request->user(), $class);
        $p = $this->payload($class, $request->user());
        Audit::record('grade.export', actor: $request->user(), request: $request, objectType: 'class_offering', objectId: $class->id, new: ['kind' => 'rekap', 'rows' => count($p['students'])]);

        $header = array_merge(['NIM', 'Nama'], array_column($p['components'], 'name'), ['Nilai akhir', 'Huruf', 'Bobot', 'Status']);
        $rows = array_map(function (array $s) use ($p) {
            $status = $s['letter'] === 'T' ? 'Tunda (T)' : ($p['locked'] ? 'Final' : ($s['finalScore'] === null ? 'Belum lengkap' : 'Pratinjau'));

            return array_merge(
                [$s['studentIdentity'], $s['studentName']],
                array_map(fn ($c) => $s['scores'][$c['id']] ?? null, $p['components']),
                [$s['finalScore'], $s['letter'], $s['points'], $status],
            );
        }, $p['students']);

        return CsvExport::response("rekap-{$p['courseCode']}-{$p['className']}", CsvExport::render($header, $rows));
    }

    // ---- Bantu ----

    /** Mahasiswa yang boleh dilihat peninjau (di luar cakupan 404, sama seperti tidak ada). */
    private function viewableStudent(User $viewer, string $id): User
    {
        $student = User::where('role', Role::Mahasiswa->value)->findOrFail($id);

        $allowed = match ($viewer->role) {
            Role::StafAkademik, Role::Admin => true,
            Role::StafProdi => ProgramScope::canManage($viewer, $student->study_program_id),
            Role::Dosen => AcademicRelations::isAdvisorOf($viewer, $student->id) || AcademicRelations::isHeadOf($viewer, $student->study_program_id),
            default => false,
        };
        if (! $allowed) {
            throw new ModelNotFoundException;
        }

        return $student;
    }

    /** KHS per semester: satu baris per mata kuliah, IPS dan IPK kumulatif diulang di tiap baris semester. */
    private function khsCsv(array $t): string
    {
        $header = ['Periode', 'Kode', 'Mata kuliah', 'Kelas', 'SKS', 'Nilai', 'Huruf', 'Bobot', 'IPS', 'IPK kumulatif'];
        $rows = [];
        foreach ($t['semesters'] as $sem) {
            foreach ($sem['courses'] as $c) {
                $rows[] = [$sem['label'], $c['courseCode'], $c['courseName'], $c['className'], $c['credits'], $c['finalScore'], $c['letter'], $c['points'], $sem['gpa'], $sem['cumulativeGpa']];
            }
        }

        return CsvExport::render($header, $rows);
    }

    private function locked(): JsonResponse
    {
        return ApiResponse::error('Nilai kelas sudah dikunci. Perubahan hanya lewat koreksi nilai.', 409, 'grades_locked');
    }

    /** Dosen pengampu saja (kelas orang lain 404, sama seperti tidak ada). */
    private function assertOwner(User $user, ClassOffering $class): void
    {
        if ($class->lecturer_id !== $user->id) {
            throw new ModelNotFoundException;
        }
    }

    private function assertCanSee(User $user, ClassOffering $class): void
    {
        match ($user->role) {
            Role::Dosen => $this->assertOwner($user, $class),
            Role::StafProdi => ProgramScope::hideUnlessManageable($user, $class->study_program_id),
            default => null,
        };
    }

    /** Id peserta: dari nilai akhir bila sudah dikunci, kalau tidak dari KRS yang disetujui penuh. */
    private function participantIds(ClassOffering $class)
    {
        if ($class->grades_locked_at !== null) {
            return ClassGrade::where('class_id', $class->id)->pluck('student_id')
                ->merge(GradeDeferral::where('class_id', $class->id)->pluck('student_id'))->unique()->values();
        }

        return DB::table('krs_items')
            ->join('krs', 'krs.id', '=', 'krs_items.krs_id')
            ->where('krs_items.class_id', $class->id)
            ->where('krs.status', 'disetujui')
            ->pluck('krs.student_id');
    }

    private function payload(ClassOffering $class, User $viewer): array
    {
        $components = GradeComponent::where('class_id', $class->id)->orderBy('position')->get();
        $locked = $class->grades_locked_at !== null;
        $ids = $this->participantIds($class);
        $students = User::whereIn('id', $ids)->orderBy('name')->get(['id', 'name', 'identity_number']);
        $scores = GradeScore::whereIn('component_id', $components->pluck('id'))->get()->groupBy('student_id');
        $finals = ClassGrade::where('class_id', $class->id)->get()->keyBy('student_id');
        $weights = $components->pluck('weight', 'id');
        $defer = GradeDeferral::where('class_id', $class->id)->whereNull('resolved_at')->get()->keyBy('student_id');
        $remedials = GradeRemedial::where('class_id', $class->id)->orderBy('created_at')->get();
        $remedialNames = User::whereIn('id', $remedials->pluck('student_id'))->pluck('name', 'id');
        $byComponent = $components->keyBy('id');
        $owner = $viewer->role === Role::Dosen && $class->lecturer_id === $viewer->id;

        $rows = $students->map(function (User $s) use ($components, $scores, $finals, $weights, $locked, $defer) {
            $mine = ($scores->get($s->id) ?? collect())->keyBy('component_id');
            $row = [
                'studentId' => $s->id, 'studentName' => $s->name, 'studentIdentity' => $s->identity_number,
                'scores' => $components->mapWithKeys(fn ($c) => [$c->id => $mine->has($c->id) ? (float) $mine[$c->id]->score : null])->all(),
                'finalScore' => null, 'letter' => null, 'points' => null, 'deferredUntil' => null,
            ];
            if ($locked && $finals->has($s->id)) {
                $g = $finals[$s->id];
                $row['finalScore'] = (float) $g->final_score;
                $row['letter'] = $g->letter;
                $row['points'] = (float) $g->points;
            } elseif ($locked && $defer->has($s->id)) {
                $row['letter'] = 'T';
                $row['deferredUntil'] = $defer[$s->id]->deadline_at->toIso8601String();
            } elseif ($mine->count() === $components->count() && $components->isNotEmpty()) {
                // Pratinjau sebelum dikunci: dihitung dari nilai mentah.
                $final = GradeScale::final($mine->map(fn ($m) => ['score' => $m->score, 'weight' => $weights[$m->component_id]]));
                [$row['letter'], $row['points']] = GradeScale::for($final);
                $row['finalScore'] = $final;
            }

            return $row;
        })->values()->all();

        return [
            'classId' => $class->id,
            'courseCode' => $class->course?->code,
            'courseName' => $class->course?->name,
            'credits' => $class->course?->credits,
            'className' => $class->name,
            'locked' => $locked,
            'lockedAt' => $class->grades_locked_at?->toIso8601String(),
            'lockedByName' => $class->lockedBy?->name,
            'canEdit' => $viewer->role === Role::Dosen && $class->lecturer_id === $viewer->id && ! $locked,
            'components' => $components->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'weight' => $c->weight])->all(),
            'canDefer' => $owner && $locked && $defer->isNotEmpty(),
            'canRemedial' => $owner && $locked && $class->period?->status !== 'selesai',
            'remedialComponents' => $components->filter(fn ($c) => in_array(mb_strtolower(trim($c->name)), self::REMEDIAL_COMPONENTS, true))->pluck('id')->values()->all(),
            'remedials' => $remedials->map(fn ($r) => [
                'studentId' => $r->student_id, 'studentName' => $remedialNames[$r->student_id] ?? '-', 'componentName' => $byComponent[$r->component_id]?->name,
                'originalScore' => (float) $r->original_score, 'remedialScore' => (float) $r->remedial_score, 'mode' => $r->mode,
                'appliedScore' => (float) $r->applied_score, 'oldFinal' => (float) $r->old_final, 'newFinal' => (float) $r->new_final,
                'createdAt' => $r->created_at?->toIso8601String(),
            ])->all(),
            'students' => $rows,
        ];
    }
}
