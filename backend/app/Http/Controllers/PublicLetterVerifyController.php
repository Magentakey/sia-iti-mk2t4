<?php

namespace App\Http\Controllers;

use App\Models\LetterRequest;
use App\Models\LetterType;
use App\Support\ApiResponse;
use App\Support\LetterSigner;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Verifikasi keaslian surat lewat QR (publik, tanpa login, hanya baca). Menampilkan sesedikit mungkin: nomor, jenis,
 * tanggal terbit, penanda tangan, serta nama dan NIM pemohon yang disamarkan; tanpa isi surat, prodi, atau nilai (I-01).
 * Surat yang dicabut hanya menampilkan nomor, jenis, dan tanggal (tanpa alasan, tanpa data pemohon).
 * Kode salah, format salah, dan surat yang tidak terbit dijawab 404 yang sama persis supaya kode tidak bisa dienumerasi.
 */
class PublicLetterVerifyController extends Controller
{
    public function show(string $code): JsonResponse
    {
        if (preg_match(LetterSigner::CODE_PATTERN, $code) !== 1) {
            return $this->plain(ApiResponse::error('Surat tidak ditemukan.', 404, 'not_found'));
        }
        $letter = LetterRequest::where('verify_code', $code)->whereIn('status', ['selesai', 'diambil'])->first();
        if ($letter === null) {
            return $this->plain(ApiResponse::error('Surat tidak ditemukan.', 404, 'not_found'));
        }
        if ($letter->revoked_at !== null) {
            // Dicabut: hanya nomor, jenis, dan tanggal; alasan pencabutan tidak pernah ditampilkan.
            $this->touch($letter);

            return $this->plain(ApiResponse::success([
                'status' => 'dicabut',
                'letterNumber' => $letter->letter_number,
                'typeLabel' => LetterType::where('code', $letter->type)->value('label') ?? $letter->type,
                'issuedAt' => $letter->issued_at->toDateString(),
                'revokedAt' => $letter->revoked_at->toDateString(),
            ], 'Surat dicabut.'));
        }
        if (! LetterSigner::isValid($letter)) {
            // Isi atau tanda tangan tidak cocok: tampilkan hanya statusnya dan catat untuk ditelusuri.
            Log::warning('letter.verify.invalid', ['letter_id' => $letter->id]);

            return $this->plain(ApiResponse::success(['status' => 'tidak_sah'], 'Surat tidak sah.'));
        }
        $this->touch($letter);

        $content = $letter->content;
        $field = function (string $label) use ($content): string {
            foreach ($content['fields'] ?? [] as [$key, $value]) {
                if ($key === $label) {
                    return (string) $value;
                }
            }

            return '';
        };

        return $this->plain(ApiResponse::success([
            'status' => 'sah',
            'letterNumber' => $letter->letter_number,
            'typeLabel' => LetterType::where('code', $letter->type)->value('label') ?? $letter->type,
            'issuedAt' => $letter->issued_at->toDateString(),
            'institution' => $content['institution'] ?? null,
            'signerTitle' => $content['signerTitle'] ?? null,
            'signerName' => $content['signerName'] ?? null,
            'holderName' => self::maskName($field('Nama')),
            'holderIdentity' => self::maskIdentity($field('NIM')),
            'signedAt' => $letter->signed_at?->toIso8601String(),
        ], 'Surat sah.'));
    }

    private function touch(LetterRequest $letter): void
    {
        DB::table('letter_requests')->where('id', $letter->id)->update(['verify_count' => DB::raw('verify_count + 1'), 'last_verified_at' => now()]);
    }

    /** Respons publik tidak di-cache dan tidak diindeks mesin pencari. */
    private function plain(JsonResponse $response): JsonResponse
    {
        return $response->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store');
    }

    /** "Budi Santoso" menjadi "B*** S***". */
    public static function maskName(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_map(fn (string $w) => mb_substr($w, 0, 1).'***', $words));
    }

    /** "2023100145" menjadi "2023****45"; yang pendek hanya menyisakan karakter pertama. */
    public static function maskIdentity(string $identity): string
    {
        $length = mb_strlen($identity);
        if ($length === 0 || $identity === '-') {
            return '';
        }
        if ($length < 8) {
            return mb_substr($identity, 0, 1).str_repeat('*', $length - 1);
        }

        return mb_substr($identity, 0, 4).str_repeat('*', $length - 6).mb_substr($identity, -2);
    }
}
