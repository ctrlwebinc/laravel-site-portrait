# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/) and the package follows
[Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.1.1] - 2026-12-17

### Fixed

- The Filament and Nova menus no longer link to the administration page when
  it does not exist (`SITE_PORTRAIT_ENABLED=false` or
  `SITE_PORTRAIT_ADMIN=false`): the missing route made every page of the back
  office fail with a 500 error.

## [1.1.0] - 2026-12-03

### Added

- Administration page `/site-portrait`: find the service, choose the shared
  data and the error counters, connect (the browser comes back to the page
  after the approval), see whether the service confirmed the connection,
  change the shared data, disconnect. English and French. For developers who
  cannot run Artisan commands on the server.
- Filament plugin (`Ctrlweb\SitePortrait\Filament\SitePortraitPlugin`) and Nova
  tool (`Ctrlweb\SitePortrait\Nova\SitePortraitTool`) that add the page to the
  navigation. Users of the panel (or of Nova) may open it; the
  `manageSitePortrait` ability, when defined, decides alone.
- Error counters shared from the administration page, as in the WordPress
  plugin: the authorization belongs to the connection and ends with it;
  ticking it starts from empty counters and restarts the queue workers.
  `SITE_PORTRAIT_ERROR_SERVICES` keeps working.
- `site-portrait:prune` is scheduled daily by the package
  (`SITE_PORTRAIT_SCHEDULE_PRUNE=false` to opt out).

### Changed

- A connection started from the administration page ends with a redirection
  to the page instead of the plain confirmation page; connections started
  from `site-portrait:pair` are unchanged.
- `site-portrait:errors` also shows the authorization of the administration
  page.

### Upgrading

- Run the migrations: a new migration adds three columns to
  `site_portrait_pairings`. `site-portrait:pair` keeps working before it runs.

## [1.0.1] - 2026-12-02

### Changed

- The Composer package is now `ctrlwebinc/laravel-site-portrait` (it was
  `ctrlweb/laravel-site-portrait`, never published under that name). The PHP
  namespace `Ctrlweb\SitePortrait` is unchanged.

## [1.0.0] - 2026-12-02

First stable release.

### Added

- Site Portrait protocol version 1 for Laravel 11–13: pairing (authorization
  code + PKCE, Ed25519 key exchange), signed API (`/status`, `/portrait`,
  `/revoke`), replay protection, rate limits, IP allow-list, access log, key
  rotation through endorsements, revocation in both directions.
- Scopes `laravel`, `packages`, `server`, `database`, `storage` and
  `users_counts` (portrait schema 1.1.0), including the file counts of
  `storage.files`.
- Artisan commands: install, pair, status, scopes, show, log, rotate-key,
  disconnect, forget, prune, errors.
- Extension point `SitePortrait::extend()`; extensions receive the pairing
  through `CollectContext::$pairing`.
- Application error counters in `data.laravel.extensions.ctrlweb-errors`
  (same format as the WordPress plugin): errors logged at `warning` and above
  and deprecations, grouped per UTC day (today and yesterday), counters and
  search markers only. Counted and shared only when
  `SITE_PORTRAIT_ERROR_SERVICES` lists the service (empty by default: no
  cost). `collecting_since` means every error since that date was counted
  (the boot of the first process with the option, never null when shared):
  changing the list of services starts from empty counters, and
  `site-portrait:errors --reset` does it after a pause;
  `site-portrait:errors` shows the state.

[Unreleased]: https://github.com/ctrlwebinc/laravel-site-portrait/compare/1.1.1...HEAD
[1.1.1]: https://github.com/ctrlwebinc/laravel-site-portrait/compare/1.1.0...1.1.1
[1.1.0]: https://github.com/ctrlwebinc/laravel-site-portrait/compare/1.0.1...1.1.0
[1.0.1]: https://github.com/ctrlwebinc/laravel-site-portrait/compare/1.0.0...1.0.1
[1.0.0]: https://github.com/ctrlwebinc/laravel-site-portrait/releases/tag/1.0.0
