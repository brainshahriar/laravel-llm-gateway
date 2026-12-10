<?php

namespace BrainShahriar\LlmGateway\Data;

use BrainShahriar\LlmGateway\Exceptions\LlmException;
use JsonException;

final readonly class LlmResponse
{
    /**
     * @param  string  $model  the model that actually answered
     * @param  string  $provider  the provider that actually answered - after a
     *                            fallback this is NOT the provider that was asked
     * @param  array<string, mixed>  $raw  the untouched decoded response body
     * @param  float|null  $costUsd  null when the model has no configured price
     * @param  array<string, mixed>  $metadata  e.g. 'fell_back_from'
     */
    public function __construct(
        public string $content,
        public string $model,
        public string $provider,
        public TokenUsage $usage,
        public array $raw = [],
        public ?float $costUsd = null,
        public array $metadata = [],
    ) {}

    /**
     * Decode the content as JSON.
     *
     * @return array<mixed>
     *
     * @throws LlmException when the content is not a JSON object or array
     */
    public function json(): array
    {
        try {
            $decoded = json_decode($this->content, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new LlmException('The response content is not valid JSON: '.$e->getMessage(), 0, $e);
        }

        if (! is_array($decoded)) {
            throw new LlmException('The response content is JSON, but not an object or array.');
        }

        return $decoded;
    }

    public function withContent(string $content): self
    {
        return new self($content, $this->model, $this->provider, $this->usage, $this->raw, $this->costUsd, $this->metadata);
    }

    public function withUsage(TokenUsage $usage): self
    {
        return new self($this->content, $this->model, $this->provider, $usage, $this->raw, $this->costUsd, $this->metadata);
    }

    public function withCostUsd(?float $costUsd): self
    {
        return new self($this->content, $this->model, $this->provider, $this->usage, $this->raw, $costUsd, $this->metadata);
    }

    /**
     * Merge keys into the metadata.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function withMetadata(array $metadata): self
    {
        return new self($this->content, $this->model, $this->provider, $this->usage, $this->raw, $this->costUsd, array_merge($this->metadata, $metadata));
    }
}
