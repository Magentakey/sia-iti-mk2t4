<?php

namespace App\Http\Controllers;

use App\Models\AcademicEvent;
use App\Support\ApiResponse;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Jadwal akademik (kalender kegiatan kampus): seminar, libur, cuti bersama, ujian, dan kegiatan lain.
 * Semua role boleh membaca; hanya Staf Akademik yang mengubah. Libur dan cuti bersama meniadakan perkuliahan
 * pada jadwal pembelajaran (GET /schedule/learning).
 */
class AcademicEventController extends Controller
{
    private const MAX_SPAN_DAYS = 366;

    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $rows = AcademicEvent::query()
            ->when($input['from'] ?? null, fn ($q, $v) => $q->where('end_date', '>=', $v))
            ->when($input['to'] ?? null, fn ($q, $v) => $q->where('start_date', '<=', $v))
            ->orderBy('start_date')->orderBy('id')->limit(500)->get();

        return ApiResponse::success($rows->map(fn (AcademicEvent $e) => self::item($e))->all());
    }

    public function store(Request $request): JsonResponse
    {
        $input = $this->validated($request);

        $event = DB::transaction(function () use ($request, $input) {
            $e = AcademicEvent::create($this->columns($input) + ['created_by' => $request->user()->id, 'source' => 'manual']);
            Audit::record('calendar.event.create', actor: $request->user(), request: $request, objectType: 'academic_event', objectId: $e->id, new: self::item($e));

            return $e;
        });

        return ApiResponse::success(self::item($event), 'Kegiatan ditambahkan.', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $input = $this->validated($request);

        $event = DB::transaction(function () use ($request, $id, $input) {
            $e = AcademicEvent::whereKey($id)->lockForUpdate()->firstOrFail();
            $old = self::item($e);
            $e->update($this->columns($input));
            Audit::record('calendar.event.update', actor: $request->user(), request: $request, objectType: 'academic_event', objectId: $e->id, old: $old, new: self::item($e->fresh()));

            return $e->fresh();
        });

        return ApiResponse::success(self::item($event), 'Kegiatan diubah.');
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        DB::transaction(function () use ($request, $id) {
            $e = AcademicEvent::whereKey($id)->lockForUpdate()->firstOrFail();
            $old = self::item($e);
            $e->delete();
            Audit::record('calendar.event.delete', actor: $request->user(), request: $request, objectType: 'academic_event', objectId: $id, old: $old);
        });

        return ApiResponse::success(null, 'Kegiatan dihapus.');
    }

    private function validated(Request $request): array
    {
        $input = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'kind' => ['required', Rule::in(AcademicEvent::KINDS)],
            'startDate' => ['required', 'date_format:Y-m-d'],
            'endDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:startDate'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        if (mb_strlen(trim($input['title'])) < 3) {
            throw ValidationException::withMessages(['title' => 'Judul minimal 3 karakter.']);
        }
        if (Carbon::parse($input['startDate'])->diffInDays(Carbon::parse($input['endDate'])) >= self::MAX_SPAN_DAYS) {
            throw ValidationException::withMessages(['endDate' => 'Rentang kegiatan maksimal '.self::MAX_SPAN_DAYS.' hari.']);
        }

        return $input;
    }

    private function columns(array $input): array
    {
        return [
            'title' => trim($input['title']), 'kind' => $input['kind'], 'start_date' => $input['startDate'], 'end_date' => $input['endDate'],
            'description' => isset($input['description']) ? (trim((string) $input['description']) ?: null) : null,
        ];
    }

    public static function item(AcademicEvent $e): array
    {
        return [
            'id' => $e->id, 'title' => $e->title, 'kind' => $e->kind,
            'startDate' => $e->start_date->toDateString(), 'endDate' => $e->end_date->toDateString(), 'description' => $e->description, 'source' => $e->source,
        ];
    }
}
