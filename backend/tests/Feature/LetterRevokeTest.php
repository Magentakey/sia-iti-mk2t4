<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AuditLog;
use App\Models\LetterRequest;
use App\Models\User;
use App\Support\LetterSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Pencabutan surat dan pemberian kode untuk surat lama (v1.30.1): hanya Staf Akademik, alasan wajib, hanya surat terbit,
 * halaman verifikasi menyatakan dicabut tanpa membuka alasan, cetak ditutup, dan `letters:sign-existing` aman diulang (E-01, R-01, I-01, T-02).
 */
#[Group('stride')]
class LetterRevokeTest extends TestCase
{
    use RefreshDatabase;

    private User $mhs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        AcademicPeriod::create(['academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif']);
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->mhs->forceFill(['name' => 'Budi Santoso'])->save();
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function ajukan(?User $mhs = null): string
    {
        $this->masuk($mhs ?? $this->mhs);

        return $this->postJson('/api/v1/letters', ['type' => 'kelakuan_baik', 'purpose' => 'Keperluan beasiswa'])->assertCreated()->json('data.id');
    }

    private function terbitkan(?User $mhs = null): LetterRequest
    {
        $id = $this->ajukan($mhs);
        $this->masuk('stafakademik');
        $this->postJson("/api/v1/letters/$id/decision", ['action' => 'selesai'])->assertOk();
        $this->app['auth']->forgetGuards();

        return LetterRequest::findOrFail($id);
    }

    private function cabut(string $id, string $alasan = 'Salah penulisan nama pada surat')
    {
        $this->masuk('stafakademik');

        return $this->postJson("/api/v1/letters/$id/revoke", ['reason' => $alasan]);
    }

