# Changelog

All notable changes to `brainshahriar/laravel-llm-gateway` are documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Documentation: a README whose code samples are checked by the test suite, plus CONTRIBUTING, SECURITY and this changelog.
- The MIT `LICENSE` file, a bug report form, and a dashboard screenshot.
- `.gitattributes`, so installs contain only the files the package needs at runtime.

## [1.0.0] - 2026-12-10

### Added

- Provider abstraction: an `LlmProvider` contract and immutable `LlmRequest`, `LlmResponse`, `Message` and `TokenUsage` objects.
- OpenAI driver (Chat Completions, also usable with OpenAI-compatible APIs via `base_url`) and Gemini driver, both with streaming.
- `LlmManager` and the `Llm` facade, with `Llm::extend()` for custom drivers and a `driver` key so one driver can serve several configured providers.
- `Llm::fake()` with `assertSent`, `assertSentTimes`, `assertNothingSent`, `assertSentContaining` and `assertPromptUsed`.
- Versioned prompt templates stored in the database, with immutable versions, an optional system prompt per version, and rollback by activating an earlier version.
- `{{ placeholder }}` rendering that reports every missing variable at once.
- Fluent builder: `Llm::prompt()` / `Llm::raw()` with `with`, `system`, `using`, `model`, `temperature`, `maxTokens`, `meta`, `asJson`, `generate`, `stream` and `queue`.
- Structured output: JSON extraction, JSON Schema validation and automatic correction attempts, with a budget separate from network retries.
- Retries with exponential backoff, jitter and `Retry-After` support.
- A circuit breaker whose state is shared through the cache, with a single trial request after the cooldown.
- Fallback to a second provider, recorded in the response metadata as `fell_back_from`.
- Queue support: the `GenerateLlmResponse` job with a retry deadline, `ThrottlesExceptions` and an `LlmJobFailed` event.
- Events (`LlmRequestStarted`, `LlmRequestCompleted`, `LlmRequestFailed`) and an `llm_logs` table with tokens, cost and duration. Prompt and response bodies are only stored when enabled.
- Cost calculation from a configurable price table, stored at write time.
- An optional dashboard, disabled by default and protected by the `viewLlmDashboard` gate.
- Artisan commands: `llm:prompt:create`, `llm:prompt:activate` and `llm:circuit`.

[Unreleased]: https://github.com/brainshahriar/laravel-llm-gateway/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/brainshahriar/laravel-llm-gateway/releases/tag/v1.0.0
