# Changelog

All notable changes to this package are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the package uses [Semantic Versioning](https://semver.org/).

## [0.0.2] - 2026-12-07

### Added

- `numbers->waitForSms()` accepts `markAsRead:`. On device numbers an SMS that arrives while the call waits is marked as read on the phone; `mark_as_read` in the result (`scheduled`, `not_authorized`, `unsupported`, `already_received`) tells whether it was scheduled.

## [0.0.1] - 2026-12-03

### Added

- First public release.
