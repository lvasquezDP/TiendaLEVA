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

class TenantWelcomeMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Tenant $tenant,
        public User $user,
        public int $trialDays,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Tu tienda '.$this->tenant->name.' está lista',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.tenant-welcome',
            with: ['url' => TenantUrl::app($this->tenant)],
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
