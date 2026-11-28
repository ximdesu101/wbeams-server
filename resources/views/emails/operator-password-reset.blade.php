@extends('emails.layout')

@section('title', 'Reset Your Password')

@section('heading', 'Reset your password')

@section('content')
    <p style="margin: 0 0 16px;">Hello {{ $operator->first_name }},</p>

    <p style="margin: 0 0 20px;">
        We received a request to reset the password for your operator account. Use the button below to choose a new password.
    </p>

    <div style="margin: 0 0 20px; text-align: center;">
        <a href="{{ $resetUrl }}" style="display: inline-block; padding: 13px 28px; background-color: #2563eb; color: #ffffff; text-decoration: none; border-radius: 8px; font-size: 15px; font-weight: 700;">
            Reset Password
        </a>
    </div>

    <p style="margin: 0 0 6px; color: #6b7280; font-size: 12px;">
        If the button does not work, copy and paste this link into your browser:
    </p>
    <p style="margin: 0 0 20px; padding: 10px 12px; background-color: #f9fafb; border: 1px dashed #d1d5db; border-radius: 8px; color: #374151; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; word-break: break-all;">
        {{ $resetUrl }}
    </p>

    <p style="margin: 0;">
        If you did not request a password reset, you can safely ignore this email. Your password will remain unchanged.
    </p>
@endsection

@section('footer')
    <p style="margin: 0 0 6px;">This link expires {{ $expiresAtLabel }}.</p>
@endsection
