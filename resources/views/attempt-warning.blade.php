{{--
    free-email-authentication: "next attempt will be blocked" popup.

    Added before </body> automatically (config free-email-auth.warning.inject).
    To place it yourself, set FREE_EMAIL_AUTH_WARNING_INJECT=false and put
    @include('free-email-auth::attempt-warning') in your login layout.

    It opens:
    - on page load, when the session holds the warning (Blade, laravel/ui, Fortify);
    - on the "free-email-auth-warning" window event (Livewire);
    - on Inertia's error / navigate events (Vue, React, Svelte).
    Styles are self-contained, so it does not need Tailwind or any CSS file.
--}}
@php
    $feaMessage = $message ?? session(\Dong\FreeEmailAuth\Listeners\LimitLoginAttempts::SESSION_KEY);
    $feaNonce = class_exists(\Illuminate\Support\Facades\Vite::class) ? \Illuminate\Support\Facades\Vite::cspNonce() : null;
@endphp
<div id="fea-warning" class="fea-warning" role="alertdialog" aria-modal="true" aria-labelledby="fea-warning-title" aria-describedby="fea-warning-text" hidden>
    <div class="fea-warning__box">
        <div class="fea-warning__icon" aria-hidden="true">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" width="28" height="28"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg>
        </div>
        <h2 id="fea-warning-title" class="fea-warning__title">{{ __('free-email-auth::messages.warning_title') }}</h2>
        <p id="fea-warning-text" class="fea-warning__text">{{ $feaMessage }}</p>
        <button type="button" class="fea-warning__button" data-fea-close>{{ __('free-email-auth::messages.warning_ok') }}</button>
    </div>
</div>
<style @if($feaNonce) nonce="{{ $feaNonce }}" @endif>
    .fea-warning{position:fixed;inset:0;z-index:2147483000;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(15,23,42,.6);font-family:ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif}
    .fea-warning[hidden]{display:none}
    .fea-warning__box{box-sizing:border-box;width:100%;max-width:420px;border-radius:16px;background:#fff;color:#0f172a;padding:28px 24px 24px;text-align:center;box-shadow:0 20px 50px rgba(0,0,0,.3)}
    .fea-warning__icon{display:flex;align-items:center;justify-content:center;width:56px;height:56px;margin:0 auto 14px;border-radius:9999px;background:#fef3c7;color:#b45309}
    .fea-warning__title{margin:0 0 8px;font-size:20px;line-height:1.3;font-weight:700;color:#b45309}
    .fea-warning__text{margin:0 0 22px;font-size:15px;line-height:1.55;color:#334155}
    .fea-warning__button{display:block;width:100%;min-height:44px;border:0;border-radius:12px;background:#b45309;color:#fff;font-size:15px;font-weight:600;cursor:pointer}
    .fea-warning__button:hover{background:#92400e}
    .fea-warning__button:focus-visible{outline:3px solid #fcd34d;outline-offset:2px}
</style>
<script @if($feaNonce) nonce="{{ $feaNonce }}" @endif>
(function () {
    var el = document.getElementById('fea-warning');
    if (!el || el.getAttribute('data-ready')) return;
    el.setAttribute('data-ready', '1');
    var text = document.getElementById('fea-warning-text');
    var button = el.querySelector('[data-fea-close]');

    function show(message) {
        if (!message) return;
        text.textContent = message;
        el.hidden = false;
        button.focus();
    }
    function hide() { el.hidden = true; }

    button.addEventListener('click', hide);
    el.addEventListener('click', function (e) { if (e.target === el) hide(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !el.hidden) hide(); });

    // Livewire: $component->dispatch('free-email-auth-warning', message: '...')
    window.addEventListener('free-email-auth-warning', function (e) {
        var d = e.detail || {};
        if (Array.isArray(d)) d = d[0] || {};
        show(typeof d === 'string' ? d : d.message);
    });

    // Inertia: the warning comes back with the validation errors.
    document.addEventListener('inertia:error', function (e) {
        var errors = (e.detail && e.detail.errors) || {};
        show(errors.free_email_auth_warning);
    });
    ['inertia:navigate', 'inertia:success'].forEach(function (name) {
        document.addEventListener(name, function (e) {
            var props = e.detail && e.detail.page && e.detail.page.props;
            show(props && props.errors && props.errors.free_email_auth_warning);
        });
    });

    show(text.textContent.trim());
})();
</script>
