<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Tests\Feature;

use Carbon\Carbon as CarbonCarbon;
use Composer\InstalledVersions;
use Ctrlweb\SitePortrait\Errors\ErrorLocator;
use Ctrlweb\SitePortrait\Errors\ErrorsExtension;
use Ctrlweb\SitePortrait\Errors\ErrorStore;
use Ctrlweb\SitePortrait\Errors\ErrorTracker;
use Ctrlweb\SitePortrait\Models\Pairing;
use Ctrlweb\SitePortrait\Tests\Concerns\ActsAsService;
use Ctrlweb\SitePortrait\Tests\TestCase;
use Illuminate\Contracts\Cache\Store;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use Orchestra\Testbench\Bootstrap\HandleExceptions;

class ErrorsTest extends TestCase
{
    use ActsAsService;

    private const ROOT = __DIR__.'/../..';

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        // Counting only runs when at least one service is allowed at boot.
        $app['config']->set('site-portrait.errors.services', ['https://service.example']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpService();

        // The project root is the package itself (Testbench's skeleton lives in vendor/).
        $this->app->instance(ErrorLocator::class, new ErrorLocator(self::ROOT));
        $this->app->forgetInstance(ErrorTracker::class);
        Carbon::setTestNow('2026-12-04 13:12:05 UTC');
        $this->bootedAt('2026-12-04 13:12:05');
    }

