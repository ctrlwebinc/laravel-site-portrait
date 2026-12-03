<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Errors;

use Ctrlweb\SitePortrait\Models\Pairing;
use Illuminate\Support\Facades\Artisan;

/**
 * Sharing of the error counters decided on the administration page: the
 * active pairing has errors_enabled_at. Same rule as the WordPress plugin:
 * the authorization belongs to the pairing and disappears with it.
 *
 * Read when every process boots, so the result is kept in the cache of the
 * counters (one cache read per boot; the database only after a change or a
 * cache clear). Any failure (table not migrated yet, database down) means
 * "not shared", and is not cached.
 */
class ErrorsAuthorization
{
    public const CACHE_KEY = 'site-portrait:errors:authorized';

    /**
     * Origin of the service allowed from the administration page, if any.
     *
     * @return list<string>
     */
    public static function origins(): array
    {
        try {
            $cache = app(ErrorStore::class)->repository();
            $cached = $cache->get(self::CACHE_KEY);
            if (is_array($cached)) {
                return array_values(array_filter($cached, 'is_string'));
            }

            $origins = self::fromDatabase();
            $cache->forever(self::CACHE_KEY, $origins);

            return $origins;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return list<string>
     */
    protected static function fromDatabase(): array
    {
        $pairing = Pairing::query()->active()->whereNotNull('errors_enabled_at')->latest('id')->first();
        $origin = ErrorsExtension::serviceOrigin($pairing);

        return $origin !== null ? [$origin] : [];
    }

    /**
     * After a change of the authorization. When counting starts, the counters
     * start from zero (collecting since now) and the queue workers restart
     * after their current job, so that they count too: they only hook into
     * the logger when they boot.
     */
    public static function changed(bool $started): void
    {
        try {
            app(ErrorStore::class)->repository()->forget(self::CACHE_KEY);
        } catch (\Throwable) {
            // The cache is unavailable: nothing was cached either.
        }

        if (! $started) {
            return;
        }

        try {
            app(ErrorStore::class)->reset();
        } catch (\Throwable) {
            // Counters in a cache that is down: nothing to reset.
        }

        try {
            Artisan::call('queue:restart');
        } catch (\Throwable) {
            // No queue configured, or a cache that cannot store the signal.
        }
    }
}
