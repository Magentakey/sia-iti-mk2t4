<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Email notifikasi sederhana: judul, isi, dan satu tautan ke aplikasi. Teks dari pengguna di-escape. */
class NotificationMail extends Mailable
{
    public function __construct(public string $heading, public string $text, public ?string $link = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[SIA ITI] '.$this->heading);
    }

    public function content(): Content
    {
        $link = $this->link ? '<p><a href="'.e($this->link).'">Buka di SIA ITI</a></p>' : '';

        return new Content(htmlString: '<h2>'.e($this->heading).'</h2><p>'.nl2br(e($this->text)).'</p>'.$link.'<p style="color:#667085;font-size:12px">Email otomatis dari SIA ITI. Jangan dibalas.</p>');
    }
}
