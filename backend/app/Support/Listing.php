<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Parameter daftar bersama (page, perPage, q) dan bentuk respons berpaginasi. */
class Listing
{
    public static function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'perPage' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    public static function perPage(Request $request): int
    {
        return (int) $request->query('perPage', 20);
    }

    /** Pencarian kata kunci yang aman: nilai diikat sebagai parameter dan karakter % _ dianggap biasa. */
    public static function search(Builder $query, array $columns, ?string $term): Builder
    {
        if ($term === null || $term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';

        return $query->where(function (Builder $q) use ($columns, $like) {
            foreach ($columns as $column) {
                $q->orWhereRaw("LOWER({$column}) LIKE ? ESCAPE '\\'", [$like]);
            }
        });
    }

    public static function respond(LengthAwarePaginator $page, callable $map): JsonResponse
    {
        return ApiResponse::success(
            $page->getCollection()->map($map)->values()->all(),
            'OK',
            200,
            [
                'page' => $page->currentPage(),
                'perPage' => $page->perPage(),
                'total' => $page->total(),
                'totalPages' => $page->lastPage(),
            ],
        );
    }
}
