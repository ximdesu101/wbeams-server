<?php

namespace App\Mail;

use App\Models\Operator\Alert;
use App\Models\Recipient\Recipient;
use App\Services\SystemSettingsService;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AlertNotificationMail extends Mailable
{
    public function __construct(
        public Alert $alert,
        public Recipient $recipient,
        public string $acknowledgeUrl,
    ) {}

    public function envelope(): Envelope
    {
        $severityLabel = ucfirst($this->alert->severity);

        return new Envelope(
            from: SystemSettingsService::mailFromAddress(),
            subject: "[{$severityLabel}] Emergency Alert: {$this->alert->title}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.alert-notification',
        );
    }
}
