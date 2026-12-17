<?php

// Static analysis only (phpstan.neon.dist, scanFiles): the parts of Laravel
// Nova used by the integration, with the signatures of Nova 5 (Nova 4 has the
// same methods). Nova is not a dependency of the package; this file is never
// loaded at run time.

namespace Laravel\Nova {
    use Illuminate\Http\Request;

    abstract class Tool
    {
        public function __construct() {}

        /**
         * @return mixed
         */
        abstract public function menu(Request $request);
    }

    class Nova
    {
        public static function path(): string
        {
            return '/nova';
        }

        /**
         * @param  Request  $request
         */
        public static function check($request): bool
        {
            return false;
        }
    }
}

namespace Laravel\Nova\Menu {
    use Illuminate\Http\Request;

    class MenuSection
    {
        /**
         * @param  iterable<mixed>  $items
         */
        public static function make(\Stringable|string $name, iterable $items = [], ?string $icon = 'collection'): static
        {
            return new static;
        }

        public function collapsable(): static
        {
            return $this;
        }

        /**
         * @param  \Closure(Request): bool  $callback
         * @return $this
         */
        public function canSee(\Closure $callback)
        {
            return $this;
        }
    }

    class MenuItem
    {
        public static function externalLink(\Stringable|string $name, string $path): static
        {
            return new static;
        }
    }
}
