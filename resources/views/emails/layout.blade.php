<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', $siteName ?? 'Wbeams-SJC')</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f3f4f6;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f3f4f6; padding: 32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width: 600px; background-color: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; border-collapse: separate; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;">
                    <tr>
                        <td style="background-color: #111827; padding: 18px 32px; border-radius: 11px 11px 0 0; color: #ffffff; font-size: 17px; font-weight: 700; letter-spacing: 0.2px;">
                            {{ $siteName ?? 'Wbeams-SJC' }}
                        </td>
                    </tr>

                    @hasSection('banner')
                        <tr>
                            <td style="padding: 0;">@yield('banner')</td>
                        </tr>
                    @endif

                    @hasSection('heading')
                        <tr>
                            <td style="padding: 32px 32px 0;">
                                <h1 style="margin: 0; color: #111827; font-size: 22px; line-height: 1.3; font-weight: 700;">@yield('heading')</h1>
                            </td>
                        </tr>
                    @endif

                    <tr>
                        <td style="padding: 24px 32px 32px; color: #374151; font-size: 15px; line-height: 1.65;">
                            @yield('content')
                        </td>
                    </tr>

                    <tr>
                        <td style="padding: 18px 32px; background-color: #f9fafb; border-top: 1px solid #e5e7eb; border-radius: 0 0 11px 11px; color: #6b7280; font-size: 12px; line-height: 1.6;">
                            @yield('footer')

                            <p style="margin: 0;">This is an automated message. Please do not reply.</p>
                            <p style="margin: 6px 0 0;">
                                Sent by {{ $siteName ?? 'Wbeams-SJC' }}
                                @if (! empty($siteEmail ?? null)) &middot; {{ $siteEmail }}@endif
                                @if (! empty($siteContactNumber ?? null)) &middot; {{ $siteContactNumber }}@endif
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
