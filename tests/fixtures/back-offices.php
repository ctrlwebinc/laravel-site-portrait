<?php

// Minimal doubles of Filament and Nova, which are not dependencies of the
// package. Only loaded by AdminMenuTest, in a separate process: elsewhere,
// class_exists() must keep saying that they are not installed.

namespace Filament\Contracts {
    interface Plugin {}
}

namespace Filament\Models\Contracts {
    interface FilamentUser {}
}

namespace Filament {
    class Panel
    {
        /** @var array<Navigation\NavigationItem> */
        public array $items = [];

        public function navigationItems(array $items): static
        {
            $this->items = $items;

            return $this;
        }

        public function auth(): mixed
        {
            return auth()->guard();
        }
    }
}

namespace Filament\Navigation {
    class NavigationItem
    {
        public mixed $url = null;

        public mixed $visible = true;

        public static function make(mixed $label = null): static
        {
            return new static;
        }

        public function url(mixed $url): static
        {
            $this->url = $url;

            return $this;
        }

        public function icon(mixed $icon): static
        {
            return $this;
        }

        public function group(mixed $group): static
        {
            return $this;
        }

        public function sort(mixed $sort): static
        {
            return $this;
        }

        public function visible(mixed $condition = true): static
        {
            $this->visible = $condition;

            return $this;
        }
    }
}

namespace Laravel\Nova {
    abstract class Tool {}
}

namespace Laravel\Nova\Menu {
    class MenuSection
    {
        public ?\Closure $canSee = null;

        public function __construct(public array $items) {}

        public static function make(string $name, array $items = [], ?string $icon = null): static
        {
            return new static($items);
        }

        public function collapsable(): static
        {
            return $this;
        }

        public function canSee(\Closure $callback): static
        {
            $this->canSee = $callback;

            return $this;
        }
    }

    class MenuItem
    {
        public function __construct(public string $path) {}

        public static function externalLink(string $name, string $path): static
        {
            return new static($path);
        }
    }
}
