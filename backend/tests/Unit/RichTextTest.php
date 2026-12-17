<?php

namespace Tests\Unit;

use App\Support\RichText;
use PHPUnit\Framework\TestCase;

class RichTextTest extends TestCase
{
    public function test_tag_berbahaya_dan_atribut_dibuang(): void
    {
        $dirty = '<p onclick="x()">Halo <b style="color:red">dunia</b></p><script>alert(1)</script><img src=x onerror=alert(1)><a href="javascript:x()">tautan</a>';

        $this->assertSame('<p>Halo <b>dunia</b></p>tautan', RichText::clean($dirty));
    }

    public function test_isi_kosong_dan_teks_polos(): void
    {
        $this->assertSame('', RichText::clean('<p><br></p><div>&nbsp;</div>'));
        $this->assertSame("Judul\n- satu\n- dua", RichText::toText('<h2>Judul</h2><ul><li>satu</li><li>dua</li></ul>'));
        $this->assertSame('a &lt; b é', RichText::clean('a &lt; b é'));
    }
}
