{{-- Administration page of Site Portrait (AdminController). Self-contained: no asset, no layout of the application. --}}
@php
    $t = fn (string $key, array $replace = []) => __('site-portrait::admin.'.$key, $replace);
    $serviceName = $pairing?->service['name'] ?? null;
    $dateFormat = fn ($date) => $date?->copy()->locale(app()->getLocale())->isoFormat('LLL');
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $t('title') }} · {{ $sitePortrait->siteName() }}</title>
    <style>
        :root {
            --bg: #f6f7f9; --card: #ffffff; --text: #1f2328; --muted: #59636e; --line: #d8dee4;
            --accent: #0b63ce; --accent-text: #ffffff; --ok: #1a7f37; --ok-bg: #dafbe1;
            --warn: #9a6700; --warn-bg: #fff8c5; --ko: #cf222e; --ko-bg: #ffebe9;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #0d1117; --card: #161b22; --text: #e6edf3; --muted: #9198a1; --line: #30363d;
                --accent: #4493f8; --accent-text: #0d1117; --ok: #3fb950; --ok-bg: #12261e;
                --warn: #d29922; --warn-bg: #272115; --ko: #f85149; --ko-bg: #2d1517;
            }
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--text); font: 15px/1.55 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        main { max-width: 46rem; margin: 0 auto; padding: 2rem 1rem 4rem; }
        header { display: flex; align-items: baseline; justify-content: space-between; gap: 1rem; flex-wrap: wrap; margin-bottom: 1.25rem; }
        h1 { font-size: 1.5rem; margin: 0; }
        h2 { font-size: 1.05rem; margin: 0 0 .75rem; }
        a { color: var(--accent); }
        .muted { color: var(--muted); }
        .small { font-size: .85rem; }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: .6rem; padding: 1.25rem; margin-bottom: 1rem; }
        .notice { border-radius: .5rem; padding: .75rem 1rem; margin-bottom: 1rem; border: 1px solid var(--line); }
        .notice.success { background: var(--ok-bg); border-color: var(--ok); }
        .notice.warning { background: var(--warn-bg); border-color: var(--warn); }
        .notice.error { background: var(--ko-bg); border-color: var(--ko); }
        .notice p { margin: 0; }
        .notice .detail { margin-top: .35rem; font-size: .8rem; color: var(--muted); word-break: break-word; }
        dl { display: grid; grid-template-columns: minmax(8rem, max-content) 1fr; gap: .4rem 1rem; margin: 0; }
        dt { color: var(--muted); }
        dd { margin: 0; word-break: break-word; }
        label.check { display: flex; gap: .6rem; align-items: flex-start; padding: .45rem 0; }
        label.check input { margin-top: .3rem; }
        label.check span small { display: block; color: var(--muted); }
        input[type=url], input[type=text] { width: 100%; padding: .55rem .7rem; border: 1px solid var(--line); border-radius: .4rem; background: var(--bg); color: var(--text); font: inherit; }
        .row { display: flex; gap: .5rem; flex-wrap: wrap; align-items: center; }
        .row input[type=url] { flex: 1 1 18rem; width: auto; }
        button { font: inherit; padding: .5rem 1rem; border-radius: .4rem; border: 1px solid var(--accent); background: var(--accent); color: var(--accent-text); cursor: pointer; }
        button.secondary { background: transparent; color: var(--text); border-color: var(--line); }
        button.danger { background: transparent; color: var(--ko); border-color: var(--ko); }
        .badge { display: inline-block; padding: .05rem .5rem; border-radius: 1rem; font-size: .8rem; border: 1px solid var(--line); }
        .badge.ok { color: var(--ok); border-color: var(--ok); }
        .badge.warn { color: var(--warn); border-color: var(--warn); }
        code { font-size: .85em; background: var(--bg); padding: .05rem .3rem; border-radius: .25rem; word-break: break-all; }
        fieldset { border: 0; padding: 0; margin: 0 0 1rem; }
        legend { font-weight: 600; margin-bottom: .25rem; }
        .actions { margin-top: 1rem; display: flex; gap: .5rem; flex-wrap: wrap; }
    </style>
