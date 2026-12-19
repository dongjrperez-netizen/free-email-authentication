{!! __('free-email-auth::messages.mail_heading') !!}

{!! __('free-email-auth::messages.mail_intro', ['app' => $appName]) !!}

{!! $code !!}

{!! __('free-email-auth::messages.mail_expires', ['minutes' => $expiresMinutes]) !!}

{!! __('free-email-auth::messages.mail_ip') !!}: {!! $ipAddress !!}
{!! __('free-email-auth::messages.mail_device') !!}: {!! $device !!}

{!! __('free-email-auth::messages.mail_not_you') !!}
