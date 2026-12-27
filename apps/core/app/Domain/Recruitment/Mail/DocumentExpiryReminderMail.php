<?php

namespace App\Domain\Recruitment\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class DocumentExpiryReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  list<array{candidate_code: string, candidate_name: string, document_type: string, expires_at: string, days_remaining: int}>  $items
     */
    public function __construct(
        public readonly string $tenantName,
        public readonly array $items,
    ) {}

    public function envelope(): Envelope
    {
        $count = count($this->items);

        return new Envelope(
            subject: "[{$this->tenantName}] {$count} candidate document(s) expiring or expired",
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.documents.expiry-reminder',
        );
    }
}
