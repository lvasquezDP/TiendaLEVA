<?php

namespace App\Mail;

use App\Models\Tenant;
use App\Support\TenantUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ScheduledReportMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  list<array{filename: string, content: string, mime: string}>  $attachmentsData
     */
    public function __construct(
        public Tenant $tenant,
        public string $scheduleName,
        public string $periodLabel,
        public string $periodFrom,
        public string $periodTo,
        public array $attachmentsData,
        public bool $isTest = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: ($this->isTest ? '[Prueba] ' : '').'Reporte programado: '.$this->scheduleName.' · '.$this->tenant->name,
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.scheduled-report',
            with: [
                'url' => TenantUrl::app($this->tenant),
                'scheduleName' => $this->scheduleName,
                'periodLabel' => $this->periodLabel,
                'periodFrom' => $this->periodFrom,
                'periodTo' => $this->periodTo,
                'attachmentsCount' => count($this->attachmentsData),
                'isTest' => $this->isTest,
            ],
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return array_map(
            fn (array $attachment): Attachment => Attachment::fromData(
                fn (): string => $attachment['content'],
                $attachment['filename'],
            )->withMime($attachment['mime']),
            $this->attachmentsData,
        );
    }
}
