# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.0.0] - 2026-12-02

### Changed (BREAKING)
- **Laravel 12 support dropped**; `illuminate/support` is now `^13.0`, matching the package's PHP ^8.3 floor (Laravel 13's own minimum). Users on Laravel 12 should stay on `^1.0`. PHP requirement is unchanged.
- `IdGenerator`, `ApcuAtomicCounter`, `FileAtomicCounter`, `RedisAtomicCounter`, `FixedWorkerIdAllocator`, `HostnameHashWorkerIdAllocator`, `IpHashWorkerIdAllocator` and `IpLastOctetWorkerIdAllocator` are now `final readonly class`. Constructors, public methods and behaviour are unchanged; dynamic properties can no longer be attached to their instances.

### Changed
- Class constants now declare their types (e.g. `public const string DEFAULT_KEY_PREFIX`), a PHP 8.3 feature.
- Methods that implement an interface or override a parent method carry `#[\Override]`. PHPStan's `checkMissingOverrideMethodAttribute` is enabled so a missing attribute fails CI.
- `orchestra/testbench` is now `^11.0`; `phpunit/phpunit` is `^12.5|^13.0`: PHPUnit 13 needs PHP 8.4.1+, so PHP 8.3 runs PHPUnit 12.5 and PHP 8.4 and later run PHPUnit 13.
- Pint enforces `declare_strict_types`, so a PHP file without `declare(strict_types=1)` fails `pint --test` in CI and `pint` adds it.
- README (en/ja): Laravel badge updated to 13. A Requirements section lists PHP ^8.3 (tested on 8.3–8.6), Laravel ^13.0 and the extensions, including that APCu 5.1.28 and phpredis 6.3.0 do not build on PHP 8.6 yet. The table of contents linked a "Timestamp Strategy" section that does not exist; it now links "Sequence Strategy".
- CI adds PHP 8.6. Its job builds APCu and phpredis from their development branches, since their latest releases do not build on 8.6, and does not block until releases support it.
- `RedisAtomicCounter` checks at construction that the client's `eval()` and `set()` are callable, not merely declared: a client with a private `eval()` used to pass and fail on first use. The inline `@var callable` annotations are gone.
- `RedisAtomicCounter` is documented as requiring a phpredis client. Its docblock and constructor error said Predis was supported too, but Predis takes `eval()`'s arguments in another order and returns a `Status` object from `SET`, so it never worked. The error message is now `Redis client must expose eval() and set() methods (phpredis).`
- `bin/konayuki-doctor` requires PHP 8.3, matching `composer.json` (it still accepted 8.2).
- Tests: `RedisAtomicCounter` gets its first tests. Unit tests use a fake client at the Redis boundary to cover what it passes to `eval()` and how it reads the `eval()` / `set NX` results. A new feature test runs it against a real Redis (skipped without `ext-redis` or a reachable server; CI and the `app` service of `docker compose` provide one) and covers the Lua script and flush detection. The test that uses the machine's real hostname moved from Unit to Feature. Test methods use the `#[Test]` attribute instead of the `test_` prefix, and comments follow Arrange / Act / Assert in Unit tests and Given / When / Then in Feature tests.

### Fixed
- README (en/ja) described a `KONAYUKI_COUNTER` `.env` switch for the counter backend, which never existed: the service provider always binds `ApcuAtomicCounter`. The README now shows how to bind `RedisAtomicCounter` or `FileAtomicCounter` in an application service provider.
- README (en/ja): the Kasumi example decoded a string ID with `scramble($encoded)->toInt()`, which does not accept a string; it now uses `unscramble()` (Kasumi 2.0+) and resolves the scrambler from the container instead of reading `env()` directly.

## [1.0.1] - 2026-04-25

### Fixed
- Sentinel keys are now per process (`getmypid()`, plus `gethostname()` for Redis). Previously a shared sentinel let only the first process detect an APCu / Redis / file wipe, so other processes could skip the safety wait and emit colliding IDs in the same millisecond.

## [1.0.0] — 2026-04-25

### Added

- Initial package skeleton (`composer.json`, `phpstan.neon`, `pint.json`, `phpunit.xml`)
- Architecture: `IdGenerator` + `SnowflakeId` VO + `Layout` config
- Ports: `AtomicCounter`, `Clock`, `WorkerIdAllocator`, `SequenceStrategy`, `TimestampStrategy`
- Adapters: `ApcuAtomicCounter`, `InMemoryAtomicCounter`, `SystemClock`, `FrozenClock`
- Adapters: `FileLockWorkerIdAllocator`, `FixedWorkerIdAllocator`
- Adapters: `IpHashWorkerIdAllocator`, `IpLastOctetWorkerIdAllocator`, `HostnameHashWorkerIdAllocator`
- Adapters: `MonotonicSequenceStrategy`, `RandomSequenceStrategy`
- Adapters: `RedisAtomicCounter`, `FileAtomicCounter`
- `IpHashWorkerIdAllocator::fromLayout()`, `HostnameHashWorkerIdAllocator::fromLayout()`, `IpLastOctetWorkerIdAllocator::fromLayout()` — layout-aware factory methods; auto-derive `maxWorkers` from `Layout::maxWorkerId`
- Laravel integration: `KonayukiServiceProvider`, `Konayuki` facade
- README: client-side encoding examples (JSON string, C# `long.Parse`, Kasumi obfuscation)

### Changed

- `config/konayuki.php`: `max_workers` defaults to `null` (auto-derived from `layout->maxWorkerId + 1`); explicit `KONAYUKI_MAX_WORKERS` still works as a concurrency cap
- `KonayukiServiceProvider`: derives `maxWorkers` from the layout when not explicitly configured; clamps when set — changing `worker_bits` no longer silently mismatches the allocator

### Fixed

- `README`: corrected `$id->toInt()` references to `$id->value`
- Hint allocators would produce worker_ids outside the layout's range (or under-utilize worker space) when `worker_bits` was changed without updating `max_workers` — now handled automatically
