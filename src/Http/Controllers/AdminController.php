<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Http\Controllers;

use Ctrlweb\SitePortrait\Admin\AdminAccess;
use Ctrlweb\SitePortrait\Admin\AdminDecision;
use Ctrlweb\SitePortrait\Errors\ErrorsExtension;
use Ctrlweb\SitePortrait\Errors\ErrorStore;
use Ctrlweb\SitePortrait\Models\AccessLogEntry;
use Ctrlweb\SitePortrait\Pairing\PairingException;
use Ctrlweb\SitePortrait\Pairing\PairingManager;
use Ctrlweb\SitePortrait\Pairing\ServiceClient;
use Ctrlweb\SitePortrait\SitePortrait;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Lang;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Administration page: the steps of "site-portrait:pair", "status",
 * "scopes", "disconnect" and the error counters option, in the browser, for
 * developers who cannot run Artisan commands on the server.
 */
class AdminController
{
    public function __construct(
        protected AdminAccess $access,
        protected PairingManager $pairings,
        protected ServiceClient $client,
        protected SitePortrait $sitePortrait,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $decision = $this->authorize($request);
        if ($decision instanceof RedirectResponse) {
            return $decision;
        }

        $pairing = $this->pairings->active();
        $pending = $pairing === null ? $this->pairings->pending() : null;

        $discovery = null;
        $discoveryError = null;
        $service = $request->query('service');
        $service = is_string($service) ? trim($service) : '';
        if ($pairing === null && $pending === null && $service !== '') {
            try {
                $discovery = $this->client->discover($service);
            } catch (PairingException $e) {
                $message = $this->errorMessage($e->reason, $e->getMessage());
                $discoveryError = ['message' => $message, 'detail' => $message !== $e->getMessage() ? $e->getMessage() : null];
            }
        }

        $errorCounters = null;
        if ($pairing !== null) {
            $origin = ErrorsExtension::serviceOrigin($pairing);
            try {
                $since = app(ErrorStore::class)->since();
            } catch (\Throwable) {
                $since = null;
            }
            $errorCounters = [
                'shared' => app(ErrorsExtension::class)->enabledFor($pairing),
                'by_environment' => $origin !== null && in_array($origin, ErrorsExtension::configuredOrigins(), true),
                'since' => $since !== null ? Carbon::createFromTimestampUTC($since) : null,
                'needs_laravel_scope' => ! in_array('laravel', $pairing->scopes, true),
            ];
        }

        $html = view('site-portrait::admin', [
            'decision' => $decision,
            'pairing' => $pairing,
            'pending' => $pending,
            'discovery' => $discovery,
            'discoveryError' => $discoveryError,
            'serviceUrl' => $service !== '' ? $service : (string) config('site-portrait.admin.service_url', ''),
            'scopes' => $this->sitePortrait->scopes(),
            'errorCounters' => $errorCounters,
            'lastRequest' => $pairing !== null ? AccessLogEntry::query()->latest('id')->first() : null,
            'notice' => $this->notice($request),
            'sitePortrait' => $this->sitePortrait,
        ])->render();

        return new Response($html, 200, [
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    public function connect(Request $request): RedirectResponse
    {
        $decision = $this->authorize($request);
        if ($decision instanceof RedirectResponse) {
            return $decision;
        }

        $service = $request->input('service');
        $scopes = $request->input('scopes');
        if (! is_string($service) || trim($service) === '') {
            return $this->back('error', 'no_service');
        }

        try {
            $discovery = $this->client->discover(trim($service));
            $result = $this->pairings->begin(
                $discovery,
                is_array($scopes) ? array_values(array_filter($scopes, 'is_string')) : [],
                $this->pageUrl(),
                $request->boolean('share_errors'),
            );
        } catch (PairingException $e) {
            return $this->back('error', $e->reason, ['service' => trim($service)], $e->getMessage());
        }

        return new RedirectResponse($result['authorization_url'], 303, ['Referrer-Policy' => 'no-referrer']);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $decision = $this->authorize($request);
        if ($decision instanceof RedirectResponse) {
            return $decision;
        }

        $this->pairings->cancelPending();

        return $this->back('success', 'cancelled');
    }

    public function scopes(Request $request): RedirectResponse
    {
        $decision = $this->authorize($request);
        if ($decision instanceof RedirectResponse) {
            return $decision;
        }

        $scopes = $request->input('scopes');
        $scopes = is_array($scopes) ? array_values(array_filter($scopes, 'is_string')) : [];
        if ($this->sitePortrait->sanitizeScopes($scopes) === []) {
            return $this->back('error', 'no_scope');
        }

        try {
            $this->pairings->setScopes($scopes);
        } catch (PairingException $e) {
            return $this->back('error', $e->reason, [], $e->getMessage());
        }

        return $this->back('success', 'scopes_saved');
    }

    public function errors(Request $request): RedirectResponse
    {
        $decision = $this->authorize($request);
        if ($decision instanceof RedirectResponse) {
            return $decision;
        }

        try {
            $pairing = $this->pairings->setErrorsShared($request->boolean('share_errors'));
        } catch (PairingException $e) {
            return $this->back('error', $e->reason, [], $e->getMessage());
        }

        return $this->back('success', $pairing->errors_enabled_at !== null ? 'errors_on' : 'errors_off');
    }

    public function disconnect(Request $request): RedirectResponse
    {
        $decision = $this->authorize($request);
        if ($decision instanceof RedirectResponse) {
            return $decision;
        }

        try {
            $this->pairings->disconnect('revoked_by_site');
        } catch (PairingException $e) {
            return $this->back('warning', 'disconnected_unnotified', [], $e->getMessage());
        }

        return $this->back('success', 'disconnected');
    }

    /**
     * The decision, or a redirection to the sign-in page; 403 otherwise.
     */
    protected function authorize(Request $request): AdminDecision|RedirectResponse
    {
        $decision = $this->access->check($request);
        if ($decision->allowed) {
            return $decision;
        }
        if ($decision->user === null && $decision->loginUrl !== null && $request->isMethod('GET')) {
            return redirect()->guest($decision->loginUrl);
        }

        throw new HttpException(403, 'You may not manage the Site Portrait connection of this application.');
    }

    /** Absolute URL of this page on the site URL (the return URL must share its origin). */
    protected function pageUrl(): string
    {
        return $this->sitePortrait->siteUrl().'/'.trim((string) config('site-portrait.admin.path', 'site-portrait'), '/');
    }

    /**
     * @param  array<string, string>  $query
     */
    protected function back(string $type, string $key, array $query = [], ?string $detail = null): RedirectResponse
    {
        return redirect()->route('site-portrait.admin.show', $query)->with('site-portrait.notice', [
            'type' => $type,
            'key' => $key,
            'detail' => $detail,
        ]);
    }

    /**
     * Message to show: after an action of this page (session), or when
     * coming back from the service (query string of the callback).
     *
     * @return array{type: string, message: string, detail: string|null}|null
     */
    protected function notice(Request $request): ?array
    {
        $flash = $request->hasSession() ? $request->session()->get('site-portrait.notice') : null;
        if (is_array($flash) && is_string($flash['key'] ?? null)) {
            $type = (string) ($flash['type'] ?? 'success');
            $key = $flash['key'];
            $message = $type === 'error' ? $this->errorMessage($key, null) : (string) __('site-portrait::admin.notices.'.$key);
            $detail = is_string($flash['detail'] ?? null) && $flash['detail'] !== $message ? $flash['detail'] : null;

            return ['type' => $type, 'message' => $message, 'detail' => $detail];
        }

        $outcome = $request->query('site_portrait');
        $reason = $request->query('reason');
        $reason = is_string($reason) && preg_match('/^[a-z0-9_]{1,64}$/', $reason) ? $reason : 'error';

        return match ($outcome) {
            'connected' => ['type' => 'success', 'message' => (string) __('site-portrait::admin.notices.connected'), 'detail' => null],
            'denied' => ['type' => 'warning', 'message' => (string) __('site-portrait::admin.notices.denied'), 'detail' => $reason],
            'failed' => ['type' => 'error', 'message' => $this->errorMessage($reason, null), 'detail' => null],
            default => null,
        };
    }

    /** Translated message of an error code, else the message of the exception. */
    protected function errorMessage(string $reason, ?string $fallback): string
    {
        $key = 'site-portrait::admin.failures.'.$reason;
        if (Lang::has($key)) {
            return (string) __($key);
        }

        return $fallback ?? (string) __('site-portrait::admin.failures.error');
    }
}
