<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Tests\Feature;

use Ctrlweb\SitePortrait\Errors\DeprecationTap;
use Ctrlweb\SitePortrait\Errors\ErrorsAuthorization;
use Ctrlweb\SitePortrait\Errors\ErrorsExtension;
use Ctrlweb\SitePortrait\Errors\ErrorStore;
use Ctrlweb\SitePortrait\Errors\ErrorTracker;
use Ctrlweb\SitePortrait\Tests\Concerns\ActsAsService;
use Ctrlweb\SitePortrait\Tests\TestCase;
use Illuminate\Cache\ArrayStore;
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
        $this->assertNull($this->app->make(ErrorStore::class)->since());
        // Only the (empty) authorization of the administration page, cached once.
        $this->assertSame([ErrorsAuthorization::CACHE_KEY], $this->errorKeys(), 'no counter written to the cache');
        $this->assertSame([], Cache::get(ErrorsAuthorization::CACHE_KEY));

        $this->assertSame(['version' => 1, 'enabled' => false], $this->app->make(ErrorsExtension::class)->build($this->createPairing()));
    }

    /** @return list<string> keys of the error counters in the array cache store */
    protected function errorKeys(): array
    {
        $store = Cache::getStore();
        $this->assertInstanceOf(ArrayStore::class, $store);
        $storage = (new \ReflectionProperty(ArrayStore::class, 'storage'))->getValue($store);

        return array_values(array_filter(array_keys($storage), fn (string $key) => str_starts_with($key, ErrorStore::PREFIX)));
    }
}
