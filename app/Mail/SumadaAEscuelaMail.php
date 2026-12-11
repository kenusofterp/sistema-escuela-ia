<?php

namespace App\Mail;

use App\Enums\Rol;
use App\Models\Escuela;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Aviso a alguien que ya tenía cuenta: la sumaron a otra escuela. */
class SumadaAEscuelaMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Escuela $escuela, public Rol $rol) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Te sumaron a '.$this->escuela->nombre);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.sumada-a-escuela', with: [
            'url' => route('login'),
            'escuela' => $this->escuela->nombre,
            'rol' => $this->rol->etiqueta(),
        ]);
    }
}
