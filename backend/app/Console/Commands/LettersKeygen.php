<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/** Membuat pasangan kunci Ed25519 untuk tanda tangan digital surat. Nilai dicetak ke layar, bukan disimpan ke berkas. */
class LettersKeygen extends Command
{
    protected $signature = 'letters:keygen {--id=k1 : Identitas kunci (huruf, angka, strip; maks 30 karakter)}';

    protected $description = 'Buat kunci tanda tangan digital surat dan cetak nilai untuk backend/.env.';

    public function handle(): int
    {
        $id = (string) $this->option('id');
        if (preg_match('/^[A-Za-z0-9_-]{1,30}$/', $id) !== 1) {
            $this->error('Identitas kunci hanya huruf, angka, garis bawah, dan strip (maks 30 karakter).');

            return self::FAILURE;
        }
        $seed = random_bytes(SODIUM_CRYPTO_SIGN_SEEDBYTES);
        $public = sodium_crypto_sign_publickey(sodium_crypto_sign_seed_keypair($seed));

        $this->line('# Tempel ke backend/.env. LETTER_SIGNING_KEY itu RAHASIA: jangan commit, jangan dibagikan.');
        $this->line('LETTER_SIGNING_KEY_ID='.$id);
        $this->line('LETTER_SIGNING_KEY='.base64_encode($seed));
        $this->line('');
        $this->line('# Kunci publik (aman disimpan). Dipakai bila kunci ini kelak diganti: LETTER_OLD_PUBLIC_KEYS={"'.$id.'":"<nilai ini>"}');
        $this->line(base64_encode($public));

        return self::SUCCESS;
    }
}
