<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A461 · Тестовое письмо из админки «Сайт → Почта». */
class TestMessage extends Mailable
{
    public function __construct(public string $via) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Проверка почты '.settings('site.name', 'TSOY.IN'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.test');
    }
}
