<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('username', $data['username'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password) || $user->status !== 'aktif') {
            return response()->json([
                'success' => false,
                'code' => 'INVALID_CREDENTIALS',
                'message' => 'Username atau password salah.',
                'data' => null,
                'meta' => null,
                'error' => null,
            ], 401);
        }

        $token = $user->createToken('access', ['*'], now()->addMinutes(15));

        return response()->json([
            'success' => true,
            'code' => 'OK',
            'message' => 'Login berhasil.',
            'data' => [
                'accessToken' => $token->plainTextToken,
                'tokenType' => 'Bearer',
                'expiresIn' => 900,
                'user' => $this->userData($user),
            ],
            'meta' => null,
            'error' => null,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'code' => 'OK',
            'message' => 'OK',
            'data' => $this->userData($request->user()),
            'meta' => null,
            'error' => null,
        ]);
    }

    private function userData(User $user): array
    {
        return [
            'id' => $user->id,
            'username' => $user->username,
            'name' => $user->name,
            'role' => $user->role->value,
            'identityNumber' => $user->identity_number,
            'email' => $user->email,
            'googleEmail' => $user->google_email,
            'phone' => $user->phone,
            'photoUrl' => $user->photo_path,
            'studyProgramId' => $user->study_program_id,
            'status' => $user->status,
        ];
    }
}
