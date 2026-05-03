<?php

declare(strict_types=1);

namespace SuperInstance\PlatoClient;

/**
 * Tile value object — represents a PLATO knowledge tile.
 */
final class Tile
{
    public function __construct(
        public readonly string $id,
        public readonly string $roomId,
        public readonly string $question,
        public readonly string $answer,
        public readonly ?string $author,
        public readonly ?string $createdAt,
        public readonly ?string $updatedAt,
        public readonly array $metadata,
        public readonly ?float $confidence,
        public readonly array $links,
    ) {}

    /**
     * Factory: create Tile from API response array.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'] ?? $data['_hash'] ?? '',
            roomId: $data['room_id'] ?? $data['domain'] ?? '',
            question: $data['question'] ?? '',
            answer: $data['answer'] ?? '',
            author: $data['author'] ?? $data['source'] ?? null,
            createdAt: $data['created_at'] ?? $data['created'] ?? null,
            updatedAt: $data['updated_at'] ?? $data['updated'] ?? null,
            metadata: $data['metadata'] ?? $data['tags'] ?? [],
            confidence: isset($data['confidence']) ? (float) $data['confidence'] : null,
            links: $data['links'] ?? [],
        );
    }

    /**
     * Convert tile to array representation.
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'room_id' => $this->roomId,
            'question' => $this->question,
            'answer' => $this->answer,
            'author' => $this->author,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'metadata' => $this->metadata,
            'confidence' => $this->confidence,
            'links' => $this->links,
        ];
    }

    /**
     * Validate that required fields are present.
     */
    public function validate(): bool
    {
        return $this->id !== ''
            && $this->roomId !== ''
            && $this->question !== ''
            && $this->answer !== '';
    }
}