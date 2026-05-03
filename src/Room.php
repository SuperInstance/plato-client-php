<?php

declare(strict_types=1);

namespace SuperInstance\PlatoClient;

/**
 * Room value object — represents a PLATO room.
 */
final class Room
{
    public function __construct(
        public readonly string $id,
        public readonly string $description,
        public readonly int $tileCount,
        public readonly ?string $createdAt,
        public readonly ?string $lastActivity,
        public readonly array $agents,
    ) {}

    /**
     * Factory: create Room from API response array.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'] ?? $data['room'] ?? '',
            description: $data['description'] ?? '',
            tileCount: $data['tile_count'] ?? 0,
            createdAt: $data['created_at'] ?? $data['created'] ?? null,
            lastActivity: $data['last_activity'] ?? $data['last_trained'] ?? null,
            agents: $data['agents'] ?? [],
        );
    }

    /**
     * Convert room to array representation.
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'description' => $this->description,
            'tile_count' => $this->tileCount,
            'created_at' => $this->createdAt,
            'last_activity' => $this->lastActivity,
            'agents' => $this->agents,
        ];
    }
}