# Laravel LLM Gateway — Build Guide

A Composer package that gives any Laravel app a reliable, testable way to talk to LLMs:
prompt templates with versions, structured output with schema validation, retries,
circuit breaking, provider fallback, queueing, and cost logging.

**Type:** open-source Composer package (not an app) → GitHub + Packagist
**Stack:** PHP 8.6 · Laravel 13 · Testbench 11 · PHPUnit 12 · Pint · Larastan
**Backs the CV line:** *"Built the LLM integration layer in Laravel"*

---

## How to use this guide

Same format as the Support Copilot guide:

- **Concept** — what you're actually learning. Read before prompting.
- **Prompt** — paste into your VS Code agent.
- **Verify** — run it yourself. Don't skip.
- **Backs** — the CV line it makes demonstrable.

**This guide is not part of the package.** It's your learning notes. Keep it here, or copy it
to `docs/` in the new repo — but don't publish it as package documentation.

---

## Read this before Step 0: how this project differs from Project 1

Support Copilot was an **application**. You ran it, you demoed it, done.

This is a **package**. Nobody runs it. It gets installed into someone else's app. That changes
four things, and they're the four things most people get wrong:

| | App | Package |
|---|---|---|
| Create with | `laravel new` | `composer init` + a `src/` folder |
| Run it | `php artisan serve` | you can't — there's no app |
| Test it | boot your own app | **Testbench** boots a throwaway Laravel for you |
| Dependency | `laravel/framework` | only the `illuminate/*` parts you actually use |

That last one matters more than it looks. If your package requires `laravel/framework`, you
force every installer to pull the entire framework — including things they removed. Real
packages require `illuminate/support` and `illuminate/contracts`, plus a component or two.
Reviewers notice this immediately.

**The second thing:** a package has a **public API**, and semver makes it a promise. Once you
tag `v1.0.0`, every public method signature in `src/` is a contract you can't break until
`v2.0.0`. So this guide tags `v0.x` releases all the way through and only reaches `v1.0.0` at
the very end. That's not me being slow — shipping `v0.1.0` early and iterating in public *is*
the credible thing. A repo with nine tagged releases and a CHANGELOG looks maintained. A repo
with one commit called "initial commit" looks abandoned.

---

## Before you start

**Your machine (checked just now):**

| Tool | Status |
|---|---|
| Homebrew 7.0.15 | ✅ |
| Node 26, Docker 29, gh 2.100 | ✅ (not needed much here) |
| Git | ✅ |
| **PHP** | ❌ **not installed** — Step 0 |
| **Composer** | ❌ **not installed** — Step 0 |
| RAM | 8 GB — fine, this project is light |
| Free disk | ~11 GB ⚠️ — tighter than last time, see note |

macOS stopped shipping PHP in Monterey, so a clean Mac has none. You'll install it in Step 0.

**On the 11 GB:** this project needs almost nothing — no Docker containers, no vector DB, no
`node_modules`. Tests run against **SQLite in memory**. Expect under 400 MB total including
PHP itself. If Project 1's Chroma volume is still around and you're done with it,
`docker system prune -a --volumes` will give you several GB back.

**Verified package versions (checked 2026-12-07, from Packagist):**

| Package | Current | Requires |
|---|---|---|
| `laravel/framework` | **13.45.0** | PHP ^8.3 |
| `orchestra/testbench` | **11.3.1** | Laravel ^13.35 |
| `orchestra/testbench` | 10.13.0 | Laravel ^12.74 (for the compat matrix) |
| `phpunit/phpunit` | 12.5.47 | PHP >=8.3 |
| `phpunit/phpunit` | 13.5.1 | PHP >=8.4.1 — skip, narrows your matrix |
| `laravel/pint` | 1.32.3 | |
| `larastan/larastan` | 3.16.0 | |
| `opis/json-schema` | 2.6.3 | |
| PHP (Homebrew `php`) | **8.6.0** | released 19 Nov 2026 |

Testbench majors track Laravel majors: **Testbench 11 → Laravel 13**, Testbench 10 → Laravel 12.
Remember that; it's the single most confusing thing about Laravel package testing.

---

# PHASE 0 — Environment

## Step 0 — Install PHP and Composer

**Concept:** You want the Homebrew `php` formula (currently 8.6), not a versioned one like
`php@8.4`, unless you need to pin. Composer is installed separately. Both go on your PATH via
Homebrew, so no `sudo`, no `/usr/local` mess.

Do this one **yourself in a terminal** — don't hand it to the agent. Installing a language
runtime is not something to delegate to a tool that can't see your shell profile.

```bash
brew install php composer
```

Then confirm both are live:

```bash
php -v && composer -V && php -m | grep -E 'pdo_sqlite|mbstring|curl|json'
```

**Verify:** PHP reports `8.6.x`, Composer reports `2.x`, and all four extensions are listed.
`pdo_sqlite` is the one that matters most — your entire test suite depends on it.

If `php` isn't found after install, your shell can't see Homebrew. Add this to `~/.zshrc`
and open a new terminal:

```bash
echo 'eval "$(/opt/homebrew/bin/brew shellenv)"' >> ~/.zshrc
```

**Backs:** nothing yet. This is setup.

---

## Step 0b — Decide the three names now

