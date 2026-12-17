<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Filament;

use Closure;
use Ctrlweb\SitePortrait\Admin\AdminAccess;
use Filament\Contracts\Plugin;
use Filament\Models\Contracts\FilamentUser;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Filament (3, 4 and 5): adds "Site Portrait" to the navigation of a panel,
 * and lets the users of that panel open the administration page.
 *
 *     ->plugin(\Ctrlweb\SitePortrait\Filament\SitePortraitPlugin::make())
 *
 * By default, every user who may access the panel may manage the connection;
 * restrict with ->authorize(fn ($user) => $user->is_admin).
 *
 * Only loaded when the application registers it: Filament is not a
 * dependency of this package.
 *
 * @phpstan-consistent-constructor
 */
class SitePortraitPlugin implements Plugin
{
    public const ID = 'site-portrait';

    /** @var (Closure(Authenticatable): bool)|null */
    protected ?Closure $authorizeUsing = null;

    protected ?string $navigationGroup = null;

    protected ?int $navigationSort = null;

    protected string $navigationIcon = 'heroicon-o-signal';

    public static function make(): static
    {
        return new static;
    }

    public function getId(): string
    {
        return self::ID;
    }

    /**
     * @param  Closure(Authenticatable): bool  $callback
     */
    public function authorize(Closure $callback): static
    {
        $this->authorizeUsing = $callback;

        return $this;
    }

    public function navigationGroup(?string $group): static
    {
        $this->navigationGroup = $group;

        return $this;
    }

    public function navigationSort(?int $sort): static
    {
        $this->navigationSort = $sort;

        return $this;
    }

    public function navigationIcon(string $icon): static
    {
        $this->navigationIcon = $icon;

        return $this;
    }

    public function register(Panel $panel): void
    {
        $panel->navigationItems([
            NavigationItem::make(fn (): string => (string) __('site-portrait::admin.menu'))
                ->url(fn (): string => route(AdminAccess::ROUTE))
                ->icon($this->navigationIcon)
                ->group($this->navigationGroup)
                ->sort($this->navigationSort)
                ->visible(function () use ($panel): bool {
                    // Filament only resolves the URL of visible items.
                    if (! AdminAccess::pageExists()) {
                        return false;
                    }

                    $user = $panel->auth()->user();

                    return $user !== null && $this->allows($user, $panel);
                }),
        ]);
    }

    public function boot(Panel $panel): void {}

    /**
     * Same rule as the panel itself (FilamentUser::canAccessPanel(), or the
     * local environment for other users), then the optional callback.
     */
    public function allows(Authenticatable $user, Panel $panel): bool
    {
        $canAccessPanel = $user instanceof FilamentUser
            ? $user->canAccessPanel($panel)
            : config('app.env') === 'local';

        return $canAccessPanel && ($this->authorizeUsing === null || (bool) ($this->authorizeUsing)($user));
    }
}
