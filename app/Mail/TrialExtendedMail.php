<?php

namespace App\Mail;

use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TrialExtendedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Tenant $tenant,
        public User $user,
        public int $days,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Tu prueba fue extendida',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.trial-extended',
            with: ['url' => TenantUrl::for($this->tenant)],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