    /** Simulates the boot of a process with the current configuration. */
    private function bootedAt(string $time): void
    {
        $this->app->make(ErrorStore::class)->bootedAt = Carbon::parse($time, 'UTC')->getTimestamp();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function tracker(): ErrorTracker
    {
        return $this->app->make(ErrorTracker::class);
    }

    /**
     * @return array<string, mixed>
     */
    private function day(string $date = '2026-12-04'): array
    {
        $this->tracker()->flush();

        return $this->app->make(ErrorStore::class)->day($date);
    }

    /**
     * @return array<string, mixed>
     */
    private function extension(): array
    {
        $this->tracker()->flush();

        $pairing = Pairing::query()->active()->first() ?? $this->createPairing();

        return json_decode((string) json_encode($this->app->make(ErrorsExtension::class)->build($pairing)), true);
    }

    private function allow(string ...$origins): void
    {
        config(['site-portrait.errors.services' => $origins]);
    }

    public function test_reported_exception_is_counted_with_its_location(): void
    {
        foreach ([123, 456] as $id) {
            $line = __LINE__ + 1;
            report(new \RuntimeException("Order {$id} not found"));
        }

        $day = $this->day();
        $this->assertSame(['warning' => 0, 'error' => 2, 'critical' => 0, 'alert' => 0, 'emergency' => 0], $day['totals']);
        $this->assertSame(1, $day['groups_count'], 'messages that only differ by a number share a group');

        $group = $day['groups'][0];
        $this->assertSame(['id', 'level', 'type', 'code', 'file', 'line', 'message_hash', 'component', 'count', 'first_at', 'last_at'], array_keys($group));
        $this->assertSame('error', $group['level']);
        $this->assertSame(\RuntimeException::class, $group['type']);
        $this->assertNull($group['code']);
        $this->assertSame('tests/Feature/ErrorsTest.php', $group['file']);
        $this->assertSame($line, $group['line']);
        $this->assertNull($group['component']);
        $this->assertSame(2, $group['count']);
        $this->assertSame('2026-12-04T13:12:05Z', $group['first_at']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $group['id']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $group['message_hash']);
    }

    public function test_log_without_exception_and_ignored_levels(): void
    {
        Log::error('Payment 42 failed');
        Log::warning('Slow payment');
        Log::info('Payment received');
        Log::notice('Payment received');
        Log::debug('Payment received');

        $day = $this->day();
        $this->assertSame(1, $day['totals']['error']);
        $this->assertSame(1, $day['totals']['warning']);
        $this->assertSame(2, $day['groups_count']);
        foreach ($day['groups'] as $group) {
            $this->assertNull($group['type']);
            $this->assertNull($group['file']);
            $this->assertNull($group['line']);
            $this->assertNull($group['component']);
        }
    }

    public function test_group_id_is_stable_and_depends_on_the_normalised_message(): void
    {
        $tracker = $this->tracker();
        $this->assertSame($tracker->messageHash('Order 123 not found'), $tracker->messageHash('Order 456 not found'));
        $this->assertSame($tracker->messageHash('User "bob" at bob@example.com, id 0b1e6f9c-2f4c-4a63-9a3b-1c2d3e4f5a6b'), $tracker->messageHash("User 'alice' at alice@example.org, id 9e0f6c1a-0000-4000-8000-000000000000"));
        $this->assertNotSame($tracker->messageHash('Order not found'), $tracker->messageHash('Invoice not found'));
        $this->assertSame('Order {n} at {hex} for {str}', ErrorTracker::normalize('Order 12.50 at 0xdeadbeef for "bob"'));

        Log::error('Order 1 failed');
        $id = $this->day()['groups'][0]['id'];

        Carbon::setTestNow('2026-12-05 08:00:00 UTC');
        Log::error('Order 2 failed');
        $this->assertSame($id, $this->day('2026-12-05')['groups'][0]['id'], 'same id the next day');
    }

    public function test_query_exception_code_is_the_sqlstate(): void
    {
        try {
            DB::select('select * from missing_table');
        } catch (QueryException $e) {
            report($e);
        }

        $group = $this->day()['groups'][0];
        $this->assertSame(QueryException::class, $group['type']);
        $this->assertSame('HY000', $group['code']);
    }

    public function test_location_outside_vendor_and_package_attribution(): void
    {
        $locator = new ErrorLocator(self::ROOT);
        $carbonFile = (string) (new \ReflectionClass(CarbonCarbon::class))->getFileName();
        $app = realpath(__FILE__);

        // Thrown in a package, called from the application: the application frame.
        $e = $this->exceptionAt($carbonFile, 10, [['file' => $carbonFile, 'line' => 20], ['file' => $app, 'line' => 30]]);
        $this->assertSame(['file' => 'tests/Feature/ErrorsTest.php', 'line' => 30, 'component' => null], $locator->locateException($e));

        // Every frame in vendor/: attached to the package that threw it.
        $e = $this->exceptionAt($carbonFile, 10, [['file' => $carbonFile, 'line' => 20], ['line' => 5]]);
        $this->assertSame([
            'file' => null,
            'line' => null,
            'component' => ['type' => 'package', 'slug' => 'nesbot/carbon', 'version' => InstalledVersions::getPrettyVersion('nesbot/carbon')],
        ], $locator->locateException($e));

        // Thrown in the application.
        $e = $this->exceptionAt((string) $app, 7, [['file' => $carbonFile, 'line' => 20]]);
        $this->assertSame(['file' => 'tests/Feature/ErrorsTest.php', 'line' => 7, 'component' => null], $locator->locateException($e));

        // Outside the project: no path at all.
        $e = $this->exceptionAt('/somewhere/else.php', 7, []);
        $this->assertSame(['file' => null, 'line' => null, 'component' => null], $locator->locateException($e));

        $this->assertNull($locator->code(new \RuntimeException('x', 0)));
        $this->assertSame('42', $locator->code(new \RuntimeException('x', 42)));
    }

    public function test_group_limit(): void
    {
        for ($i = 0; $i < 205; $i++) {
            // Distinct messages that the normalisation keeps apart.
            Log::error('Failure '.strtr((string) $i, '0123456789', 'abcdefghij'));
        }
        Log::error('Failure cae'); // An extra occurrence of a group beyond the limit (204).

        $day = $this->day();
        $this->assertSame(206, $day['totals']['error'], 'totals keep counting');
        $this->assertSame(205, $day['groups_count']);
        $this->assertCount(ErrorStore::MAX_GROUPS, $day['groups']);
        $this->assertSame(200, array_sum(array_column($day['groups'], 'count')));

        $this->allow('https://service.example');
        $today = $this->extension()['days'][0];
        $this->assertCount(20, $today['groups']);
        $this->assertSame(185, $today['groups_omitted']);
    }

    public function test_days_and_buffer_age(): void
    {
        Carbon::setTestNow('2026-12-03 23:59:55 UTC');
        Log::error('Late');
        $this->assertSame(1, $this->tracker()->buffered());

        Carbon::setTestNow('2026-12-04 00:00:06 UTC');
        Log::warning('Early');
        $this->assertSame(0, $this->tracker()->buffered(), 'a buffer older than 10 seconds is written');

        $this->allow('https://service.example');
        $extension = $this->extension();
        $this->assertSame(['2026-12-04', '2026-12-03'], array_column($extension['days'], 'date'));
        $this->assertSame(1, $extension['days'][0]['totals']['warning']);
        $this->assertSame(0, $extension['days'][0]['totals']['error']);
        $this->assertSame(1, $extension['days'][1]['totals']['error']);
        $this->assertSame('2026-12-03T23:59:55Z', $extension['days'][1]['groups'][0]['last_at']);

        // Two days later, yesterday is empty but present.
        Carbon::setTestNow('2026-12-06 10:00:00 UTC');
        $extension = $this->extension();
        $this->assertSame([
            'date' => '2026-12-05',
            'totals' => ['warning' => 0, 'error' => 0, 'critical' => 0, 'alert' => 0, 'emergency' => 0],
            'groups' => [],
            'groups_omitted' => 0,
            'deprecations' => ['total' => 0, 'groups' => [], 'groups_omitted' => 0],
        ], $extension['days'][1]);
    }

    public function test_buffer_is_written_when_large(): void
    {
        for ($i = 0; $i < ErrorTracker::MAX_BUFFERED; $i++) {
            Log::error('Failure '.strtr((string) $i, '0123456789', 'abcdefghij'));
        }
        $this->assertSame(0, $this->tracker()->buffered());
        $this->assertSame(100, $this->app->make(ErrorStore::class)->day('2026-12-04')['totals']['error']);
    }

    public function test_collecting_since_is_the_boot_of_the_first_process(): void
    {
        $store = $this->app->make(ErrorStore::class);
        $this->assertNull($store->since(), 'not recorded before the end of the first request');

        // End of the first request: recorded even without any error.
        Carbon::setTestNow('2026-12-04 13:12:06 UTC');
        $this->app->terminate();
        $this->assertSame(Carbon::parse('2026-12-04 13:12:05 UTC')->getTimestamp(), $store->since());

        Carbon::setTestNow('2026-12-04 15:00:00 UTC');
        $extension = $this->extension();
        $this->assertSame('2026-12-04T13:12:05Z', $extension['collecting_since'], 'no error since then');
        $this->assertSame(0, $extension['days'][0]['totals']['error']);
        $this->assertSame(['warning', 'error', 'critical', 'alert', 'emergency'], array_keys($extension['days'][0]['totals']));
        $this->assertSame(['warning', 'error', 'critical', 'alert', 'emergency'], array_keys($extension['days'][1]['totals']));

        // Later processes do not move it.
        $this->bootedAt('2026-12-04 17:00:00');
        Log::error('Disk full');
        $this->assertSame('2026-12-04T13:12:05Z', $this->extension()['collecting_since'], 'kept');
    }

    public function test_collecting_since_is_never_null_in_the_portrait(): void
    {
        // A process that has not recorded it yet (the portrait request itself
        // may be the first one): recorded when building the portrait.
        $this->assertSame('2026-12-04T13:12:05Z', $this->extension()['collecting_since']);
    }

    public function test_option_per_service_origin(): void
    {
        Log::error('Something broke');
        $this->tracker()->flush();

        $this->allow();
        $this->assertSame(['version' => 1, 'enabled' => false], $this->extension());

        // Same list once normalised: same counters.
        $this->allow(' HTTPS://Service.Example:443/ ');
        $extension = $this->extension();
        $this->assertTrue($extension['enabled']);
        $this->assertSame('2026-12-04T13:12:05Z', $extension['collecting_since']);
        $this->assertSame(1, $extension['days'][0]['totals']['error']);

        $this->allow('https://other.example', 'https://service.example:8443');
        $this->assertSame(['version' => 1, 'enabled' => false], $this->extension());
    }

    public function test_changing_the_services_starts_from_empty_counters(): void
    {
        Log::error('Something broke');
        $this->assertSame('2026-12-04T13:12:05Z', $this->extension()['collecting_since']);

        // Another service added (processes boot with the new list): everything
        // since collecting_since must have been counted for this list, so it
        // starts again.
        Carbon::setTestNow('2026-12-04 14:00:00 UTC');
        $this->allow('https://service.example', 'https://other.example');
        $this->bootedAt('2026-12-04 14:00:00');
        Carbon::setTestNow('2026-12-04 14:30:00 UTC');
        $extension = $this->extension();
        $this->assertSame('2026-12-04T14:00:00Z', $extension['collecting_since']);
        $this->assertSame(0, $extension['days'][0]['totals']['error']);

        Log::error('Something else broke');
        $extension = $this->extension();
        $this->assertSame('2026-12-04T14:00:00Z', $extension['collecting_since']);
        $this->assertSame(1, $extension['days'][0]['totals']['error']);

        // The order does not matter.
        $this->allow('https://other.example', 'https://service.example');
        $this->assertSame('2026-12-04T14:00:00Z', $this->extension()['collecting_since']);

        // Back to the first list within the expiry: its old counters (and its
        // old collecting_since) are found again. Documented limit, like a
        // pause with the same list: run --reset in that case.
        $this->allow('https://service.example');
        $this->assertSame('2026-12-04T13:12:05Z', $this->extension()['collecting_since']);
    }

    public function test_reset_starts_from_empty_counters(): void
    {
        Log::error('Something broke');
        $this->createPairing();
        $this->assertSame(1, $this->extension()['days'][0]['totals']['error']);

        Carbon::setTestNow('2026-12-04 16:00:00 UTC');
        $this->artisan('site-portrait:errors', ['--reset' => true])
            ->expectsOutputToContain('Counters reset')
            ->assertSuccessful();

        Carbon::setTestNow('2026-12-04 17:00:00 UTC');
        $extension = $this->extension();
        $this->assertSame('2026-12-04T16:00:00Z', $extension['collecting_since'], 'the time of the reset');
        $this->assertSame(0, $extension['days'][0]['totals']['error']);

        Log::error('Something broke again');
        $extension = $this->extension();
        $this->assertSame('2026-12-04T16:00:00Z', $extension['collecting_since']);
        $this->assertSame(1, $extension['days'][0]['totals']['error']);
    }

    public function test_portrait_contains_the_extension_and_no_message_nor_path(): void
    {
        $secret = 'Customer alice@example.com card 4242';
        report(new \RuntimeException($secret));
        Log::error($secret, ['url' => 'https://site.test/checkout', 'ip' => '203.0.113.9']);
        Log::channel('deprecations')->warning('Secret deprecated in '.realpath(__FILE__).' on line 3');

        $this->allow('https://service.example');
        $this->createPairing(['laravel']);
        $json = (string) $this->signed('GET', '/site-portrait/v1/portrait?scopes=laravel')->assertOk()->getContent();

        $portrait = json_decode($json, true);
        $extension = $portrait['data']['laravel']['extensions']['ctrlweb-errors'];
        $this->assertTrue($extension['enabled']);
        $this->assertSame(2, $extension['days'][0]['totals']['error']);
        $this->assertSame(1, $extension['days'][0]['deprecations']['total']);

        foreach (['alice', '4242', 'Customer', 'checkout', '203.0.113.9', 'Secret', base_path(), (string) realpath(self::ROOT)] as $needle) {
            $this->assertStringNotContainsString($needle, $json);
            $this->assertStringNotContainsString(trim((string) json_encode($needle), '"'), $json);
        }

        $validator = new Validator;
        $validator->resolver()->registerFile('urn:site-portrait:portrait:1', __DIR__.'/../../resources/schema/portrait-v1.schema.json');
        $result = $validator->validate(json_decode($json), 'urn:site-portrait:portrait:1');
        $this->assertTrue($result->isValid(), $result->isValid() ? '' : (string) json_encode((new ErrorFormatter)->format($result->error()), JSON_PRETTY_PRINT));
    }

    public function test_deprecation_is_never_counted_as_a_warning(): void
    {
        $carbonFile = (string) (new \ReflectionClass(CarbonCarbon::class))->getFileName();

        // Format of HandleExceptions without trace, then with trace.
        Log::channel('deprecations')->warning('Method foo() is deprecated in '.$carbonFile.' on line 12');
        Log::channel('deprecations')->warning('Method bar() is deprecated', ['exception' => new \ErrorException('Method bar() is deprecated', 0, E_USER_DEPRECATED, (string) realpath(__FILE__), 77)]);
        // The flag is cleared: the next warning is counted.
        Log::warning('A real warning');

        $day = $this->day();
        $this->assertSame(1, $day['totals']['warning']);
        $this->assertSame(2, $day['deprecations']['total']);

        $groups = $day['deprecations']['groups'];
        $this->assertCount(2, $groups);
        $this->assertSame(['deprecated'], array_values(array_unique(array_column($groups, 'level'))));
        [$app] = array_values(array_filter($groups, fn ($g) => $g['component'] === null));
        [$vendor] = array_values(array_filter($groups, fn ($g) => $g['component'] !== null));
        $this->assertSame(['tests/Feature/ErrorsTest.php', 77], [$app['file'], $app['line']]);
        $this->assertSame([null, null, 'nesbot/carbon'], [$vendor['file'], $vendor['line'], $vendor['component']['slug']]);
    }

    public function test_php_deprecation_goes_through_laravel(): void
    {
        // Testbench's subclass, which (unlike Laravel's) does not ignore deprecations in tests.
        $this->app->make(HandleExceptions::class)->handleDeprecationError('Old API', (string) realpath(__FILE__), 5, E_USER_DEPRECATED);

        $day = $this->day();
        $this->assertSame(0, $day['totals']['warning']);
        $this->assertSame(1, $day['deprecations']['total']);
        $this->assertSame('tests/Feature/ErrorsTest.php', $day['deprecations']['groups'][0]['file']);
    }

    public function test_listener_never_breaks_when_the_cache_is_down(): void
    {
        Cache::extend('broken', fn () => Cache::repository(new BrokenStore));
        config(['cache.stores.broken' => ['driver' => 'broken'], 'site-portrait.errors.cache_store' => 'broken']);

        Log::error('First');
        report(new \RuntimeException('Second'));
        $this->tracker()->flush();
        for ($i = 0; $i < 150; $i++) {
            Log::error('Failure '.strtr((string) $i, '0123456789', 'abcdefghij'));
        }

        $this->assertSame(50, $this->tracker()->buffered(), 'the failed flush dropped its buffer and nothing was thrown');
        $this->assertGreaterThan(0, BrokenStore::$calls);
    }

    public function test_errors_command(): void
    {
        Log::error('Something broke');
        $this->allow('https://service.example');
        $this->createPairing();

        $this->artisan('site-portrait:errors')
            ->expectsOutputToContain('https://service.example')
            ->expectsOutputToContain('2026-12-04')
            ->assertSuccessful();
    }

    /**
     * @param  list<array<string, mixed>>  $trace
     */
    private function exceptionAt(string $file, int $line, array $trace): \Exception
    {
        $e = new \Exception('x');
        foreach (['file' => $file, 'line' => $line, 'trace' => $trace] as $property => $value) {
            $reflection = new \ReflectionProperty(\Exception::class, $property);
            $reflection->setValue($e, $value);
        }

        return $e;
    }
}

/**
 * A cache store that fails, and logs while failing (re-entrance).
 */
class BrokenStore implements Store
{
    public static int $calls = 0;

    private function fail(): never
    {
        self::$calls++;
        Log::error('Cache server unreachable');

        throw new \RuntimeException('Cache down');
    }

    public function get($key)
    {
        $this->fail();
    }

    public function many(array $keys)
    {
        $this->fail();
    }

    public function put($key, $value, $seconds)
    {
        $this->fail();
    }

    public function putMany(array $values, $seconds)
    {
        $this->fail();
    }

    public function increment($key, $value = 1)
    {
        $this->fail();
    }

    public function decrement($key, $value = 1)
    {
        $this->fail();
    }

    public function forever($key, $value)
    {
        $this->fail();
    }

    public function touch($key, $seconds)
    {
        $this->fail();
    }

    public function forget($key)
    {
        $this->fail();
    }

    public function flush()
    {
        $this->fail();
    }

    public function getPrefix()
    {
        return '';
    }
}
