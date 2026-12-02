<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Errors;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Log\Logger;
use Monolog\Handler\NullHandler;
use Monolog\Logger as Monolog;

/**
 * Log tap added to the "deprecations" channel (logging.channels.deprecations.tap).
 */
class DeprecationTap
{
    public function __construct(protected ErrorTracker $tracker) {}

    public function __invoke(Logger $logger): void
    {
        try {
            $monolog = $logger->getLogger();
            if ($monolog instanceof Monolog) {
                // First in the stack, so a non-bubbling handler cannot hide it.
                $monolog->pushHandler(new DeprecationHandler($this->tracker));
            }
        } catch (\Throwable) {
            // Deprecations are then not counted.
        }
    }

    /**
     * Makes sure the "deprecations" channel exists (the way
     * HandleExceptions::ensureDeprecationLoggerIsConfigured() does it) and
     * carries this tap.
     */
    public static function install(Repository $config): void
    {
        if (! $config->get('logging.channels.deprecations')) {
            if (! $config->get('logging.channels.null')) {
                $config->set('logging.channels.null', ['driver' => 'monolog', 'handler' => NullHandler::class]);
            }
            $options = $config->get('logging.deprecations');
            $driver = is_array($options) ? ($options['channel'] ?? 'null') : ($options ?? 'null');
            if (! is_string($driver) || ! is_array($config->get('logging.channels.'.$driver))) {
                return;
            }
            $config->set('logging.channels.deprecations', $config->get('logging.channels.'.$driver));
        }

        $channel = $config->get('logging.channels.deprecations');
        if (! is_array($channel)) {
            return;
        }
        $taps = (array) ($channel['tap'] ?? []);
        if (! in_array(self::class, $taps, true)) {
            $taps[] = self::class;
            $config->set('logging.channels.deprecations.tap', $taps);
        }
    }
}
