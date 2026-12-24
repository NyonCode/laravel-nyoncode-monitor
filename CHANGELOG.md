# Changelog

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.2.0] - 2026-12-24

### Changed

- **Breaking:** `NYON_MONITOR_URL` is required and has to be an `https://` address. Reports used to go
  to `https://nyoncode.cz` by default; set it explicitly to keep that. Without it the package does nothing.
- `nyon-monitor:test` says what exactly keeps the package from reporting.

### Added

- The protocol is documented, so any server can receive the reports.

### Security

- A secret after a column name in backticks is hidden.

## [0.1.1] - 2026-12-24

### Security

- Secrets with a missing closing quote, in escaped JSON and in more database errors are hidden.
- Hiding stays fast on very long messages.

## [0.1.0] - 2026-12-24

### Added

- Exceptions, scheduled tasks, queues, Horizon and custom checks reported to NyonCode monitoring.
