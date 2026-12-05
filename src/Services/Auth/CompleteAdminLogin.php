<?php

namespace Pcteckserv\CmsCore\Services\Auth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Pcteckserv\CmsCore\ActivityLog\Contracts\ActivityLoggerContract;

class CompleteAdminLogin
{
    public function handle(Request $request, Model $user, bool $remember): RedirectResponse
    {
        Auth::guard('web')->login($user, $remember);
        $request->session()->forget(PendingTwoFactorLogin::KEY);
        $request->session()->regenerate();

        if (method_exists($user, 'cmsState')) {
            $user->cmsState()->updateOrCreate([], [
                'state' => method_exists($user, 'cmsAccessState') ? $user->cmsAccessState() : 'active',
                'last_login_at' => now(),
            ]);
        }

        app(ActivityLoggerContract::class)->log(
            action: 'auth.login',
            category: 'authentication',
            description: 'Utilizador iniciou sessão.',
            subject: $user,
            user: $user
        );

        return redirect()->to($this->destination($request, $request->session()->pull('url.intended')));
    }

    private function destination(Request $request, mixed $intended): string
    {
        $fallback = route('admin.dashboard');
        if (! is_string($intended) || $intended === '' || str_contains($intended, chr(92)) || preg_match('/[\\x00-\\x20\\x7f]/', $intended)) {
            return $fallback;
        }
        $parts = parse_url($intended);
        $origin = parse_url($fallback);
        if ($parts === false || isset($parts['user']) || isset($parts['pass'])
            || str_starts_with($intended, '//')
            || (isset($parts['scheme']) && ($parts['scheme'] !== $origin['scheme'] || ($parts['host'] ?? '') !== $origin['host'] || ($parts['port'] ?? null) !== ($origin['port'] ?? null)))) {
            return $fallback;
        }
        $path = rawurldecode($parts['path'] ?? '');
        if (! str_starts_with($path, '/') || str_contains($path, chr(92)) || preg_match('~[\\x00-\\x20\\x7f%]|/(?:assets?)(?:/|$)|\\.(?:js|css|map|json|xml|svg|png|jpe?g|webp|gif|ico|woff2?|ttf|pdf|zip|csv|xlsx?)(?:/|$)~i', $path)) {
            return $fallback;
        }
        try {
            $route = app('router')->getRoutes()->match(Request::create($intended, 'GET', server: $request->server->all()));
        } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException|\Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException) {
            return $fallback;
        }
        $name = $route->getName() ?? '';
        if (! str_starts_with($name, 'admin.') || preg_match('/(?:^|\.)(?:assets?|download|export|search|counts)(?:\.|$)/i', $name)
            || in_array($route->getActionMethod(), ['css', 'js', 'image', 'thumbnail', 'download', 'export', 'search', 'counts'], true)) {
            return $fallback;
        }
        return $intended;
    }
}
