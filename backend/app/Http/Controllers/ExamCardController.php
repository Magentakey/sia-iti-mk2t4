<?php

namespace App\Http\Controllers;

use App\Models\AcademicPeriod;
use App\Models\Attendance;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ExamExemption;
use App\Models\ExamSession;
use App\Support\ApiResponse;
use App\Support\AttendanceStats;
use App\Support\BillingRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Kartu ujian UTS atau UAS. Layak per mata kuliah bila kehadiran minimal batas presensi (dihitung dari pertemuan yang sudah selesai; kelas
 * tanpa pertemuan selesai tidak menghalangi) atau bila Dosen pengampu, Staf Prodi, atau Staf Akademik mengizinkan (ExamExemption); seluruh kartu tertahan bila tagihan periode belum lunas
 * dan tanpa dispensasi. Dihitung server dari presensi dan tagihan, bukan dari kiriman klien (T-01). Tiap kelas memuat
 * jadwal ujiannya (tanggal, jam, ruang, pengawas) dari ExamSession; kelas tanpa jadwal tetap tampil dan diurut paling akhir.
 */
class ExamCardController extends Controller
{
    public function mine(Request $request): JsonResponse
    {
        $input = $request->validate(['kind' => ['required', Rule::in(['uts', 'uas'])]]);
        $student = $request->user();
        $period = AcademicPeriod::where('status', 'aktif')->first();
        if ($period === null) {
            return ApiResponse::success(['period' => null, 'printable' => false, 'classes' => []]);
        }

        $classes = ClassOffering::with(['course', 'lecturer'])->where('period_id', $period->id)
            ->whereIn('id', DB::table('krs_items')->join('krs', 'krs.id', '=', 'krs_items.krs_id')
                ->where('krs.student_id', $student->id)->where('krs.status', 'disetujui')->select('krs_items.class_id'))
            ->get()->sortBy(fn ($c) => $c->course?->code)->values();

        $sessions = ExamSession::with(['room', 'proctor'])->where('kind', $input['kind'])->whereIn('class_id', $classes->pluck('id'))->get()->keyBy('class_id');
        $exempt = ExamExemption::where('student_id', $student->id)->where('kind', $input['kind'])->whereIn('class_id', $classes->pluck('id'))->pluck('class_id')->flip();
        $rows = $classes->map(function (ClassOffering $c) use ($student, $sessions, $exempt) {
            $stat = AttendanceStats::summarize(ClassMeeting::where('class_id', $c->id)->get(), [$student->id])[$student->id];

            $below = $stat['percent'] !== null && $stat['percent'] < Attendance::MIN_PERCENT;
            $allowed = $exempt->has($c->id);

            return [
                'classId' => $c->id, 'courseCode' => $c->course?->code, 'courseName' => $c->course?->name, 'className' => $c->name, 'lecturerName' => $c->lecturer?->name,
                'credits' => (int) $c->course?->credits, 'attendancePercent' => $stat['percent'],
                'belowMinimum' => $below, 'exempt' => $below && $allowed, 'eligible' => ! $below || $allowed,
                'session' => $sessions->get($c->id)?->toPayload(),
            ];
        })->sortBy(fn ($r) => [$r['session'] === null ? 1 : 0, $r['session']['date'] ?? '', $r['session']['startTime'] ?? '', $r['courseCode']])->values()->all();

        $blocked = BillingRules::blocksKrs($student, $period);
        $eligible = array_values(array_filter($rows, fn ($r) => $r['eligible']));

        return ApiResponse::success([
            'kind' => $input['kind'],
            'cardNumber' => strtoupper($input['kind']).'-'.preg_replace('/\D/', '', (string) $period->academic_year).($period->semester === 'genap' ? '2' : '1').'-'.($student->identity_number ?? $student->username),
            'period' => ['id' => $period->id, 'label' => "{$period->academic_year} {$period->semester}"],
            'student' => ['name' => $student->name, 'identity' => $student->identity_number],
            'minPercent' => Attendance::MIN_PERCENT,
            'blockedByBilling' => $blocked,
            'scheduledCount' => count(array_filter($rows, fn ($r) => $r['session'] !== null)),
            'printable' => ! $blocked && $eligible !== [],
            'classes' => $rows,
        ]);
    }
}
