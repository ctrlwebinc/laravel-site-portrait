<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Errors;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Carbon;

/**
 * Daily error counters in the application cache, shared by every process
 * (web requests, queue workers, scheduler). One set of keys per UTC day,
 * kept about three days.
 *
 * The keys live in a namespace derived from the list of allowed services and
 * from a reset generation: changing the list or resetting starts from empty
 * counters (and a new collecting_since), the old keys simply expire. A
 * process still running with the previous configuration writes into the old
 * namespace, which nobody reads.
 */
class ErrorStore
{
    public const PREFIX = 'site-portrait:errors:';

    public const TTL = 259200;

    public const MAX_GROUPS = 200;

    public const LEVELS = ['warning', 'error', 'critical', 'alert', 'emergency'];

    public const KIND_ERRORS = 'e';

    public const KIND_DEPRECATIONS = 'd';

    /** When this process booted with the option enabled (set by the service provider). */
    public ?int $bootedAt = null;

    public function __construct(protected CacheFactory $cache) {}

    /**
     * Records the start of the collection for the current list of services,
     * if not already recorded: the boot of the first process with that list.
     */
    public function start(?int $timestamp = null): void
    {
        if (ErrorsExtension::allowedOrigins() === []) {
            return;
        }

        $cache = $this->repository();
        $cache->add($this->prefix($cache).'since', $timestamp ?? $this->bootedAt ?? Carbon::now('UTC')->getTimestamp(), null);
    }

    public function repository(): Repository
    {
        $store = config('site-portrait.errors.cache_store');

        return $this->cache->store(is_string($store) && $store !== '' ? $store : null);
    }

    /**
     * Adds buffered occurrences to the shared counters.
     *
     * @param  array<string, array{date: string, kind: string, group: array<string, mixed>, count: int, first: int, last: int}>  $groups
     * @param  array<string, int>  $totals  "date|kind|level" => count
     */
    public function write(array $groups, array $totals): void
    {
        if (ErrorsExtension::allowedOrigins() === []) {
            return; // Option disabled since the process started: nobody would read them.
        }

        $cache = $this->repository();
        $prefix = $this->prefix($cache);

        // Normally recorded at boot already; else the first counted occurrence.
        $first = min(array_column($groups, 'first') ?: [Carbon::now('UTC')->getTimestamp()]);
        $cache->add($prefix.'since', $first, null);

        foreach ($totals as $key => $count) {
            $this->add($cache, $prefix.$key, $count);
        }

        foreach ($groups as $entry) {
            $day = $prefix.$entry['date'].'|'.$entry['kind'];
            $id = (string) $entry['group']['id'];
            $base = $day.'|g|'.$id;

            if ($cache->add($base, $entry['group'], self::TTL)) {
                // New group of the day: claim a slot, within the limit.
                $slot = $this->add($cache, $day.'|n', 1);
                if ($slot > self::MAX_GROUPS) {
                    $cache->put($base.'|x', 1, self::TTL);

                    continue;
                }
                $cache->put($day.'|s|'.$slot, $id, self::TTL);
                $cache->put($base.'|f', $entry['first'], self::TTL);
            } elseif ($cache->get($base.'|x') !== null) {
                // Known group beyond the limit: totals only.
                continue;
            }

            $this->add($cache, $base.'|c', $entry['count']);
            $cache->put($base.'|l', $entry['last'], self::TTL);
        }
    }

    /**
     * Start of the collection for the current list of services (since the
     * last reset or cache clear), as a timestamp; null if not recorded yet.
     */
    public function since(): ?int
    {
        $cache = $this->repository();
        $since = $cache->get($this->prefix($cache).'since');

        return is_numeric($since) ? (int) $since : null;
    }

    /**
     * Starts again from empty counters, collecting since now, for the
     * current list of services (site-portrait:errors --reset).
     */
    public function reset(): void
    {
        $cache = $this->repository();
        if (! $cache->add(self::PREFIX.'generation', 1, null)) {
            $cache->increment(self::PREFIX.'generation');
        }
        $this->start(Carbon::now('UTC')->getTimestamp());
    }

