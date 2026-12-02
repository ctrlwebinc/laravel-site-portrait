<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Errors;

use Composer\InstalledVersions;
use Illuminate\Database\QueryException;

/**
 * Turns an exception or a file position into the searchable markers of an
 * error group: relative file, line, Composer package, exception code.
 * Never returns an absolute path.
 */
class ErrorLocator
{
    /** @var array<string, array{slug: string, version: string|null}>|null install path => package */
    protected ?array $packages = null;

    protected string $basePath;

    protected string $vendorPath;

    public function __construct(string $basePath, ?string $vendorPath = null)
    {
        $this->basePath = self::normalizeDir($basePath);
        $this->vendorPath = self::normalizeDir($vendorPath ?? $basePath.'/vendor');
    }

    /**
     * Location of an exception: where it was thrown, or the first frame of
     * the trace outside vendor/ when it was thrown in a package. When every
     * frame is in vendor/, the error is attached to the package that threw it.
     *
     * @return array{file: string|null, line: int|null, component: array{type: string, slug: string, version: string|null}|null}
     */
    public function locateException(\Throwable $e): array
    {
        $thrownIn = $e->getFile();
        if (! $this->isVendor($thrownIn) && ($relative = $this->relative($thrownIn)) !== null) {
            return ['file' => $relative, 'line' => $e->getLine(), 'component' => null];
        }

        foreach ($e->getTrace() as $frame) {
            $file = $frame['file'] ?? null;
            if (! is_string($file) || $this->isVendor($file)) {
                continue;
            }
            $relative = $this->relative($file);
            if ($relative !== null) {
                return ['file' => $relative, 'line' => isset($frame['line']) ? (int) $frame['line'] : null, 'component' => null];
            }
        }

        return ['file' => null, 'line' => null, 'component' => $this->component($thrownIn)];
    }

    /**
     * Location of a deprecation: the deprecated construct itself. In vendor/,
     * it belongs to the package (the application cannot change that code).
     *
     * @return array{file: string|null, line: int|null, component: array{type: string, slug: string, version: string|null}|null}
     */
    public function locateFile(?string $file, ?int $line): array
    {
        if ($file === null || $file === '') {
            return ['file' => null, 'line' => null, 'component' => null];
        }
        if ($this->isVendor($file)) {
            return ['file' => null, 'line' => null, 'component' => $this->component($file)];
        }
        $relative = $this->relative($file);

        return ['file' => $relative, 'line' => $relative !== null ? $line : null, 'component' => null];
    }

    /** Exception code as a string, null when empty or 0; SQLSTATE for a query exception. */
    public function code(\Throwable $e): ?string
    {
        if ($e instanceof QueryException && isset($e->errorInfo[0]) && is_scalar($e->errorInfo[0])) {
            $code = (string) $e->errorInfo[0];
        } else {
            $code = (string) $e->getCode();
        }

        return $code === '' || $code === '0' ? null : $code;
    }

    /** Path relative to the project root, or null when outside it. */
    public function relative(string $file): ?string
    {
        $file = str_replace('\\', '/', $file);
        if (! str_starts_with($file, $this->basePath.'/')) {
            $real = realpath($file);
            $file = $real !== false ? str_replace('\\', '/', $real) : $file;
            if (! str_starts_with($file, $this->basePath.'/')) {
                return null;
            }
        }

        return substr($file, strlen($this->basePath) + 1);
    }

    public function isVendor(string $file): bool
    {
        $file = str_replace('\\', '/', $file);

        return str_starts_with($file, $this->vendorPath.'/');
    }

    /**
     * Composer package holding a file.
     *
     * @return array{type: string, slug: string, version: string|null}|null
     */
    public function component(string $file): ?array
    {
        $file = str_replace('\\', '/', $file);
        foreach ($this->packages() as $path => $package) {
            if (str_starts_with($file, $path.'/')) {
                return ['type' => 'package', 'slug' => $package['slug'], 'version' => $package['version']];
            }
        }

        return null;
    }

    /**
     * @return array<string, array{slug: string, version: string|null}>
     */
    protected function packages(): array
    {
        if ($this->packages !== null) {
            return $this->packages;
        }

        $packages = [];
        try {
            $root = InstalledVersions::getRootPackage()['name'];
            foreach (InstalledVersions::getInstalledPackages() as $name) {
                if ($name === $root) {
                    continue;
                }
                $path = InstalledVersions::getInstallPath($name);
                if ($path === null) {
                    continue;
                }
                $packages[self::normalizeDir($path)] = ['slug' => $name, 'version' => InstalledVersions::getPrettyVersion($name)];
            }
        } catch (\Throwable) {
            // No Composer metadata: no package attribution.
        }

        // Longest paths first, so nested install paths win.
        uksort($packages, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        return $this->packages = $packages;
    }

    protected static function normalizeDir(string $path): string
    {
        $real = realpath($path);

        return rtrim(str_replace('\\', '/', $real !== false ? $real : $path), '/');
    }
}
