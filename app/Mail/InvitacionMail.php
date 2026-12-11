<?php

namespace App\Mail;

use App\Models\Invitacion;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InvitacionMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Invitacion $invitacion, public string $token) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Te invitaron a '.$this->invitacion->escuela->nombre);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.invitacion', with: [
            'url' => route('invitacion.aceptar', $this->token),
            'escuela' => $this->invitacion->escuela->nombre,
            'rol' => $this->invitacion->rol->etiqueta(),
            'vence' => $this->invitacion->expires_at->format('d/m/Y'),
        ]);
    }
}
