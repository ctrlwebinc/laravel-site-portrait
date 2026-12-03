<?php

// Static analysis only (phpstan.neon.dist, scanFiles): the parts of Filament
// used by the integration, with the signatures of Filament 5. Filament is not
// a dependency of the package; this file is never loaded at run time.

namespace Filament\Contracts {
    use Filament\Panel;

    interface Plugin
    {
        public function getId(): string;

        public function register(Panel $panel): void;

        public function boot(Panel $panel): void;
    }
}

namespace Filament\Models\Contracts {
    use Filament\Panel;

    interface FilamentUser
    {
        public function canAccessPanel(Panel $panel): bool;
    }
}

namespace Filament {
    use Filament\Contracts\Plugin;
    use Filament\Navigation\NavigationItem;
    use Illuminate\Contracts\Auth\Guard;
    use Illuminate\Contracts\Support\Htmlable;
    use Illuminate\Database\Eloquent\Model;

    class Panel
    {
        /**
         * @param  array<NavigationItem>  $items
         */
        public function navigationItems(array $items): static
        {
            return $this;
        }

        public function auth(): Guard
        {
            return auth()->guard();
        }

        public function hasPlugin(string $id): bool
        {
            return false;
        }

        public function getPlugin(string $id): Plugin
        {
            throw new \LogicException;
        }

        /**
         * @param  array<mixed>  $parameters
         */
        public function getLoginUrl(array $parameters = []): ?string
        {
            return null;
        }

        public function getUrl(?Model $tenant = null): ?string
        {
            return null;
        }

        public function getBrandName(): string|Htmlable
        {
            return '';
        }
    }
}

namespace Filament\Navigation {
    use Illuminate\Contracts\Support\Htmlable;

    class NavigationItem
    {
        public static function make(string|Htmlable|\Closure|null $label = null): static
        {
            return new static;
        }

        public function url(string|\Closure|null $url, bool|\Closure|null $shouldOpenInNewTab = null): static
        {
            return $this;
        }

        public function icon(string|\BackedEnum|Htmlable|\Closure|null $icon): static
        {
            return $this;
        }

        public function group(string|\UnitEnum|\Closure|null $group): static
        {
            return $this;
        }

        public function sort(int|\Closure|null $sort): static
        {
            return $this;
        }

        public function visible(bool|\Closure $condition = true): static
        {
            return $this;
        }
    }
}

namespace Filament\Facades {
    use Filament\Panel;

    class Filament
    {
        /**
         * @return array<string, Panel>
         */
        public static function getPanels(): array
        {
            return [];
        }
    }
}
