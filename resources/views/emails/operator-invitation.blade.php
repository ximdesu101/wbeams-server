@extends('emails.layout')

@section('title', 'Operator Account Activation')

@section('heading', 'Activate your operator account')

@section('content')
    <p style="margin: 0 0 16px;">Hello {{ $operator->first_name }},</p>

    <p style="margin: 0 0 20px;">
        An operator account has been created for you. Use the button below to activate your account and set your password.
    </p>

    <div style="margin: 0 0 20px; text-align: center;">
        <a href="{{ $activationUrl }}" style="display: inline-block; padding: 13px 28px; background-color: #2563eb; color: #ffffff; text-decoration: none; border-radius: 8px; font-size: 15px; font-weight: 700;">
            Activate Account
        </a>
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 0 0 20px; border: 1px solid #e5e7eb; border-radius: 8px; border-collapse: separate; overflow: hidden; font-size: 14px;">
        <tr>
            <td style="padding: 10px 14px; background-color: #f9fafb; border-bottom: 1px solid #e5e7eb; color: #6b7280; font-weight: 600; width: 35%;">Operator ID</td>
            <td style="padding: 10px 14px; border-bottom: 1px solid #e5e7eb; color: #111827;">{{ $operator->operator_id }}</td>
        </tr>
        <tr>
            <td style="padding: 10px 14px; background-color: #f9fafb; border-bottom: 1px solid #e5e7eb; color: #6b7280; font-weight: 600;">Name</td>
            <td style="padding: 10px 14px; border-bottom: 1px solid #e5e7eb; color: #111827;">{{ $operator->full_name }}</td>
        </tr>
        <tr>
            <td style="padding: 10px 14px; background-color: #f9fafb; border-bottom: 1px solid #e5e7eb; color: #6b7280; font-weight: 600;">Email</td>
            <td style="padding: 10px 14px; border-bottom: 1px solid #e5e7eb; color: #111827;">{{ $operator->email }}</td>
        </tr>
        <tr>
            <td style="padding: 10px 14px; background-color: #f9fafb; color: #6b7280; font-weight: 600;">Contact</td>
            <td style="padding: 10px 14px; color: #111827;">{{ $operator->contact_number }}</td>
        </tr>
    </table>

    <p style="margin: 0 0 6px; color: #6b7280; font-size: 12px;">
        If the button does not work, copy and paste this link into your browser:
    </p>
    <p style="margin: 0 0 20px; padding: 10px 12px; background-color: #f9fafb; border: 1px dashed #d1d5db; border-radius: 8px; color: #374151; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; word-break: break-all;">
        {{ $activationUrl }}
    </p>

    <p style="margin: 0;">
        This account was created for you by a system administrator. If you believe this was sent in error,
        please contact your administrator directly.
    </p>
@endsection

@section('footer')
    <p style="margin: 0 0 6px;">This activation link expires {{ $expires_at->format('F j, Y g:i A') }} (in {{ $expires_in_hours }} hours).</p>
@endsection
