<?php

namespace App\Console\Commands;

use App\Models\LetterRequest;
use App\Support\Audit;
use App\Support\LetterSigner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Beri kode QR dan tanda tangan digital pada surat yang terbit sebelum v1.30.0. Hanya surat yang isinya sudah dibekukan
 * (isi yang dibekukan itulah yang ditandatangani); surat lama tanpa isi beku dilewati karena isinya akan dibangun dari
 * data sekarang, bukan dari yang dulu dicetak. Surat yang dicabut dilewati. Aman dijalankan berulang.
 */
class LettersSignExisting extends Command
{
    protected $signature = 'letters:sign-existing {--dry-run : Hitung saja, tanpa mengubah data}';

    protected $description = 'Beri QR dan tanda tangan digital pada surat lama yang isinya sudah dibekukan.';

    public function handle(): int
    {
        if (! LetterSigner::available()) {
            $this->error('Kunci penandatanganan belum diatur. Jalankan `php artisan letters:keygen`, isi backend/.env, lalu ulangi.');

            return self::FAILURE;
        }
        $dry = (bool) $this->option('dry-run');
        $base = fn () => LetterRequest::whereNull('verify_code')->whereNull('revoked_at')->whereIn('status', ['selesai', 'diambil'])
            ->whereNotNull('letter_number')->whereNotNull('issued_at');
        $skipped = $base()->whereNull('content')->count();
        $signed = 0;

        if ($dry) {
            $signed = $base()->whereNotNull('content')->count();
        } else {
            $base()->whereNotNull('content')->chunkById(100, function ($letters) use (&$signed) {
                foreach ($letters as $letter) {
                    $signed += DB::transaction(fn () => $this->sign($letter->id)) ? 1 : 0;
                }
            });
        }

        $this->info(($dry ? 'Akan ditandatangani: ' : 'Ditandatangani: ').$signed.'. Dilewati (isi belum dibekukan): '.$skipped.'.');

        return self::SUCCESS;
    }

    private function sign(string $id): bool
    {
        $l = LetterRequest::whereKey($id)->lockForUpdate()->first();
        if ($l === null || $l->verify_code !== null || $l->revoked_at !== null || ! is_array($l->content)) {
            return false;   // sudah ditangani proses lain
        }
        $seal = LetterSigner::seal($l->letter_number, $l->issued_at, $l->content);
        if ($seal === null) {
            return false;
        }
        $l->update($seal);
        Audit::record('letter.sign', username: 'system', objectType: 'letter_request', objectId: $l->id,
            new: ['keyId' => $l->signature_key_id, 'contentHash' => $l->content_hash], reason: 'letters:sign-existing');

        return true;
    }
}
