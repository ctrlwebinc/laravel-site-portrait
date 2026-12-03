<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Errors;

use Ctrlweb\SitePortrait\Collectors\CollectContext;
use Ctrlweb\SitePortrait\Models\Pairing;
use Illuminate\Support\Carbon;

/**
 * data.laravel.extensions.ctrlweb-errors: daily error counters, only for a
 * service the administrator allowed (site-portrait.errors.services).
 * Same format as the WordPress plugin.
 */
class ErrorsExtension
{
    public const SLUG = 'ctrlweb-errors';

    public const VERSION = 1;

    public const LISTED_GROUPS = 20;

    public const LISTED_DEPRECATIONS = 10;

    public function __construct(
        protected ErrorTracker $tracker,
        protected ErrorStore $store,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function __invoke(CollectContext $context): array
    {
        return $this->build($context->pairing);
    }

    /**
     * @return array<string, mixed>
     */
    public function build(?Pairing $pairing): array
    {
        if (! $this->enabledFor($pairing)) {
            return ['version' => self::VERSION, 'enabled' => false];
        }

        $this->tracker->flush();
        $this->store->start();
        $since = $this->store->since();
        $today = Carbon::now('UTC');

        return [
            'version' => self::VERSION,
            'enabled' => true,
            'collecting_since' => $since !== null ? Carbon::createFromTimestampUTC($since)->format('Y-m-d\TH:i:s\Z') : null,
            'days' => [
                $this->day($today->format('Y-m-d')),
                $this->day($today->copy()->subDay()->format('Y-m-d')),
            ],
        ];
    }

    public function enabledFor(?Pairing $pairing): bool
    {
        $origin = self::serviceOrigin($pairing);

        return $origin !== null && in_array($origin, self::allowedOrigins(), true);
    }

    /**
     * Normalised origins of the services that receive the counters: those of
     * site-portrait.errors.services, and the service allowed from the
     * administration page.
     *
     * @return list<string>
     */
    public static function allowedOrigins(): array
    {
        $origins = self::configuredOrigins();
        foreach (ErrorsAuthorization::origins() as $origin) {
            $origins[] = $origin;
        }

        return array_values(array_unique($origins));
    }

    /**
     * Normalised origins of site-portrait.errors.services (environment).
     *
     * @return list<string>
     */
    public static function configuredOrigins(): array
    {
        $services = config('site-portrait.errors.services', []);
        if (is_string($services)) {
            $services = explode(',', $services);
        }

        $origins = [];
        foreach ((array) $services as $service) {
            $origin = is_string($service) ? self::origin($service) : null;
            if ($origin !== null) {
                $origins[] = $origin;
            }
        }

        return array_values(array_unique($origins));
    }

    /** Origin of the paired service (the endpoints of its discovery document share it). */
    public static function serviceOrigin(?Pairing $pairing): ?string
    {
        $endpoint = $pairing?->service['token_endpoint'] ?? null;

        return is_string($endpoint) ? self::origin($endpoint) : null;
    }

    /**
     * scheme://host[:port], lower-case, without the default port nor a path.
     */
    public static function origin(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || $parts['host'] === '') {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $port = $parts['port'] ?? null;
        if ($port === null || ($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80)) {
            return $scheme.'://'.$host;
        }

        return $scheme.'://'.$host.':'.$port;
    }

    /**
     * @return array<string, mixed>
     */
    protected function day(string $date): array
    {
        $day = $this->store->day($date);
        $groups = array_slice($day['groups'], 0, self::LISTED_GROUPS);
        $deprecations = array_slice($day['deprecations']['groups'], 0, self::LISTED_DEPRECATIONS);

        return [
            'date' => $date,
            'totals' => $day['totals'],
            'groups' => $groups,
            'groups_omitted' => max(0, $day['groups_count'] - count($groups)),
            'deprecations' => [
                'total' => $day['deprecations']['total'],
                'groups' => $deprecations,
                'groups_omitted' => max(0, $day['deprecations']['groups_count'] - count($deprecations)),
            ],
        ];
    }
}
