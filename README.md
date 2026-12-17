# Site Portrait for Laravel

`ctrlwebinc/laravel-site-portrait` implements the open **Site Portrait** protocol
for Laravel applications. It lets a service chosen by the site owner (for
example a hosting provider) securely read a **read-only, privacy-minimised
technical portrait** of the application: Laravel and PHP versions, drivers,
queues, server capacity, database size, Composer packages, storage volumes…

It is the Laravel counterpart of the WordPress plugin *ctrlweb Site Portrait*
and speaks the same protocol: a service that supports one supports the other.

- **No shared secret.** Pairing exchanges Ed25519 public keys (OAuth 2.0
  authorization code + PKCE). Every request and every response is signed
  (RFC 9421 HTTP Message Signatures), with replay protection.
- **Opt-in and scoped.** Nothing is sent until you pair; you choose which
  categories of data the service may read, and can change it at any time.
- **Read-only and minimised.** Never `.env` values, credentials, hosts, IP
  addresses, absolute paths, user data, queue names, route URIs or scheduled
  commands. Run `php artisan site-portrait:show` to see exactly what is shared.

## Requirements

- PHP 8.2+ (the `sodium` extension is recommended; a polyfill is bundled)
- Laravel 11, 12 or 13
- HTTPS in production

Laravel 11 is end of life and every 11.x release has open security advisories,
which recent Composer versions refuse to resolve by default. In an existing
Laravel 11 application, `composer require ctrlwebinc/laravel-site-portrait` works
as is: only the new package is resolved, and the locked framework is kept. A
full `composer update` of such an application fails with or without this
package, unless the advisories are explicitly accepted (`policy.advisories`
in `composer.json`). Upgrading to Laravel 12 or 13 is the real fix.

## Installation

```sh
composer require ctrlwebinc/laravel-site-portrait
php artisan site-portrait:install
```

`site-portrait:install` publishes `config/site-portrait.php` and runs the
migrations (three tables: `site_portrait_pairings`, `site_portrait_nonces`,
`site_portrait_access_log`). Without shell access to the server, skip it:
the migrations run with the others at deployment (`php artisan migrate`), and
the configuration works without being published.

Check before pairing:

- `APP_URL` (or `SITE_PORTRAIT_URL`) is the public HTTPS URL of the application.
  It is the identity of the site and the host requests must be signed for.
- Behind a proxy or load balancer, `TrustProxies` is configured so HTTPS and the
  client IP are detected correctly.
- The endpoints are reachable **without redirection** (no trailing-slash,
  `www` or HTTP→HTTPS redirects) and must not move after pairing: a service
  treats a 404 as "pairing gone".
- The endpoints are reachable **without a password**: a staging site behind
  HTTP basic authentication (htpasswd) must let `/site-portrait/v1/*` through,
  or the service can never confirm the pairing.

`site-portrait:prune` is scheduled daily by the package (set
`SITE_PORTRAIT_SCHEDULE_PRUNE=false` to schedule it yourself); the
application's scheduler must run (`schedule:run` every minute).

## Administration page

The package adds a page to the application, `/site-portrait`, to do in the
browser what the commands below do: find the service, choose the shared data
and the error counters, connect, check the confirmation, change the shared
data, disconnect. It is meant for developers who cannot run Artisan commands
on the server. The page follows the locale of the application (English and
French included).

Link it from your back office:

```php
// Filament 3, 4 or 5: in the panel provider
->plugin(\Ctrlweb\SitePortrait\Filament\SitePortraitPlugin::make())

// Laravel Nova 4 or 5: in tools() of the NovaServiceProvider
new \Ctrlweb\SitePortrait\Nova\SitePortraitTool,
```

