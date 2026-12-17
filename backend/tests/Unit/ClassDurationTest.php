<?php

namespace Tests\Unit;

use App\Support\ClassDuration;
use PHPUnit\Framework\TestCase;

class ClassDurationTest extends TestCase
{
    public function test_satu_sks_lima_puluh_menit(): void
    {
        $this->assertSame(50, ClassDuration::minutes(1));
        $this->assertSame(100, ClassDuration::minutes(2));
        $this->assertSame(150, ClassDuration::minutes(3));
        $this->assertSame(200, ClassDuration::minutes(4));
    }

    public function test_sks_kosong_atau_nol_dihitung_satu_sks(): void
    {
        $this->assertSame(50, ClassDuration::minutes(null));
        $this->assertSame(50, ClassDuration::minutes(0));
    }
}
