<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('free-email-auth::messages.page_title') }} · {{ config('app.name') }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
<main class="flex min-h-screen items-center justify-center px-4 py-10">
    <div class="w-full max-w-md">
        <p class="mb-6 text-center text-sm font-semibold tracking-wide text-slate-500">{{ config('app.name') }}</p>

        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <div class="mx-auto mb-5 flex h-12 w-12 items-center justify-center rounded-full bg-indigo-50 text-indigo-600" aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="h-6 w-6"><path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75" /></svg>
            </div>

            <h1 class="text-center text-xl font-semibold">{{ __('free-email-auth::messages.heading') }}</h1>
            <p class="mt-2 text-center text-sm text-slate-600">
                {{ __('free-email-auth::messages.intro', ['length' => $codeLength, 'email' => $maskedEmail]) }}
                {{ __('free-email-auth::messages.expires_note', ['minutes' => $expiresMinutes]) }}
            </p>

            @if (session('free_email_auth_status'))
                <div class="mt-5 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
                    {{ session('free_email_auth_status') }}
                </div>
            @endif

            <form method="POST" action="{{ route('free-email-auth.verify') }}" class="mt-6" novalidate>
                @csrf
                <label for="code" class="block text-sm font-medium text-slate-700">{{ __('free-email-auth::messages.code_label') }}</label>
                <input id="code" name="code" type="text"
                       inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]*"
                       maxlength="{{ $codeLength + 2 }}" required autofocus
                       placeholder="{{ str_repeat('•', $codeLength) }}"
                       aria-describedby="code-error"
                       class="mt-2 block w-full rounded-xl border px-4 py-3 text-center font-mono text-2xl tracking-[0.5em] outline-none transition focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100 {{ $errors->has('code') ? 'border-red-400' : 'border-slate-300' }}">

                @error('code')
                    <p id="code-error" class="mt-2 text-sm text-red-600" role="alert">{{ $message }}</p>
                @enderror

                <button type="submit"
                        class="mt-5 w-full rounded-xl bg-indigo-600 px-4 py-3 text-base font-semibold text-white transition hover:bg-indigo-700 focus:outline-none focus:ring-4 focus:ring-indigo-200">
                    {{ __('free-email-auth::messages.verify_button') }}
                </button>
            </form>

            <form method="POST" action="{{ route('free-email-auth.resend') }}" class="mt-4 text-center">
                @csrf
                <button type="submit" id="resend"
                        data-wait="{{ $resendWait }}"
                        data-label="{{ __('free-email-auth::messages.resend_button') }}"
                        data-wait-label="{{ __('free-email-auth::messages.resend_in', ['seconds' => '__S__']) }}"
                        @disabled($resendWait > 0)
                        class="text-sm font-medium text-indigo-600 hover:text-indigo-800 disabled:cursor-not-allowed disabled:text-slate-400">
                    {{ $resendWait > 0 ? __('free-email-auth::messages.resend_in', ['seconds' => $resendWait]) : __('free-email-auth::messages.resend_button') }}
                </button>
            </form>

            <p class="mt-6 text-center text-xs text-slate-500">{{ __('free-email-auth::messages.help') }}</p>
        </div>

        <form method="POST" action="{{ $cancelUrl }}" class="mt-6 text-center">
            @csrf
            <button type="submit" class="text-sm text-slate-500 underline-offset-4 hover:text-slate-700 hover:underline">
                {{ __('free-email-auth::messages.cancel') }}
            </button>
        </form>
    </div>
</main>

<script>
    (function () {
        var input = document.getElementById('code');
        input.addEventListener('input', function () {
            this.value = this.value.replace(/\D/g, '').slice(0, {{ $codeLength }});
        });

        var btn = document.getElementById('resend');
        var wait = parseInt(btn.dataset.wait, 10) || 0;
        if (wait <= 0) return;
        var timer = setInterval(function () {
            wait -= 1;
            if (wait <= 0) {
                clearInterval(timer);
                btn.disabled = false;
                btn.textContent = btn.dataset.label;
            } else {
                btn.textContent = btn.dataset.waitLabel.replace('__S__', wait);
            }
        }, 1000);
    })();
</script>
</body>
</html>