**Who may open it.** With the Filament plugin, every user who may access the
panel (the panel's own rule: `FilamentUser::canAccessPanel()`); restrict it
with `SitePortraitPlugin::make()->authorize(fn ($user) => $user->is_admin)`.
With Nova installed, every Nova user (the `viewNova` gate). If the application
defines the `manageSitePortrait` ability, it alone decides, for every back
office (`Gate::define('manageSitePortrait', fn ($user) => …)`); this is also
how to open the page in an application without Filament or Nova. Otherwise,
nobody may open it.

Opening the page is not enough to connect: the connection must then be
approved on the service, with an account of the service.

Options (`config/site-portrait.php`, `admin`): `SITE_PORTRAIT_ADMIN=false`
removes the page and its menu links (so does `SITE_PORTRAIT_ENABLED=false`,
with every endpoint), `SITE_PORTRAIT_ADMIN_PATH` moves it, `SITE_PORTRAIT_SERVICE_URL`
pre-fills the address of the service, `admin.middleware` (default `['web']`)
and `admin.guard` (the guard of the `manageSitePortrait` check).

The Filament plugin also accepts `navigationGroup()`, `navigationSort()` and
`navigationIcon()`.

## Pairing from the command line

```sh
php artisan site-portrait:pair https://service.example
```

The command reads the service's discovery document, shows its name and privacy
policy, lets you choose the scopes, then prints an authorization URL. Open it in
a browser, sign in to the service and approve: you are sent back to
`/site-portrait/callback`, which completes the key exchange. The service then
confirms the pairing by calling `/status`.

The callback is protected by a single-use token and the OAuth `state`. To also
require a signed-in user of your application, set for example:

```php
// config/site-portrait.php
'callback_middleware' => ['web', 'auth', 'can:manageSitePortrait'],
```

Non-interactive pairing (deployment scripts): `--scopes=server,database --yes`.

## Commands

| Command | Purpose |
|---|---|
| `site-portrait:install` | Publish the config, run the migrations, print the checklist. |
| `site-portrait:pair {url}` | Connect to a service. |
| `site-portrait:status` | Show the connection, scopes, keys and recent activity. |
| `site-portrait:scopes --grant= --deny=` | Change the granted scopes without re-pairing. |
| `site-portrait:show --scopes=` | Print the portrait exactly as the service would receive it. |
| `site-portrait:log` | Access log of the endpoints. |
| `site-portrait:rotate-key` | Rotate the site signing key (old key published 7 days). |
| `site-portrait:disconnect` | Revoke locally, then notify the service. |
| `site-portrait:forget` | Delete the pairing locally without notifying anyone. |
| `site-portrait:prune` | Delete expired nonces, old log entries and stale authorizations. |
| `site-portrait:errors [--reset]` | Error counters of today and yesterday, and the services they are shared with; `--reset` starts again from empty counters. |

When uninstalling the package, run
`php artisan site-portrait:disconnect --reason=plugin_uninstalled` first.

## Scopes

| Scope | Contents |
|---|---|
| `laravel` | Framework version, environment type, debug and maintenance flags, timezone and locale, optimisation caches, **driver names** (cache, session, queue, mail, broadcasting, filesystem, log), Octane, detected ecosystem packages (Horizon, Livewire, Filament…), pending and failed jobs, batches, scheduled tasks per cron expression, number of routes and commands. |
| `packages` | Installed Composer packages (name, version, type, direct, dev), counts, PHP and extension requirements. Never repository URLs. Hide private packages by name with `hidden_packages` (they are still counted). |
| `server` | OS family, architecture, container detection, web server, PHP version/SAPI/extensions/limits, OPcache, CPU and memory (including cgroup limits), disk space of the storage volume, library versions. |
| `database` | Engine and version, charset, total size, table count and the ten largest tables (prefix stripped), a few server variables. |
| `storage` | Sizes of `storage/app`, `storage/app/public`, logs, framework caches, `public`, `vendor`, `node_modules`, and of local filesystem disks (remote disks are never listed); number of files in `storage/app`, `storage/app/public` and `public`. Computed in one walk with a time budget and cached for an hour. |
| `users_counts` | Number of users of the default auth provider, per role with spatie/laravel-permission. Counts only. |

The WordPress-only scopes (`core`, `plugins`, `themes`, `content`) are not
offered; scopes a service supports for other platforms are ignored.

### Application errors

The package counts the errors of the application and can add them to the
`laravel` scope, under `extensions.ctrlweb-errors` (same format as the
WordPress plugin). Only for the services you allow:

- on the administration page, with the box "Also send the error counts to …"
  (when connecting, or later). The authorization belongs to the connection, as
  in the WordPress plugin: it ends with the disconnection. Ticking it starts
  from empty counters and restarts the queue workers after their current job
  (`queue:restart`), so that they count too. Nothing else to do: no
  environment variable, no configuration cache to rebuild;
- or in the environment, by origin, for instance for a service that is always
  allowed:

  ```dotenv
  SITE_PORTRAIT_ERROR_SERVICES=https://continuum.example
  ```

  Several origins are separated by commas. Scheme and host are compared in
  lower case, without the default port nor a trailing slash.

Any other service gets `{"version": 1, "enabled": false}`.
`php artisan site-portrait:errors` shows whether the connected service
receives them, and the counters of the day.

**What is counted.** Every message logged at `warning` level or above, on any
channel (unhandled exceptions, `report($e)`, `Log::error()`…), through the
`MessageLogged` event; and PHP and Laravel deprecations, through a handler
added to the `deprecations` log channel (they are never counted as warnings).
Counters are kept per UTC day: the portrait has today and yesterday, with the
totals per level, the 20 most frequent groups (10 for deprecations) and the
number of groups left out.

**What is sent, per group:** level, exception class, exception code (SQLSTATE
for a query exception), file **relative to the project root** and line,
Composer package and version when every frame is in `vendor/`, number of
occurrences, first and last occurrence, and a `message_hash`: a keyed hash
(HMAC derived from `APP_KEY`) of the message with numbers, quoted strings,
UUIDs, hexadecimal values and e-mail addresses replaced by tokens.

**What is never sent:** the message itself, a stack trace, an absolute path,
the log context, or anything about the request (URL, route, user, IP, SQL,
bindings, headers).

Nothing is counted, and nothing is hooked into the logger, while no service is
allowed (the default): the option costs one cache read per request until it
is enabled (the authorization of the administration page, cached). Once
enabled, each process writes one cache key (an atomic "add if missing") after
its response, so as to record the start of the collection.

`collecting_since` means "every error since this date has been counted": it
is the boot of the first request, job or command with the option enabled,
even if no error happened since. It is always set when the counters are
shared. Errors from before the activation are never counted.

The counters are kept per list of allowed services: adding, removing or
changing a service starts from empty counters and a new `collecting_since`
(the order and the spelling of the origins do not matter). A process still
running with the previous list (a queue worker not restarted yet) keeps
writing to the previous counters, which are no longer read.

**After pausing the collection**, run `php artisan site-portrait:errors --reset`
when you enable it again with the same services (or go back to a list used
in the last three days). The package does not see the pause, since nothing
runs while the option is empty: without `--reset`, `collecting_since` would
keep its date from before the pause and the totals would miss the errors of
the pause.

Limits:

- Counters live in the cache (`SITE_PORTRAIT_ERROR_CACHE_STORE`, default
  store). Clearing the cache resets them, and `collecting_since` restarts at
  the next request.
- The option is read when a process boots: after changing
  `SITE_PORTRAIT_ERROR_SERVICES`, clear or rebuild the configuration cache
  and restart the queue workers (`queue:restart`). The box of the
  administration page does both by itself.
- The `file` cache store has no atomic increment: concurrent processes can
  lose a few occurrences. Redis, Memcached and the database store are exact.
- Rotating `APP_KEY` changes every `message_hash` and group id: the groups
  look new to the service.
- At most 200 groups per day; beyond, new errors still count in the totals.
- Exceptions Laravel does not report (`dontReport`: validation, 404,
  authorization…) are not counted, nor errors that happen before the
  application has booted or outside PHP.
- Each process keeps its counters in memory and writes them at the end of the
  request, job or command, at shutdown, and when 100 groups or 10 seconds have
  accumulated.

### Extending the portrait

Add your own data under `data.<scope>.extensions.<slug>` (it cannot alter the
core members, and you are responsible for keeping it free of secrets):

```php
use Ctrlweb\SitePortrait\Facades\SitePortrait;

SitePortrait::extend('laravel', 'acme-billing', fn () => [
    'invoices_count' => Invoice::count(),
]);
```

Collectors can also be replaced through the `scopes` map of the configuration.

## Security

- Every endpoint requires a valid signature from a pinned service key; session,
  cookie and token authentication are ignored. Responses (errors included) are
  signed with the site key and bound to the request.
- Requests are accepted within a 300-second window and each nonce only once.
- Rate limits: 60 authenticated requests per hour (sliding window), and 30
  failed requests per IP and hour; valid requests are never blocked by the latter.
- Optional IP allow-list (`SITE_PORTRAIT_IP_ALLOWLIST`, IPs or CIDR ranges).
- The site private key is stored encrypted with `APP_KEY`. If you rotate
  `APP_KEY`, keep the old key in `APP_PREVIOUS_KEYS` or pair again.
- Outbound calls (discovery, code exchange, revocation notice) only happen on
  an administrator's action, require HTTPS, follow no redirects, are size-capped
  and refuse private or reserved addresses (the resolved address is pinned).
- A proxy that rewrites the path or the host, or that alters the response body,
  breaks signature verification by design.
- The administration page uses the session and CSRF protection of the `web`
  middleware group, checks the access on every action, and only sends the
  browser back to an address of the application after the authorization.

Development mode (`SITE_PORTRAIT_DEV_MODE=true`) accepts plain HTTP and local
hosts, only when `APP_ENV` is `local` or `development` and the hosts are
`localhost`, `127.0.0.1`, `[::1]`, `*.test` or `*.localhost`. Never enable it in
production.

## Testing

```sh
composer test            # PHPUnit (Orchestra Testbench), protocol test vectors included
composer analyse         # Larastan
composer lint            # Pint
composer test:e2e        # interoperability with the reference service
```

The end-to-end test serves a workbench application (`testbench.yaml`) and pairs
it with the reference service of the specification (`bin/reference-client.mjs`
in the [site-portrait-protocol](https://github.com/ctrlwebinc/site-portrait-protocol)
repository, which needs `npm install` for schema validation). It looks for that
repository in `../site-portrait-protocol`; set `SP_REFERENCE_DIR` to use
another checkout.

## License

The package is released under the [MIT license](LICENSE). The protocol
specification and the JSON schemas in `resources/schema/` are licensed under
CC-BY-4.0.