**Concept:** Three names are hard to change after `v1.0.0`: the **package name** (Packagist),
the **namespace** (every `use` statement in every installer's app), and the **facade**. Pick
them before you write a line of code.

Packagist assigns your vendor prefix from the GitHub account that first submits the package, so
the vendor should be **`brainshahriar`** to match `github.com/brainshahriar`.

| Thing | Value |
|---|---|
| Package name | `brainshahriar/laravel-llm-gateway` |
| Namespace | `BrainShahriar\LlmGateway` |
| Facade | `Llm` |
| Config file | `config/llm.php` |
| Repo | `github.com/brainshahriar/laravel-llm-gateway` |
| Folder | `~/Documents/laravel-llm-gateway` |

The namespace doesn't have to match the vendor, but matching avoids questions. If you'd rather
have `Shahriar\LlmGateway`, that's fine — just decide now and be consistent.

**The facade is your whole product.** This is what a reviewer sees in your README before they
read any source. Aim for this:

```php
$reply = Llm::prompt('support.reply')
    ->with(['customer' => $name, 'issue' => $text])
    ->asJson(TicketReply::schema())
    ->generate();
```

Design that line first, then build backwards to make it true. Packages that grow their API
organically end up with `LlmService::handleRequestWithOptions($a, $b, $c, $d)`.

**Backs:** API design judgement — a thing you'll be asked about in interviews.

---

# PHASE 1 — A package that installs

## Step 1 — Skeleton and composer.json

**Concept:** `composer init` then hand-edit. The parts that matter: PSR-4 autoload mapping
`src/` to your namespace, `extra.laravel.providers` for **package auto-discovery** (so installers
don't register anything manually), and a `require` that lists only the Illuminate components you
genuinely use.

**Prompt:**

```
Create a new PHP package at ~/Documents/laravel-llm-gateway. Do not use `laravel new` —
this is a library, not an application.

Create composer.json with:
  name: brainshahriar/laravel-llm-gateway
  description: A reliable, testable LLM gateway for Laravel - prompt versioning,
               structured output, retries, circuit breaking and cost logging.
  type: library
  license: MIT
  keywords: laravel, llm, openai, ai, gateway, prompts
  require:
    php: ^8.3
    illuminate/support: ^12.0 || ^13.0
    illuminate/contracts: ^12.0 || ^13.0
    illuminate/http: ^12.0 || ^13.0
  require-dev:
    orchestra/testbench: ^10.0 || ^11.0
    phpunit/phpunit: ^11.5 || ^12.5
    laravel/pint: ^1.32
    larastan/larastan: ^3.16
  autoload: PSR-4, "BrainShahriar\\LlmGateway\\" => "src/"
  autoload-dev: PSR-4, "BrainShahriar\\LlmGateway\\Tests\\" => "tests/"
  extra.laravel.providers: ["BrainShahriar\\LlmGateway\\LlmGatewayServiceProvider"]
  extra.laravel.aliases: { "Llm": "BrainShahriar\\LlmGateway\\Facades\\Llm" }
  config: sort-packages true, allow-plugins for pestphp/pest-plugin and
          phpstan/extension-installer set to false (we aren't using them)
  minimum-stability: stable
  prefer-stable: true

Create empty directories src/, tests/, config/, database/migrations/.
Create .gitignore ignoring: /vendor, composer.lock, .phpunit.cache, .phpunit.result.cache,
  build/, /workbench/, .DS_Store, .env, *.sqlite
Initialise git. Do not commit yet.
```

> **Why `composer.lock` is gitignored here and wasn't in Project 1:** applications commit the
> lock file so deploys are reproducible. Libraries do **not** — you want CI to resolve fresh
> against every supported Laravel version. Committing it in a package is a common mistake.

**Verify:**

```bash
cd ~/Documents/laravel-llm-gateway && composer validate --strict && composer install
```

`composer validate --strict` must pass with no warnings. This catches a surprising number of
mistakes before Packagist does.

**Backs:** "PHP / Laravel" — package authorship is a visible step above app development.

---

## Step 2 — Service provider and config

**Concept:** Two methods, and the split between them is the thing to learn.

- `register()` — bind things into the container. **No** resolving other services here; they may
  not exist yet. This is where `mergeConfigFrom()` goes, so your config defaults exist even if
  the installer never publishes the file.
- `boot()` — everything else: `publishes()`, `loadMigrationsFrom()`, `loadViewsFrom()`,
  routes, commands. Everything is registered by now.

Getting these backwards produces bugs that only appear when another package loads before yours.

**Prompt:**

```
In src/, create LlmGatewayServiceProvider extending Illuminate\Support\ServiceProvider.

register():
  - mergeConfigFrom(__DIR__.'/../config/llm.php', 'llm')
  - bind nothing else yet

boot():
  - if ($this->app->runningInConsole()) publish the config to config_path('llm.php')
    with the tag 'llm-config'
  - loadMigrationsFrom(__DIR__.'/../database/migrations')

Create config/llm.php returning:
  'default'  => env('LLM_PROVIDER', 'openai'),
  'fallback' => env('LLM_FALLBACK'),          // null means no fallback
  'providers' => [
      'openai' => [
          'driver'   => 'openai',
          'key'      => env('OPENAI_API_KEY'),
          'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
          'model'    => env('OPENAI_MODEL'),
          'timeout'  => 30,
      ],
      'gemini' => [
          'driver'   => 'gemini',
          'key'      => env('GEMINI_API_KEY'),
          'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
          'model'    => env('GEMINI_MODEL', 'gemini-3.8-flash'),
          'timeout'  => 30,
      ],
  ],
  'retry' => ['times' => 3, 'base_delay_ms' => 500, 'max_delay_ms' => 8000],
  'circuit_breaker' => ['enabled' => true, 'failures' => 5, 'cooldown_seconds' => 60],
  'logging' => ['enabled' => true, 'store_prompts' => false, 'store_responses' => false],
  'prices' => [],   // filled in Phase 5
  'dashboard' => ['enabled' => false, 'path' => 'llm', 'middleware' => ['web']],

Add a short comment above 'store_prompts' explaining it defaults to false because prompts
routinely contain customer PII and the installer must opt in deliberately.
```

> **`store_prompts => false` is a real decision, not decoration.** A logging package that
> silently persists every prompt body is a GDPR problem for whoever installs it. Defaulting to
> off and making them opt in is the correct posture, and it's worth one sentence in your README.

**Verify:** nothing runs yet. `composer dump-autoload` must complete without a PSR-4 warning —
that warning means your namespace and folder don't line up, and it's the most common
package-skeleton error.

**Backs:** "Laravel" — service providers and the container are the framework's core.

---

## Step 3 — Testbench: make a test run with no app ⭐

**Concept:** This is the step that makes package development feel possible. **Testbench boots a
minimal Laravel application inside your test process.** You get the container, config, the
database layer, artisan — all of it — without an app on disk.

You subclass `Orchestra\Testbench\TestCase` and override `getPackageProviders()` to tell it to
load your provider. Then your tests look exactly like Laravel feature tests.

Two gotchas:

1. **PHPUnit 12 removed the `/** @test *\/` annotation.** Use the `#[Test]` attribute. Most
   tutorials you'll find still show the annotation, and your agent may write it from habit.
2. Testbench's default DB is nothing. You set SQLite in-memory yourself in `defineEnvironment()`.

**Prompt:**

```
Set up testing with Orchestra Testbench.

Create tests/TestCase.php extending Orchestra\Testbench\TestCase:
  - getPackageProviders($app) returns [LlmGatewayServiceProvider::class]
  - getPackageAliases($app) returns ['Llm' => Llm::class]  (facade comes in Step 7;
    leave this out for now and add it then)
  - defineEnvironment($app) sets:
      config database.default = 'testing'
      config database.connections.testing = sqlite, database ':memory:', prefix ''

Create phpunit.xml at the root:
  - bootstrap vendor/autoload.php
  - one testsuite "Package" pointing at ./tests
  - cacheDirectory .phpunit.cache
  - colors true, failOnWarning true, failOnRisky true
  - env APP_KEY=base64:... (generate any valid 32-byte base64 value)

Create tests/ServiceProviderTest.php with one test using the #[Test] attribute
(NOT the @test annotation - it was removed in PHPUnit 12) that asserts
config('llm.default') equals 'openai'.

Add composer scripts:
  "test": "vendor/bin/phpunit"
  "lint": "vendor/bin/pint"
  "analyse": "vendor/bin/phpstan analyse"
```

**Verify:**

```bash
cd ~/Documents/laravel-llm-gateway && composer test
```

One passing test. That green dot means your provider loads, your config merges, and a Laravel
container exists. Everything after this is just filling it in.

**Backs:** "PHPUnit" — and specifically package-level testing, which is a step up from app tests.

---

## Step 4 — Pint, Larastan, and CI

**Concept:** Set up the quality tooling *now*, while there are 50 lines of code, not at the end
when there are 3,000 and PHPStan reports 400 errors. The CI matrix is the credibility signal:
a green badge showing PHP 8.3/8.4/8.5/8.6 × Laravel 12/13 tells a reviewer you actually
support what your composer.json claims.

**Prompt:**

```
Add code quality tooling.

pint.json: use the "laravel" preset.

phpstan.neon.dist:
  includes vendor/larastan/larastan/extension.neon
  paths: src
  level: 6
  (level 6 requires type hints everywhere - that's deliberate for a public API)

Create .github/workflows/tests.yml:
  - runs on push and pull_request
  - matrix: php [8.3, 8.4, 8.5, 8.6], laravel [12.*, 13.*]
  - exclude combinations Laravel 13 cannot run on (none currently, but keep the
    'exclude' key present and commented so it is easy to add later)
  - include a matching testbench constraint per laravel version:
      laravel 12.* -> testbench 10.*
      laravel 13.* -> testbench 11.*
  - steps: checkout, shivammathur/setup-php with the matrix php version and
    extensions mbstring, pdo_sqlite, curl
  - composer require "laravel/framework:${{ matrix.laravel }}"
    "orchestra/testbench:${{ matrix.testbench }}" --no-interaction --no-update
  - composer update --prefer-dist --no-interaction
  - vendor/bin/phpunit
  - NO secrets, NO API keys. The test suite must never call a real API.

Create .github/workflows/quality.yml running pint --test and phpstan analyse on PHP 8.4.
```

> **"No secrets in CI" is load-bearing.** If your test suite needs an API key, it means your
> tests call live APIs — which makes them slow, flaky, expensive, and impossible for a
> contributor to run. The fake provider in Step 9 is what makes this possible. Say this out
> loud in your README; it's the single most attractive property of the package.

**Verify:**

```bash
vendor/bin/pint --test && vendor/bin/phpstan analyse
```

Both clean. Then push to GitHub and watch the matrix go green:

```bash
gh repo create brainshahriar/laravel-llm-gateway --public --source=. --remote=origin --push
```

**Backs:** "PHPUnit", "Docker/CI" adjacency — and plain professionalism.

---
# PHASE 2 — Provider abstraction (the core)

This phase is the heart of the package, and the part that most directly backs your CV line.
By the end of it you have something genuinely useful that you will tag as `v0.1.0`.

## Step 5 — Contracts and DTOs

**Concept:** Before any driver, define the shapes. Every driver takes an `LlmRequest` and
returns an `LlmResponse`. No arrays, no `mixed`.

Why DTOs rather than arrays: an array has no contract. Six months later you won't remember
whether the key is `max_tokens` or `maxTokens`, PHPStan can't help you, and your IDE can't
autocomplete. A `readonly` class gives you all three and costs ten lines. For a **public
package API** this isn't a style preference — array shapes are how packages end up with
breaking changes they didn't intend.

**Prompt:**

```
Create the core contracts and value objects.

src/Contracts/LlmProvider.php (interface):
  public function name(): string;
  public function generate(LlmRequest $request): LlmResponse;
  public function stream(LlmRequest $request): \Generator;   // yields string chunks

src/Data/Message.php - final readonly class:
  public function __construct(public string $role, public string $content) {}
  Add static helpers: system(string), user(string), assistant(string)
  Role must be one of system|user|assistant - throw InvalidArgumentException otherwise.

src/Data/LlmRequest.php - final readonly class:
  Message[] $messages
  ?string $model = null          // null means "use the provider's configured default"
  float $temperature = 0.0
  ?int $maxTokens = null
  ?array $jsonSchema = null      // set by asJson(), used in Step 12
  array $metadata = []           // free-form, carried into the log row
  Add a withMessages(Message ...$messages) method returning a new instance (immutable).

src/Data/TokenUsage.php - final readonly class:
  int $inputTokens, int $outputTokens
  public function total(): int
  public static function zero(): self

src/Data/LlmResponse.php - final readonly class:
  string $content
  string $model                  // the model that actually answered
  string $provider               // the provider that actually answered
  TokenUsage $usage
  array $raw = []                // the untouched decoded response body
  ?float $costUsd = null         // filled in Phase 5
  public function json(): array  // json_decode of $content, throws if invalid

src/Exceptions/ - create:
  LlmException (base, extends RuntimeException)
  ProviderException extends LlmException        - transport/API failure, holds ?int $statusCode
  RateLimitException extends ProviderException  - holds ?int $retryAfterSeconds
  CircuitOpenException extends LlmException
  SchemaValidationException extends LlmException - holds the raw output and the error list

Use PHP 8.3+ syntax: readonly classes, constructor property promotion, typed properties.
No arrays with magic string keys anywhere in these files.
```

**Note the two fields `provider` and `model` on the response.** When fallback kicks in (Step 14),
the provider that answered is *not* the one that was asked. If you don't record both, your cost
dashboard will quietly attribute spend to the wrong vendor.

**Verify:**

```bash
vendor/bin/phpstan analyse && composer test
```

PHPStan at level 6 should be clean. If it complains about `array $raw` and `array $metadata`
being untyped arrays, add `@param array<string, mixed>` docblocks — that's PHPStan doing its job.

**Backs:** "PHP / TypeScript" typing discipline; API design.

---

## Step 6 — The OpenAI driver

**Concept:** Use Laravel's `Http` facade, not Guzzle directly and not the `openai-php` package.
Three reasons: `Http::fake()` makes it testable with zero mocking ceremony, it honours Laravel's
timeout/retry conventions, and it keeps your dependency list to `illuminate/http`. (The
`openai-php/laravel` package is still on `v0.22` — pre-1.0 — and depending on a pre-1.0 package
from your own public package passes its instability on to everyone who installs yours.)

Writing the HTTP layer yourself is also the point of the exercise. "I integrated a vendor SDK"
and "I built the integration layer" are different sentences.

**Prompt:**

```
Create src/Providers/OpenAiProvider.php implementing LlmProvider.

Constructor takes array $config (the 'openai' block from config/llm.php).
Throw a clear ProviderException in the constructor if 'key' is empty, naming the
env variable the installer needs to set.

name(): returns 'openai'

generate(LlmRequest $request): LlmResponse
  - POST {base_url}/chat/completions
  - Bearer token auth, timeout from config
  - body: model (request model ?? config model), messages mapped from the DTOs,
    temperature, max_tokens when not null
  - On a 429 response: throw RateLimitException, reading the Retry-After header
    into retryAfterSeconds when present
  - On any other 4xx/5xx: throw ProviderException with the status code and the
    provider's error message from the body
  - On success: build LlmResponse with content from choices.0.message.content,
    usage from usage.prompt_tokens / usage.completion_tokens, provider 'openai',
    model from the response body (not the request - the API may route elsewhere),
    raw = the full decoded body

stream(LlmRequest $request): \Generator
  - same request with "stream": true
  - read the SSE response line by line, strip the "data: " prefix,
    stop on "[DONE]", yield choices.0.delta.content when present
  - use Http::withOptions(['stream' => true]) and read from the PSR-7 body

Do not add retry logic here. Do not add logging here. A driver speaks HTTP to one
vendor and nothing else - retries, circuit breaking and logging are decorators
added in Phases 4 and 5.

Create tests/Providers/OpenAiProviderTest.php using Http::fake() with a realistic
recorded response body. Cover: a successful call, a 429 producing RateLimitException,
and a 500 producing ProviderException. No live API calls.
```

> **"A driver speaks HTTP to one vendor and nothing else"** is the most important sentence in
> this guide. Every time you're tempted to add retry or logging inside a driver, you'd be
> writing it again in the next driver. Keep drivers dumb and wrap them.

**Set `OPENAI_MODEL` from OpenAI's current model list when you get a key** — don't let your
agent write a model name from memory. Model identifiers churn faster than any other string in
an LLM codebase, and a name from training data is likely to be retired.

**Verify:**

```bash
composer test
```

Three passing driver tests, no network access.

**Backs:** **"OpenAI API integration"**, **"Streaming responses"**, "PHPUnit".

---

## Step 7 — The Manager and the Facade

**Concept:** Laravel already has the exact pattern you need:
`Illuminate\Support\Manager`. It's what powers `Cache::store()`, `Queue::connection()` and
`Mail::mailer()`. You extend it, write a `createOpenaiDriver()` method, and you get
`driver()`, `extend()` and default-driver resolution for free.

The `extend()` method is what makes this a *gateway* rather than a wrapper: someone who installs
your package can register their own driver for an internal model without forking you.

```php
Llm::extend('internal', fn ($app) => new OurInternalProvider(...));
```

That one capability is worth a bullet in the README.

**Prompt:**

```
Create src/LlmManager.php extending Illuminate\Support\Manager.

  getDefaultDriver(): string  -> $this->config->get('llm.default')
  protected function createOpenaiDriver(): LlmProvider
      -> new OpenAiProvider($this->config->get('llm.providers.openai'))
  Override createDriver($driver) so that an unknown driver throws an LlmException
  listing the drivers that ARE configured, instead of Laravel's generic
  "Driver [x] not supported" message.

Add convenience passthroughs on the manager so the facade reads well:
  generate(LlmRequest): LlmResponse  -> $this->driver()->generate(...)
  stream(LlmRequest): \Generator     -> $this->driver()->stream(...)

Create src/Facades/Llm.php extending Illuminate\Support\Facades\Facade
  with getFacadeAccessor() returning LlmManager::class, and a full @method
  docblock for every public manager method so IDEs and PHPStan can see them.

In LlmGatewayServiceProvider::register(), add:
  $this->app->singleton(LlmManager::class, fn ($app) => new LlmManager($app));

Add the facade alias to tests/TestCase.php getPackageAliases().

Write tests/LlmManagerTest.php asserting: the default driver resolves to OpenAiProvider,
driver('gemini') before Step 8 throws a helpful LlmException, and the error message
names the configured providers.
```

**Verify:**

```bash
composer test
```

**Backs:** "Laravel" — the Manager pattern is framework-internals knowledge, and it's a good
answer to "tell me about a design pattern you've used."

---

## Step 8 — The Gemini driver

**Concept:** A second driver is what proves the abstraction. One driver behind an interface
proves nothing; the interface was shaped around it. The second one is where you find out that
your `LlmResponse` assumed OpenAI's `usage` key names.

Gemini is also the one you can actually run for free — you already have a key from Project 1,
and `gemini-3.8-flash` from that guide works here unchanged.

Expect these differences, and expect them to be instructive:

| | OpenAI | Gemini |
|---|---|---|
| Auth | `Authorization: Bearer` | `x-goog-api-key` header |
| Messages | `messages[]` with `role` | `contents[]` with `parts[]` |
| System prompt | a message with `role: system` | a separate `systemInstruction` field |
| Assistant role | `assistant` | `model` |
| Usage | `prompt_tokens` | `usageMetadata.promptTokenCount` |

**Prompt:**

```
Create src/Providers/GeminiProvider.php implementing LlmProvider, following exactly
the same rules as OpenAiProvider (no retries, no logging, throws the same exception
types).

Endpoint: POST {base_url}/models/{model}:generateContent with an x-goog-api-key header.
Map our Message DTOs to Gemini's format:
  - system messages become the top-level systemInstruction field
  - user messages become contents[] entries with role 'user'
  - assistant messages become contents[] entries with role 'model'
  - temperature and maxOutputTokens go in generationConfig
Read usage from usageMetadata.promptTokenCount and usageMetadata.candidatesTokenCount.
Read content from candidates.0.content.parts.0.text.

Important: handle the case where candidates is empty or the response was blocked by
a safety filter - throw ProviderException with the finishReason, do not return an
empty string. A silent empty response is the worst possible failure mode.

For stream(), use the :streamGenerateContent endpoint with alt=sse.

Register createGeminiDriver() on LlmManager.

Write tests/Providers/GeminiProviderTest.php with Http::fake(), covering a success,
a 429, and a safety-blocked response with no candidates.

Then add a shared test: tests/Contracts/ProviderContractTest.php - an abstract test
case asserting the behaviours EVERY driver must have (returns the right provider
name, populates usage, throws RateLimitException on 429). Make both driver tests
extend it. This is how you stop driver three from drifting.
```

> That last instruction — the shared contract test — is a real package-maintenance technique.
> It costs you twenty minutes now and saves you from the driver that returns `0` tokens because
> nobody checked.

**Verify:**

```bash
composer test
```

Then one genuine live call, outside the test suite, to prove it works end to end. Tinker is
not a Testbench dependency, so add it first:

```bash
composer require --dev laravel/tinker && php vendor/bin/testbench tinker
```

```php
config(['llm.default' => 'gemini', 'llm.providers.gemini.key' => 'YOUR_KEY_HERE']);
Llm::generate(new \BrainShahriar\LlmGateway\Data\LlmRequest(
    messages: [\BrainShahriar\LlmGateway\Data\Message::user('Say hello in five words.')]
))->content;
```

Paste the key yourself in tinker rather than putting it anywhere the agent writes to a file.

**Backs:** "OpenAI API integration", "Prompt engineering", abstraction design.

---

## Step 9 — `Llm::fake()` ⭐ the headline feature

**Concept:** This is the step that makes your package genuinely *nice*, and it's the one I'd put
first in your README.

Laravel users already know `Mail::fake()`, `Http::fake()`, `Queue::fake()`, `Bus::fake()`. Giving
them `Llm::fake()` means they can test their AI features with no API key, no network, no cost,
and deterministic output. Almost no LLM package does this well. It's the difference between a
package someone tries and a package someone adopts.

The mechanism is just a container swap: `fake()` replaces the `LlmManager` binding with a
`FakeLlmManager` that records calls and returns canned responses.

**Prompt:**

```
Create the fake implementation.

src/Testing/FakeLlmManager.php:
  - implements the same public surface as LlmManager
  - constructor takes a queue of canned responses: an array of strings, LlmResponse
    objects, or Throwables (a Throwable in the queue is thrown when reached, so
    users can test their own error handling)
  - generate() pops the next canned response; if the queue is empty, returns a
    default LlmResponse with content 'fake-response' and zero usage
  - stream() yields the canned content in word-sized chunks
  - records every LlmRequest it received, in order

src/Facades/Llm.php - add a static fake(array $responses = []): FakeLlmManager
  that instantiates FakeLlmManager, swaps it into the container
  (app()->instance(LlmManager::class, $fake)), and returns it.

Assertion methods on FakeLlmManager, all throwing PHPUnit\Framework\AssertionFailedError
with a message that prints what WAS sent when the assertion fails:
  assertSent(callable $callback)         - a request matching the callback was sent
  assertSentTimes(int $times)
  assertNothingSent()
  assertSentContaining(string $needle)   - any message content contains the needle
  assertPromptUsed(string $templateKey)  - needs Phase 3, add it there

Write tests/Testing/FakeLlmManagerTest.php proving: queued strings come back in
order, a queued exception is thrown, assertSent passes and fails correctly, and the
failure message includes the actual requests.
```

**Verify:**

```bash
composer test
```

Then write the snippet you'll put in your README and check it actually works:

```php
Llm::fake(['Thanks for getting in touch — your refund is on the way.']);

$this->post('/tickets/1/reply')->assertOk();

Llm::assertSentContaining('refund policy');
```

**Backs:** "PHPUnit", "React Testing Library"-adjacent testing judgement, and genuine library
design taste. This is the step a reviewer will remember.

---

## 🏷️ Tag `v0.1.0` here

You now have a working, tested, documented-enough gateway with two providers and a test fake.
That is a legitimately useful package. Ship it.

```bash
git add -A && git commit -m "feat: provider abstraction, OpenAI and Gemini drivers, test fake"
```

```bash
git tag v0.1.0 && git push origin main --tags
```

Don't wait until everything is finished. A first tag today and a `v0.9.0` in two months tells a
very different story from one tag at the end.

---

# PHASE 3 — Prompt management

## Step 10 — Versioned prompt templates

**Concept:** Prompts are code that lives in a database. The reason they go in the database
rather than in blade files is **rollback**: when v3 of your support prompt starts producing
rude replies at 2am, you want to activate v2 from a dashboard, not ship a deploy.

The data model that makes this work:

- `llm_prompts` — the identity. `key` (`support.reply`), `description`, `active_version`.
- `llm_prompt_versions` — the content. `prompt_id`, `version`, `template`, `metadata`, timestamps.

Versions are **immutable**. You never edit a version; you create the next one. That's what makes
`active_version` a safe rollback switch rather than a lie.

**Prompt:**

```
Create prompt storage.

database/migrations/..._create_llm_prompts_table.php
  llm_prompts: id, string key unique, string description nullable,
               unsignedInteger active_version nullable, timestamps
  llm_prompt_versions: id, foreignId prompt_id constrained cascade on delete,
               unsignedInteger version, text template, json metadata nullable,
               timestamps, unique index on (prompt_id, version)

Prefix all table names with a configurable value from config('llm.table_prefix', 'llm_')
so installers can avoid collisions. Add that key to config/llm.php.

src/Models/Prompt.php and src/Models/PromptVersion.php - Eloquent models with the
relationships, $guarded = [], and a getTable() reading the configured prefix.

src/Models/Prompt.php methods:
  activeVersion(): ?PromptVersion
  newVersion(string $template, array $metadata = []): PromptVersion
      - computes the next version number, creates it, does NOT activate it
  activate(int $version): void
      - throws if that version does not exist
      - updates active_version

Write tests covering: newVersion increments, newVersion does not change the active
version, activate() switches it, activate() on a missing version throws.
```

> **Why `newVersion()` doesn't auto-activate:** so you can write a new prompt, test it against
> your eval set, *then* promote it. Auto-activating on create is how you ship an untested prompt
> to production.

**Verify:**

```bash
composer test
```

**Backs:** "MySQL / PostgreSQL", Eloquent, schema design.

---

## Step 11 — Rendering and the fluent builder

**Concept:** Now build the API you designed in Step 0b. A `PendingRequest` builder that
accumulates options and only hits a provider when you call `generate()`.

One strong opinion to encode: **a missing variable is an error, not an empty string.** If the
template says `{{ customer }}` and you pass nothing, `str_replace` silently gives you
"Hello , your order..." and the model produces something odd that you'll debug for an hour.
Throw instead.

**Prompt:**

```
Create prompt rendering and the fluent builder.

src/PromptRenderer.php:
  render(string $template, array $variables): string
  - replaces {{ name }} placeholders (allow surrounding whitespace)
  - throws MissingPromptVariableException naming EVERY missing placeholder at once,
    not just the first
  - throws if a variable is passed that the template does not use? No - allow extras
    silently, but note why in a comment (callers often pass a shared context array)
  - values must be stringable scalars; throw on arrays/objects

src/PendingLlmRequest.php - the fluent builder:
  ->prompt(string $key)             loads the active version of that template
  ->raw(string $text)               skip templates entirely
  ->system(string $text)
  ->with(array $variables)
  ->using(string $provider)         override the driver for this call
  ->model(string $model)
  ->temperature(float)
  ->maxTokens(int)
  ->meta(array)                     carried into the log row
  ->asJson(array $schema)           Step 12
  ->generate(): LlmResponse
  ->stream(): \Generator

Every method returns $this. generate() builds an LlmRequest and hands it to the
manager's resolved driver.

On LlmManager add:  prompt(string $key), raw(string $text)  - each returning a new
PendingLlmRequest. Update the facade docblock.

Add assertPromptUsed(string $key) to FakeLlmManager now that templates exist.

Add an artisan command llm:prompt:create {key} {--from=} that creates a prompt and
its first version from a file or stdin, registered in the provider's boot() behind
runningInConsole().

Tests: rendering with all variables, missing-variable error listing all of them,
the builder producing the expected LlmRequest (assert via Llm::fake()), and
->using('gemini') actually switching driver.
```

**Verify:**

```bash
composer test
```

Then check the line from Step 0b now literally works:

```php
Llm::prompt('support.reply')->with(['customer' => 'Sam', 'issue' => 'late delivery'])->generate();
```

**Backs:** "Prompt engineering" — this is the concrete artefact behind that CV phrase.
Anyone can say "prompt engineering"; a versioned prompt store with rollback is evidence.

---

## 🏷️ Tag `v0.2.0`

```bash
git add -A && git commit -m "feat: versioned prompt templates and fluent builder" && git tag v0.2.0 && git push --tags
```

---
# PHASE 4 — Reliability

This is the phase that separates "I called an API" from "I built an integration layer." Everything
here is about what happens when the model or the network misbehaves — which is constantly.

## Step 12 — Structured output with schema validation and correction retry ⭐

**Concept:** The single most useful thing this package can do.

You ask for JSON. Sometimes you get JSON wrapped in a markdown fence. Sometimes you get JSON
with a trailing comma. Sometimes you get valid JSON with the wrong shape — `"priority": "very
high"` when your enum says `high`. Native structured-output modes help but don't exist on every
provider and don't cover every schema.

The loop:

```
1. Send the request, with the schema in the system prompt (and in the provider's native
   JSON-schema parameter where it supports one).
2. Strip markdown fences, decode.
3. Decode failed?  → correction attempt, telling the model the parse error.
4. Validate against the JSON Schema (opis/json-schema).
5. Invalid?        → correction attempt, listing the exact failing paths.
6. Out of attempts → throw SchemaValidationException carrying the last raw output.
```

**The design point worth understanding:** a correction retry and a transport retry are
different budgets. A 429 means "try the identical request again later." A schema failure means
"try a *different*, corrected request now." If you share one counter, a rate-limited call will
eat the attempts your schema correction needed. Keep them separate.

**Prompt:**

```
Add structured output. composer require opis/json-schema ^2.6

src/StructuredOutput/SchemaValidator.php
  validate(array $data, array $schema): array   // returns list of error strings, empty = valid
  Use Opis\JsonSchema\Validator. Convert its error tree into flat, human-readable
  strings of the form "/items/0/priority: expected one of [low, high], got 'very high'".
  Those strings go back to the model, so they must be precise.

src/StructuredOutput/JsonExtractor.php
  extract(string $raw): array
  - strips ```json fences and surrounding prose
  - finds the outermost balanced {...} or [...] if there is leading commentary
  - json_decode with JSON_THROW_ON_ERROR
  - throws SchemaValidationException with the decode error on failure

src/StructuredOutput/StructuredGenerator.php
  generate(LlmProvider $p, LlmRequest $r, array $schema, int $maxAttempts = 3): LlmResponse
  - appends a system message instructing JSON-only output with the schema inlined
  - loop up to maxAttempts:
      call provider, extract, validate
      if valid: return a response whose content is the re-encoded valid JSON
      if invalid: append the assistant's bad output AND a user message listing the
                  validation errors, then loop
  - after maxAttempts throw SchemaValidationException with the last raw output and
    the final error list attached
  - this attempt counter is SEPARATE from the transport retry counter in Step 13.
    Add a comment saying so.

Wire PendingLlmRequest::asJson(array $schema) to route through StructuredGenerator.
Add config('llm.structured.max_attempts', 3).

Tests with Http::fake() returning, in sequence:
  (1) a fenced ```json block - must be extracted and pass
  (2) valid JSON with a wrong enum, then correct JSON - must succeed on attempt 2
      and the second request must contain the error text
  (3) three invalid responses - must throw SchemaValidationException holding the raw output
```

**Verify:**

```bash
composer test
```

The attempt-2 test is the one that matters. Assert that the *second* outgoing request body
contains the validation error string — that proves the model is being shown its own mistake,
which is the entire mechanism.

**Backs:** This is the strongest single feature in the package. It maps to the Support Copilot's
Zod structured output, so you can say "I solved the same problem in both ecosystems" — which is
a much better interview answer than either one alone.

---

## Step 13 — Retry with exponential backoff

**Concept:** Decorator, not driver code. `RetryingProvider implements LlmProvider`, wraps another
`LlmProvider`, and the manager wraps every driver it builds. This is why Step 6 insisted drivers
stay dumb — you write this once for all providers, present and future.

Three rules most implementations get wrong:

1. **Retry only what's retryable.** 429, 408, 5xx, connection timeouts: yes. 400 (bad request),
   401 (bad key), 422: no — the same request will fail identically forever, and retrying a 401
   three times just slows down your error message.
2. **Jitter.** `delay = base * 2^attempt` means every client that got rate-limited at the same
   moment retries at the same moment. Add randomness: `delay * (0.5 + random(0,1) * 0.5)`.
3. **Honour `Retry-After`.** If the provider tells you when to come back, your exponential
   formula is not better information than they have.

**Prompt:**

```
Create src/Providers/RetryingProvider.php implementing LlmProvider, decorating an inner
LlmProvider.

Constructor: LlmProvider $inner, int $times, int $baseDelayMs, int $maxDelayMs.

generate():
  attempt the inner call; on RateLimitException or a ProviderException whose statusCode
  is 408, 429 or >= 500, or on a connection exception, sleep and retry.
  Delay = min(maxDelayMs, baseDelayMs * 2 ** (attempt - 1)), then multiplied by a
  jitter factor between 0.5 and 1.0.
  If a RateLimitException carries retryAfterSeconds, use that instead of the formula.
  Do NOT retry 400, 401, 403, 404 or 422 - rethrow immediately.
  After the final attempt, rethrow the last exception.

Use Illuminate\Support\Sleep::for() rather than usleep(), so tests can fake time with
Sleep::fake() and run instantly.

stream(): do not retry mid-stream (you would duplicate already-yielded tokens).
Retry only if the failure happens before the first chunk is yielded. Comment this.

In LlmManager, wrap every driver created: createDriver() returns
new RetryingProvider($concrete, ...config('llm.retry')) unless config('llm.retry.times')
is 0.

Tests using Sleep::fake(): two 429s then success = one successful result and three
HTTP calls; a 401 = exactly one HTTP call; assert the recorded sleep durations grow.
```

> `Illuminate\Support\Sleep::fake()` is the detail that makes this testable. Without it your
> retry test genuinely sleeps for seven seconds, and a slow test suite is a test suite people
> stop running.

**Verify:**

```bash
composer test   # must still finish in under a couple of seconds
```

**Backs:** **"Rate limits"**, "OpenAI API integration" — directly, this is the resilience work
your CV already claims.

---

## Step 14 — Circuit breaker and provider fallback

**Concept:** Retries help with a blip. They make a sustained outage *worse* — every request now
takes three times as long to fail, and you're hammering a service that's already down.

A circuit breaker fixes that with three states:

- **Closed** — normal. Count failures.
- **Open** — too many failures. Fail immediately with `CircuitOpenException`, don't call at all,
  for `cooldown_seconds`.
- **Half-open** — cooldown elapsed. Let exactly *one* request through. Success closes the
  circuit; failure opens it again for another cooldown.

State lives in the cache, keyed per provider, so it's shared across all your web and queue
workers. That shared state is the whole point — a per-process breaker barely helps.

Fallback is the payoff: when the primary circuit is open, use `config('llm.fallback')` instead
of failing. Your app degrades to a second provider instead of going down.

**Prompt:**

```
Create src/Providers/CircuitBreakerProvider.php implementing LlmProvider, decorating an inner
provider.

Uses Illuminate\Contracts\Cache\Repository. Keys: "llm:cb:{provider}:failures" and
"llm:cb:{provider}:opened_at".

generate():
  - if open and the cooldown has not elapsed -> throw CircuitOpenException immediately,
    with a message saying which provider and how many seconds remain
  - if open and the cooldown HAS elapsed -> allow one probe (half-open)
  - on success -> clear the failure count and the opened_at key
  - on ProviderException/RateLimitException -> increment failures; if the count reaches
    config('llm.circuit_breaker.failures'), set opened_at = now
  - SchemaValidationException must NOT count as a provider failure - that is the model
    being unhelpful, not the service being down. Comment this.

Create src/Providers/FallbackProvider.php implementing LlmProvider:
  - constructor: LlmProvider $primary, LlmProvider $fallback
  - generate(): try primary; on CircuitOpenException or ProviderException, call the
    fallback exactly once. Never recurse. Never fall back on SchemaValidationException
    or on a 401 (a bad key will not be fixed by a different vendor... but a bad key for
    THIS vendor might be - fall back on 401, do not fall back on 400/422).
  - the returned LlmResponse must carry the fallback's provider and model names, and
    metadata key 'fell_back_from' naming the primary.

Decorator order in LlmManager, outermost first:
  Fallback( CircuitBreaker( Retrying( ConcreteDriver ) ) )
Write that order as a comment in LlmManager explaining WHY: retries closest to the
wire, then the breaker counting real failures (after retries are exhausted), then
fallback as the last resort.

Add an artisan command llm:circuit {provider} {--reset} to inspect and reset state.

Tests with a fake cache and Sleep::fake(): the breaker opens after N failures, open
state throws without calling HTTP, cooldown allows one probe, a successful probe
closes it, and fallback returns the secondary provider's response with
fell_back_from set.
```

**Verify:**

```bash
composer test && vendor/bin/phpstan analyse
```

**Backs:** "LLM integration layer" at its strongest. Circuit breaking is a senior-level concern
and very few portfolio projects have one.

---

## Step 15 — Queue support

**Concept:** A 30-second LLM call must not happen inside an HTTP request. Laravel already has the
machinery; your job is to expose it well.

Two Laravel specifics worth knowing:

- **`retryUntil()` beats `$tries`** for LLM jobs. With exponential backoff, `$tries = 5` can mean
  anything from 10 seconds to 10 minutes depending on the delays. `retryUntil(now()->addMinutes(10))`
  is a deadline you can actually reason about.
- **`ThrottlesExceptions` middleware** is Laravel's own circuit breaker for queued jobs. Use it on
  the queue path rather than re-implementing — and say in your README that you do.

**Prompt:**

```
Add queue support.

src/Jobs/GenerateLlmResponse.php implements ShouldQueue:
  - constructor: LlmRequest $request, ?string $provider, and a serialisable
    "result handler" - an invokable class name plus constructor args, NOT a closure
    (closures cannot be queued). Document that clearly in the docblock.
  - public function retryUntil(): DateTime  -> now()->addMinutes(config value)
  - public function middleware(): array -> [ new ThrottlesExceptions(10, 5*60) ]
  - handle(LlmManager $llm): resolves the driver, generates, invokes the handler
  - failed(Throwable $e): fires an LlmRequestFailed event

Add to PendingLlmRequest:
  ->queue(string $handlerClass, array $handlerArgs = []): PendingDispatch
  ->onQueue(string $queue)

Add config('llm.queue.connection') and config('llm.queue.name'), both nullable
(null = the app's defaults). Never hardcode a queue name in a package.

Tests with Queue::fake(): ->queue() dispatches the job with the right payload and
queue name; the job calls the handler with the response; a failing job fires the
event.
```

**Verify:**

```bash
composer test
```

**Backs:** "Laravel" (queues), "40K+ transactions/day" throughput thinking.

---

## 🏷️ Tag `v0.3.0`

```bash
git add -A && git commit -m "feat: structured output, retries, circuit breaker, fallback, queue" && git tag v0.3.0 && git push --tags
```

---

# PHASE 5 — Cost and observability

## Step 16 — Token and cost logging

**Concept:** Decouple this with **events**. Your drivers and decorators fire
`LlmRequestCompleted`; a listener writes the row. Two reasons: the installer can turn your
logging off and listen themselves, and you can add logging without touching any provider code.

Cost is computed, not returned. Providers give you token counts; you multiply by a price table
in config. Store the computed cost **on the row at write time** — if you compute it at read
time from today's prices, your historical numbers change whenever a vendor adjusts pricing.

**Fill the price table from each provider's live pricing page when you set it up.** Don't let
your agent write prices from memory — they're the fastest-changing numbers in this whole domain,
and a wrong one makes your dashboard confidently incorrect.

**Prompt:**

```
Add usage logging.

src/Events/ - LlmRequestStarted(LlmRequest, string $provider),
  LlmRequestCompleted(LlmRequest, LlmResponse, float $durationMs),
  LlmRequestFailed(LlmRequest, Throwable, string $provider)

Fire them from a new src/Providers/ObservableProvider.php decorator - NOT from inside
the concrete drivers. Place it outermost in the decorator chain so it sees fallbacks
and total elapsed time:
  Observable( Fallback( CircuitBreaker( Retrying( Driver ) ) ) )

database/migrations/..._create_llm_logs_table.php
  llm_logs: id, string provider, string model, string prompt_key nullable,
            unsignedInteger prompt_version nullable, unsignedInteger input_tokens,
            unsignedInteger output_tokens, decimal cost_usd(12,6) nullable,
            unsignedInteger duration_ms, boolean succeeded, string error_class nullable,
            text error_message nullable, longText prompt_body nullable,
            longText response_body nullable, json metadata nullable, timestamps
  Index (created_at), index (provider, created_at).

src/Support/CostCalculator.php
  calculate(string $model, TokenUsage $usage): ?float
  reads config('llm.prices.{model}') as ['input' => x, 'output' => y] in USD per
  1,000,000 tokens. Returns null for an unpriced model - never guess, never return 0.

src/Listeners/RecordLlmUsage.php
  writes the row. Only stores prompt_body / response_body when the matching
  config('llm.logging.store_prompts'|'store_responses') is true. Defaults false.

Leave config('llm.prices') as an empty array with a comment:
  // Prices in USD per 1,000,000 tokens. Copy current values from your provider's
  // pricing page - these change often and a stale value makes the dashboard lie.
  // 'some-model' => ['input' => 0.00, 'output' => 0.00],

Tests: a successful call writes a row with the right tokens; an unpriced model gives
cost_usd null (not 0); store_prompts=false leaves prompt_body null; store_prompts=true
fills it; a failure writes succeeded=false with the error class.
```

**Verify:**

```bash
composer test
```

**Backs:** "Rate limits / cost awareness", PostgreSQL/MySQL schema design.

---

## Step 17 — The dashboard (small, and gated)

**Concept:** Keep this tiny. A Blade view, one route, a few aggregate queries. Resist building
a SPA — nobody installs a package for its frontend, and a React build step inside a Composer
package is a liability.

**The gate is not optional.** This route exposes model usage, costs, and — if the installer
turned on `store_prompts` — customer message contents. A package that registers a publicly
reachable route showing that is a vulnerability you shipped to everyone who installed you.

Follow how Horizon and Telescope do it: register a `viewLlmDashboard` gate that denies
everyone by default, and document that the installer must define it. Also default
`config('llm.dashboard.enabled')` to `false`, so the route doesn't exist until they ask.

**Prompt:**

```
Add a minimal dashboard.

In the service provider boot(), only when config('llm.dashboard.enabled') is true:
  - loadViewsFrom(__DIR__.'/../resources/views', 'llm')
  - register a route group with prefix config('llm.dashboard.path'),
    middleware config('llm.dashboard.middleware') PLUS your own Authorize middleware
  - publishes the views under the tag 'llm-views'

src/Http/Middleware/Authorize.php:
  aborts 403 unless Gate::check('viewLlmDashboard', [$request->user()]).

In register(), define the gate with a default of false:
  Gate::define('viewLlmDashboard', fn ($user = null) => false);
  so that an installer who enables the dashboard without defining a gate gets a 403,
  not an open page. Put a comment saying exactly that.

src/Http/Controllers/DashboardController.php - one index() action passing:
  - totals for the last 30 days: requests, input tokens, output tokens, total cost
  - a per-day series for a simple bar list (no chart library)
  - a per-model breakdown table
  - the 50 most recent requests with status and duration
  All as aggregate SQL via the query builder - do not load every row into PHP.

resources/views/dashboard.blade.php - plain HTML, inline CSS, no build step, no CDN
scripts. It should look clean and load in one request.

Tests: the route 404s when disabled; 403s when enabled with no gate defined;
200s when the gate passes; the totals match seeded data.
```

**Verify:**

```bash
php vendor/bin/testbench workbench:install   # first time only
php vendor/bin/testbench serve
```

Workbench boots a real app around your package. Enable the dashboard in
`workbench/config/llm.php`, define the gate to return `true` in the workbench app, seed a few
log rows, and open it in a browser. **Take a screenshot** — this goes in your README, and a
screenshot in a package README dramatically increases the chance someone tries it.

**Backs:** "Laravel", "React"-adjacent UI sense, and security judgement.

---

# PHASE 6 — Ship it as open source

## Step 18 — The documentation that decides whether anyone uses this

**Concept:** Your README is the product. Most people decide in about fifteen seconds, and they
decide on the code sample, not the prose. Lead with the thing that is best about your package —
which here is `Llm::fake()` plus structured output, not the feature list.

Order that works:

1. One sentence on what it does.
2. Badges: CI, latest version, downloads, licence.
3. `composer require` — one line.
4. **The shortest useful code sample.** Three to six lines.
5. The testing sample (`Llm::fake()`), immediately after. This is your differentiator.
6. Dashboard screenshot.
7. Then everything else: config, providers, prompts, structured output, retries, breaker, queue.
8. Testing, contributing, security policy, licence.

**Prompt:**

```
Write the open-source documentation set.

README.md following the order above. Requirements:
  - every code sample must be real, copy-pasteable, and match the actual API
  - a "Why this package" section with three bullets: no API key needed to test,
    schema-validated output with automatic correction, provider fallback with a
    circuit breaker
  - a compatibility table: package version x Laravel version x PHP version
  - a clear statement that prompt and response bodies are NOT logged by default
  - a note that the dashboard is disabled by default and requires a gate

LICENSE - MIT, copyright Al Shahriar Mehedi, 2026.

CHANGELOG.md in Keep a Changelog format, with real entries for v0.1.0, v0.2.0 and
v0.3.0 reconstructed from the git log, plus an Unreleased section.

CONTRIBUTING.md - how to run the tests, the Pint/PHPStan requirement, that new
drivers must extend the shared ProviderContractTest.

SECURITY.md - how to report a vulnerability privately.

.github/ISSUE_TEMPLATE/bug_report.yml asking for package version, Laravel version,
PHP version and provider.

Do not put my phone number or personal email in any of these files. Use the GitHub
profile for contact.
```

**Verify:** read the README yourself as if you'd never seen the package. If you can't tell what
it does and copy a working example within fifteen seconds, cut something.

**Backs:** communication — underrated, and visible to every reviewer before they read a line
of your code.

---

## Step 19 — Publish to Packagist

**Concept:** Packagist reads a public GitHub repo. First submission claims the `brainshahriar`
vendor prefix for your GitHub account. After that, a webhook makes new tags appear
automatically — without it your package silently stays at whatever version you first submitted,
which is a common and embarrassing stall.

Do this part **yourself**, not through the agent — it involves signing in to accounts.

1. Tag `v1.0.0` only when you're prepared to keep the public API stable:

```bash
git tag v1.0.0 && git push origin main --tags
```

2. Sign in at `packagist.org` with your GitHub account.
3. **Submit** → paste `https://github.com/brainshahriar/laravel-llm-gateway`.
4. On the package page, click **Update** once, then set up the GitHub service hook when
   Packagist prompts you (it can configure it for you via your GitHub token).
5. Confirm the install works from a clean directory:

```bash
cd $(mktemp -d) && composer require brainshahriar/laravel-llm-gateway
```

**Verify:** that last command pulls your package from Packagist, not from a local path. That's
the moment it's real.

Then add the badges to your README:

```markdown
[![Tests](https://github.com/brainshahriar/laravel-llm-gateway/actions/workflows/tests.yml/badge.svg)](https://github.com/brainshahriar/laravel-llm-gateway/actions)
[![Latest Version](https://img.shields.io/packagist/v/brainshahriar/laravel-llm-gateway.svg)](https://packagist.org/packages/brainshahriar/laravel-llm-gateway)
[![License](https://img.shields.io/packagist/l/brainshahriar/laravel-llm-gateway.svg)](LICENSE)
```

**Backs:** a published Packagist package is the single most credible line you can add. It's
verifiable by anyone in ten seconds, which is more than most CV claims.

---

## Step 20 — Prove it in a real app

**Concept:** Testbench is a simulation. Before you tell anyone it works, install it into a real
Laravel application the way a stranger would.

```bash
cd ~/Documents && composer create-project laravel/laravel llm-demo && cd llm-demo
```

```bash
composer require brainshahriar/laravel-llm-gateway
```

Then: publish the config, run the migrations, create a prompt, make one real call against your
free Gemini key, enable the dashboard, define the gate, and look at the log row.

If anything is awkward — a config key that should have had a default, an error message that
didn't say what to do — that's your `v1.0.1`. Finding those is the entire point of this step.

**This demo app is also your best proof artefact.** Record a 60-second screen capture: install,
one call, the dashboard. Put the GIF at the top of the README.

**Backs:** everything. And it's the thing you'd show in an interview.

---

## CV map — what each phase makes demonstrable

| CV line | Where it's earned |
|---|---|
| **"Built the LLM integration layer in Laravel"** | the whole package, Steps 5–16 |
| "OpenAI API integration" | Step 6 (and Step 8 proves the abstraction) |
| "Streaming responses" | Step 6 `stream()`, Step 8 SSE |
| "Prompt engineering" | Steps 10–11 — versioned templates with rollback |
| "Rate limits" | Steps 13–14 — backoff, breaker, fallback |
| "PHPUnit" | Steps 3, 9 — package testing and a test fake |
| "PHP / Laravel / Symfony" | service provider, Manager pattern, queues, Eloquent |
| "MySQL / PostgreSQL" | Steps 10, 16 — schema design, aggregate queries |

The two projects together also give you a sentence worth more than either alone: *"I solved
structured LLM output and provider resilience in both Node and PHP, and the designs differ
because the ecosystems do."*

---

## Pacing

| Phase | Steps | Realistic time |
|---|---|---|
| 0 — Environment | 0, 0b | 30 min |
| 1 — Skeleton that installs | 1–4 | 1 evening |
| 2 — Provider abstraction ⭐ | 5–9 | 2–3 evenings → **tag v0.1.0** |
| 3 — Prompt management | 10–11 | 1–2 evenings → **tag v0.2.0** |
| 4 — Reliability ⭐ | 12–15 | 3–4 evenings → **tag v0.3.0** |
| 5 — Observability | 16–17 | 2 evenings |
| 6 — Ship | 18–20 | 1–2 evenings → **tag v1.0.0** |

**If you have to cut:** Phases 1, 2 and 4 are the project. Phase 3 is nice. The dashboard in
Phase 5 is the most cuttable thing here — the logging table underneath it is not.

**Don't skip Step 9.** `Llm::fake()` takes an evening and it's the feature that makes the
package worth installing rather than just worth reading.
