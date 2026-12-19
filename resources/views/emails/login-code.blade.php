<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ __('free-email-auth::messages.mail_heading') }}</title>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border-radius:16px;border:1px solid #e2e8f0;">
                <tr>
                    <td style="padding:32px 28px 8px 28px;">
                        <p style="margin:0 0 16px 0;font-size:13px;font-weight:600;color:#64748b;letter-spacing:.03em;">{{ $appName }}</p>
                        <h1 style="margin:0 0 12px 0;font-size:22px;line-height:1.3;">{{ __('free-email-auth::messages.mail_heading') }}</h1>
                        <p style="margin:0 0 24px 0;font-size:15px;line-height:1.6;color:#334155;">{{ __('free-email-auth::messages.mail_intro', ['app' => $appName]) }}</p>
                    </td>
                </tr>
                <tr>
                    <td align="center" style="padding:0 28px;">
                        <div style="display:inline-block;padding:16px 24px;border-radius:12px;background:#eef2ff;font-family:'SFMono-Regular',Menlo,Consolas,monospace;font-size:34px;font-weight:700;letter-spacing:10px;color:#3730a3;">{{ $code }}</div>
                        <p style="margin:12px 0 0 0;font-size:13px;color:#64748b;">{{ __('free-email-auth::messages.mail_expires', ['minutes' => $expiresMinutes]) }}</p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:28px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-top:1px solid #e2e8f0;padding-top:16px;font-size:14px;color:#334155;">
                            <tr><td colspan="2" style="padding:12px 0 6px 0;font-weight:600;">{{ __('free-email-auth::messages.mail_details') }}</td></tr>
                            <tr><td style="padding:4px 0;color:#64748b;width:40%;">{{ __('free-email-auth::messages.mail_ip') }}</td><td style="padding:4px 0;">{{ $ipAddress }}</td></tr>
                            <tr><td style="padding:4px 0;color:#64748b;">{{ __('free-email-auth::messages.mail_device') }}</td><td style="padding:4px 0;">{{ $device }}</td></tr>
                        </table>
                        <p style="margin:20px 0 0 0;padding:12px 14px;border-radius:10px;background:#fef2f2;font-size:13px;line-height:1.5;color:#991b1b;">{{ __('free-email-auth::messages.mail_not_you') }}</p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
