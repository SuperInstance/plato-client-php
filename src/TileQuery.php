<?php

declare(strict_types=1);

namespace SuperInstance\PlatoClient;

use DateTime;

/**
 * Tile query builder for constructing PLATO search queries.
 */
final class TileQuery
{
    private string $roomId;
    private float|null $minConfidence = null;
    private string|null $author = null;
    private DateTime|null $updatedSince = null;
    private DateTime|null $updatedUntil = null;
    private string|null $questionContains = null;
    private string|null $answerContains = null;
    private array $metadataConstraints = [];
    private string|null $linkedTo = null;
    private string $orderBy = 'created_at';
    private string $orderDirection = 'desc';
    private int|null $limit = null;

    private function __construct(string $roomId)
    {
        $this->roomId = $roomId;
    }

    /**
     * Create a new query for a specific room.
     */
    public static function create(string $roomId): self
    {
        return new self($roomId);
    }

    /**
     * Filter by minimum confidence score (0.0 to 1.0).
     */
    public function whereConfidence(float $min): self
    {
        $this->minConfidence = max(0.0, min(1.0, $min));
        return $this;
    }

    /**
     * Filter by author/agent.
     */
    public function whereAuthor(string $author): self
    {
        $this->author = $author;
        return $this;
    }

    /**
     * Filter to tiles updated since this date/time.
     */
    public function whereUpdatedSince(DateTime $since): self
    {
        $this->updatedSince = $since;
        return $this;
    }

    /**
     * Filter to tiles updated until this date/time.
     */
    public function whereUpdatedUntil(DateTime $until): self
    {
        $this->updatedUntil = $until;
        return $this;
    }

    /**
     * Filter to tiles where question contains this text.
     */
    public function whereQuestionContains(string $text): self
    {
        $this->questionContains = $text;
        return $this;
    }

    /**
     * Filter to tiles where answer contains this text.
     */
    public function whereAnswerContains(string $text): self
    {
        $this->answerContains = $text;
        return $this;
    }

    /**
     * Filter by metadata key-value pair.
     */
    public function whereMetadataKey(string $key, mixed $value): self
    {
        $this->metadataConstraints[$key] = $value;
        return $this;
    }

    /**
     * Filter to tiles linked to a specific tile ID.
     */
    public function whereLinkedTo(string $tileId): self
    {
        $this->linkedTo = $tileId;
        return $this;
    }

    /**
     * Set sort field and direction.
     *
     * @param string $field Field to sort by (created_at, updated_at, confidence)
     * @param string $direction 'asc' or 'desc'
     */
    public function orderBy(string $field, string $direction = 'desc'): self
    {
        $this->orderBy = $field;
        $this->orderDirection = strtolower($direction) === 'asc' ? 'asc' : 'desc';
        return $this;
    }

    /**
     * Set result limit.
     */
    public function limit(int $n): self
    {
        $this->limit = max(1, $n);
        return $this;
    }

    /**
     * Build the query string to pass to PlatoClient::queryTiles().
     *
     * Returns a human-readable query string that can be used with the search API.
     */
    public function build(): string
    {
        $parts = [$this->roomId];

        if ($this->minConfidence !== null) {
            $parts[] = "confidence>={$this->minConfidence}";
        }

        if ($this->author !== null) {
            $parts[] = "author:{$this->author}";
        }

        if ($this->updatedSince !== null) {
            $parts[] = "updated>={$this->updatedSince->format('Y-m-d\TH:i:s')}";
        }

        if ($this->updatedUntil !== null) {
            $parts[] = "updated<={$this->updatedUntil->format('Y-m-d\TH:i:s')}";
        }

        if ($this->questionContains !== null) {
            $parts[] = "question:\"{$this->questionContains}\"";
        }

        if ($this->answerContains !== null) {
            $parts[] = "answer:\"{$this->answerContains}\"";
        }

        foreach ($this->metadataConstraints as $key => $value) {
            $val = is_string($value) ? "\"{$value}\"" : (string) $value;
            $parts[] = "meta.{$key}={$val}";
        }

        if ($this->linkedTo !== null) {
            $parts[] = "linked:{$this->linkedTo}";
        }

        $query = implode(' ', $parts);

        if ($this->orderDirection === 'asc') {
            $query .= " sort:asc";
        }

        return $query;
    }

    /**
     * Execute this query against a PLATO client.
     *
     * @param PlatoClient $client The PLATO client
     * @return array Matching tiles
     */
    public function execute(PlatoClient $client): array
    {
        $query = $this->build();
        $limit = $this->limit ?? 20;
        return $client->queryTiles($this->roomId, $query, $limit);
    }
}