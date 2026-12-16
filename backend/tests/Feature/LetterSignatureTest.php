<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Http\Controllers\PublicLetterVerifyController;
use App\Models\AcademicPeriod;
use App\Models\AuditLog;
use App\Models\LetterRequest;
use App\Models\User;
use App\Support\LetterSigner;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * QR dan tanda tangan digital surat (v1.30.0): kode acak, tanda tangan Ed25519 atas isi beku, halaman verifikasi publik
 * dengan data minimal, deteksi perubahan isi, rotasi kunci, dan surat tanpa kunci (S-01, T-02, R-01, I-01, E-01, D-01).
 */
#[Group('stride')]
class LetterSignatureTest extends TestCase
{
    use RefreshDatabase;

    private User $mhs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        AcademicPeriod::create(['academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif']);
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->mhs->forceFill(['name' => 'Budi Santoso', 'identity_number' => '2023100145'])->save();
    }

    private function mahasiswaLain(): User
    {
        return User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhs.lain', 'name' => 'Rina Lestari']);
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    /** Mahasiswa mengajukan, Staf Akademik menerbitkan. Mengembalikan surat dari database. */
    private function terbitkan(?User $mhs = null, string $type = 'kelakuan_baik', array $extra = []): LetterRequest
    {
        $this->masuk($mhs ?? $this->mhs);
        $id = $this->postJson('/api/v1/letters', ['type' => $type, 'purpose' => 'Keperluan beasiswa'] + $extra)->assertCreated()->json('data.id');
        $this->masuk('stafakademik');
        $this->postJson("/api/v1/letters/$id/decision", ['action' => 'selesai'])->assertOk();
        $this->app['auth']->forgetGuards();

        return LetterRequest::findOrFail($id);
    }

    private function verifikasi(string $kode)
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson("/api/v1/public/letters/verify/$kode");
    }

    private function kunciBaru(string $id = 'k1'): string
    {
        $seed = random_bytes(SODIUM_CRYPTO_SIGN_SEEDBYTES);
        config(['letters.signing.seed' => base64_encode($seed), 'letters.signing.key_id' => $id]);

        return $seed;
    }

    public function test_surat_terbit_memuat_kode_hash_dan_tanda_tangan_yang_sah(): void
    {
        $a = $this->terbitkan();
        $this->assertMatchesRegularExpression(LetterSigner::CODE_PATTERN, $a->verify_code);
        $this->assertSame(LetterSigner::contentHash($a->content), $a->content_hash);
        $this->assertSame('k1', $a->signature_key_id);
        $this->assertNotNull($a->signed_at);
        $this->assertTrue(LetterSigner::isValid($a));
        $this->assertSame(SODIUM_CRYPTO_SIGN_BYTES, strlen(base64_decode($a->signature, true)));

        $b = $this->terbitkan($this->mahasiswaLain());
        $this->assertNotSame($a->verify_code, $b->verify_code);   // acak, tidak berurutan
        $this->assertTrue(LetterSigner::isValid($b));
    }

    public function test_hash_isi_stabil_setelah_disimpan_dan_dibaca_ulang(): void
    {
        $magang = $this->terbitkan(type: 'pengantar_magang', extra: ['details' => ['institution' => 'PT Contoh', 'startDate' => '2027-02-01', 'endDate' => '2027-04-30']]);   // jenis lain: isi berbeda, tetap cocok
        $this->assertTrue(LetterSigner::isValid(LetterRequest::findOrFail($magang->id)));
        $this->assertSame(LetterSigner::canonical(['b' => 1, 'a' => ['y' => 2, 'x' => 'é/']]), '{"a":{"x":"é/","y":2},"b":1}');
    }

    public function test_templat_memuat_blok_verifikasi_untuk_mahasiswa_dan_staf(): void
    {
        $l = $this->terbitkan();
        $this->masuk($this->mhs);
        $res = $this->getJson("/api/v1/letters/mine/{$l->id}/document")->assertOk();
        $res->assertJsonPath('data.verification.code', $l->verify_code)
            ->assertJsonPath('data.verification.url', config('letters.verify_url').'/verifikasi/'.$l->verify_code);
        $this->assertArrayNotHasKey('signature', $res->json('data.verification'));

        $this->masuk('stafakademik');
        $this->getJson("/api/v1/letters/{$l->id}/document")->assertOk()->assertJsonPath('data.verification.code', $l->verify_code);
        $this->assertStringNotContainsString($l->signature, json_encode($res->json()));
    }

    public function test_verifikasi_publik_tanpa_login_menampilkan_data_minimal_dan_tersamar(): void
    {
        config(['letters.signer_name' => 'Dr. Siti Aminah', 'letters.signer_title' => 'Kepala Biro Akademik']);
        $l = $this->terbitkan();

        $res = $this->verifikasi($l->verify_code)->assertOk();
        $res->assertJsonPath('data.status', 'sah')
            ->assertJsonPath('data.letterNumber', $l->letter_number)
            ->assertJsonPath('data.typeLabel', 'Surat keterangan kelakuan baik')
            ->assertJsonPath('data.holderName', 'B*** S***')
            ->assertJsonPath('data.holderIdentity', '2023****45')
            ->assertJsonPath('data.signerName', 'Dr. Siti Aminah')
            ->assertJsonPath('data.signerTitle', 'Kepala Biro Akademik');
        $res->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));

        // Tidak ada isi surat, keperluan, prodi, id, atau tanda tangan mentah di respons publik.
        $json = json_encode($res->json());
        foreach (['Budi', 'Santoso', '2023100145', 'beasiswa', $l->id, $l->signature, $l->content_hash, $l->student_id] as $terlarang) {
            $this->assertStringNotContainsString($terlarang, $json);
        }
        $this->assertSame(['status', 'letterNumber', 'typeLabel', 'issuedAt', 'institution', 'signerTitle', 'signerName', 'holderName', 'holderIdentity', 'signedAt'], array_keys($res->json('data')));
    }

    public function test_verifikasi_menambah_hitungan_dan_tidak_mengubah_surat(): void
    {
        $l = $this->terbitkan();
        $this->verifikasi($l->verify_code)->assertOk();
        $this->verifikasi($l->verify_code)->assertOk();
        $baru = LetterRequest::findOrFail($l->id);
        $this->assertSame(2, $baru->verify_count);
        $this->assertNotNull($baru->last_verified_at);
        $this->assertSame($l->content, $baru->content);
        $this->assertSame($l->signature, $baru->signature);
        $this->assertSame(0, AuditLog::where('action', 'like', 'letter.verify%')->count());   // akses publik tidak masuk audit
    }

    public function test_kode_salah_format_salah_dan_surat_belum_terbit_dijawab_404_yang_sama(): void
    {
        $this->masuk($this->mhs);
        $id = $this->postJson('/api/v1/letters', ['type' => 'kelakuan_baik', 'purpose' => 'Masih diproses'])->assertCreated()->json('data.id');
        // Kode di surat yang belum terbit tidak boleh dikenali, walau ada nilainya.
        LetterRequest::whereKey($id)->update(['verify_code' => 'abcdefghijklmnopqrstuvwxy2']);

        $kandidat = ['abcdefghijklmnopqrstuvwxy2', 'zzzzzzzzzzzzzzzzzzzzzzzzzz', 'pendek', 'ABCDEFGHIJKLMNOPQRSTUVWXY2', str_repeat('a', 27), 'abcdefghijklmnopqrstuvwx1!'];
        $bodies = [];
        foreach ($kandidat as $kode) {
            $res = $this->verifikasi($kode)->assertStatus(404)->assertJsonPath('error.type', 'not_found');
            $bodies[] = $res->getContent();
            $res->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
        $this->assertCount(1, array_unique($bodies));
    }

    public function test_surat_dibatalkan_atau_ditolak_tidak_dikenali(): void
    {
        $l = $this->terbitkan();
        LetterRequest::whereKey($l->id)->update(['status' => 'dibatalkan']);
        $this->verifikasi($l->verify_code)->assertStatus(404);
        LetterRequest::whereKey($l->id)->update(['status' => 'diambil']);
        $this->verifikasi($l->verify_code)->assertOk()->assertJsonPath('data.status', 'sah');
    }

    public function test_perubahan_isi_nomor_atau_tanda_tangan_terdeteksi_tidak_sah(): void
    {
        $l = $this->terbitkan();

        // 1. Isi beku diubah langsung di database.
        $isi = $l->content;
        $isi['paragraphs'][] = 'Kalimat sisipan.';
        LetterRequest::whereKey($l->id)->update(['content' => json_encode($isi)]);
        $this->verifikasi($l->verify_code)->assertOk()->assertExactJson(['success' => true, 'code' => 200, 'message' => 'Surat tidak sah.', 'data' => ['status' => 'tidak_sah'], 'meta' => null, 'error' => null]);
        LetterRequest::whereKey($l->id)->update(['content' => json_encode($l->content)]);
        $this->verifikasi($l->verify_code)->assertJsonPath('data.status', 'sah');

        // 2. Hash disamakan dengan isi baru: tanda tangan tidak lagi cocok dengan hash.
        LetterRequest::whereKey($l->id)->update(['content' => json_encode($isi), 'content_hash' => LetterSigner::contentHash($isi)]);
        $this->verifikasi($l->verify_code)->assertJsonPath('data.status', 'tidak_sah');
        LetterRequest::whereKey($l->id)->update(['content' => json_encode($l->content), 'content_hash' => $l->content_hash]);

        // 3. Nomor surat diubah.
        LetterRequest::whereKey($l->id)->update(['letter_number' => '999/SKET/ITI/12/2026']);
        $this->verifikasi($l->verify_code)->assertJsonPath('data.status', 'tidak_sah');
        LetterRequest::whereKey($l->id)->update(['letter_number' => $l->letter_number]);

        // 4. Tanggal terbit diubah.
        LetterRequest::whereKey($l->id)->update(['issued_at' => $l->issued_at->copy()->addDay()]);
        $this->verifikasi($l->verify_code)->assertJsonPath('data.status', 'tidak_sah');
        LetterRequest::whereKey($l->id)->update(['issued_at' => $l->issued_at]);

        // 5. Tanda tangan dari kunci lain.
        $palsu = base64_encode(sodium_crypto_sign_detached('apa saja', sodium_crypto_sign_secretkey(sodium_crypto_sign_seed_keypair(random_bytes(32)))));
        LetterRequest::whereKey($l->id)->update(['signature' => $palsu]);
        $this->verifikasi($l->verify_code)->assertJsonPath('data.status', 'tidak_sah');
        LetterRequest::whereKey($l->id)->update(['signature' => 'bukan-base64!!']);
        $this->verifikasi($l->verify_code)->assertJsonPath('data.status', 'tidak_sah');
        LetterRequest::whereKey($l->id)->update(['signature' => $l->signature]);

        $this->verifikasi($l->verify_code)->assertJsonPath('data.status', 'sah');
    }

    public function test_perubahan_data_mahasiswa_sesudah_terbit_tidak_membatalkan_surat(): void
    {
        $l = $this->terbitkan();
        $this->mhs->forceFill(['name' => 'Nama Sudah Diganti'])->save();
        $this->verifikasi($l->verify_code)->assertOk()->assertJsonPath('data.status', 'sah')->assertJsonPath('data.holderName', 'B*** S***');
    }

    public function test_tanpa_kunci_surat_tetap_terbit_tanpa_qr(): void
    {
        config(['letters.signing.seed' => null, 'letters.signing.dev_fallback' => false]);
        $this->assertFalse(LetterSigner::available());
        $l = $this->terbitkan();
        $this->assertNull($l->verify_code);
        $this->assertNull($l->signature);
        $this->assertSame('selesai', $l->status);
        $this->assertNotNull($l->letter_number);

        $this->masuk($this->mhs);
        $this->getJson("/api/v1/letters/mine/{$l->id}/document")->assertOk()->assertJsonPath('data.verification', null);
        $this->assertSame(0, AuditLog::where('action', 'letter.sign')->count());
    }

    public function test_kunci_rusak_diperlakukan_sebagai_tidak_ada(): void
    {
        config(['letters.signing.seed' => 'bukan-kunci', 'letters.signing.dev_fallback' => false]);
        $this->assertFalse(LetterSigner::available());
        config(['letters.signing.seed' => base64_encode('pendek'), 'letters.signing.dev_fallback' => false]);
        $this->assertFalse(LetterSigner::available());
        $this->assertNull($this->terbitkan()->verify_code);
    }

    public function test_di_produksi_tanpa_kunci_tidak_memakai_turunan_app_key(): void
    {
        config(['letters.signing.seed' => '', 'letters.signing.dev_fallback' => false]);
        $this->assertFalse(LetterSigner::available());
        config(['letters.signing.dev_fallback' => true]);
        $this->assertTrue(LetterSigner::available());   // hanya lokal dan tes
    }

    public function test_rotasi_kunci_surat_lama_tetap_sah_selama_kunci_publiknya_terdaftar(): void
    {
        $seedLama = $this->kunciBaru('k1');
        $l = $this->terbitkan();
        $publikLama = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_seed_keypair($seedLama)));
        $this->verifikasi($l->verify_code)->assertJsonPath('data.status', 'sah');

        // Kunci diganti: tanpa kunci publik lama, surat lama tidak lagi sah.
        $this->kunciBaru('k2');
        $this->verifikasi($l->verify_code)->assertJsonPath('data.status', 'tidak_sah');

        config(['letters.signing.old_public_keys' => ['k1' => $publikLama]]);
        $this->verifikasi($l->verify_code)->assertJsonPath('data.status', 'sah');

        // Surat baru memakai kunci baru dan juga sah.
        $baru = $this->terbitkan($this->mahasiswaLain());
        $this->assertSame('k2', $baru->signature_key_id);
        $this->verifikasi($baru->verify_code)->assertJsonPath('data.status', 'sah');

        // Kunci publik lama yang salah tidak meloloskan apa pun.
        config(['letters.signing.old_public_keys' => ['k1' => base64_encode(random_bytes(32))]]);
        $this->verifikasi($l->verify_code)->assertJsonPath('data.status', 'tidak_sah');
    }

    public function test_penerbitan_dicatat_di_audit_tanpa_rahasia(): void
    {
        $seed = $this->kunciBaru();
        $l = $this->terbitkan();
        $log = AuditLog::where('action', 'letter.sign')->firstOrFail();
        $this->assertSame($l->id, $log->object_id);
        $this->assertSame(['keyId' => 'k1', 'contentHash' => $l->content_hash], $log->new_values);
        $semua = json_encode(AuditLog::all()->toArray());
        $this->assertStringNotContainsString(base64_encode($seed), $semua);
        $this->assertStringNotContainsString($l->signature, $semua);
        $this->assertStringNotContainsString($l->verify_code, $semua);
    }

    public function test_rute_publik_hanya_baca_dan_dibatasi_laju(): void
    {
        $l = $this->terbitkan();
        $this->app['auth']->forgetGuards();
        $this->postJson("/api/v1/public/letters/verify/{$l->verify_code}")->assertStatus(405);
        $this->deleteJson("/api/v1/public/letters/verify/{$l->verify_code}")->assertStatus(405);

        for ($i = 0; $i < 30; $i++) {
            $this->getJson('/api/v1/public/letters/verify/zzzzzzzzzzzzzzzzzzzzzzzzzz')->assertStatus(404);
        }
        $this->getJson("/api/v1/public/letters/verify/{$l->verify_code}")->assertStatus(429);
    }

    public function test_surat_lama_tanpa_kode_tetap_bisa_dicetak_dan_tidak_bisa_diverifikasi(): void
    {
        $l = $this->terbitkan();
        LetterRequest::whereKey($l->id)->update(['verify_code' => null, 'signature' => null, 'content_hash' => null, 'signature_key_id' => null, 'signed_at' => null]);
        $this->masuk($this->mhs);
        $this->getJson("/api/v1/letters/mine/{$l->id}/document")->assertOk()
            ->assertJsonPath('data.verification', null)->assertJsonPath('data.letterNumber', $l->letter_number);
        $this->assertFalse(LetterSigner::isValid(LetterRequest::findOrFail($l->id)));
    }

    public function test_kode_unik_di_database(): void
    {
        $a = $this->terbitkan();
        $b = $this->terbitkan($this->mahasiswaLain());
        $this->expectException(QueryException::class);
        DB::table('letter_requests')->where('id', $b->id)->update(['verify_code' => $a->verify_code]);
    }

    public function test_penyamaran_nama_dan_nim(): void
    {
        $this->assertSame('B*** S***', PublicLetterVerifyController::maskName('Budi Santoso'));
        $this->assertSame('R***', PublicLetterVerifyController::maskName('  Rina '));
        $this->assertSame('É*** Ñ***', PublicLetterVerifyController::maskName('Érik Ñandu'));
        $this->assertSame('', PublicLetterVerifyController::maskName(''));
        $this->assertSame('2023****45', PublicLetterVerifyController::maskIdentity('2023100145'));
        $this->assertSame('1****', PublicLetterVerifyController::maskIdentity('12345'));
        $this->assertSame('', PublicLetterVerifyController::maskIdentity('-'));
        $this->assertSame('', PublicLetterVerifyController::maskIdentity(''));
    }

    public function test_perintah_keygen_menghasilkan_kunci_yang_dipakai_penandatangan(): void
    {
        $this->assertSame(0, Artisan::call('letters:keygen', ['--id' => 'k9']));
        $out = Artisan::output();
        $this->assertStringContainsString('LETTER_SIGNING_KEY_ID=k9', $out);
        preg_match('/^LETTER_SIGNING_KEY=(.+)$/m', $out, $m);
        $this->assertSame(SODIUM_CRYPTO_SIGN_SEEDBYTES, strlen(base64_decode($m[1], true)));
        config(['letters.signing.seed' => $m[1], 'letters.signing.key_id' => 'k9']);
        $this->assertTrue($this->terbitkan()->signature_key_id === 'k9');

        $this->assertSame(1, Artisan::call('letters:keygen', ['--id' => 'id salah!']));
    }
}
