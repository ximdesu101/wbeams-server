@extends('emails.layout')

@section('title', 'Access Request Rejected')

@section('heading', 'Your access request was rejected')

@section('content')
    <p style="margin: 0 0 16px;">Hello {{ $accessRequest->first_name }},</p>

    <p style="margin: 0 0 16px;">
        We regret to inform you that your access request has been
        <span style="display: inline-block; padding: 3px 10px; background-color: #fee2e2; color: #991b1b; border-radius: 999px; font-size: 12px; font-weight: 700;">Rejected</span>
    </p>

    <p style="margin: 0 0 16px;">Here are the details of your request:</p>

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

    <p style="margin: 0;">
        If you believe this was done in error, or you have additional information that may help,
        please contact an administrator for further assistance.
    </p>
@endsection
