<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Nova;

use Ctrlweb\SitePortrait\Admin\AdminAccess;
use Illuminate\Http\Request;
use Laravel\Nova\Menu\MenuItem;
use Laravel\Nova\Menu\MenuSection;
use Laravel\Nova\Tool;

/**
 * Nova (4 and 5): adds "Site Portrait" to the main menu. In the tools() of
 * the NovaServiceProvider:
 *
 *     new \Ctrlweb\SitePortrait\Nova\SitePortraitTool,
 *
 * The administration page is open to the users Nova lets in (the viewNova
 * gate). Only loaded when the application registers it: Nova is not a
 * dependency of this package.
 */
class SitePortraitTool extends Tool
{
    /**
     * @return MenuSection
     */
    public function menu(Request $request)
    {
        // Without the page (disabled), an empty section that Nova hides.
        $exists = AdminAccess::pageExists();

        return MenuSection::make((string) __('site-portrait::admin.menu'), $exists ? [
            MenuItem::externalLink((string) __('site-portrait::admin.menu_item'), route(AdminAccess::ROUTE)),
        ] : [], 'server')->collapsable()->canSee(fn (): bool => $exists);
    }
}
