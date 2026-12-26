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

class PaymentFailedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Tenant $tenant,
        public User $user,
        public int $graceDays,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'No pudimos procesar el pago de '.$this->tenant->name,
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.payment-failed',
            with: [
                'url' => TenantUrl::app($this->tenant),
                'dashboardUrl' => TenantUrl::subscription($this->tenant),
                'graceDays' => $this->graceDays,
            ],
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
