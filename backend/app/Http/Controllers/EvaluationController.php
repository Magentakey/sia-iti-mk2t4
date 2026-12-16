<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\ClassOffering;
use App\Models\EvaluationResponse;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\EvaluationRules;
use App\Support\ProgramScope;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Kuesioner EDOM. Satu tanggapan per mahasiswa per kelas di KRS periode aktif yang sudah disetujui,
 * tidak bisa diubah. Nilai kelas tertahan di KHS sampai tanggapan ada (Transcript). Hasil untuk dosen dan pimpinan
 * hanya agregat dan baru tampil bila penjawab minimal batas anonimitas; identitas penjawab tidak pernah dikirim (I-01).
 */
class EvaluationController extends Controller
{
    public function mine(Request $request): JsonResponse
    {
        $me = $request->user();
        $ids = EvaluationRules::classIds($me->id);
        $done = EvaluationResponse::where('student_id', $me->id)->whereIn('class_id', $ids)->pluck('class_id')->flip();
        $locked = DB::table('class_grades')->where('student_id', $me->id)->pluck('class_id')->flip();

        $rows = ClassOffering::with(['course', 'lecturer:id,name', 'period'])->whereIn('id', $ids)->get()
            ->sortBy(fn ($c) => [$c->period?->academic_year, $c->period?->semester, $c->course?->code])->values()
            ->map(fn (ClassOffering $c) => [
                'classId' => $c->id, 'courseCode' => $c->course?->code, 'courseName' => $c->course?->name, 'className' => $c->name,
                'lecturerName' => $c->lecturer?->name, 'period' => $c->period ? "{$c->period->academic_year} {$c->period->semester}" : null,
                'done' => $done->has($c->id), 'gradeWithheld' => $locked->has($c->id) && ! $done->has($c->id),
            ])->all();

        return ApiResponse::success([
            // Dikirim sebagai daftar {key, text}: frontend memakai questions.map().
            'questions' => collect(config('edom.questions'))->map(fn (string $text, string $key) => ['key' => $key, 'text' => $text])->values()->all(),
            'scale' => [1, 5], 'items' => $rows,
            'krsStatus' => EvaluationRules::krsStatus($me->id),
        ]);
    }

    public function submit(Request $request, string $classId): JsonResponse
    {
        $me = $request->user();
        $keys = array_keys(config('edom.questions'));
        $rules = ['answers' => ['required', 'array'], 'comment' => ['nullable', 'string', 'max:1000']];
        foreach ($keys as $k) {
            $rules["answers.$k"] = ['required', 'integer', Rule::in([1, 2, 3, 4, 5])];
        }
        $input = $request->validate($rules);

        $class = ClassOffering::findOrFail($classId);
        if (! in_array($class->id, EvaluationRules::classIds($me->id), true)) {
            if (EvaluationRules::inCurrentKrs($me->id, $class->id)) {
                return ApiResponse::error('Kuesioner baru bisa diisi setelah KRS Anda disetujui.', 409, 'krs_not_approved');
            }
            throw new ModelNotFoundException;   // kelas di luar KRS periode aktif: sama seperti tidak ada
        }

        try {
            DB::transaction(function () use ($request, $me, $class, $input, $keys) {
                EvaluationResponse::create([
                    'student_id' => $me->id, 'class_id' => $class->id,
                    'answers' => collect($keys)->mapWithKeys(fn ($k) => [$k => (int) $input['answers'][$k]])->all(),
                    'comment' => isset($input['comment']) && trim($input['comment']) !== '' ? trim($input['comment']) : null,
                ]);
                // Jawaban tidak ditulis ke audit supaya tidak bisa dikaitkan ke penjawab.
                Audit::record('evaluation.submit', actor: $me, request: $request, objectType: 'class_offering', objectId: $class->id);
            });
        } catch (UniqueConstraintViolationException) {
            return ApiResponse::error('Kuesioner kelas ini sudah Anda isi dan tidak bisa diubah.', 409, 'already_submitted');
        }

        return ApiResponse::success(['classId' => $class->id, 'done' => true], 'Terima kasih, kuesioner tersimpan. Nilai kelas ini sekarang terbuka.', 201);
    }

    /** Hasil agregat satu kelas untuk yang berhak melihat. */
    public function result(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $class = ClassOffering::with(['course', 'lecturer:id,name'])->findOrFail($id);
        match ($user->role) {
            Role::Dosen => $class->lecturer_id === $user->id ? null : throw new ModelNotFoundException,
            Role::StafProdi => ProgramScope::hideUnlessReadable($user, $class->study_program_id),
            default => null,
        };

        $responses = EvaluationResponse::where('class_id', $class->id)->get();
        $min = (int) config('edom.min_respondents');
        $participants = DB::table('krs_items')->join('krs', 'krs.id', '=', 'krs_items.krs_id')->where('krs_items.class_id', $class->id)->where('krs.status', 'disetujui')->count();
        $enough = $responses->count() >= $min;

        $averages = [];
        foreach (config('edom.questions') as $key => $text) {
            $averages[] = ['key' => $key, 'text' => $text, 'average' => $enough ? round($responses->avg(fn ($r) => $r->answers[$key] ?? 0), 2) : null];
        }
        // Komentar diacak (urutan md5) supaya urutan penulisan tidak mengungkap penjawabnya.
        $comments = $enough ? EvaluationResponse::where('class_id', $class->id)->whereNotNull('comment')->orderByRaw('md5(id)')->pluck('comment')->all() : [];

        return ApiResponse::success([
            'classId' => $class->id, 'courseName' => $class->course?->name, 'className' => $class->name, 'lecturerName' => $class->lecturer?->name,
            'participants' => $participants, 'respondents' => $responses->count(), 'minRespondents' => $min, 'shown' => $enough,
            'questions' => $averages, 'comments' => $comments,
            'period' => ($p = AcademicPeriod::find($class->period_id)) ? "{$p->academic_year} {$p->semester}" : null,
        ]);
    }
}
