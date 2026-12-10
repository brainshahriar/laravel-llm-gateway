# Laravel LLM Gateway

A reliable, testable way for Laravel apps to talk to LLMs: versioned prompts, schema-validated JSON output, retries, a circuit breaker, provider fallback, queueing and cost logging - and `Llm::fake()` for tests that need no API key.

[![Tests](https://github.com/brainshahriar/laravel-llm-gateway/actions/workflows/tests.yml/badge.svg)](https://github.com/brainshahriar/laravel-llm-gateway/actions)
[![Latest Version](https://img.shields.io/packagist/v/brainshahriar/laravel-llm-gateway.svg)](https://packagist.org/packages/brainshahriar/laravel-llm-gateway)
[![Total Downloads](https://img.shields.io/packagist/dt/brainshahriar/laravel-llm-gateway.svg)](https://packagist.org/packages/brainshahriar/laravel-llm-gateway)
[![License](https://img.shields.io/packagist/l/brainshahriar/laravel-llm-gateway.svg)](LICENSE)

```bash
composer require brainshahriar/laravel-llm-gateway
```

```php
use BrainShahriar\LlmGateway\Facades\Llm;

$result = Llm::raw("Classify this support ticket: {$ticket->body}")
    ->asJson(['type' => 'object', 'required' => ['priority'], 'properties' => ['priority' => ['enum' => ['low', 'high']]]])
    ->generate()
    ->json(); // ['priority' => 'high'] - validated against the schema, or the model is asked to fix it
```

And in your tests - no API key, no network, no cost:

```php
Llm::fake(['Thanks for getting in touch - your refund is on the way.']);

$this->post('/tickets/1/reply')->assertOk();

Llm::assertSentContaining('refund policy');
```

![The LLM Gateway dashboard, showing totals, requests per day, a per-model breakdown and recent requests](https://raw.githubusercontent.com/brainshahriar/laravel-llm-gateway/main/docs/dashboard.png)

<sub>The optional dashboard (sample data). It is disabled by default and locked behind a gate.</sub>

## Why this package

- **Test your AI features without an API key.** `Llm::fake()` works like `Mail::fake()` and `Http::fake()`: canned answers, recorded requests, and assertions that print what was actually sent when they fail.
- **JSON you can trust.** Ask for output matching a JSON Schema. The answer is extracted (markdown fences and chatter removed), validated, and - if it is wrong - the model is shown its own mistake and asked again.
- **Stays up when a provider does not.** Retries with exponential backoff and jitter, a circuit breaker shared by every worker, and automatic fallback to a second provider.

## Contents

- [Installation](#installation)
- [Configuration](#configuration)
- [Making requests](#making-requests)
- [Versioned prompts](#versioned-prompts)
- [Structured output](#structured-output)
- [Streaming](#streaming)
- [Providers](#providers)
- [Reliability: retries, circuit breaker, fallback](#reliability-retries-circuit-breaker-fallback)
- [Queues](#queues)
- [Usage and cost logging](#usage-and-cost-logging)
- [Dashboard](#dashboard)
- [Testing your app](#testing-your-app)
- [Errors](#errors)
- [Compatibility](#compatibility)
- [Testing this package](#testing-this-package) · [Contributing](#contributing) · [Security](#security) · [License](#license)

## Installation

```bash
composer require brainshahriar/laravel-llm-gateway
php artisan migrate
```

The service provider and the `Llm` facade are registered automatically. The migrations create three tables: `llm_prompts`, `llm_prompt_versions` and `llm_logs`.

To change settings beyond the `.env` variables below, publish the config file:

```bash
php artisan vendor:publish --tag=llm-config
```

## Configuration

Add the provider you use to `.env`:

```dotenv
LLM_PROVIDER=gemini
GEMINI_API_KEY=your-key
GEMINI_MODEL=a-current-gemini-model
```

| Variable | Default | Meaning |
|---|---|---|
| `LLM_PROVIDER` | `openai` | The default provider |
| `LLM_FALLBACK` | none | Provider to use when the default one is down |
| `OPENAI_API_KEY` / `OPENAI_MODEL` / `OPENAI_BASE_URL` | - / - / `https://api.openai.com/v1` | OpenAI, or any OpenAI-compatible API |
| `GEMINI_API_KEY` / `GEMINI_MODEL` / `GEMINI_BASE_URL` | - / `gemini-3.8-flash` / Google's v1beta URL | Google Gemini |
| `LLM_QUEUE_CONNECTION` / `LLM_QUEUE` | your app's defaults | Where `->queue()` sends jobs |
| `LLM_CIRCUIT_STORE` | your default cache store | Where circuit breaker state is kept |
| `LLM_DASHBOARD_ENABLED` / `LLM_DASHBOARD_PATH` | `false` / `llm` | The dashboard |

Model names change often. Take them from your provider's current model list, not from a tutorial.

Everything else - retry timings, circuit breaker thresholds, structured-output attempts, table prefix, logging and prices - lives in `config/llm.php`, with a comment on every option.

## Making requests

Every request starts with `Llm::raw()` (plain text) or `Llm::prompt()` (a stored, versioned template). Nothing is sent until `generate()`, `stream()` or `queue()`.

```php
$response = Llm::raw('Summarise this ticket in one sentence: '.$ticket->body)
    ->system('You are a concise support assistant.')
    ->using('gemini')          // this call only; otherwise LLM_PROVIDER
    ->model('a-specific-model') // otherwise the provider's configured model
    ->temperature(0.2)
    ->maxTokens(300)
    ->meta(['ticket_id' => $ticket->id]) // stored on the log row
    ->generate();

$response->content;            // the text
$response->provider;           // who actually answered (after a fallback, not who was asked)
$response->model;              // the exact model that answered
$response->usage->inputTokens; // and ->outputTokens, ->total()
$response->costUsd;            // null when the model has no configured price
```

## Versioned prompts

Prompts are stored in the database, so you can change them - and roll them back - without a deploy. Versions are immutable: you never edit one, you add the next.

```bash
php artisan llm:prompt:create support.reply --from=prompts/support-reply.txt \
    --system="You are a polite support agent for {{ company }}."
```

`prompts/support-reply.txt`:

```text
Customer {{ customer }} wrote:

{{ issue }}

Write a short, friendly reply.
```

```php
$reply = Llm::prompt('support.reply')
    ->with(['customer' => $user->name, 'issue' => $ticket->body, 'company' => 'Acme'])
    ->generate();
```

- A missing variable throws `MissingPromptVariableException` naming **every** missing placeholder - it is never silently replaced with an empty string.
- Running `llm:prompt:create` again for the same key adds the next version but does **not** activate it, so you can test it first.

```bash
php artisan llm:prompt:create support.reply --from=prompts/support-reply-v2.txt   # v2, inactive
php artisan llm:prompt:activate support.reply 2                                    # go live
php artisan llm:prompt:activate support.reply 1                                    # roll back
```

The same from code:

```php
use BrainShahriar\LlmGateway\Models\Prompt;

$prompt = Prompt::findByKey('support.reply');
$version = $prompt->newVersion($template, ['system' => 'You are a polite support agent.']);
$prompt->activate($version->version);
```

## Structured output

```php
$schema = [
    'type' => 'object',
    'required' => ['reply', 'priority'],
    'properties' => [
        'reply' => ['type' => 'string'],
        'priority' => ['enum' => ['low', 'medium', 'high']],
    ],
];

$response = Llm::prompt('support.reply')
    ->with(['customer' => 'Sam', 'issue' => 'My parcel is late', 'company' => 'Acme'])
    ->asJson($schema)
    ->generate();

$response->json(); // ['reply' => '...', 'priority' => 'high']
```

What happens:

1. The schema is added to the request, and the provider's native JSON mode is switched on.
2. The JSON is extracted from the answer, even from a ```` ```json ```` fence or a sentence of commentary.
3. It is validated against the schema ([opis/json-schema](https://opis.io/json-schema/)).
4. If it is invalid, the model gets its own answer back with precise errors, such as `/priority: expected one of [low, medium, high], got 'urgent'`, and tries again.
5. After `structured.max_attempts` (default 3) a `SchemaValidationException` is thrown, carrying the last raw output and the errors.

Correction attempts and network retries have **separate budgets**: a rate-limited call never uses up the attempts that schema correction needs. `$response->usage` and `$response->costUsd` include every attempt.

## Streaming

```php
return response()->stream(function () use ($ticket) {
    foreach (Llm::raw('Draft a reply to: '.$ticket->body)->stream() as $chunk) {
        echo $chunk;
        ob_flush();
        flush();
    }
}, 200, ['Content-Type' => 'text/plain; charset=utf-8', 'X-Accel-Buffering' => 'no']);
```

When the stream ends, the generator returns the full response, including token usage:

```php
$stream = Llm::raw('Hello')->stream();

foreach ($stream as $chunk) {
    // ...
}

$response = $stream->getReturn(); // LlmResponse
```

Retries and fallback apply only until the first chunk arrives. After that, a retry would repeat text the user has already seen.

## Providers

**Built in:** `openai` (Chat Completions) and `gemini`.

**OpenAI-compatible APIs** (local or hosted) reuse the `openai` driver. Publish the config and add a provider:

```php
// config/llm.php
'providers' => [
    // ...
    'local' => [
        'driver' => 'openai',
        'key' => env('LOCAL_LLM_KEY', 'not-needed'),
        'base_url' => 'http://localhost:11434/v1',
        'model' => 'your-local-model',
        'timeout' => 120,
    ],
],
```

```php
Llm::raw('Hello')->using('local')->generate();
```

**Your own driver.** Implement `BrainShahriar\LlmGateway\Contracts\LlmProvider` (`name()`, `generate()`, `stream()`) and register it, e.g. in `AppServiceProvider::boot()`:

```php
Llm::extend('internal', fn ($app, array $config, string $name) => new InternalModelProvider($config));
```

Custom drivers get the same retries, circuit breaker, fallback and logging as the built-in ones.

## Reliability: retries, circuit breaker, fallback

Every provider is wrapped in the same layers:

```
Logging ( Fallback ( Circuit breaker ( Retry ( driver ) ) ) )
```

- **Retry** - network errors, 408, 429 and 5xx are retried with exponential backoff and jitter (`retry.times`, `retry.base_delay_ms`, `retry.max_delay_ms`). A `Retry-After` header is honoured, up to `max_delay_ms` (a longer wait is thrown at once rather than blocking the request). Errors that will never succeed (400, 401, 403, 404, 422) are thrown at once.
- **Circuit breaker** - after `circuit_breaker.failures` failures (default 5) within `cooldown_seconds` (default 60), calls fail instantly with `CircuitOpenException` instead of waiting on a dead service. After the cooldown, exactly one trial request is let through. State lives in the cache, so all web and queue workers share it.
- **Fallback** - with `LLM_FALLBACK=gemini`, a call whose primary provider is down or unusable (open circuit, network error, 5xx, 429, 401/403) is sent to the fallback once. The fallback uses its own configured model. `$response->provider` names the provider that answered, and `$response->metadata['fell_back_from']` names the one that failed. There is no fallback for invalid requests (400/422), safety-filtered content or schema failures.

```bash
php artisan llm:circuit openai          # state, recent failures, seconds until the trial request
php artisan llm:circuit openai --reset
```

## Queues

Long LLM calls should not run inside an HTTP request:

```php
Llm::prompt('support.reply')
    ->with(['customer' => $user->name, 'issue' => $ticket->body, 'company' => 'Acme'])
    ->onQueue('llm') // optional; otherwise LLM_QUEUE or your default queue
    ->queue(SaveTicketReply::class, ['ticketId' => $ticket->id]);
```

The result handler is an invokable **class**, not a closure (closures cannot be queued). It is built by the container with your arguments, so it can also type-hint services:

```php
use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;

class SaveTicketReply
{
    public function __construct(public int $ticketId) {}

    public function __invoke(LlmResponse $response, LlmRequest $request): void
    {
        Ticket::find($this->ticketId)?->update(['draft_reply' => $response->content]);
    }
}
```

- The job retries until a deadline (`queue.retry_until_minutes`, default 10) rather than a fixed number of tries.
- It uses Laravel's own `ThrottlesExceptions` middleware, so a failing provider pauses LLM jobs instead of burning through them.
- Permanent errors (such as a 400) fail the job immediately. A job that gives up for good fires `LlmJobFailed`.

## Usage and cost logging

Every call writes a row to `llm_logs`: provider, model, prompt key and version, tokens, cost, duration, and success or error.

**Prompt and response bodies are NOT logged by default.** Prompts routinely contain customer personal data, so storing them is a decision you make deliberately, in `config/llm.php`:

```php
'logging' => [
    'enabled' => true,
    'store_prompts' => false,   // set to true to store prompt text
    'store_responses' => false, // set to true to store answer text
],
```

Costs are computed from your price table and stored when each call is made, so history does not change when a vendor changes its prices. Copy current prices, in USD per 1,000,000 tokens, from your provider's pricing page:

```php
'prices' => [
    'model-name' => ['input' => 0.00, 'output' => 0.00],
],
```

A model with no price is logged with `cost_usd = null`, never 0. A dated snapshot name such as `model-name-2026-01-15` matches the entry `model-name`.

Logging is a listener on events. Set `logging.enabled` to `false` and listen yourself if you want something else:

| Event | When |
|---|---|
| `LlmRequestStarted` | Before each call |
| `LlmRequestCompleted` | After a successful call: request, response (with cost), duration |
| `LlmRequestFailed` | After a call that failed, after retries and fallback |
| `LlmJobFailed` | When a queued job gives up for good |

All four are in `BrainShahriar\LlmGateway\Events`. A failure to write a log row is reported, never thrown at your code.

## Dashboard

A single page with totals for the last 30 days, requests per day, a per-model breakdown and the 50 most recent calls. It is plain HTML: no JavaScript, no build step, no CDN.

It is **disabled by default**, and it stays **locked until you define a gate** - enabling it without a gate gives a 403, not an open page.

```dotenv
LLM_DASHBOARD_ENABLED=true
```

```php
// app/Providers/AppServiceProvider.php, in boot()
use Illuminate\Support\Facades\Gate;

Gate::define('viewLlmDashboard', fn ($user = null) => $user?->is_admin === true);
```

Then visit `/llm`. To change the page, publish the view with `php artisan vendor:publish --tag=llm-views`.

## Testing your app

`Llm::fake()` swaps the gateway for a fake that records requests and answers from a list you give it, in order. When the list runs out, it answers `fake-response`. A failing assertion prints every request that was actually sent.

```php
use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Facades\Llm;

public function test_a_ticket_reply_is_drafted(): void
{
    // A canned answer goes through ->asJson() validation like a real one.
    Llm::fake(['{"reply": "Sorry about the delay!", "priority": "high"}']);

    $this->post('/tickets/1/reply')->assertOk();

    Llm::assertSentTimes(1);
    Llm::assertPromptUsed('support.reply');
    Llm::assertSentContaining('late delivery');
    Llm::assertSent(fn (LlmRequest $request, string $provider) => $request->jsonSchema !== null);
}
```

Queue an exception to test your error handling - it is thrown when its turn comes:

```php
use BrainShahriar\LlmGateway\Exceptions\RateLimitException;

Llm::fake([new RateLimitException('Too many requests', retryAfterSeconds: 30)]);
```

And check that nothing was sent at all:

```php
Llm::fake();

$this->post('/tickets/1/close')->assertOk();

Llm::assertNothingSent();
```

## Errors

Every exception extends `BrainShahriar\LlmGateway\Exceptions\LlmException`.

| Exception | Meaning |
|---|---|
| `ProviderException` | The provider failed or could not be reached. `$statusCode` is null for network errors. |
| `RateLimitException` | HTTP 429. Has `$retryAfterSeconds`. |
| `ContentFilteredException` | A safety filter blocked the prompt or the answer. Has `$reason`. |
| `CircuitOpenException` | The provider is being skipped after repeated failures. Has `$secondsRemaining`. |
| `SchemaValidationException` | The output never matched the schema. Has `$rawOutput`, `$errors` and `$attempts`. |
| `MissingPromptVariableException` | Template placeholders without values. Has `$missing`. |
| `PromptNotFoundException` | No such prompt key, or no active version. |
| `InvalidConfigurationException` | Missing API key or model. The message names the `.env` variable to set. |

## Compatibility

| Package | Laravel | PHP |
|---|---|---|
| 0.x – 1.x | 12.x, 13.x | 8.3, 8.4, 8.5, 8.6 |

Every combination is tested in CI.

## Testing this package

```bash
composer test     # PHPUnit
composer analyse  # PHPStan, level 6
composer lint     # Pint
```

The test suite never calls a real API and needs no API key or secret, so anyone can run it and CI has no secrets at all.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). New drivers must pass the shared provider contract tests.

## Security

Please report vulnerabilities privately - see [SECURITY.md](SECURITY.md). Do not open a public issue.

## License

MIT. See [LICENSE](LICENSE).
