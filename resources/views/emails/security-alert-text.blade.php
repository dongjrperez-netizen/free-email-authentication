{!! __('free-email-auth::messages.alert_heading') !!} - {!! $appName !!}

{!! $blockType === 'ip'
    ? __('free-email-auth::messages.alert_intro_ip', ['app' => $appName, 'minutes' => $blockMinutes])
    : __('free-email-auth::messages.alert_intro', ['app' => $appName, 'minutes' => $blockMinutes]) !!}

{!! __('free-email-auth::messages.alert_email') !!}: {!! $attemptedEmail !!}
{!! __('free-email-auth::messages.alert_ip') !!}: {!! $ipAddress !!}
{!! __('free-email-auth::messages.alert_time') !!}: {!! $occurredAt !!} ({!! $occurredAtUtc !!})
{!! __('free-email-auth::messages.alert_device') !!}: {!! $device !!}
{!! __('free-email-auth::messages.alert_user_agent') !!}: {!! $userAgent ?: '-' !!}
{!! __('free-email-auth::messages.alert_attempts') !!}: {!! $attempts !!}
{!! __('free-email-auth::messages.alert_limiter') !!}: {!! $limiterName !!}

{!! __('free-email-auth::messages.alert_footer') !!}
