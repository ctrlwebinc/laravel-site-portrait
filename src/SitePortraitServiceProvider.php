<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait;

use Ctrlweb\SitePortrait\Admin\AdminAccess;
use Ctrlweb\SitePortrait\Collectors\CollectContext;
use Ctrlweb\SitePortrait\Errors\DeprecationTap;
use Ctrlweb\SitePortrait\Errors\ErrorLocator;
use Ctrlweb\SitePortrait\Errors\ErrorsExtension;
use Ctrlweb\SitePortrait\Errors\ErrorStore;
use Ctrlweb\SitePortrait\Errors\ErrorTracker;
use Ctrlweb\SitePortrait\Pairing\HostResolver;
use Ctrlweb\SitePortrait\Pairing\PairingManager;
use Ctrlweb\SitePortrait\Pairing\ServiceClient;
use Ctrlweb\SitePortrait\Portrait\PortraitBuilder;
use Ctrlweb\SitePortrait\Protocol\ProtocolError;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Carbon;
use Illuminate\Support\ServiceProvider;

class SitePortraitServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/site-portrait.php', 'site-portrait');

        $this->app->singleton(SitePortrait::class);
        $this->app->singleton(HostResolver::class);
        $this->app->singleton(ServiceClient::class);
        $this->app->singleton(PairingManager::class);
        $this->app->bind(PortraitBuilder::class);

        $this->app->singleton(ErrorStore::class);
        $this->app->singleton(ErrorTracker::class);
        $this->app->singleton(ErrorLocator::class, fn ($app) => new ErrorLocator($app->basePath()));

        $this->app->singleton(AdminAccess::class);
    }

    public function boot(): void
    {
        if (config('site-portrait.enabled', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/site-portrait.php');
        }

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'site-portrait');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'site-portrait');

        // Daily pruning without a line in the application's scheduler.
        if (filter_var(config('site-portrait.schedule_prune', true), FILTER_VALIDATE_BOOL)) {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command('site-portrait:prune')->daily();
            });
        }

        $this->bootErrorTracking();

        // Protocol errors are expected answers, not application errors.
        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler) {
            if ($handler instanceof Handler) {
                $handler->dontReport(ProtocolError::class);
            }
        });

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/site-portrait.php' => config_path('site-portrait.php'),
            ], 'site-portrait-config');

            $this->publishesMigrations([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'site-portrait-migrations');

            $this->commands([
                Console\InstallCommand::class,
                Console\PairCommand::class,
                Console\StatusCommand::class,
                Console\ScopesCommand::class,
                Console\ShowCommand::class,
                Console\LogCommand::class,
                Console\RotateKeyCommand::class,
                Console\DisconnectCommand::class,
                Console\ForgetCommand::class,
                Console\PruneCommand::class,
                Console\ErrorsCommand::class,
            ]);
        }
    }

    /**
     * Counts logged errors and deprecations, and adds them to the "laravel"
     * scope for the allowed services. Without any allowed service, nothing is
     * counted and nothing is hooked: the extension only says "disabled".
     */
    protected function bootErrorTracking(): void
    {
        try {
            $this->app->make(SitePortrait::class)->extend('laravel', ErrorsExtension::SLUG, function (CollectContext $context) {
                return $this->app->make(ErrorsExtension::class)($context);
            });

            if (ErrorsExtension::allowedOrigins() === []) {
                return;
            }

            DeprecationTap::install($this->app->make(ConfigRepository::class));

            $events = $this->app->make(Dispatcher::class);
            $events->listen(MessageLogged::class, function (MessageLogged $event) {
                $this->app->make(ErrorTracker::class)->logged($event->level, $event->message, $event->context);
            });

            // collecting_since: when the first process booted with this list of
            // services (written once per process, after the response).
            $store = $this->app->make(ErrorStore::class);
            $store->bootedAt = Carbon::now('UTC')->getTimestamp();
            $started = false;

            // Flush at the end of each request, command, job, and at shutdown.
            $flush = function () use ($store, &$started) {
                try {
                    if ($this->app->resolved(ErrorTracker::class)) {
                        $this->app->make(ErrorTracker::class)->flush();
                    }
                    if (! $started) {
                        $started = true;
                        $store->start();
                    }
                } catch (\Throwable) {
                    // Never throw, not even at shutdown.
                }
            };
            $this->app->terminating($flush);
            $events->listen([JobProcessed::class, JobFailed::class, CommandFinished::class], $flush);
            register_shutdown_function($flush);
        } catch (\Throwable) {
            // Error tracking is optional; never prevent the application from booting.
        }
    }
}
