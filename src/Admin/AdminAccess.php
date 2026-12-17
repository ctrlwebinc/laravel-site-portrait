<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * Who may open the administration page:
 *
 * 1. when the application defines the "manageSitePortrait" ability, it alone
 *    decides (user of the guard site-portrait.admin.guard);
 * 2. otherwise the back offices set up for Site Portrait: a user of a
 *    Filament panel that has the plugin (and may access the panel), a Nova
 *    user (Nova's own authorization);
 * 3. otherwise nobody.
 *
 * Connecting also requires approving on the service with an account of the
 * service: the page alone never connects the application.
 */
class AdminAccess
{
    public const ABILITY = 'manageSitePortrait';

    public const ROUTE = 'site-portrait.admin.show';

    /** @var list<AdminIntegration> */
    protected array $integrations;

    public function __construct()
    {
        $this->integrations = [new FilamentAccess, new NovaAccess];
    }

    /**
     * Whether the page exists: not with site-portrait.enabled or
     * site-portrait.admin.enabled off. Menus must not link to it otherwise.
     */
    public static function pageExists(): bool
    {
        return Route::has(self::ROUTE);
    }

    /** Adds a back office (checked before the built-in ones). */
    public function integrate(AdminIntegration $integration): static
    {
        array_unshift($this->integrations, $integration);

        return $this;
    }

    public function check(Request $request): AdminDecision
    {
        if (Gate::has(self::ABILITY)) {
            $guard = config('site-portrait.admin.guard');
            $user = Auth::guard(is_string($guard) && $guard !== '' ? $guard : null)->user();
            if ($user === null) {
                return AdminDecision::guest(Route::has('login') ? route('login') : null);
            }

            return Gate::forUser($user)->allows(self::ABILITY) ? AdminDecision::allow($user) : AdminDecision::deny();
        }

        $loginUrl = null;
        foreach ($this->integrations as $integration) {
            try {
                $decision = $integration->decide($request);
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            if ($decision === null) {
                continue;
            }
            if ($decision->allowed) {
                return $decision;
            }
            $loginUrl ??= $decision->loginUrl;
        }

        return $loginUrl !== null ? AdminDecision::guest($loginUrl) : AdminDecision::deny();
    }
}