    private function verifikasi(string $kode)
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson("/api/v1/public/letters/verify/$kode");
    }

    public function test_staf_akademik_mencabut_surat_dan_tercatat(): void
    {
        $l = $this->terbitkan();
        $res = $this->cabut($l->id)->assertOk();
        $res->assertJsonPath('data.status', 'selesai')->assertJsonPath('data.revokedReason', 'Salah penulisan nama pada surat');
        $this->assertNotNull($res->json('data.revokedAt'));

        $baru = LetterRequest::findOrFail($l->id);
        $this->assertNotNull($baru->revoked_at);
        $this->assertSame('Salah penulisan nama pada surat', $baru->revoked_reason);
        $this->assertSame(User::where('username', 'stafakademik')->value('id'), $baru->revoked_by);

        $log = AuditLog::where('action', 'letter.revoke')->firstOrFail();
        $this->assertSame($l->id, $log->object_id);
        $this->assertSame('Salah penulisan nama pada surat', $log->reason);
        $this->assertSame(['revoked' => true, 'letterNumber' => $l->letter_number], $log->new_values);
        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $this->mhs->id)->where('title', 'Surat dicabut')->count());
    }

    public function test_hanya_staf_akademik_boleh_mencabut(): void
    {
        $l = $this->terbitkan();
        foreach (['stafprodi', 'admin', 'dosen01', 'pimpinan', 'dekan', 'stafkeuangan', 'mahasiswa01'] as $u) {
            $this->masuk($u);
            $this->postJson("/api/v1/letters/{$l->id}/revoke", ['reason' => 'Percobaan mencabut'])->assertStatus(403);
        }
        $this->assertNull(LetterRequest::findOrFail($l->id)->revoked_at);
        $this->assertSame(0, AuditLog::where('action', 'letter.revoke')->count());

        $this->app['auth']->forgetGuards();
        $this->postJson("/api/v1/letters/{$l->id}/revoke", ['reason' => 'Tanpa login'])->assertStatus(401);
    }

    public function test_alasan_wajib_dan_minimal_lima_karakter(): void
    {
        $l = $this->terbitkan();
        $this->masuk('stafakademik');
        $this->postJson("/api/v1/letters/{$l->id}/revoke", [])->assertStatus(422);
        $this->postJson("/api/v1/letters/{$l->id}/revoke", ['reason' => 'abc'])->assertStatus(422);
        $this->postJson("/api/v1/letters/{$l->id}/revoke", ['reason' => '     '])->assertStatus(422);
        $this->postJson("/api/v1/letters/{$l->id}/revoke", ['reason' => str_repeat('a', 301)])->assertStatus(422);
        $this->assertNull(LetterRequest::findOrFail($l->id)->revoked_at);
    }

    public function test_hanya_surat_terbit_dan_sekali_saja(): void
    {
        $diproses = $this->ajukan();
        $this->cabut($diproses)->assertStatus(409)->assertJsonPath('error.type', 'invalid_state');

        $ditolak = $this->ajukan();
        $this->masuk('stafakademik');
        $this->postJson("/api/v1/letters/$ditolak/decision", ['action' => 'tolak', 'note' => 'Data belum lengkap'])->assertOk();
        $this->cabut($ditolak)->assertStatus(409);

        $l = $this->terbitkan();
        $this->cabut($l->id)->assertOk();
        $this->cabut($l->id)->assertStatus(409);
        $this->assertSame(1, AuditLog::where('action', 'letter.revoke')->count());

        $this->masuk('stafakademik');
        $this->postJson('/api/v1/letters/tidak-ada/revoke', ['reason' => 'Surat tidak ada'])->assertStatus(404);
    }

    public function test_surat_diambil_juga_bisa_dicabut(): void
    {
        $l = $this->terbitkan();
        $this->masuk('stafakademik');
        $this->postJson("/api/v1/letters/{$l->id}/decision", ['action' => 'diambil'])->assertOk();
        $this->cabut($l->id)->assertOk()->assertJsonPath('data.status', 'diambil');
    }

    public function test_halaman_verifikasi_menyatakan_dicabut_tanpa_alasan_dan_data_pemohon(): void
    {
        $l = $this->terbitkan();
        $this->verifikasi($l->verify_code)->assertJsonPath('data.status', 'sah');
        $this->cabut($l->id)->assertOk();

        $res = $this->verifikasi($l->verify_code)->assertOk();
        $res->assertJsonPath('data.status', 'dicabut')->assertJsonPath('data.letterNumber', $l->letter_number);
        $this->assertSame(['status', 'letterNumber', 'typeLabel', 'issuedAt', 'revokedAt'], array_keys($res->json('data')));
        $json = json_encode($res->json());
        foreach (['Salah penulisan', 'B***', 'Budi', $l->signature, $l->content_hash] as $terlarang) {
            $this->assertStringNotContainsString($terlarang, $json);
        }
        $res->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        // Tetap "dicabut" walau isinya kemudian diubah di database: tidak bocor dan tidak kembali sah.
        LetterRequest::whereKey($l->id)->update(['content' => json_encode(['x' => 1])]);
        $this->verifikasi($l->verify_code)->assertJsonPath('data.status', 'dicabut');
    }

    public function test_surat_dicabut_tidak_bisa_dicetak_dan_tidak_bisa_diubah_statusnya(): void
    {
        $l = $this->terbitkan();
        $this->cabut($l->id)->assertOk();

        $this->masuk($this->mhs);
        $this->getJson("/api/v1/letters/mine/{$l->id}/document")->assertStatus(409)->assertJsonPath('error.type', 'revoked');
        $this->masuk('stafakademik');
        $this->getJson("/api/v1/letters/{$l->id}/document")->assertStatus(409)->assertJsonPath('error.type', 'revoked');
        $this->postJson("/api/v1/letters/{$l->id}/decision", ['action' => 'diambil'])->assertStatus(409);
        $this->assertSame('selesai', LetterRequest::findOrFail($l->id)->status);
    }

    public function test_daftar_menampilkan_pencabutan_dan_mahasiswa_tidak_melihat_alasan(): void
    {
        $l = $this->terbitkan();
        $this->cabut($l->id)->assertOk();

        $this->masuk($this->mhs);
        $mine = collect($this->getJson('/api/v1/letters/mine')->assertOk()->json('data.items'))->firstWhere('id', $l->id);
        $this->assertNotNull($mine['revokedAt']);
        $this->assertArrayNotHasKey('revokedReason', $mine);

        $this->masuk('stafakademik');
        $staf = collect($this->getJson('/api/v1/letters?status=selesai')->assertOk()->json('data'))->firstWhere('id', $l->id);
        $this->assertSame('Salah penulisan nama pada surat', $staf['revokedReason']);
        $this->assertTrue($staf['signed']);
    }

    // ---- letters:sign-existing ----

    /** Menjadikan surat seolah terbit sebelum v1.30.0: kolom tanda tangan dikosongkan. */
    private function jadikanLama(LetterRequest $l): void
    {
        LetterRequest::whereKey($l->id)->update(['verify_code' => null, 'signature' => null, 'content_hash' => null, 'signature_key_id' => null, 'signed_at' => null]);
    }

    public function test_sign_existing_memberi_kode_pada_surat_lama_dan_aman_diulang(): void
    {
        $a = $this->terbitkan();
        $b = $this->terbitkan(User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhs.dua']));
        $this->jadikanLama($a);
        $this->jadikanLama($b);

        $this->assertSame(0, Artisan::call('letters:sign-existing', ['--dry-run' => true]));
        $this->assertStringContainsString('Akan ditandatangani: 2', Artisan::output());
        $this->assertNull(LetterRequest::findOrFail($a->id)->verify_code);   // dry-run tidak mengubah apa pun

        $this->assertSame(0, Artisan::call('letters:sign-existing'));
        $this->assertStringContainsString('Ditandatangani: 2. Dilewati (isi belum dibekukan): 0.', Artisan::output());
        foreach ([$a, $b] as $l) {
            $baru = LetterRequest::findOrFail($l->id);
            $this->assertMatchesRegularExpression(LetterSigner::CODE_PATTERN, $baru->verify_code);
            $this->assertTrue(LetterSigner::isValid($baru));
            $this->verifikasi($baru->verify_code)->assertJsonPath('data.status', 'sah')->assertJsonPath('data.letterNumber', $l->letter_number);
        }
        $this->assertNotSame(LetterRequest::findOrFail($a->id)->verify_code, LetterRequest::findOrFail($b->id)->verify_code);

        // Diulang: tidak ada yang berubah dan kode lama tidak diganti.
        $kodeA = LetterRequest::findOrFail($a->id)->verify_code;
        Artisan::call('letters:sign-existing');
        $this->assertStringContainsString('Ditandatangani: 0.', Artisan::output());
        $this->assertSame($kodeA, LetterRequest::findOrFail($a->id)->verify_code);

        $log = AuditLog::where('action', 'letter.sign')->where('object_id', $a->id)->latest('id')->firstOrFail();
        $this->assertNull($log->user_id);
        $this->assertSame('system', $log->actor_username);
        $this->assertSame('letters:sign-existing', $log->reason);
    }

    public function test_sign_existing_melewati_surat_tanpa_isi_beku_dicabut_dan_belum_terbit(): void
    {
        $tanpaIsi = $this->terbitkan();
        $this->jadikanLama($tanpaIsi);
        LetterRequest::whereKey($tanpaIsi->id)->update(['content' => null]);

        $dicabut = $this->terbitkan(User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhs.tiga']));
        $this->jadikanLama($dicabut);
        $this->cabut($dicabut->id)->assertOk();

        $diproses = $this->ajukan(User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhs.empat']));

        Artisan::call('letters:sign-existing', ['--dry-run' => true]);
        $this->assertStringContainsString('Akan ditandatangani: 0. Dilewati (isi belum dibekukan): 1.', Artisan::output());   // yang dicabut tidak ikut terhitung

        Artisan::call('letters:sign-existing');
        $this->assertStringContainsString('Ditandatangani: 0. Dilewati (isi belum dibekukan): 1.', Artisan::output());
        foreach ([$tanpaIsi->id, $dicabut->id, $diproses] as $id) {
            $this->assertNull(LetterRequest::findOrFail($id)->verify_code);
        }
    }

    public function test_sign_existing_menolak_berjalan_tanpa_kunci(): void
    {
        $l = $this->terbitkan();
        $this->jadikanLama($l);
        config(['letters.signing.seed' => null, 'letters.signing.dev_fallback' => false]);

        $this->assertSame(1, Artisan::call('letters:sign-existing'));
        $this->assertStringContainsString('Kunci penandatanganan belum diatur', Artisan::output());
        $this->assertNull(LetterRequest::findOrFail($l->id)->verify_code);
    }

    public function test_surat_lama_yang_dicabut_tetap_ditutup_cetaknya(): void
    {
        $l = $this->terbitkan();
        $this->jadikanLama($l);
        $this->cabut($l->id)->assertOk();
        $this->masuk($this->mhs);
        $this->getJson("/api/v1/letters/mine/{$l->id}/document")->assertStatus(409)->assertJsonPath('error.type', 'revoked');
    }
}
