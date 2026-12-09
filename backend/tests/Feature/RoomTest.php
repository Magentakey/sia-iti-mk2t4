<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Master Ruang: baca semua role, tulis hanya Admin dan Staf Akademik (E-01, E-02, R-01). */
#[Group('stride')]
class RoomTest extends TestCase
{
    use RefreshDatabase;

    private function masuk(string $username): void
    {
        $this->seed();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    public static function peran(): array
    {
        return [
            'admin' => ['admin', true],
            'stafakademik' => ['stafakademik', true],
            'stafprodi' => ['stafprodi', false],
            'pimpinan' => ['pimpinan', false],
            'dosen01' => ['dosen01', false],
            'mahasiswa01' => ['mahasiswa01', false],
        ];
    }

    public function test_ruang_butuh_login(): void
    {
        $this->getJson('/api/v1/rooms')->assertStatus(401);
        $this->postJson('/api/v1/rooms', [])->assertStatus(401);
    }

    #[DataProvider('peran')]
    public function test_e01_hak_tulis_ruang_sesuai_matriks(string $username, bool $boleh): void
    {
        $this->masuk($username);

        $this->getJson('/api/v1/rooms')->assertOk();

        $res = $this->postJson('/api/v1/rooms', ['code' => 'R101', 'name' => 'Ruang 101', 'capacity' => 40]);
        $boleh ? $res->assertStatus(201) : $res->assertStatus(403);
        $this->assertSame($boleh ? 1 : 0, Room::count());

        if (! $boleh) {
            $room = Room::create(['code' => 'R102', 'name' => 'Ruang 102', 'capacity' => 30]);
            $this->patchJson("/api/v1/rooms/{$room->id}", ['name' => 'Diubah'])->assertStatus(403);
            $this->assertSame('Ruang 102', $room->fresh()->name);
        }
    }

    public function test_buat_ubah_dan_kode_unik(): void
    {
        $this->masuk('stafakademik');

        $id = $this->postJson('/api/v1/rooms', ['code' => 'LAB-1', 'name' => 'Lab Komputer 1', 'capacity' => 35])
            ->assertStatus(201)->assertJsonPath('data.status', 'aktif')->json('data.id');

        $this->postJson('/api/v1/rooms', ['code' => 'LAB-1', 'name' => 'Lain', 'capacity' => 10])
            ->assertStatus(422)->assertJsonValidationErrors(['code'], 'error.details');

        $this->patchJson("/api/v1/rooms/{$id}", ['capacity' => 50, 'status' => 'nonaktif'])
            ->assertOk()->assertJsonPath('data.capacity', 50)->assertJsonPath('data.status', 'nonaktif');
        $this->patchJson("/api/v1/rooms/{$id}", ['code' => 'LAB-1'])->assertOk();
    }

    public function test_validasi_ruang(): void
    {
        $this->masuk('stafakademik');

        foreach ([
            ['code' => 'ada spasi!', 'name' => 'X', 'capacity' => 10, 'f' => 'code'],
            ['name' => 'Tanpa kode', 'capacity' => 10, 'f' => 'code'],
            ['code' => 'R1', 'name' => str_repeat('a', 101), 'capacity' => 10, 'f' => 'name'],
            ['code' => 'R1', 'name' => 'X', 'capacity' => 0, 'f' => 'capacity'],
            ['code' => 'R1', 'name' => 'X', 'capacity' => 1001, 'f' => 'capacity'],
            ['code' => 'R1', 'name' => 'X', 'capacity' => 'banyak', 'f' => 'capacity'],
            ['code' => 'R1', 'name' => 'X', 'capacity' => 10, 'status' => 'rusak', 'f' => 'status'],
        ] as $kasus) {
            $field = $kasus['f'];
            unset($kasus['f']);
            $this->postJson('/api/v1/rooms', $kasus)->assertStatus(422)->assertJsonValidationErrors([$field], 'error.details');
        }
        $this->assertSame(0, Room::count());
    }

    public function test_e02_field_asing_diabaikan(): void
    {
        $this->masuk('stafakademik');

        $res = $this->postJson('/api/v1/rooms', [
            'id' => 'bukan-ulid', 'code' => 'R9', 'name' => 'Ruang 9', 'capacity' => 20,
            'created_at' => '2000-01-01 00:00:00', 'isAdmin' => true,
        ])->assertStatus(201);

        $this->assertNotSame('bukan-ulid', $res->json('data.id'));
        $this->assertSame(26, strlen($res->json('data.id')));
        $this->assertSame(now()->year, Room::first()->created_at->year);
    }

    public function test_filter_status_cari_dan_aman_dari_injeksi(): void
    {
        $this->masuk('mahasiswa01');
        Room::create(['code' => 'A1', 'name' => 'Aula Utama', 'capacity' => 200]);
        Room::create(['code' => 'B1', 'name' => 'Ruang B', 'capacity' => 30, 'status' => 'nonaktif']);

        $this->getJson('/api/v1/rooms?status=aktif')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/rooms?q=aula')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/rooms?q=%25')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/rooms?q=' OR '1'='1")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/rooms?status=rusak')->assertStatus(422);
    }

    public function test_id_tidak_ada_menghasilkan_404(): void
    {
        $this->masuk('stafakademik');

        $this->getJson('/api/v1/rooms/01TIDAKADA')->assertStatus(404)->assertJsonPath('error.type', 'not_found');
        $this->patchJson('/api/v1/rooms/01TIDAKADA', ['name' => 'X'])->assertStatus(404);
    }

    public function test_r01_perubahan_ruang_tercatat_dengan_nilai_lama_dan_baru(): void
    {
        $this->masuk('admin');
        $id = $this->postJson('/api/v1/rooms', ['code' => 'R7', 'name' => 'Ruang 7', 'capacity' => 20])->json('data.id');
        $this->patchJson("/api/v1/rooms/{$id}", ['capacity' => 25])->assertOk();

        $log = AuditLog::where('action', 'room.update')->firstOrFail();
        $this->assertSame(20, $log->old_values['capacity']);
        $this->assertSame(25, $log->new_values['capacity']);
        $this->assertTrue(AuditLog::where('action', 'room.create')->exists());
    }
}
