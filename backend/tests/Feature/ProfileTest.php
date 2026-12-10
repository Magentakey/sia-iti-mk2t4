<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Profil milik sendiri: data akun, foto, password (E-02, T-02, I-01). */
#[Group('stride')]
class ProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
    }

    private function masuk(string $username): User
    {
        $this->app['auth']->forgetGuards();
        $u = User::where('username', $username)->firstOrFail();
        Sanctum::actingAs($u);

        return $u;
    }

    public static function semuaRole(): array
    {
        return array_map(fn (Role $r) => [$r->value], Role::cases());
    }

    #[DataProvider('semuaRole')]
    public function test_setiap_role_bisa_mengelola_foto_sendiri(string $role): void
    {
        $user = User::factory()->create(['role' => $role, 'username' => 'u-'.$role]);
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/me/photo')->assertStatus(404);
        $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('foto.png', 300, 200)])->assertOk()->assertJsonPath('data.photoUrl', '/api/v1/me/photo');

        $res = $this->get('/api/v1/me/photo')->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $img = imagecreatefromstring($res->getContent());
        $this->assertSame([512, 512], [imagesx($img), imagesy($img)]);   // dinormalkan, bukan berkas asli
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.photoUrl', '/api/v1/me/photo');

        $this->deleteJson('/api/v1/me/photo')->assertOk()->assertJsonPath('data.photoUrl', null);
        $this->getJson('/api/v1/me/photo')->assertStatus(404);
    }

    public function test_foto_hanya_gambar_dan_dibatasi_ukuran(): void
    {
        $this->masuk('mahasiswa01');
        $this->postJson('/api/v1/me/photo', [])->assertStatus(422);
        $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->createWithContent('x.png', '<?php echo 1;')])->assertStatus(422);
        $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')])->assertStatus(422);
        $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->create('besar.jpg', 3000, 'image/jpeg')])->assertStatus(422);
        $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('kecil.png', 20, 20)])->assertStatus(422);
        $this->assertNull(User::where('username', 'mahasiswa01')->value('photo_path'));
    }

    public function test_foto_orang_lain_tidak_bisa_dibaca_dan_butuh_login(): void
    {
        $this->masuk('mahasiswa01');
        $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('a.jpg', 200, 200)])->assertOk();

        $this->masuk('dosen01');
        $this->getJson('/api/v1/me/photo')->assertStatus(404);   // hanya milik akun yang login

        $this->app['auth']->forgetGuards();
        $this->app['auth']->guard('sanctum')->forgetUser();
        $this->withHeaders(['Authorization' => ''])->getJson('/api/v1/me/photo')->assertStatus(401);
    }

    public function test_foto_diaudit_dan_nama_file_tidak_dari_klien(): void
    {
        $u = $this->masuk('mahasiswa01');
        $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('../../evil.php.png', 200, 200)])->assertOk();

        $this->assertSame("profile-photos/{$u->id}.jpg", $u->fresh()->photo_path);
        Storage::disk('local')->assertExists("profile-photos/{$u->id}.jpg");
        $this->assertSame(1, AuditLog::where('action', 'profile.photo.set')->where('user_id', $u->id)->count());
        $this->deleteJson('/api/v1/me/photo')->assertOk();
        Storage::disk('local')->assertMissing("profile-photos/{$u->id}.jpg");
        $this->assertSame(1, AuditLog::where('action', 'profile.photo.remove')->count());
    }

    public function test_me_memuat_data_profil_lengkap(): void
    {
        User::where('username', 'mahasiswa01')->update(['entry_year' => 2024, 'identity_number' => '2024010001']);
        $this->masuk('mahasiswa01');
        $this->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.identityNumber', '2024010001')->assertJsonPath('data.entryYear', 2024)
            ->assertJsonPath('data.studyProgram.code', 'TI')->assertJsonPath('data.studyProgram.name', 'Teknik Informatika')
            ->assertJsonMissingPath('data.password');
    }
}
