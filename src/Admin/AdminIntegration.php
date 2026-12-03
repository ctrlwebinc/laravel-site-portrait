<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Admin;

use Illuminate\Http\Request;

/**
 * A back office whose users may open the administration page (Filament,
 * Nova…).
 */
interface AdminIntegration
{
    /**
     * Null when this back office is not installed or not set up for Site
     * Portrait; otherwise whether the current user may open the page.
     */
    public function decide(Request $request): ?AdminDecision;
}
