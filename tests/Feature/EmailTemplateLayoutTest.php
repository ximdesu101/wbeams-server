<?php

use App\Models\Operator\Alert;
use App\Models\Operator\Operator;
use App\Models\Recipient\AccessRequest;
use App\Models\Recipient\Recipient;

test('all outgoing email templates render with the shared layout', function () {
    $accessRequest = AccessRequest::create([
        'id_number' => '2026-00123',
        'first_name' => 'Juan',
        'last_name' => 'Dela Cruz',
        'email' => 'juan@example.com',
        'status' => 'pending',
    ]);
    $recipient = Recipient::factory()->student()->create();
    $alert = Alert::factory()->create(['response_instructions' => ['Stay indoors.']]);
    $operator = Operator::factory()->create();
    $expiresAt = now()->addHours(48);
    $url = 'https://example.test/verify';

    $views = [
        view('emails.access-request-approved', ['accessRequest' => $accessRequest])->render(),
        view('emails.access-request-rejected', ['accessRequest' => $accessRequest])->render(),
        view('emails.alert-notification', [
            'alert' => $alert,
            'recipient' => $recipient,
            'acknowledgeUrl' => $url,
        ])->render(),
        view('emails.alert-acknowledged', ['alert' => $alert, 'recipient' => $recipient])->render(),
        view('emails.operator-invitation', [
            'operator' => $operator,
            'activationUrl' => $url,
            'expires_at' => $expiresAt,
            'expires_in_hours' => 48,
        ])->render(),
        view('emails.operator-password-reset', [
            'operator' => $operator,
            'resetUrl' => $url,
            'expiresAtLabel' => $expiresAt->format('F j, Y g:i A'),
        ])->render(),
    ];

    foreach ($views as $html) {
        expect($html)
            ->toContain('max-width: 600px')
            ->toContain('border-radius: 12px')
            ->toContain('This is an automated message. Please do not reply.')
            ->toContain('Sent by')
            ->not->toContain('@if')
            ->not->toContain('@section');
    }
});
