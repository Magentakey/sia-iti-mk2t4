<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Support\ApiResponse;
use App\Support\AttendanceQr;
use App\Support\AttendanceStats;
use App\Support\Audit;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Presensi lewat QR. Dosen pengampu menampilkan QR yang berganti tiap beberapa detik; mahasiswa peserta memindainya
 * dengan akun yang login. Identitas dari sesi login, bukan dari isi QR. Status Izin/Sakit/Alpa yang sudah ada tidak ditimpa.
 */
class AttendanceQrController extends Controller
{
    /** Token QR saat ini dan status presensi yang sudah masuk (untuk layar dosen). */
    public function show(Request $request, string $id): JsonResponse
    {
        $meeting = ClassMeeting::findOrFail($id);
        $class = ClassOffering::findOrFail($meeting->class_id);
        if ($class->lecturer_id !== $request->user()->id) {
            throw new ModelNotFoundException;
        }
        if ($blocked = $this->notOpen($meeting)) {
            return $blocked;
        }

        $token = AttendanceQr::make($meeting->id);

        return ApiResponse::success([
            'token' => $token,
            'path' => '/presensi/scan/'.$token,
            'intervalSeconds' => AttendanceQr::INTERVAL,
            'records' => Attendance::where('meeting_id', $meeting->id)->pluck('status', 'student_id')->all(),
        ]);
    }

    /** Mahasiswa memindai QR: tercatat Hadir bila token sah, peserta kelas, dan pertemuan masih terbuka. */
    public function scan(Request $request): JsonResponse
    {
        $input = $request->validate(['token' => ['required', 'string', 'max:120']]);
        $meetingId = AttendanceQr::meetingId($input['token']);
        if ($meetingId === null) {
            return ApiResponse::error('QR tidak valid atau sudah kedaluwarsa. Pindai ulang QR di layar dosen.', 422, 'qr_expired');
        }

        return DB::transaction(function () use ($request, $meetingId) {
            $meeting = ClassMeeting::whereKey($meetingId)->lockForUpdate()->first();
            if (! $meeting) {
                return ApiResponse::error('QR tidak valid atau sudah kedaluwarsa. Pindai ulang QR di layar dosen.', 422, 'qr_expired');
            }
            $class = ClassOffering::with('course')->findOrFail($meeting->class_id);
            $me = $request->user();
            if (! AttendanceStats::participantIds($class)->contains($me->id)) {
                return ApiResponse::error('Anda bukan peserta kelas ini.', 404, 'not_found');
            }
            if ($blocked = $this->notOpen($meeting)) {
                return $blocked;
            }

            $title = ($class->course?->code ?? '').' kelas '.$class->name.' pertemuan '.$meeting->number;
            $row = Attendance::where('meeting_id', $meeting->id)->where('student_id', $me->id)->first();
            if ($row?->status === 'hadir') {
                return ApiResponse::success(['status' => 'hadir', 'title' => $title], 'Anda sudah tercatat hadir.');
            }
            if ($row) {
                return ApiResponse::error('Status Anda sudah dicatat '.$row->status.' oleh dosen. Hubungi dosen bila perlu diubah.', 409, 'already_marked');
            }

            Attendance::create(['meeting_id' => $meeting->id, 'student_id' => $me->id, 'status' => 'hadir', 'recorded_by' => $me->id]);
            $meeting->forceFill(['opened_at' => $meeting->opened_at ?? ClassMeeting::now()])->save();
            Audit::record('attendance.scan', actor: $me, request: $request, objectType: 'class_meeting', objectId: $meeting->id, new: ['status' => 'hadir']);

            return ApiResponse::success(['status' => 'hadir', 'title' => $title], 'Kehadiran tercatat.');
        });
    }

    /** Null bila pertemuan sedang terbuka untuk presensi, kalau tidak respons 409. */
    private function notOpen(ClassMeeting $m): ?JsonResponse
    {
        $message = match (true) {
            $m->cancelled_at !== null => 'Pertemuan dibatalkan.',
            $m->isLocked() => 'Jam kuliah sudah lewat, presensi terkunci.',
            $m->closed_at !== null => 'Pertemuan sudah ditutup.',
            ClassMeeting::now()->lessThan($m->startsAt()) => 'Pertemuan belum dimulai.',
            default => null,
        };

        return $message ? ApiResponse::error($message, 409, 'meeting_not_open') : null;
    }
}
