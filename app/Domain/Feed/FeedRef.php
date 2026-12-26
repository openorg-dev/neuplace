<?php

namespace App\Domain\Feed;

/**
 * A reference to one list item: a string key and a little meta (ids, a label), never card
 * data or read state. `payload` is the one bounded exception: a pending Pulse ref carries
 * its notice until it is committed, because the engine cannot reproduce it reliably later.
 */
final readonly class FeedRef
{
    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>|null  $payload
     */
    public function __construct(
        public string $key,
        public array $meta = [],
        public ?array $payload = null,
    ) {}

    /**
     * @param  array{key: string, meta?: array<string, mixed>, payload?: array<string, mixed>|null}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self((string) $data['key'], $data['meta'] ?? [], $data['payload'] ?? null);
    }

    /**
     * @return array{key: string, meta: array<string, mixed>, payload?: array<string, mixed>}
     */
    public function toArray(): array
    {
        $data = ['key' => $this->key, 'meta' => $this->meta];

        if ($this->payload !== null) {
            $data['payload'] = $this->payload;
        }

        return $data;
    }

    public function withoutPayload(): self
    {
        return new self($this->key, $this->meta);
    }
}
