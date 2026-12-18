<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\Listing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RoomController extends Controller
{
    private const FIELDS = ['code', 'name', 'capacity', 'type', 'status'];

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + ['status' => ['sometimes', Rule::in(['aktif', 'nonaktif'])]]);

        $query = Listing::search(Room::query(), ['code', 'name'], $request->query('q'));
        if ($request->query('status')) {
            $query->where('status', $request->query('status'));
        }

        return Listing::respond($query->orderBy('code')->paginate(Listing::perPage($request)), fn (Room $r) => $this->item($r));
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::success($this->item(Room::findOrFail($id)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $room = Room::create($data);

        Audit::record('room.create', actor: $request->user(), request: $request, objectType: 'room', objectId: $room->id, new: $room->only(self::FIELDS));

        return ApiResponse::success($this->item($room), 'Ruang ditambahkan.', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $room = Room::findOrFail($id);
        $data = $this->validated($request, $room);
        $old = $room->only(self::FIELDS);

        $room->update($data);

        Audit::record('room.update', actor: $request->user(), request: $request, objectType: 'room', objectId: $room->id, old: $old, new: $room->only(self::FIELDS));

        return ApiResponse::success($this->item($room), 'Ruang diperbarui.');
    }

    private function validated(Request $request, ?Room $current = null): array
    {
        $required = $current ? 'sometimes' : 'required';

        return $request->validate([
            'code' => [$required, 'string', 'regex:/^[A-Za-z0-9_.-]{1,20}$/', Rule::unique('rooms', 'code')->ignore($current?->id)],
            'name' => [$required, 'string', 'max:100'],
            'capacity' => [$required, 'integer', 'min:1', 'max:1000'],
            'type' => ['sometimes', Rule::in(['teori', 'lab'])],
            'status' => ['sometimes', Rule::in(['aktif', 'nonaktif'])],
        ]);
    }

    private function item(Room $r): array
    {
        return ['id' => $r->id, 'code' => $r->code, 'name' => $r->name, 'capacity' => $r->capacity, 'type' => $r->type, 'status' => $r->status];
    }
}
