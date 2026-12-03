<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Admin;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Outcome of the access check of the administration page.
 */
final class AdminDecision
{
    private function __construct(
        public readonly bool $allowed,
        public readonly ?Authenticatable $user = null,
        public readonly ?string $loginUrl = null,
        public readonly ?string $backUrl = null,
        public readonly ?string $backLabel = null,
    ) {}

    /** Allowed; $backUrl leads back to the back office the user came from. */
    public static function allow(Authenticatable $user, ?string $backUrl = null, ?string $backLabel = null): self
    {
        return new self(true, $user, backUrl: $backUrl, backLabel: $backLabel);
    }

    /** Not signed in: sign in there, then come back. */
    public static function guest(?string $loginUrl): self
    {
        return new self(false, loginUrl: $loginUrl);
    }

    /** Signed in, but not allowed. */
    public static function deny(): self
    {
        return new self(false);
    }
}
