<?php

namespace App\Mail;

use App\Models\SessionCaisse;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class RapportCloture extends Mailable
{
    public function __construct(public SessionCaisse $session) {}

    public function envelope(): Envelope
    {
        $ecart = (float) $this->session->ecart;
        $alerte = $ecart < 0 ? ' — ÉCART '.number_format($ecart, 0, ',', ' ').' KMF' : '';

        return new Envelope(
            subject: sprintf('Clôture caisse n°%d — %s — %s%s',
                $this->session->id,
                $this->session->user->name,
                $this->session->fermee_le?->format('d/m/Y'),
                $alerte),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'impression.rapport-session',
            with: $this->session->donneesRapport() + ['pourEmail' => true],
        );
    }
}