    /**
     * Namespace of the current counters: one per list of allowed services
     * (normalised, order-independent) and per reset generation.
     */
    public function prefix(?Repository $cache = null): string
    {
        $origins = ErrorsExtension::allowedOrigins();
        sort($origins);
        $generation = ($cache ?? $this->repository())->get(self::PREFIX.'generation');

        return self::PREFIX.substr(hash('sha256', implode(',', $origins)), 0, 12).':'.(is_numeric($generation) ? (int) $generation : 0).':';
    }

    /**
     * Counters of one day.
     *
     * @return array{totals: array<string, int>, groups: list<array<string, mixed>>, groups_count: int, deprecations: array{total: int, groups: list<array<string, mixed>>, groups_count: int}}
     */
    public function day(string $date): array
    {
        $cache = $this->repository();
        $prefix = $this->prefix($cache).$date.'|';

        $keys = [];
        foreach (self::LEVELS as $level) {
            $keys[] = $prefix.self::KIND_ERRORS.'|'.$level;
        }
        $keys[] = $prefix.self::KIND_DEPRECATIONS.'|deprecated';
        $values = $cache->many($keys);

        $totals = [];
        foreach (self::LEVELS as $level) {
            $totals[$level] = (int) ($values[$prefix.self::KIND_ERRORS.'|'.$level] ?? 0);
        }
        [$groups, $count] = $this->groups($cache, $prefix.self::KIND_ERRORS);
        [$deprecations, $deprecationsCount] = $this->groups($cache, $prefix.self::KIND_DEPRECATIONS);

        return [
            'totals' => $totals,
            'groups' => $groups,
            'groups_count' => $count,
            'deprecations' => [
                'total' => (int) ($values[$prefix.self::KIND_DEPRECATIONS.'|deprecated'] ?? 0),
                'groups' => $deprecations,
                'groups_count' => $deprecationsCount,
            ],
        ];
    }

    /**
     * Groups of one day and kind ($day: prefix, date and kind), most frequent first.
     *
     * @return array{0: list<array<string, mixed>>, 1: int} groups, number of distinct groups seen
     */
    protected function groups(Repository $cache, string $day): array
    {
        $count = (int) $cache->get($day.'|n', 0);
        $slots = min($count, self::MAX_GROUPS);
        if ($slots === 0) {
            return [[], $count];
        }

        $slotKeys = [];
        for ($i = 1; $i <= $slots; $i++) {
            $slotKeys[] = $day.'|s|'.$i;
        }
        $ids = array_values(array_unique(array_filter($cache->many($slotKeys), 'is_string')));

        $keys = [];
        foreach ($ids as $id) {
            foreach (['', '|c', '|f', '|l'] as $suffix) {
                $keys[] = $day.'|g|'.$id.$suffix;
            }
        }
        $values = $cache->many($keys);

        $groups = [];
        foreach ($ids as $id) {
            $base = $day.'|g|'.$id;
            $group = $values[$base] ?? null;
            if (! is_array($group)) {
                continue;
            }
            $groups[] = $group + [
                'count' => (int) ($values[$base.'|c'] ?? 0),
                'first_at' => self::iso($values[$base.'|f'] ?? null),
                'last_at' => self::iso($values[$base.'|l'] ?? null),
            ];
        }

        usort($groups, fn (array $a, array $b) => [$b['count'], $a['id']] <=> [$a['count'], $b['id']]);

        return [$groups, $count];
    }

    /** add() then increment(), so that a new key always gets an expiry. */
    protected function add(Repository $cache, string $key, int $value): int
    {
        if ($cache->add($key, $value, self::TTL)) {
            return $value;
        }

        $result = $cache->increment($key, $value);

        return is_int($result) ? $result : $value;
    }

    protected static function iso(mixed $timestamp): ?string
    {
        return is_numeric($timestamp) ? Carbon::createFromTimestampUTC((int) $timestamp)->format('Y-m-d\TH:i:s\Z') : null;
    }
}
