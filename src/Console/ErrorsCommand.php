<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Console;

use Ctrlweb\SitePortrait\Errors\ErrorsExtension;
use Ctrlweb\SitePortrait\Errors\ErrorStore;
use Ctrlweb\SitePortrait\Errors\ErrorTracker;
use Ctrlweb\SitePortrait\Pairing\PairingManager;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * State of the error counters and of the option that shares them.
 */
class ErrorsCommand extends Command
{
    protected $signature = 'site-portrait:errors
        {--reset : Start again from empty counters (e.g. after pausing the collection with the same services)}';

    protected $description = 'Show the error counters and for which service they are shared';

    public function handle(PairingManager $pairings, ErrorsExtension $extension, ErrorTracker $tracker, ErrorStore $store): int
    {
        $tracker->flush();

        if ($this->option('reset')) {
            try {
                $store->reset();
            } catch (\Throwable $e) {
                $this->components->error('The counters could not be reset: '.$e->getMessage());

                return self::FAILURE;
            }
            $this->components->info('Counters reset: collecting since now.');
        }

        $configured = ErrorsExtension::configuredOrigins();
        $pairing = $pairings->active();
        $origin = ErrorsExtension::serviceOrigin($pairing);

        $this->components->twoColumnDetail('Allowed services (SITE_PORTRAIT_ERROR_SERVICES)', $configured === [] ? 'none' : implode(', ', $configured));
        $this->components->twoColumnDetail('Allowed on the administration page', $pairing?->errors_enabled_at !== null ? 'since '.$pairing->errors_enabled_at->toDateTimeString() : 'no');
        $this->components->twoColumnDetail('Connected service', $origin ?? 'not connected');
        $this->components->twoColumnDetail('Shared with the connected service', $extension->enabledFor($pairing) ? '<fg=green>yes</>' : 'no');

        try {
            $since = $store->since();
            $this->components->twoColumnDetail('Counting since', $since !== null ? Carbon::createFromTimestampUTC($since)->format('Y-m-d H:i:s').' UTC' : 'not started');

            $today = Carbon::now('UTC');
            foreach ([$today->format('Y-m-d'), $today->copy()->subDay()->format('Y-m-d')] as $date) {
                $day = $store->day($date);
                $this->newLine();
                $this->components->info($date.' (UTC)');
                foreach ($day['totals'] as $level => $count) {
                    $this->components->twoColumnDetail(ucfirst($level), (string) $count);
                }
                $this->components->twoColumnDetail('Deprecations', (string) $day['deprecations']['total']);
                $this->components->twoColumnDetail('Error groups', (string) $day['groups_count']);

                $rows = [];
                foreach (array_slice($day['groups'], 0, 10) as $group) {
                    $where = $group['file'] !== null ? $group['file'].':'.$group['line'] : ($group['component']['slug'] ?? '');
                    $rows[] = [$group['count'], $group['level'], $group['type'] ?? '', $where, $group['last_at']];
                }
                if ($rows !== []) {
                    $this->table(['Count', 'Level', 'Type', 'Where', 'Last'], $rows);
                }
            }
        } catch (\Throwable $e) {
            $this->components->error('The counters could not be read from the cache: '.$e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
