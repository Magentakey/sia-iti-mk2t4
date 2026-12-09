<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\User;
use App\Support\Listing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Daftar dosen aktif untuk pilihan di form kelas. Hanya id dan nama yang dikeluarkan. */
class LecturerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules());

        $page = Listing::search(
            User::where('role', Role::Dosen->value)->where('status', 'aktif'),
            ['name', 'username'],
            $request->query('q'),
        )->orderBy('name')->paginate(Listing::perPage($request));

        return Listing::respond($page, fn (User $u) => ['id' => $u->id, 'name' => $u->name]);
    }
}
