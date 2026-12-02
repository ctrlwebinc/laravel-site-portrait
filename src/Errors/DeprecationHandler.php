<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Errors;

use Monolog\Handler\AbstractHandler;
use Monolog\Level;
use Monolog\LogRecord;

/**
 * Monolog handler pushed on the "deprecations" channel: only deprecations go
 * through it, so it recognises them reliably. It lets the record through to
 * the other handlers of the channel.
 */
class DeprecationHandler extends AbstractHandler
{
    public function __construct(protected ErrorTracker $tracker)
    {
        parent::__construct(Level::Debug, true);
    }

    public function handle(LogRecord $record): bool
    {
        $this->tracker->deprecation($record->message, $record->context);

        return false;
    }
}
