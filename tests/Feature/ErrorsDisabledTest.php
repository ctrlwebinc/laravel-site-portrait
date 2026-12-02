<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Tests\Feature;

use Ctrlweb\SitePortrait\Errors\DeprecationTap;
use Ctrlweb\SitePortrait\Errors\ErrorsExtension;
use Ctrlweb\SitePortrait\Errors\ErrorStore;
use Ctrlweb\SitePortrait\Errors\ErrorTracker;
use Ctrlweb\SitePortrait\Tests\Concerns\ActsAsService;
use Ctrlweb\SitePortrait\Tests\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * SITE_PORTRAIT_ERROR_SERVICES empty (the default): nothing is counted.
 */
class ErrorsDisabledTest extends TestCase
{
    use ActsAsService;

    public function test_nothing_is_counted_nor_hooked_without_allowed_service(): void
    {
        $this->setUpService();

        Log::error('Something broke');
        report(new \RuntimeException('Something else broke'));
        Log::channel('deprecations')->warning('Old API in '.__FILE__.' on line 3');

        $this->assertFalse($this->app->resolved(ErrorTracker::class), 'no listener: the tracker is never created');
        $this->assertNotContains(DeprecationTap::class, (array) config('logging.channels.deprecations.tap'));
        $this->assertNull(Cache::get(ErrorStore::PREFIX.'since'));

        $this->assertSame(['version' => 1, 'enabled' => false], $this->app->make(ErrorsExtension::class)->build($this->createPairing()));
    }
}
