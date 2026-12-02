<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Errors;

use Illuminate\Support\Carbon;

/**
 * Counts the errors logged by the application (warning and above) and the
 * deprecations, aggregated in memory and written to the shared counters at
 * the end of each request, job and command, at shutdown, and whenever the
 * buffer gets large or old.
 *
 * Never throws and never logs: everything runs inside a silent try/catch,
 * with a re-entrance guard.
 */
class ErrorTracker
{
    public const MAX_BUFFERED = 100;

    public const MAX_AGE = 10;

    /** @var array<string, array{date: string, kind: string, group: array<string, mixed>, count: int, first: int, last: int}> */
    protected array $groups = [];

    /** @var array<string, int> "date|kind|level" => count */
    protected array $totals = [];

    protected ?int $bufferedSince = null;

    protected bool $busy = false;

    /** Raised by the "deprecations" channel, cleared by the next MessageLogged. */
    protected bool $pendingDeprecation = false;

    protected ?string $hmacKey = null;

    public function __construct(
        protected ErrorStore $store,
        protected ErrorLocator $locator,
    ) {}

    /**
     * Listener of Illuminate\Log\Events\MessageLogged.
     *
     * @param  array<array-key, mixed>  $context
     */
    public function logged(mixed $level, mixed $message, array $context = []): void
    {
        $level = strtolower(is_string($level) ? $level : '');

        // Logger::writeLog() writes the record first (the handler of the
        // "deprecations" channel raises the flag) and then fires MessageLogged:
        // the event that follows a deprecation is not counted again.
        if ($this->pendingDeprecation) {
            $this->pendingDeprecation = false;
            if ($level === 'warning') {
                return;
            }
        }

        if ($this->busy || ! in_array($level, ErrorStore::LEVELS, true)) {
            return;
        }

        $flush = false;
        $this->busy = true;
        try {
            $exception = $context['exception'] ?? null;
            $text = is_scalar($message) || $message instanceof \Stringable ? (string) $message : '';

            if ($exception instanceof \Throwable) {
                $location = $this->locator->locateException($exception);
                $type = $exception::class;
                $code = $this->locator->code($exception);
            } else {
                $location = ['file' => null, 'line' => null, 'component' => null];
                $type = null;
                $code = null;
            }

            $flush = $this->add(ErrorStore::KIND_ERRORS, $level, $type, $code, $location, $text);
        } catch (\Throwable) {
            // Never break the application.
        } finally {
            $this->busy = false;
        }

        if ($flush) {
            $this->flush();
        }
    }

    /**
     * Called by the handler pushed on the "deprecations" log channel.
     *
     * @param  array<array-key, mixed>  $context
     */
    public function deprecation(string $message, array $context = []): void
    {
        $this->pendingDeprecation = true;
        if ($this->busy) {
            return;
        }

        $flush = false;
        $this->busy = true;
        try {
            $exception = $context['exception'] ?? null;
            $file = null;
            $line = null;
            $text = $message;

            if ($exception instanceof \Throwable) {
                $file = $exception->getFile();
                $line = $exception->getLine();
                $text = $exception->getMessage();
            } elseif (preg_match('/^(.*) in (.+) on line (\d+)$/s', $message, $m) === 1) {
                // Format of HandleExceptions::handleDeprecationError() without trace.
                [, $text, $file, $line] = $m;
                $line = (int) $line;
            }

            $flush = $this->add(ErrorStore::KIND_DEPRECATIONS, 'deprecated', null, null, $this->locator->locateFile($file, $line), $text);
        } catch (\Throwable) {
            // Never break the application.
        } finally {
            $this->busy = false;
        }

        if ($flush) {
            $this->flush();
        }
    }

    /** Writes the buffer to the shared counters. Never throws. */
    public function flush(): void
    {
        if ($this->busy || ($this->groups === [] && $this->totals === [])) {
            return;
        }

        $groups = $this->groups;
        $totals = $this->totals;
        $this->groups = [];
        $this->totals = [];
        $this->bufferedSince = null;

        $this->busy = true;
        try {
            $this->store->write($groups, $totals);
        } catch (\Throwable) {
            // Cache unavailable: these occurrences are lost.
        } finally {
            $this->busy = false;
        }
    }

    /** Number of buffered groups (tests, status command). */
    public function buffered(): int
    {
        return count($this->groups);
    }

    /**
     * Hash of the normalised message, keyed per site so that a short message
     * cannot be found back from a dictionary.
     */
    public function messageHash(string $message): string
    {
        return substr(hash_hmac('sha256', self::normalize($message), $this->hmacKey()), 0, 16);
    }

    /**
     * Replaces the variable parts of a message (quoted strings, e-mail
     * addresses, UUIDs, hexadecimal values, numbers) with tokens.
     */
    public static function normalize(string $message): string
    {
        $message = mb_substr($message, 0, 2000);

        return (string) preg_replace(
            [
                '/"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|`[^`]*`/u',
                '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/iu',
                '/\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b/iu',
                '/\b0x[0-9a-f]+\b|\b(?=[0-9a-f]*\d)[0-9a-f]{8,}\b/iu',
                '/\d+(?:[.,]\d+)*/u',
            ],
            ['{str}', '{email}', '{uuid}', '{hex}', '{n}'],
            $message,
        );
    }

    /**
     * @param  array{file: string|null, line: int|null, component: array{type: string, slug: string, version: string|null}|null}  $location
     */
    protected function add(string $kind, string $level, ?string $type, ?string $code, array $location, string $message): bool
    {
        $now = Carbon::now('UTC');
        $date = $now->format('Y-m-d');
        $timestamp = $now->getTimestamp();

        $hash = $this->messageHash($message);
        $id = substr(hash('sha256', (string) json_encode([
            $level, $type, $code, $location['file'], $location['line'], $hash, $location['component']['slug'] ?? null,
        ])), 0, 16);

        $totalKey = $date.'|'.$kind.'|'.$level;
        $this->totals[$totalKey] = ($this->totals[$totalKey] ?? 0) + 1;

        $key = $date.'|'.$kind.'|'.$id;
        if (isset($this->groups[$key])) {
            $this->groups[$key]['count']++;
            $this->groups[$key]['last'] = $timestamp;
        } else {
            $this->groups[$key] = [
                'date' => $date,
                'kind' => $kind,
                'group' => [
                    'id' => $id,
                    'level' => $level,
                    'type' => $type,
                    'code' => $code,
                    'file' => $location['file'],
                    'line' => $location['line'],
                    'message_hash' => $hash,
                    'component' => $location['component'],
                ],
                'count' => 1,
                'first' => $timestamp,
                'last' => $timestamp,
            ];
        }

        $this->bufferedSince ??= $timestamp;

        // Large or old buffer: long-running processes (workers, Octane,
        // schedule:work) must not keep their counters in memory.
        return count($this->groups) >= self::MAX_BUFFERED || $timestamp - $this->bufferedSince >= self::MAX_AGE;
    }

    protected function hmacKey(): string
    {
        if ($this->hmacKey === null) {
            $appKey = config('app.key');
            $this->hmacKey = hash_hmac('sha256', 'site-portrait-errors', is_string($appKey) && $appKey !== '' ? $appKey : 'site-portrait');
        }

        return $this->hmacKey;
    }
}
