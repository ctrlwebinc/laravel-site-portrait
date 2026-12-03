<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Nova\Nova;

/**
 * Nova users: the guard of Nova (nova.guard) and Nova's own authorization
 * (the viewNova gate, or the local environment).
 */
class NovaAccess implements AdminIntegration
{
    public function decide(Request $request): ?AdminDecision
    {
        if (! class_exists(Nova::class)) {
            return null;
        }

        $guard = config('nova.guard');
        $user = Auth::guard(is_string($guard) && $guard !== '' ? $guard : null)->user();
        $home = url()->to(Nova::path());
        if ($user === null) {
            return AdminDecision::guest(rtrim($home, '/').'/login');
        }

        $novaRequest = clone $request;
        $novaRequest->setUserResolver(fn () => $user);

        return Nova::check($novaRequest)
            ? AdminDecision::allow($user, $home, 'Nova')
            : AdminDecision::deny();
    }
}
