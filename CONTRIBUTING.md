# Contributing

Thanks for helping. Bug reports, fixes and new drivers are all welcome.

## Setup

```bash
git clone https://github.com/brainshahriar/laravel-llm-gateway.git
cd laravel-llm-gateway
composer install
```

You need PHP 8.3 or newer with the `pdo_sqlite`, `mbstring` and `curl` extensions. No database server, API key or Docker is needed: the tests use in-memory SQLite and never call a real API.

## Before you open a pull request

All three must pass. CI runs them on every push:

```bash
composer test     # PHPUnit
composer analyse  # PHPStan, level 6
composer lint     # Pint - formats your code; CI runs `vendor/bin/pint --test`
```

- Add tests for any change in behaviour.
- Tests must never reach the network. `Http::preventStrayRequests()` is on for every test, so an un-faked HTTP call fails the test.
- Add a line under `## [Unreleased]` in [CHANGELOG.md](CHANGELOG.md).
- Keep pull requests focused: one change per pull request is easier to review.

## Adding a driver

A driver talks HTTP to one vendor and nothing else. Retries, the circuit breaker, fallback and logging are added around every driver by `LlmManager`, so a driver must not do any of that itself.

1. Create `src/Providers/YourProvider.php` implementing `BrainShahriar\LlmGateway\Contracts\LlmProvider`. Use the `InteractsWithHttp` trait so HTTP errors become the same exception types as in the other drivers.
2. Add a `createYourDriver(array $config, string $name)` method to `LlmManager`, and a config block in `config/llm.php`.
3. Never return an empty string: throw `ContentFilteredException` or `ProviderException` instead.
4. Create `tests/Providers/YourProviderTest.php` that **extends `ProviderContractTestCase`**. The shared contract tests check what every driver must do: report its name, fill in token usage, throw `RateLimitException` on 429, and stream. Then add tests for anything specific to your vendor.

## Reporting bugs

Use the [bug report form](https://github.com/brainshahriar/laravel-llm-gateway/issues/new/choose). For security problems, see [SECURITY.md](SECURITY.md) instead.