</head>
<body>
<main>
    <header>
        <h1>{{ $t('title') }}</h1>
        @if ($decision->backUrl)
            <a href="{{ $decision->backUrl }}">← {{ $t('back', ['name' => $decision->backLabel ?: $t('back_office')]) }}</a>
        @endif
    </header>

    <p class="muted">{{ $t('intro') }}</p>

    @if ($notice)
        <div class="notice {{ $notice['type'] }}" role="status">
            <p>{{ $notice['message'] }}</p>
            @if ($notice['detail'])
                <div class="detail">{{ $notice['detail'] }}</div>
            @endif
        </div>
    @endif

    @if ($pairing)
        {{-- Connected --}}
        <section class="card">
            <h2>{{ $t('connected.title', ['service' => $serviceName]) }}</h2>
            <dl>
                <dt>{{ $t('connected.service') }}</dt>
                <dd>{{ $serviceName }} <span class="muted small">{{ $pairing->service['origin'] ?? '' }}</span></dd>
                @if ($pairing->account_hint)
                    <dt>{{ $t('connected.account') }}</dt>
                    <dd>{{ $pairing->account_hint }}</dd>
                @endif
                <dt>{{ $t('connected.since') }}</dt>
                <dd>{{ $dateFormat($pairing->connected_at) }}</dd>
                <dt>{{ $t('connected.confirmation') }}</dt>
                <dd>
                    @if ($pairing->confirmed_at)
                        <span class="badge ok">{{ $t('connected.confirmed') }}</span>
                        <span class="muted small">{{ $dateFormat($pairing->confirmed_at) }}</span>
                    @else
                        <span class="badge warn">{{ $t('connected.not_confirmed') }}</span>
                    @endif
                </dd>
                @if ($lastRequest)
                    <dt>{{ $t('connected.last_request') }}</dt>
                    <dd>{{ $dateFormat($lastRequest->created_at) }} <span class="muted small">{{ $lastRequest->method }} {{ $lastRequest->endpoint }} → {{ $lastRequest->status }}</span></dd>
                @endif
            </dl>
            @unless ($pairing->confirmed_at)
                <p class="notice warning small" style="margin: 1rem 0 0;">{{ $t('connected.not_confirmed_help', ['url' => $sitePortrait->endpointUrl('status')]) }}</p>
            @endunless
        </section>

        <section class="card">
            <h2>{{ $t('scopes.title') }}</h2>
            <form method="post" action="{{ route('site-portrait.admin.scopes') }}">
                @csrf
                @foreach ((array) ($pairing->service['scopes_supported'] ?? []) as $scope)
                    @if (in_array($scope, $scopes, true))
                        <label class="check">
                            <input type="checkbox" name="scopes[]" value="{{ $scope }}" @checked(in_array($scope, $pairing->scopes, true))>
                            <span><code>{{ $scope }}</code> <small>{{ $t('scope_descriptions.'.$scope) }}</small></span>
                        </label>
                    @endif
                @endforeach
                <div class="actions"><button type="submit">{{ $t('scopes.save') }}</button></div>
            </form>
        </section>

        <section class="card">
            <h2>{{ $t('errors.title') }}</h2>
            <p class="muted small">{{ $t('errors.help') }}</p>
            @if ($errorCounters['by_environment'])
                <p><span class="badge ok">{{ $t('errors.shared') }}</span> {{ $t('errors.by_environment') }}</p>
            @else
                <form method="post" action="{{ route('site-portrait.admin.errors') }}">
                    @csrf
                    <input type="hidden" name="share_errors" value="0">
                    <label class="check">
                        <input type="checkbox" name="share_errors" value="1" @checked($pairing->errors_enabled_at !== null)>
                        <span>{{ $t('errors.checkbox', ['service' => $serviceName]) }}</span>
                    </label>
                    <div class="actions"><button type="submit">{{ $t('errors.save') }}</button></div>
                </form>
            @endif
            @if ($errorCounters['shared'])
                <p class="small muted">{{ $t('errors.collecting_since', ['date' => $errorCounters['since'] ? $dateFormat($errorCounters['since']) : $t('errors.not_started')]) }}</p>
                @if ($errorCounters['needs_laravel_scope'])
                    <p class="notice warning small">{{ $t('errors.needs_laravel_scope') }}</p>
                @endif
            @endif
        </section>

        <section class="card">
            <h2>{{ $t('disconnect.title') }}</h2>
            <p class="muted small">{{ $t('disconnect.help', ['service' => $serviceName]) }}</p>
            <form method="post" action="{{ route('site-portrait.admin.disconnect') }}" onsubmit="return confirm(@js($t('disconnect.confirm', ['service' => $serviceName])));">
                @csrf
                <button type="submit" class="danger">{{ $t('disconnect.button') }}</button>
            </form>
        </section>
    @elseif ($pending)
        {{-- Authorization in progress --}}
        <section class="card">
            <h2>{{ $t('pending.title') }}</h2>
            <p>{{ $t('pending.help', ['service' => $pending->service['name'] ?? '', 'time' => $pending->expires_at?->diffForHumans()]) }}</p>
            <form method="post" action="{{ route('site-portrait.admin.cancel') }}">
                @csrf
                <button type="submit" class="secondary">{{ $t('pending.cancel') }}</button>
            </form>
        </section>
    @else
        {{-- Not connected: find the service, then consent --}}
        <section class="card">
            <h2>{{ $t('connect.title') }}</h2>
            <form method="get" action="{{ route('site-portrait.admin.show') }}">
                <label for="service">{{ $t('connect.service_url') }}</label>
                <div class="row" style="margin-top: .35rem;">
                    <input type="url" id="service" name="service" value="{{ $serviceUrl }}" placeholder="https://service.example" required>
                    <button type="submit" class="{{ $discovery ? 'secondary' : '' }}">{{ $t('connect.find') }}</button>
                </div>
            </form>
            @if ($discoveryError)
                <div class="notice error" style="margin: 1rem 0 0;">
                    <p>{{ $discoveryError['message'] }}</p>
                    @if ($discoveryError['detail'])
                        <div class="detail">{{ $discoveryError['detail'] }}</div>
                    @endif
                </div>
            @endif
        </section>

        @if ($discovery)
            <section class="card">
                <h2>{{ $discovery['name'] }}</h2>
                <dl>
                    <dt>{{ $t('connect.origin') }}</dt>
                    <dd>{{ $discovery['origin'] }}</dd>
                    @if ($discovery['description'] !== '')
                        <dt>{{ $t('connect.description') }}</dt>
                        <dd>{{ $discovery['description'] }}</dd>
                    @endif
                    <dt>{{ $t('connect.privacy') }}</dt>
                    <dd><a href="{{ $discovery['privacy_policy_url'] }}" target="_blank" rel="noopener noreferrer">{{ $discovery['privacy_policy_url'] }}</a></dd>
                    @if ($discovery['terms_url'] !== '')
                        <dt>{{ $t('connect.terms') }}</dt>
                        <dd><a href="{{ $discovery['terms_url'] }}" target="_blank" rel="noopener noreferrer">{{ $discovery['terms_url'] }}</a></dd>
                    @endif
                    @if ($discovery['contact'] !== '')
                        <dt>{{ $t('connect.contact') }}</dt>
                        <dd>{{ $discovery['contact'] }}</dd>
                    @endif
                </dl>

                <form method="post" action="{{ route('site-portrait.admin.connect') }}" style="margin-top: 1.25rem;">
                    @csrf
                    <input type="hidden" name="service" value="{{ $discovery['origin'] }}">
                    <fieldset>
                        <legend>{{ $t('connect.scopes') }}</legend>
                        <p class="muted small" style="margin: 0 0 .25rem;">{{ $t('connect.scopes_help') }}</p>
                        @foreach ($discovery['scopes_supported'] as $scope)
                            <label class="check">
                                <input type="checkbox" name="scopes[]" value="{{ $scope }}" @checked(in_array($scope, $discovery['scopes_requested'], true))>
                                <span>
                                    <code>{{ $scope }}</code> <small>{{ $t('scope_descriptions.'.$scope) }}</small>
                                    @if (! empty($discovery['scope_reasons'][$scope]))
                                        <small>{{ $t('connect.reason', ['service' => $discovery['name'], 'reason' => $discovery['scope_reasons'][$scope]]) }}</small>
                                    @endif
                                </span>
                            </label>
                        @endforeach
                    </fieldset>
                    <fieldset>
                        <legend>{{ $t('errors.title') }}</legend>
                        <label class="check">
                            <input type="checkbox" name="share_errors" value="1">
                            <span>{{ $t('errors.checkbox', ['service' => $discovery['name']]) }} <small>{{ $t('errors.help') }}</small></span>
                        </label>
                    </fieldset>
                    <p class="muted small">{{ $t('connect.next', ['service' => $discovery['name']]) }}</p>
                    <div class="actions"><button type="submit">{{ $t('connect.button') }}</button></div>
                </form>
            </section>
        @endif
    @endif

    <section class="card small">
        <dl>
            <dt>{{ $t('site.url') }}</dt>
            <dd><code>{{ $sitePortrait->origin() }}</code></dd>
            <dt>{{ $t('site.status') }}</dt>
            <dd><code>{{ $sitePortrait->endpointUrl('status') }}</code></dd>
            <dt>{{ $t('site.version') }}</dt>
            <dd>{{ $sitePortrait->version() }}</dd>
        </dl>
        @if ($sitePortrait->isDevMode())
            <p class="notice warning" style="margin: 1rem 0 0;">{{ $t('site.dev_mode') }}</p>
        @elseif (! str_starts_with($sitePortrait->origin(), 'https://'))
            <p class="notice error" style="margin: 1rem 0 0;">{{ $t('site.not_https') }}</p>
        @endif
    </section>
</main>
</body>
</html>
