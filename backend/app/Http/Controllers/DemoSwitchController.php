<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\Sessions;
use App\Support\UserPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * FITUR SEMENTARA UNTUK DEMO (docs/demo-switch.md): pindah akun tanpa login ulang. Melewati password dan kode login,
 * jadi dikunci berlapis: harus dinyalakan lewat env (bawaan mati, jawabannya 404), pemanggil dan tujuan harus akun demo
 * bawaan seeder, sesi akun asal dicabut, dan setiap perpindahan dicatat (`demo.switch`).
 */
class DemoSwitchController extends Controller
{
    /** Daftar akun demo yang bisa dituju. */
    public function accounts(Request $request): JsonResponse
    {
        $this->guard($request);
        $users = User::whereIn('username', $this->allowed())->where('status', 'aktif')->get(['id', 'username', 'name', 'role']);
        $order = array_flip($this->allowed());

        return ApiResponse::success($users->sortBy(fn (User $u) => $order[$u->username])->values()->map(fn (User $u) => [
            'username' => $u->username, 'name' => $u->name, 'role' => $u->role->value, 'current' => $u->id === $request->user()->id,
        ])->all());
    }

    public function switch(Request $request): JsonResponse
    {
        $this->guard($request);
        $input = $request->validate(['username' => ['required', 'string', Rule::in($this->allowed())]]);
        $from = $request->user();
        $target = User::where('username', $input['username'])->where('status', 'aktif')->first();
        if ($target === null || $target->id === $from->id) {
            throw ValidationException::withMessages(['username' => $target === null ? 'Akun tujuan tidak tersedia.' : 'Anda sudah memakai akun ini.']);
        }

        [$access, $cookie] = DB::transaction(function () use ($request, $from, $target) {
            $session = Sessions::start($target, $request);
            if (($family = Sessions::currentFamily($request)) !== null) {
                Sessions::revokeFamily($from, $family);
            }
            Audit::record('demo.switch', actor: $from, request: $request, objectType: 'user', objectId: $target->id, new: ['from' => $from->username, 'to' => $target->username]);

            return $session;
        });

        return ApiResponse::success([
            'accessToken' => $access,
            'tokenType' => 'Bearer',
            'expiresIn' => config('session_tokens.access_ttl_minutes') * 60,
            'user' => UserPayload::make($target, true),
        ], 'Berpindah akun.')->withCookie($cookie);
    }

    /** @return list<string> Akun demo versi 1 dan tambahan versi 2. */
    private function allowed(): array
    {
        return array_merge(config('demo.accounts'), config('demo.accounts_v2', []));
    }

    /** Dinyalakan lewat env, dan pemanggil harus akun demo. Selain itu dijawab 404 seolah fitur ini tidak ada. */
    private function guard(Request $request): void
    {
        if (! config('demo.switch_enabled') || ! in_array($request->user()->username, $this->allowed(), true)) {
            abort(404);
        }
    }
}
