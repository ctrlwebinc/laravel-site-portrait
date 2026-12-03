<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Admin;

use Ctrlweb\SitePortrait\Filament\SitePortraitPlugin;
use Filament\Facades\Filament;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Request;

/**
 * Users of a Filament panel that has the Site Portrait plugin.
 */
class FilamentAccess implements AdminIntegration
{
    public function decide(Request $request): ?AdminDecision
    {
        if (! class_exists(Filament::class)) {
            return null;
        }

        $found = false;
        $loginUrl = null;
        foreach (Filament::getPanels() as $panel) {
            if (! $panel->hasPlugin(SitePortraitPlugin::ID)) {
                continue;
            }
            $plugin = $panel->getPlugin(SitePortraitPlugin::ID);
            if (! $plugin instanceof SitePortraitPlugin) {
                continue;
            }
            $found = true;

            $user = $panel->auth()->user();
            if ($user === null) {
                $loginUrl ??= $panel->getLoginUrl();

                continue;
            }
            if ($plugin->allows($user, $panel)) {
                $brand = $panel->getBrandName();
                $brand = $brand instanceof Htmlable ? $brand->toHtml() : $brand;

                return AdminDecision::allow($user, $panel->getUrl(), trim(strip_tags($brand)) ?: null);
            }
        }

        if (! $found) {
            return null;
        }

        return $loginUrl !== null ? AdminDecision::guest($loginUrl) : AdminDecision::deny();
    }
}
