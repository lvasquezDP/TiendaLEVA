<?php

namespace App\Mail;

use App\Models\Subscription;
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

class PaymentReceivedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Tenant $tenant,
        public User $user,
        public Subscription $subscription,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Pago recibido para '.$this->tenant->name,
        );
    }

    public function content(): Content
    {
        $this->subscription->loadMissing('plan');

        return new Content(
            markdown: 'mail.payment-received',
            with: [
                'url' => TenantUrl::app($this->tenant),
                'plan' => $this->subscription->plan?->name,
                'periodEnd' => $this->subscription->current_period_end?->format('d/m/Y'),
                'dashboardUrl' => TenantUrl::subscription($this->tenant),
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
