# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [v1.7.2] - 2026-12-02

### Security

- `switchToPersona()` and `switchToPersonaFor()` refuse a `Persona` instance owned by another user (before, only IDs were checked). See [GHSA-pj58-rcch-3h2c](https://github.com/Grazulex/laravel-multipersona/security/advisories/GHSA-pj58-rcch-3h2c).
- The session persona pointer is bound to the authenticated user (new session key `active_persona_user_id`): after a user change or a logout without session invalidation, the previous persona is no longer used.

### Fixed

- The first persona switch of a request emits `PersonaSwitched`, so it is recorded in the audit log.
- `SetPersonaFromRequest` no longer re-activates the current persona: `PersonaActivated` is no longer emitted on every request, and the time limit of a temporary persona is kept.

## [v1.2.1] - 2026-10-31

### Security

- `SetPersonaFromRequest` now activates a persona only when it belongs to the authenticated user. Previously, any persona id sent in the `persona_id` parameter or `X-Persona-ID` header could be activated, regardless of ownership. Requests without an authenticated user no longer activate a persona.

## [v1.2.0] - 2026-10-08

### Changed

- **Minimum PHP version is now 8.4**: PHP 8.3 is no longer supported (#7)
- CI test matrix now runs PHP 8.4 and 8.5 (#7)

## [v1.1.0] - 2026-09-17

### Added

- Laravel 13 support (`illuminate/support` `^12.0|^13.0`).

### Changed

- PHP 8.3 is now the minimum supported version.
- Development dependencies updated: `orchestra/testbench` `^10.0|^11.0`, `pestphp/pest` `^3.8|^4.0`, `pestphp/pest-plugin-laravel` `^3.2|^4.0`.
- CI matrix now runs PHP 8.3 / 8.4 against Laravel 12 and 13 (`prefer-lowest` and `prefer-stable`); the release workflow targets Laravel 13.
- README and installation guide updated to reflect the supported Laravel versions.

### Removed

- Laravel 11 support (end of life).

### Fixed

- `rector.php` no longer passes the removed `strictBooleans` option to `withPreparedSets()`, which broke `composer rector` with Rector 2.x.

## [v1.0.0] - 2025-08-05

### Added

- Initial release.

[v1.2.0]: https://github.com/Grazulex/laravel-multipersona/compare/v1.1.0...v1.2.0
[v1.1.0]: https://github.com/Grazulex/laravel-multipersona/compare/v1.0.0...v1.1.0
[v1.0.0]: https://github.com/Grazulex/laravel-multipersona/releases/tag/v1.0.0
