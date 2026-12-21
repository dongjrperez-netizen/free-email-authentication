<?php

namespace Dong\FreeEmailAuth\Http\Middleware;

use Closure;
use Dong\FreeEmailAuth\Listeners\LimitLoginAttempts;
use Illuminate\Http\Request;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Added to the "web" middleware group automatically. Puts the "next attempt
 * will be blocked" popup on the page, so no login view has to change.
 *
 * - Normal pages: the popup is added before </body> of the page shown after
 *   the failed login (the warning is in the session for that one request).
 *   It is also added, closed, to login pages and to Livewire and Inertia
 *   pages, where the failed login does not reload the page.
 * - Inertia: the warning is added to the validation errors as
 *   "free_email_auth_warning", which the popup listens for.
 */
class ShowAttemptWarning
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! config('free-email-auth.enabled', true)
            || ! config('free-email-auth.warning.enabled', true)
            || ! $request->hasSession()) {
            return $response;
        }

        $message = $request->session()->get(LimitLoginAttempts::SESSION_KEY);

        if ($message && $request->header('X-Inertia') && $response instanceof RedirectResponse) {
            $this->addToInertiaErrors($request, (string) $message);

            return $response;
        }

        if (config('free-email-auth.warning.inject', true) && $this->isFullHtmlPage($request, $response)) {
            $this->inject($request, $response, $message ? (string) $message : null);
        }

        return $response;
    }

    protected function addToInertiaErrors(Request $request, string $message): void
    {
        $errors = $request->session()->get('errors');
        $errors = $errors instanceof ViewErrorBag ? $errors : new ViewErrorBag();

        $bag = $errors->getBag('default');
        $bag = $bag instanceof MessageBag ? $bag : new MessageBag();

        if (! $bag->has('free_email_auth_warning')) {
            $bag->add('free_email_auth_warning', $message);
        }

        $request->session()->flash('errors', $errors->put('default', $bag));

        // Shown through the Inertia error event instead.
        $request->session()->forget(LimitLoginAttempts::SESSION_KEY);
    }

    protected function isFullHtmlPage(Request $request, Response $response): bool
    {
        if ($response instanceof RedirectResponse
            || $response instanceof StreamedResponse
            || $response instanceof BinaryFileResponse
            || $response->getStatusCode() !== 200
            || $request->header('X-Inertia')
            || $request->header('X-Livewire')
            || ! $request->isMethod('GET')) {
            return false;
        }

        $type = (string) $response->headers->get('Content-Type', '');

        return $type === '' || str_contains($type, 'text/html');
    }

    protected function inject(Request $request, Response $response, ?string $message): void
    {
        $content = (string) $response->getContent();
        $position = strripos($content, '</body>');

        if ($position === false || str_contains($content, 'id="fea-warning"')) {
            return;
        }

        // Without a warning to show, only add the (closed) popup where a
        // failed login can happen without a page reload.
        if ($message === null && ! $this->isLoginPage($request)
            && ! str_contains($content, 'data-page=')
            && ! str_contains($content, 'livewire')) {
            return;
        }

        $html = view('free-email-auth::attempt-warning', ['message' => $message])->render();

        $response->setContent(substr($content, 0, $position).$html.substr($content, $position));
    }

    protected function isLoginPage(Request $request): bool
    {
        $route = $request->route();
        $name = $route && method_exists($route, 'getName') ? (string) $route->getName() : '';
        $login = (string) config('free-email-auth.login_route', 'login');

        if ($name !== '' && ($name === $login || str_ends_with($name, '.login'))) {
            return true;
        }

        return in_array(trim($request->path(), '/'), ['login', 'auth/login', 'signin', 'sign-in', 'admin/login'], true);
    }
}
