<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('free-email-auth::messages.alert_heading') }}</title>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:16px;border:1px solid #e2e8f0;">
                <tr>
                    <td style="padding:28px 28px 8px 28px;">
                        <p style="margin:0 0 12px 0;font-size:13px;font-weight:600;color:#64748b;">{{ $appName }}@if($appUrl) · {{ $appUrl }}@endif</p>
                        <h1 style="margin:0 0 10px 0;font-size:21px;color:#b91c1c;">{{ __('free-email-auth::messages.alert_heading') }}</h1>
                        <p style="margin:0;font-size:15px;line-height:1.6;color:#334155;">
                            {{ $blockType === 'ip'
                                ? __('free-email-auth::messages.alert_intro_ip', ['app' => $appName, 'minutes' => $blockMinutes])
                                : __('free-email-auth::messages.alert_intro', ['app' => $appName, 'minutes' => $blockMinutes]) }}
                        </p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:16px 28px 8px 28px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;color:#0f172a;border-collapse:collapse;">
                            @foreach ([
                                __('free-email-auth::messages.alert_email') => $attemptedEmail,
                                __('free-email-auth::messages.alert_ip') => $ipAddress,
                                __('free-email-auth::messages.alert_time') => $occurredAt.' ('.$occurredAtUtc.')',
                                __('free-email-auth::messages.alert_device') => $device,
                                __('free-email-auth::messages.alert_attempts') => $attempts,
                                __('free-email-auth::messages.alert_limiter') => $limiterName,
                            ] as $label => $value)
                                <tr>
                                    <td style="padding:8px 12px 8px 0;border-bottom:1px solid #f1f5f9;color:#64748b;width:38%;vertical-align:top;">{{ $label }}</td>
                                    <td style="padding:8px 0;border-bottom:1px solid #f1f5f9;word-break:break-all;">{{ $value }}</td>
                                </tr>
                            @endforeach
                            <tr>
                                <td style="padding:8px 12px 8px 0;color:#64748b;vertical-align:top;">{{ __('free-email-auth::messages.alert_user_agent') }}</td>
                                <td style="padding:8px 0;font-size:12px;color:#475569;word-break:break-all;">{{ $userAgent ?: '-' }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td style="padding:12px 28px 28px 28px;">
                        <p style="margin:0;padding:12px 14px;border-radius:10px;background:#f8fafc;font-size:12px;line-height:1.5;color:#475569;">{{ __('free-email-auth::messages.alert_footer') }}</p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
