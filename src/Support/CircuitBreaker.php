<?php

namespace BrainShahriar\LlmGateway\Support;

use BrainShahriar\LlmGateway\Exceptions\CircuitOpenException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Carbon;

/**
 * Circuit breaker state for one provider, kept in the cache so that every
 * web and queue worker shares it. A per-process breaker barely helps: each
 * worker would have to discover the outage on its own.
 *
 *  closed    - normal; failures are counted
 *  open      - too many failures; calls fail immediately for the cooldown
 *  half-open - cooldown over; exactly ONE trial call is let through
 */
final class CircuitBreaker
{
    public const CLOSED = 'closed';

    public const OPEN = 'open';

    public const HALF_OPEN = 'half-open';

    public function __construct(
        private Repository $cache,
        private string $provider,
        private int $failureThreshold,
        private int $cooldownSeconds,
    ) {}

    /**
     * Call before every request.
     *
     * @return bool true if this call is the half-open trial request
     *
     * @throws CircuitOpenException when the call must not go through
     */
    public function beforeCall(): bool
    {
        $openedAt = $this->openedAt();

        if ($openedAt === null) {
            return false;
        }

        $remaining = $this->remaining($openedAt);

        if ($remaining > 0) {
            throw new CircuitOpenException($this->provider, $remaining);
        }

        // Half-open. add() is atomic: only one worker wins the right to send
        // the trial request; every other worker keeps failing fast.
        if (! $this->cache->add($this->key('probe'), true, $this->cooldownSeconds)) {
            throw new CircuitOpenException($this->provider, 0);
        }

        return true;
    }

    public function recordSuccess(): void
    {
        $this->reset();
    }

    public function recordFailure(bool $wasTrial): void
    {
        // A failed trial request re-opens the circuit for a full cooldown.
        if ($wasTrial) {
            $this->open();

            return;
        }

        // Failures are counted in a window of cooldown_seconds from the
        // first one, so occasional failures spread over a day never add up
        // to an open circuit.
        $this->cache->add($this->key('failures'), 0, $this->cooldownSeconds);
        $failures = (int) $this->cache->increment($this->key('failures'));

        if ($failures >= $this->failureThreshold) {
            $this->open();
        }
    }

    /**
     * The trial request ended without telling us whether the provider is
     * healthy (e.g. a 400 for a bad prompt). Let the next call try instead.
     */
    public function releaseTrial(): void
    {
        $this->cache->forget($this->key('probe'));
    }

    public function reset(): void
    {
        $this->cache->forget($this->key('failures'));
        $this->cache->forget($this->key('opened_at'));
        $this->cache->forget($this->key('probe'));
    }

    public function state(): string
    {
        $openedAt = $this->openedAt();

        if ($openedAt === null) {
            return self::CLOSED;
        }

        return $this->remaining($openedAt) > 0 ? self::OPEN : self::HALF_OPEN;
    }

    public function failures(): int
    {
        return (int) $this->cache->get($this->key('failures'), 0);
    }

    public function secondsRemaining(): int
    {
        $openedAt = $this->openedAt();

        return $openedAt === null ? 0 : $this->remaining($openedAt);
    }

    private function open(): void
    {
        $this->cache->put($this->key('opened_at'), Carbon::now()->getTimestamp(), 86400);
        $this->cache->forget($this->key('failures'));
        $this->cache->forget($this->key('probe'));
    }

    private function openedAt(): ?int
    {
        $value = $this->cache->get($this->key('opened_at'));

        return is_numeric($value) ? (int) $value : null;
    }

    private function remaining(int $openedAt): int
    {
        return max(0, $openedAt + $this->cooldownSeconds - Carbon::now()->getTimestamp());
    }

    private function key(string $suffix): string
    {
        return "llm:cb:{$this->provider}:{$suffix}";
    }
}
