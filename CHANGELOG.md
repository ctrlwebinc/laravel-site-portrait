# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/) and the package follows
[Semantic Versioning](https://semver.org/).

## [Unreleased]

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

[Unreleased]: https://github.com/ctrlwebinc/laravel-site-portrait/compare/1.0.1...HEAD
[1.0.1]: https://github.com/ctrlwebinc/laravel-site-portrait/compare/1.0.0...1.0.1
[1.0.0]: https://github.com/ctrlwebinc/laravel-site-portrait/releases/tag/1.0.0
