@extends('emails.layout')

@php
    $bannerColors = [
        'low' => '#0284c7',
        'medium' => '#d97706',
        'high' => '#dc2626',
        'critical' => '#7c3aed',
    ];
    $bannerColor = $bannerColors[$alert->severity] ?? '#4b5563';
@endphp

@section('title', 'Emergency Alert: '.$alert->title)

@section('banner')
    <div style="background-color: {{ $bannerColor }}; padding: 14px 32px; color: #ffffff; font-size: 12px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase;">
        {{ strtoupper($alert->severity) }} Severity &middot; Emergency Alert
    </div>
@endsection

@section('heading', $alert->title)

@section('content')
    <p style="margin: 0 0 12px;">Hello {{ $recipient->first_name }},</p>

    <p style="margin: 0 0 20px;">
        An emergency alert has been issued. Please read the details carefully and follow the instructions below.
    </p>

    <div style="margin: 0 0 20px; padding: 14px 16px; background-color: #f9fafb; border-left: 4px solid {{ $bannerColor }}; border-radius: 0 8px 8px 0;">
        <p style="margin: 0; color: #111827;">{{ $alert->message }}</p>
    </div>

    @if (! empty($alert->response_instructions))
        <p style="margin: 0 0 8px; color: #111827; font-weight: 600;">Response Instructions</p>
        <ol style="margin: 0 0 20px; padding-left: 20px;">
            @foreach ($alert->response_instructions as $instruction)
                <li style="margin-bottom: 4px;">{{ $instruction }}</li>
            @endforeach
        </ol>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 0 0 24px; border: 1px solid #e5e7eb; border-radius: 8px; border-collapse: separate; overflow: hidden; font-size: 14px;">
        <tr>
            <td style="padding: 10px 14px; background-color: #f9fafb; border-bottom: 1px solid #e5e7eb; color: #6b7280; font-weight: 600; width: 35%;">Alert Type</td>
            <td style="padding: 10px 14px; border-bottom: 1px solid #e5e7eb; color: #111827;">{{ $alert->alertType->name ?? '—' }}</td>
        </tr>
        <tr>
            <td style="padding: 10px 14px; background-color: #f9fafb; border-bottom: 1px solid #e5e7eb; color: #6b7280; font-weight: 600;">Issued By</td>
            <td style="padding: 10px 14px; border-bottom: 1px solid #e5e7eb; color: #111827;">{{ $alert->operator->full_name ?? '—' }}</td>
        </tr>
        <tr>
            <td style="padding: 10px 14px; background-color: #f9fafb; color: #6b7280; font-weight: 600;">Sent At</td>
            <td style="padding: 10px 14px; color: #111827;">{{ $alert->sent_at->format('F j, Y g:i A') }}</td>
        </tr>
    </table>

    <div style="margin: 0 0 12px; text-align: center;">
        <a href="{{ $acknowledgeUrl }}" style="display: inline-block; padding: 13px 28px; background-color: {{ $bannerColor }}; color: #ffffff; text-decoration: none; border-radius: 8px; font-size: 15px; font-weight: 700;">
            Acknowledge Alert
        </a>
    </div>

    <p style="margin: 0 0 16px; color: #6b7280; font-size: 13px; text-align: center;">
        Clicking the button confirms that you have received and read this alert.
    </p>

    <p style="margin: 0; color: #6b7280; font-size: 12px;">
        If the button does not work, copy and paste this link into your browser:
        <span style="display: block; margin-top: 6px; padding: 10px 12px; background-color: #f9fafb; border: 1px dashed #d1d5db; border-radius: 8px; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; word-break: break-all;">{{ $acknowledgeUrl }}</span>
    </p>
@endsection

@section('footer')
    <p style="margin: 0 0 6px;">This acknowledgment link expires in 7 days.</p>
@endsection
