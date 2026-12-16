<?php

namespace App\Support;

use App\Models\LetterRequest;
use Carbon\CarbonInterface;

/**
 * Tanda tangan digital internal untuk surat yang terbit (v1.30.0). Isi surat yang dibekukan di-hash (SHA-256 atas JSON
 * kanonik), lalu nomor, waktu terbit, hash, kode verifikasi, dan id kunci ditandatangani Ed25519 (ekstensi sodium bawaan PHP).
 * Ini bukti keaslian internal yang bisa diperiksa lewat halaman verifikasi publik, bukan tanda tangan elektronik tersertifikasi.
 * Kunci privat hanya di `.env` backend dan tidak pernah dikembalikan oleh API (T-03, I-01).
 */
class LetterSigner
{
    private const CONTEXT = 'SIA-ITI-SURAT-v1';

    private const ALPHABET = 'abcdefghijklmnopqrstuvwxyz234567';

    /** Pola kode verifikasi: 128 bit dalam base32 huruf kecil. */
    public const CODE_PATTERN = '/^[a-z2-7]{26}$/';

    /** Benih mentah (32 byte), atau null bila penandatanganan belum diatur. */
    private static function seed(): ?string
    {
        $raw = config('letters.signing.seed');
        if (is_string($raw) && $raw !== '') {
            $seed = base64_decode($raw, true);

            return $seed !== false && strlen($seed) === SODIUM_CRYPTO_SIGN_SEEDBYTES ? $seed : null;
        }
        if (config('letters.signing.dev_fallback')) {
            return sodium_crypto_generichash(self::CONTEXT.'|dev|'.config('app.key'), '', SODIUM_CRYPTO_SIGN_SEEDBYTES);
        }

        return null;
    }

    public static function available(): bool
    {
        return self::seed() !== null;
    }

    public static function keyId(): string
    {
        return (string) config('letters.signing.key_id');
    }

    /** Kunci publik mentah untuk id kunci ini: kunci aktif (dari benih) atau kunci lama dari konfigurasi. */
    public static function publicKey(string $keyId): ?string
    {
        if ($keyId === self::keyId() && ($seed = self::seed()) !== null) {
            return sodium_crypto_sign_publickey(sodium_crypto_sign_seed_keypair($seed));
        }
        $old = config('letters.signing.old_public_keys')[$keyId] ?? null;
        $raw = is_string($old) ? base64_decode($old, true) : false;

        return $raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES ? $raw : null;
    }

    /** JSON kanonik: kunci objek diurutkan, tanpa escape unicode, supaya hash stabil setelah simpan dan baca ulang. */
    public static function canonical(mixed $value): string
    {
        return json_encode(self::sorted($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private static function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(fn ($v) => self::sorted($v), $value);
    }

    public static function contentHash(array $content): string
    {
        return hash('sha256', self::canonical($content));
    }

    public static function newCode(): string
    {
        $bits = '';
        foreach (str_split(random_bytes(16)) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $code = '';
        foreach (str_split($bits, 5) as $chunk) {
            $code .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $code;
    }

    private static function payload(string $number, CarbonInterface $issuedAt, string $hash, string $code, string $keyId): string
    {
        return implode("\n", [self::CONTEXT, $number, $issuedAt->copy()->utc()->format('Y-m-d\TH:i:s\Z'), $hash, $code, $keyId]);
    }

    /**
     * Kolom penandatanganan untuk surat yang baru terbit, atau null bila kunci belum diatur
     * (surat tetap terbit tanpa QR; tanda tangan manual pada hasil cetak tetap berlaku).
     *
     * @return array<string, mixed>|null
     */
    public static function seal(string $number, CarbonInterface $issuedAt, array $content): ?array
    {
        $seed = self::seed();
        if ($seed === null) {
            return null;
        }
        $code = self::newCode();
        $hash = self::contentHash($content);
        $keyId = self::keyId();
        $secret = sodium_crypto_sign_secretkey(sodium_crypto_sign_seed_keypair($seed));
        $signature = sodium_crypto_sign_detached(self::payload($number, $issuedAt, $hash, $code, $keyId), $secret);
        sodium_memzero($secret);

        return [
            'verify_code' => $code, 'content_hash' => $hash, 'signature' => base64_encode($signature),
            'signature_key_id' => $keyId, 'signed_at' => now(),
        ];
    }

    /** Hash isi cocok dengan yang ditandatangani dan tanda tangan sah menurut kunci publiknya. */
    public static function isValid(LetterRequest $letter): bool
    {
        $content = $letter->content;
        if (! is_array($content) || $letter->verify_code === null || $letter->signature === null || $letter->content_hash === null
            || $letter->signature_key_id === null || $letter->letter_number === null || $letter->issued_at === null) {
            return false;
        }
        if (! hash_equals($letter->content_hash, self::contentHash($content))) {
            return false;
        }
        $public = self::publicKey($letter->signature_key_id);
        $signature = base64_decode($letter->signature, true);
        if ($public === null || $signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return false;
        }
        $payload = self::payload($letter->letter_number, $letter->issued_at, $letter->content_hash, $letter->verify_code, $letter->signature_key_id);

        return sodium_crypto_sign_verify_detached($signature, $payload, $public);
    }

    public static function verifyUrl(string $code): string
    {
        return config('letters.verify_url').'/verifikasi/'.$code;
    }
}
