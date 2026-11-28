@extends('emails.layout')

@section('title', 'Access Request Approved')

@section('heading', 'Your access request was approved')

@section('content')
    <p style="margin: 0 0 16px;">Hello {{ $accessRequest->first_name }},</p>

    <p style="margin: 0 0 16px;">
        Great news — your access request has been
        <span style="display: inline-block; padding: 3px 10px; background-color: #dcfce7; color: #166534; border-radius: 999px; font-size: 12px; font-weight: 700;">Approved</span>
    </p>

    <p style="margin: 0 0 16px;">You can now register your account using the details below.</p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 0 0 20px; border: 1px solid #e5e7eb; border-radius: 8px; border-collapse: separate; overflow: hidden; font-size: 14px;">
        <tr>
            <td style="padding: 10px 14px; background-color: #f9fafb; border-bottom: 1px solid #e5e7eb; color: #6b7280; font-weight: 600; width: 35%;">ID Number</td>
            <td style="padding: 10px 14px; border-bottom: 1px solid #e5e7eb; color: #111827;">{{ $accessRequest->id_number }}</td>
        </tr>
        <tr>
            <td style="padding: 10px 14px; background-color: #f9fafb; border-bottom: 1px solid #e5e7eb; color: #6b7280; font-weight: 600;">Name</td>
            <td style="padding: 10px 14px; border-bottom: 1px solid #e5e7eb; color: #111827;">{{ $accessRequest->first_name }} {{ $accessRequest->last_name }}</td>
        </tr>
        <tr>
            <td style="padding: 10px 14px; background-color: #f9fafb; color: #6b7280; font-weight: 600;">Email</td>
            <td style="padding: 10px 14px; color: #111827;">{{ $accessRequest->email }}</td>
        </tr>
    </table>

    <p style="margin: 0 0 8px;">To complete your registration:</p>
    <ol style="margin: 0 0 16px; padding-left: 20px;">
        <li style="margin-bottom: 4px;">Enter your ID number and name so we can verify you against the masterlist.</li>
        <li style="margin-bottom: 4px;">Provide your email address, contact number, and a password.</li>
        <li>Confirm your email with the 6-digit code we send you.</li>
    </ol>

    <p style="margin: 0;">If you did not submit this request, please contact an administrator.</p>
@endsection
