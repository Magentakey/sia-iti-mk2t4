<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pengaman lingkungan tes. Sengaja tanpa RefreshDatabase supaya tidak menyentuh database apa pun.
 * Kalau salah satu gagal, hentikan dan perbaiki lingkungan dulu: tes lain bisa membaca atau mengubah database pengembangan.
 */
class TestEnvironmentGuardTest extends TestCase
{
    public function test_config_tidak_ter_cache(): void
    {
        $this->assertFalse(
            $this->app->configurationIsCached(),
            'Config ter-cache: nilai phpunit.xml diabaikan dan tes memakai .env. Jalankan: php artisan config:clear',
        );
    }

    public function test_tes_memakai_database_khusus_tes(): void
    {
        $nama = DB::connection()->getDatabaseName();
        $this->assertStringEndsWith('_test', $nama, "Tes berjalan di database \"{$nama}\", bukan database tes (sia_test).");
    }

    public function test_lingkungan_testing_dan_pindah_akun_demo_mati(): void
    {
        $this->assertSame('testing', $this->app->environment());
        $this->assertFalse(config('demo.switch_enabled'), 'DEMO_ACCOUNT_SWITCH harus false saat tes (diatur di phpunit.xml).');
    }
}
