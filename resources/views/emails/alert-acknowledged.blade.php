@extends('emails.layout')

@section('title', 'Alert Acknowledged')

@section('heading', 'Alert acknowledged')

@section('content')
    <div style="margin: 0 auto 20px; width: 56px; height: 56px; background-color: #dcfce7; border-radius: 50%; text-align: center; line-height: 56px; color: #15803d; font-size: 28px; font-weight: 700;">
        &#10003;
    </div>

    <p style="margin: 0 0 16px; text-align: center;">
        Thank you, <strong style="color: #111827;">{{ $recipient->first_name }}</strong>.
        You have successfully acknowledged the following alert.
    </p>

    <div style="margin: 0 0 20px; padding: 14px 16px; background-color: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px;">
        <p style="margin: 0 0 4px; color: #111827; font-weight: 600;">{{ $alert->title }}</p>
        <p style="margin: 0; font-size: 13px; color: #6b7280;">Sent on {{ $alert->sent_at->format('F j, Y g:i A') }}</p>
    </div>

    <p style="margin: 0; color: #6b7280; font-size: 14px; text-align: center;">
        Your acknowledgement has been recorded in the system. You can close this page.
    </p>
@endsection
