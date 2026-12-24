# Redis Explorer

Redis Explorer is a PHP package for browsing and editing Redis data. Laravel is the first integration. The same browser UI and PHP core will also power a standalone dashboard, and other PHP applications can use the core directly.

## First milestone

- Browse Redis keys by pattern using `SCAN`.
- Inspect a key's type, value, and time to live (TTL).
- Edit string values.
- Open the same key browser inside Laravel and through a standalone entry point.

The package is in development. Its Composer name is `gkonik/redis-explorer` and its PHP namespace is `Gkonik\RedisExplorer`.
