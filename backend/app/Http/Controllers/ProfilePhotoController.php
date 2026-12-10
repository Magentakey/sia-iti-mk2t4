<?php

namespace App\Http\Controllers;

use App\Support\ApiResponse;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Foto profil milik sendiri (semua role). Berkas dari klien tidak pernah disimpan apa adanya: gambar dibaca,
 * dipotong persegi, diperkecil, lalu ditulis ulang sebagai JPEG sehingga metadata dan muatan tersembunyi hilang (T-02, I-01).
 * Disimpan di disk privat dan hanya dilayani lewat route berautentikasi; id pemilik tidak pernah dari klien.
 */
class ProfilePhotoController extends Controller
{
    private const SIZE = 512;

    public function show(Request $request): Response
    {
        $path = $request->user()->photo_path;
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return ApiResponse::error('Foto belum ada.', 404, 'not_found');
        }

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=64,min_height=64,max_width=6000,max_height=6000'],
        ]);

        $user = $request->user();
        $jpeg = $this->normalize($request->file('photo')->getRealPath());
        $path = "profile-photos/{$user->id}.jpg";
        Storage::disk('local')->put($path, $jpeg);

        $had = $user->photo_path !== null;
        $user->forceFill(['photo_path' => $path])->save();
        Audit::record('profile.photo.set', actor: $user, request: $request, objectType: 'user', objectId: $user->id, old: ['hasPhoto' => $had], new: ['hasPhoto' => true]);

        return ApiResponse::success(['photoUrl' => '/api/v1/me/photo'], 'Foto profil diperbarui.');
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->photo_path) {
            Storage::disk('local')->delete($user->photo_path);
            $user->forceFill(['photo_path' => null])->save();
            Audit::record('profile.photo.remove', actor: $user, request: $request, objectType: 'user', objectId: $user->id);
        }

        return ApiResponse::success(['photoUrl' => null], 'Foto profil dihapus.');
    }

    /** Potong persegi dari tengah, perkecil, dan tulis ulang sebagai JPEG. */
    private function normalize(string $file): string
    {
        $bytes = file_get_contents($file);
        $src = $bytes === false ? false : @imagecreatefromstring($bytes);
        if ($src === false) {
            abort(422, 'Berkas bukan gambar yang valid.');
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $side = min($w, $h);
        $dst = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));   // latar putih untuk PNG transparan
        imagecopyresampled($dst, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), self::SIZE, self::SIZE, $side, $side);
        ob_start();
        imagejpeg($dst, null, 85);
        $out = (string) ob_get_clean();

        return $out;
    }
}
