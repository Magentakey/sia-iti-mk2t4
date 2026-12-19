<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\AuditLog;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Pengelolaan akun (E-01, E-02, R-01, S-01) dan PATCH /me (E-02). */
#[Group('stride')]
class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES = ['admin', 'stafakademik', 'stafprodi', 'pimpinan', 'dosen01', 'mahasiswa01'];

    private function masuk(string $username): void
    {
        $this->seed();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    private function prodi(): string
    {
        return StudyProgram::where('code', 'TI')->firstOrFail()->id;
    }

    private function payload(array $o = []): array
    {
        return $o + [
            'username' => 'baru01', 'name' => 'Akun Baru', 'email' => 'baru01@contoh.ac.id',
            'role' => 'mahasiswa', 'studyProgramId' => $this->prodi(), 'password' => 'rahasia-baru-1',
        ];
    }

    private function login(string $username, string $password)
    {
        return $this->postJson('/api/v1/auth/login', ['username' => $username, 'password' => $password]);
    }

    // ---- E-01: hanya Admin ----

    public function test_e01_kelola_akun_butuh_login(): void
    {
        $this->seed();
        $id = $this->user('mahasiswa01')->id;

        $this->getJson('/api/v1/users')->assertStatus(401);
        $this->postJson('/api/v1/users', $this->payload())->assertStatus(401);
        $this->patchJson("/api/v1/users/{$id}", ['name' => 'X'])->assertStatus(401);
        $this->putJson("/api/v1/users/{$id}/password", ['password' => 'abcdefgh'])->assertStatus(401);
    }

    public static function semuaRole(): array
    {
        return array_combine(self::ROLES, array_map(fn ($r) => [$r], self::ROLES));
    }

    #[DataProvider('semuaRole')]
    public function test_e01_kelola_akun_hanya_admin(string $username): void
    {
        $this->masuk($username);
        $target = $this->user('mahasiswa01');
        $admin = $username === 'admin';
        $jumlah = User::count();

        $this->getJson('/api/v1/users')->assertStatus($admin ? 200 : 403);
        $this->getJson("/api/v1/users/{$target->id}")->assertStatus($admin ? 200 : 403);
        $this->postJson('/api/v1/users', $this->payload())->assertStatus($admin ? 201 : 403);
        $this->patchJson("/api/v1/users/{$target->id}", ['name' => 'Diubah'])->assertStatus($admin ? 200 : 403);
        $this->putJson("/api/v1/users/{$target->id}/password", ['password' => 'sandi-baru-9'])->assertStatus($admin ? 200 : 403);

        if (! $admin) {
            $this->assertSame($jumlah, User::count());
            $this->assertSame('Mahasiswa Contoh 1', $target->fresh()->name);
            $this->assertTrue(Hash::check('password', $target->fresh()->password));
        }
    }

    // ---- Daftar ----

    public function test_daftar_filter_cari_dan_paginasi(): void
    {
        $this->masuk('admin');

        $this->getJson('/api/v1/users?role=dosen')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.username', 'dosen01');
        $this->getJson('/api/v1/users?q=staf')->assertOk()->assertJsonPath('meta.total', 4);   // + Staf PKA
        $this->getJson('/api/v1/users?perPage=2&page=2')->assertOk()->assertJsonPath('meta.totalPages', 5)->assertJsonCount(2, 'data');

        User::where('username', 'pimpinan')->update(['status' => 'nonaktif']);
        $this->getJson('/api/v1/users?status=nonaktif')->assertOk()->assertJsonPath('meta.total', 1);

        $this->getJson('/api/v1/users?role=hacker')->assertStatus(422);
        $this->getJson('/api/v1/users?perPage=101')->assertStatus(422);
    }

    public function test_pencarian_tidak_bisa_disuntik_dan_wildcard_dianggap_biasa(): void
    {
        $this->masuk('admin');

        $this->getJson('/api/v1/users?q='.urlencode("x' OR '1'='1"))->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/users?q='.urlencode('%'))->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/users?q='.urlencode('_'))->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_respons_akun_tidak_memuat_field_sensitif(): void
    {
        $this->masuk('admin');
        $id = $this->user('dosen01')->id;

        foreach (["/api/v1/users/{$id}", '/api/v1/users'] as $url) {
            $json = $this->getJson($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('password', $json);
            $this->assertStringNotContainsString('remember_token', $json);
            $this->assertStringNotContainsString('$2y$', $json);
        }
    }

    // ---- Tambah ----

    public function test_tambah_akun_bisa_login_dan_password_tersimpan_hash(): void
    {
        $this->masuk('admin');

        $res = $this->postJson('/api/v1/users', $this->payload(['identityNumber' => '1152800099', 'phone' => '+62 812-3456']))
            ->assertStatus(201)
            ->assertJsonPath('data.username', 'baru01')
            ->assertJsonPath('data.role', 'mahasiswa')
            ->assertJsonPath('data.status', 'aktif');

        $this->assertStringNotContainsString('rahasia-baru-1', $res->getContent());

        $baru = $this->user('baru01');
        $this->assertNotSame('rahasia-baru-1', $baru->password);
        $this->assertTrue(Hash::check('rahasia-baru-1', $baru->password));

        $this->login('baru01', 'rahasia-baru-1')->assertOk();
    }

    public function test_tambah_akun_validasi(): void
    {
        $this->masuk('admin');

        $this->postJson('/api/v1/users', $this->payload(['username' => 'admin']))->assertStatus(422)->assertJsonPath('error.type', 'validation_error');
        $this->postJson('/api/v1/users', $this->payload(['email' => 'admin@contoh.ac.id']))->assertStatus(422);
        $this->postJson('/api/v1/users', $this->payload(['username' => 'HurufBesar']))->assertStatus(422);
        $this->postJson('/api/v1/users', $this->payload(['username' => 'a b']))->assertStatus(422);
        $this->postJson('/api/v1/users', $this->payload(['role' => 'superadmin']))->assertStatus(422);
        $this->postJson('/api/v1/users', $this->payload(['password' => 'pendek']))->assertStatus(422);
        $this->postJson('/api/v1/users', $this->payload(['email' => 'bukan-email']))->assertStatus(422);
        $this->postJson('/api/v1/users', $this->payload(['studyProgramId' => '01XXXXXXXXXXXXXXXXXXXXXXXX']))->assertStatus(422);
        $this->postJson('/api/v1/users', $this->payload(['identityNumber' => 'a']))->assertStatus(422);
        $this->postJson('/api/v1/users', $this->payload(['status' => 'bebas']))->assertStatus(422);

        $tanpa = $this->payload();
        unset($tanpa['studyProgramId']);
        $this->postJson('/api/v1/users', $tanpa)->assertStatus(422)->assertJsonValidationErrors(['studyProgramId'], 'error.details');

        // Admin, Staf Akademik, Pimpinan boleh tanpa prodi.
        $this->postJson('/api/v1/users', $this->payload(['username' => 'adm2', 'email' => 'adm2@contoh.ac.id', 'role' => 'admin', 'studyProgramId' => null]))->assertStatus(201);
    }

    public function test_tambah_akun_nomor_identitas_unik(): void
    {
        $this->masuk('admin');

        $this->postJson('/api/v1/users', $this->payload(['identityNumber' => '1152800099']))->assertStatus(201);
        $this->postJson('/api/v1/users', $this->payload(['username' => 'baru02', 'email' => 'b2@contoh.ac.id', 'identityNumber' => '1152800099']))->assertStatus(422);
    }

    // ---- E-02: mass assignment ----

    public function test_e02_field_asing_saat_tambah_diabaikan(): void
    {
        $this->masuk('admin');
        $idPalsu = '01HZZZZZZZZZZZZZZZZZZZZZZZ';

        $this->postJson('/api/v1/users', $this->payload([
            'id' => $idPalsu, 'googleEmail' => 'x@gmail.com', 'google_email' => 'x@gmail.com', 'remember_token' => 'abc',
            'photoUrl' => 'http://jahat/foto.png', 'photo_path' => 'http://jahat/foto.png', 'created_at' => '2000-01-01',
            'email_verified_at' => '2000-01-01', 'is_admin' => true,
        ]))->assertStatus(201);

        $baru = $this->user('baru01');
        $this->assertNotSame($idPalsu, $baru->id);
        $this->assertNull($baru->google_email);
        $this->assertNull($baru->photo_path);
        $this->assertNull($baru->remember_token);
        $this->assertSame('mahasiswa', $baru->role->value);
    }

    public function test_e02_field_asing_saat_ubah_diabaikan(): void
    {
        $this->masuk('admin');
        $target = $this->user('mahasiswa01');

        $this->patchJson("/api/v1/users/{$target->id}", [
            'name' => 'Nama Baru', 'username' => 'diambil-alih', 'password' => 'diganti-diam-diam',
            'googleEmail' => 'x@gmail.com', 'google_email' => 'x@gmail.com', 'id' => '01HZZZZZZZZZZZZZZZZZZZZZZZ',
        ])->assertOk();

        $fresh = $target->fresh();
        $this->assertSame('Nama Baru', $fresh->name);
        $this->assertSame('mahasiswa01', $fresh->username);
        $this->assertNull($fresh->google_email);
        $this->assertSame($target->id, $fresh->id);
        $this->assertTrue(Hash::check('password', $fresh->password));
    }

    // ---- Ubah ----

    public function test_ubah_akun_dan_catat_nilai_lama_dan_baru(): void
    {
        $this->masuk('admin');
        $target = $this->user('mahasiswa01');

        $this->patchJson("/api/v1/users/{$target->id}", ['name' => 'Nama Baru', 'phone' => '081234567', 'email' => null])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nama Baru')
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.phone', '081234567');

        $log = AuditLog::where('action', 'user.update')->where('object_id', $target->id)->firstOrFail();
        $this->assertSame('Mahasiswa Contoh 1', $log->old_values['name']);
        $this->assertSame('Nama Baru', $log->new_values['name']);
        $this->assertSame('admin', $log->actor_username);
    }

    public function test_ubah_validasi_dan_unik_mengabaikan_diri_sendiri(): void
    {
        $this->masuk('admin');
        $target = $this->user('mahasiswa01');

        $this->patchJson("/api/v1/users/{$target->id}", ['email' => $target->email])->assertOk();
        $this->patchJson("/api/v1/users/{$target->id}", ['email' => 'admin@contoh.ac.id'])->assertStatus(422);
        $this->patchJson("/api/v1/users/{$target->id}", ['role' => 'dewa'])->assertStatus(422);
        $this->patchJson("/api/v1/users/{$target->id}", ['status' => 'entah'])->assertStatus(422);
        $this->patchJson("/api/v1/users/{$target->id}", ['studyProgramId' => null])->assertStatus(422)->assertJsonValidationErrors(['studyProgramId'], 'error.details');
        $this->patchJson("/api/v1/users/{$target->id}", ['role' => 'staf_prodi', 'studyProgramId' => null])->assertStatus(422);
    }

    public function test_ubah_role_mencabut_semua_token(): void
    {
        $this->masuk('admin');
        $target = $this->user('mahasiswa01');
        $target->createToken('a');
        $target->createToken('b');
        $this->assertSame(2, $target->tokens()->count());

        $this->patchJson("/api/v1/users/{$target->id}", ['role' => 'dosen'])->assertOk()->assertJsonPath('data.role', 'dosen');

        $this->assertSame(0, $target->tokens()->count());
    }

    public function test_nonaktifkan_akun_mencabut_token_dan_login_ditolak(): void
    {
        $this->masuk('admin');
        $target = $this->user('mahasiswa01');
        $target->createToken('a');

        $this->patchJson("/api/v1/users/{$target->id}", ['status' => 'nonaktif'])->assertOk();

        $this->assertSame(0, $target->tokens()->count());
        $this->login('mahasiswa01', 'password')->assertStatus(401);

        $this->patchJson("/api/v1/users/{$target->id}", ['status' => 'aktif'])->assertOk();
        $this->login('mahasiswa01', 'password')->assertOk();
    }

    public function test_ubah_tanpa_perubahan_role_tidak_mencabut_token(): void
    {
        $this->masuk('admin');
        $target = $this->user('mahasiswa01');
        $target->createToken('a');

        $this->patchJson("/api/v1/users/{$target->id}", ['name' => 'Sama Saja'])->assertOk();

        $this->assertSame(1, $target->tokens()->count());
    }

    #[Group('stride')]
    public function test_e03_admin_tidak_bisa_ubah_role_atau_nonaktifkan_diri_sendiri(): void
    {
        $this->masuk('admin');
        $admin = $this->user('admin');

        $this->patchJson("/api/v1/users/{$admin->id}", ['role' => 'mahasiswa', 'studyProgramId' => $this->prodi()])->assertStatus(422)->assertJsonValidationErrors(['role'], 'error.details');
        $this->patchJson("/api/v1/users/{$admin->id}", ['status' => 'nonaktif'])->assertStatus(422)->assertJsonValidationErrors(['status'], 'error.details');
        $this->patchJson("/api/v1/users/{$admin->id}", ['name' => 'Admin Baru'])->assertOk();

        $fresh = $admin->fresh();
        $this->assertSame('admin', $fresh->role->value);
        $this->assertSame('aktif', $fresh->status);
        $this->assertSame('Admin Baru', $fresh->name);
    }

    public function test_dosen_pengampu_kelas_tidak_bisa_dipindah_role(): void
    {
        $this->masuk('admin');
        $dosen = $this->user('dosen01');

        $kelas = ClassOffering::create([
            'course_id' => Course::create(['code' => 'IF101', 'name' => 'Algoritma', 'credits' => 3])->id,
            'period_id' => AcademicPeriod::create(['academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'draft'])->id,
            'lecturer_id' => $dosen->id, 'name' => 'A', 'quota' => 30,
        ]);

        $this->patchJson("/api/v1/users/{$dosen->id}", ['role' => 'staf_akademik'])->assertStatus(422)->assertJsonValidationErrors(['role'], 'error.details');
        $this->assertSame('dosen', $dosen->fresh()->role->value);

        $kelas->delete();
        $this->patchJson("/api/v1/users/{$dosen->id}", ['role' => 'staf_akademik'])->assertOk();
    }

    // ---- Reset password oleh Admin ----

    public function test_reset_password_mengganti_sandi_mencabut_token_dan_tercatat_tanpa_sandi(): void
    {
        $this->masuk('admin');
        $target = $this->user('mahasiswa01');
        $target->createToken('a');

        $this->putJson("/api/v1/users/{$target->id}/password", ['password' => 'sandi-baru-9'])->assertOk();

        $this->assertSame(0, $target->tokens()->count());
        $this->login('mahasiswa01', 'password')->assertStatus(401);
        $this->login('mahasiswa01', 'sandi-baru-9')->assertOk();

        $log = AuditLog::where('action', 'user.password_reset')->where('object_id', $target->id)->firstOrFail();
        $this->assertSame('admin', $log->actor_username);
        $this->assertStringNotContainsString('sandi-baru-9', json_encode($log->toArray()));
    }

    public function test_reset_password_validasi(): void
    {
        $this->masuk('admin');
        $id = $this->user('mahasiswa01')->id;

        $this->putJson("/api/v1/users/{$id}/password", [])->assertStatus(422);
        $this->putJson("/api/v1/users/{$id}/password", ['password' => 'pendek'])->assertStatus(422);
    }

    public function test_r01_tambah_akun_tercatat_tanpa_password(): void
    {
        $this->masuk('admin');

        $id = $this->postJson('/api/v1/users', $this->payload())->assertStatus(201)->json('data.id');

        $log = AuditLog::where('action', 'user.create')->where('object_id', $id)->firstOrFail();
        $this->assertSame('baru01', $log->new_values['username']);
        $this->assertArrayNotHasKey('password', $log->new_values);
        $this->assertStringNotContainsString('rahasia-baru-1', json_encode($log->toArray()));
    }

    public function test_id_tidak_ada_menghasilkan_404(): void
    {
        $this->masuk('admin');
        $ada = '01HZZZZZZZZZZZZZZZZZZZZZZZ';

        $this->getJson("/api/v1/users/{$ada}")->assertStatus(404)->assertJsonPath('error.type', 'not_found');
        $this->patchJson("/api/v1/users/{$ada}", ['name' => 'X'])->assertStatus(404);
        $this->putJson("/api/v1/users/{$ada}/password", ['password' => 'abcdefgh'])->assertStatus(404);
    }

    // ---- PATCH /me (E-02, S-01) ----

    public function test_e02_patch_me_hanya_membaca_kontak_dan_password(): void
    {
        $this->masuk('mahasiswa01');
        $saya = $this->user('mahasiswa01');
        $prodiAsal = $saya->study_program_id;

        $this->patchJson('/api/v1/me', [
            'phone' => '081234567890', 'role' => 'admin', 'status' => 'nonaktif', 'username' => 'diambil-alih',
            'studyProgramId' => null, 'study_program_id' => null, 'email' => 'lain@contoh.ac.id',
            'identityNumber' => '9999999', 'googleEmail' => 'x@gmail.com', 'password' => 'ganti-diam-diam',
        ])->assertOk()->assertJsonPath('data.phone', '081234567890')->assertJsonPath('data.role', 'mahasiswa');

        $fresh = $saya->fresh();
        $this->assertSame('mahasiswa', $fresh->role->value);
        $this->assertSame('aktif', $fresh->status);
        $this->assertSame('mahasiswa01', $fresh->username);
        $this->assertSame($prodiAsal, $fresh->study_program_id);
        $this->assertSame('mahasiswa01@contoh.ac.id', $fresh->email);
        $this->assertNull($fresh->identity_number);
        $this->assertNull($fresh->google_email);
        $this->assertSame('081234567890', $fresh->phone);
        $this->assertTrue(Hash::check('password', $fresh->password));
    }

    public function test_patch_me_butuh_login_dan_validasi_telepon(): void
    {
        $this->patchJson('/api/v1/me', ['phone' => '0812345'])->assertStatus(401);

        $this->masuk('dosen01');
        $this->patchJson('/api/v1/me', ['phone' => '<script>alert(1)</script>'])->assertStatus(422);
        $this->patchJson('/api/v1/me', ['phone' => null])->assertOk()->assertJsonPath('data.phone', null);
    }

    public function test_ganti_password_butuh_password_lama_yang_benar(): void
    {
        $this->masuk('dosen01');
        $saya = $this->user('dosen01');

        $this->patchJson('/api/v1/me', ['newPassword' => 'sandi-baru-9'])->assertStatus(422)->assertJsonValidationErrors(['currentPassword'], 'error.details');
        $this->patchJson('/api/v1/me', ['currentPassword' => 'salah', 'newPassword' => 'sandi-baru-9'])->assertStatus(422)->assertJsonValidationErrors(['currentPassword'], 'error.details');
        $this->patchJson('/api/v1/me', ['currentPassword' => 'password', 'newPassword' => 'password'])->assertStatus(422)->assertJsonValidationErrors(['newPassword'], 'error.details');
        $this->patchJson('/api/v1/me', ['currentPassword' => 'password', 'newPassword' => 'pendek'])->assertStatus(422);

        $this->assertTrue(Hash::check('password', $saya->fresh()->password));
        $this->assertSame(1, AuditLog::where('action', 'auth.password_change_failed')->count());
    }

    public function test_ganti_password_berhasil_mencabut_sesi_lain(): void
    {
        $this->masuk('dosen01');
        $saya = $this->user('dosen01');
        $saya->createToken('perangkat-lain');

        $this->patchJson('/api/v1/me', ['currentPassword' => 'password', 'newPassword' => 'sandi-baru-9'])->assertOk();

        $this->assertSame(0, $saya->tokens()->count());
        $this->login('dosen01', 'password')->assertStatus(401);
        $this->login('dosen01', 'sandi-baru-9')->assertOk();

        $log = AuditLog::where('action', 'auth.password_changed')->firstOrFail();
        $this->assertStringNotContainsString('sandi-baru-9', json_encode($log->toArray()));
    }

    #[Group('stride')]
    public function test_s01_tebak_password_lama_di_patch_me_dibatasi(): void
    {
        $this->masuk('dosen01');

        for ($i = 0; $i < 5; $i++) {
            $this->patchJson('/api/v1/me', ['currentPassword' => 'salah'.$i, 'newPassword' => 'sandi-baru-9'])->assertStatus(422);
        }

        $this->patchJson('/api/v1/me', ['currentPassword' => 'password', 'newPassword' => 'sandi-baru-9'])->assertStatus(429);
        $this->assertTrue(Hash::check('password', $this->user('dosen01')->password));
    }
}
