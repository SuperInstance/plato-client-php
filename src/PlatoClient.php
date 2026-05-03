<?php

declare(strict_types=1);

namespace SuperInstance\PlatoClient;

use DateTime;
use Throwable;

/**
 * Main PLATO client for interacting with a PLATO room server.
 */
final class PlatoClient
{
    private string $serverUrl;
    private ?string $apiToken;
    private int $timeout = 10;

    /**
     * Create a new PLATO client.
     *
     * @param string $serverUrl Base URL of PLATO server (e.g., "http://localhost:8847")
     * @param string|null $apiToken Optional API token. Falls back to PLATO_API_TOKEN env var.
     */
    public function __construct(string $serverUrl, ?string $apiToken = null)
    {
        $this->serverUrl = rtrim($serverUrl, '/');
        $this->apiToken = $apiToken ?? $_ENV['PLATO_API_TOKEN'] ?? null;
    }

    /**
     * Set custom request timeout in seconds.
     */
    public function setTimeout(int $seconds): void
    {
        $this->timeout = max(1, $seconds);
    }

    // ─────────────────────────────────────────────────────────────────
    // HTTP Helpers
    // ─────────────────────────────────────────────────────────────────

    private function buildHeaders(): array
    {
        $headers = ['Content-Type: application/json', 'Accept: application/json'];
        if ($this->apiToken) {
            $headers[] = "Authorization: Bearer {$this->apiToken}";
        }
        return $headers;
    }

    /**
     * Make an raw API request (public for advanced usage).
     *
     * @param string $method HTTP method (GET, POST, DELETE)
     * @param string $path API path (e.g., "/status")
     * @param array|null $body Request body for POST/DELETE
     * @return array Decoded JSON response
     */
    public function request(string $method, string $path, ?array $body = null): array
    {
        $url = "{$this->serverUrl}{$path}";

        // Try cURL first
        if (function_exists('curl_init')) {
            return $this->requestCurl($method, $url, $body);
        }

        // Fallback to stream context
        return $this->requestStream($method, $url, $body);
    }

    private function requestCurl(string $method, string $url, ?array $body): array
    {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_HTTPHEADER => $this->buildHeaders(),
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
        ]);

        match ($method) {
            'GET' => null,
            'POST' => curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body ? json_encode($body) : null,
            ]),
            'DELETE' => curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE'),
            default => null,
        };

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false || $response === '') {
            if (str_contains($error, 'Connection refused')) {
                throw PlatoException::connectionRefused($url);
            }
            if (str_contains($error, 'timed out')) {
                throw PlatoException::timeout($url, $this->timeout);
            }
            throw PlatoException::connectionError($url, new \RuntimeException($error));
        }

        return $this->decodeResponse($response, $httpCode, $url);
    }

    private function requestStream(string $method, string $url, ?array $body): array
    {
        $options = [
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $this->buildHeaders()),
                'timeout' => $this->timeout,
                'ignore_errors' => true,
            ],
        ];

        if ($body !== null) {
            $options['http']['content'] = json_encode($body);
        }

        $context = stream_context_create($options);
        $response = @file_get_contents($url, false, $context);

        if ($response === false) {
            $error = error_get_last()['message'] ?? 'Unknown error';
            if (str_contains($error, 'Connection refused')) {
                throw PlatoException::connectionRefused($url);
            }
            if (str_contains($error, 'timed out')) {
                throw PlatoException::timeout($url, $this->timeout);
            }
            throw PlatoException::connectionError($url, new \RuntimeException($error));
        }

        // Extract HTTP code from response headers
        $httpCode = 200;
        if (isset($http_response_header[0])) {
            preg_match('/HTTP\/\d\.\d\s+(\d+)/', $http_response_header[0], $matches);
            $httpCode = (int) ($matches[1] ?? 200);
        }

        return $this->decodeResponse($response, $httpCode, $url);
    }

    private function decodeResponse(string $response, int $httpCode, string $url): array
    {
        // Handle empty response
        if ($response === '' || $response === 'null') {
            if ($httpCode >= 400) {
                throw PlatoException::serverError("Server returned HTTP {$httpCode}", $httpCode);
            }
            return [];
        }

        $data = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            if ($httpCode >= 400) {
                throw PlatoException::serverError("Invalid JSON response: " . json_last_error_msg(), $httpCode);
            }
            // If it's not JSON, just return the raw response info
            return ['_raw' => $response];
        }

        return match (true) {
            $httpCode === 401 || $httpCode === 403 => throw PlatoException::authError($data['error'] ?? 'Forbidden'),
            $httpCode === 404 => throw PlatoException::roomNotFound($url),
            $httpCode >= 500 => throw PlatoException::serverError($data['error'] ?? 'Server error', $httpCode),
            default => $data,
        };
    }

    // ─────────────────────────────────────────────────────────────────
    // Status & Room Management
    // ─────────────────────────────────────────────────────────────────

    /**
     * Get server status.
     *
     * @return array Server status data including version, room count, etc.
     */
    public function getStatus(): array
    {
        return $this->request('GET', '/status');
    }

    /**
     * List all rooms.
     *
     * @param int $limit Maximum number of rooms to return
     * @return array List of room summaries
     */
    public function listRooms(int $limit = 100): array
    {
        $response = $this->request('GET', '/rooms');
        $rooms = $response['rooms'] ?? $response;
        if (is_array($rooms)) {
            return array_slice($rooms, 0, $limit);
        }
        return [];
    }

    /**
     * Create a new room.
     *
     * @param string $roomId Unique room identifier
     * @param string $description Optional room description
     * @return array Created room data
     */
    public function createRoom(string $roomId, string $description = ''): array
    {
        return $this->request('POST', '/rooms', [
            'room' => $roomId,
            'description' => $description,
        ]);
    }

    /**
     * Get room details.
     *
     * @param string $roomId Room identifier
     * @return array Room data with tiles
     */
    public function getRoom(string $roomId): array
    {
        try {
            return $this->request('GET', "/room/{$roomId}");
        } catch (PlatoException $e) {
            if ($e->getErrorCode() === PlatoErrorCode::SERVER_ERROR && $e->getCode() === 404) {
                throw PlatoException::roomNotFound($roomId);
            }
            throw $e;
        }
    }

    /**
     * Delete a room.
     *
     * @param string $roomId Room identifier
     * @return bool True on success
     */
    public function deleteRoom(string $roomId): bool
    {
        try {
            $this->request('DELETE', "/room/{$roomId}");
            return true;
        } catch (PlatoException $e) {
            if ($e->getErrorCode() === PlatoErrorCode::ROOM_NOT_FOUND) {
                return false;
            }
            throw $e;
        }
    }

    // ─────────────────────────────────────────────────────────────────
    // Tile Operations
    // ─────────────────────────────────────────────────────────────────

    /**
     * Submit a tile to a room.
     *
     * @param string $roomId Room identifier (used as domain)
     * @param string $question The question/anchor text
     * @param string $answer The answer/content
     * @param array $metadata Optional metadata (confidence, tags, etc.)
     * @return array Submission result including tile hash
     */
    public function submitTile(
        string $roomId,
        string $question,
        string $answer,
        array $metadata = []
    ): array {
        $tile = array_merge($metadata, [
            'domain' => $roomId,
            'question' => $question,
            'answer' => $answer,
        ]);

        if (!isset($tile['confidence'])) {
            $tile['confidence'] = 0.7;
        }

        return $this->request('POST', '/submit', $tile);
    }

    /**
     * Get a specific tile from a room.
     *
     * @param string $roomId Room identifier
     * @param string $tileId Tile identifier
     * @return array Tile data
     */
    public function getTile(string $roomId, string $tileId): array
    {
        // The server stores tiles by hash/index, so we fetch room and find tile
        $room = $this->getRoom($roomId);
        $tiles = $room['tiles'] ?? [];

        foreach ($tiles as $tile) {
            if (($tile['_hash'] ?? $tile['id'] ?? '') === $tileId) {
                return $tile;
            }
        }

        throw PlatoException::tileNotFound($roomId, $tileId);
    }

    /**
     * Search tiles by query string.
     *
     * @param string $roomId Room to search in (use empty for all rooms)
     * @param string $query Search query
     * @param int $limit Maximum results
     * @return array Matching tiles
     */
    public function queryTiles(string $roomId, string $query, int $limit = 20): array
    {
        $encodedQuery = urlencode($query);
        $endpoint = "/search?q={$encodedQuery}";

        try {
            $response = $this->request('GET', $endpoint);
            $results = $response['results'] ?? [];

            // Filter by room if specified
            if ($roomId !== '') {
                $results = array_filter($results, fn($t) => ($t['domain'] ?? '') === $roomId);
            }

            return array_slice(array_values($results), 0, $limit);
        } catch (PlatoException $e) {
            throw PlatoException::queryError("Failed to search tiles: " . $e->getMessage());
        }
    }

    /**
     * Get recent tiles from a room.
     *
     * @param string $roomId Room identifier
     * @param int $limit Maximum number of tiles
     * @return array Recent tiles (newest first)
     */
    public function getRecentTiles(string $roomId, int $limit = 20): array
    {
        $room = $this->getRoom($roomId);
        $tiles = $room['tiles'] ?? [];

        // Sort by creation time if available, newest first
        usort($tiles, function($a, $b) {
            $aTime = $a['created'] ?? $a['created_at'] ?? '';
            $bTime = $b['created'] ?? $b['created_at'] ?? '';
            return strcmp($bTime, $aTime);
        });

        return array_slice($tiles, 0, $limit);
    }

    /**
     * Stream tiles from a room in real-time using SSE/long-polling.
     *
     * @param string $roomId Room identifier
     * @param callable $callback Called with each new tile: fn(array $tile): void
     * @return void
     *
     * Note: This uses long-polling against /tiles/recent. For true SSE,
     * the server must support /events endpoint.
     */
    public function streamTiles(string $roomId, callable $callback): void
    {
        $seen = [];

        while (true) {
            try {
                // Try SSE endpoint first
                $this->streamTilesSSE($roomId, $callback);
                return; // Only returns on error/close
            } catch (PlatoException) {
                // Fall back to long-polling
            }

            // Long-poll: fetch recent tiles and diff
            $recent = $this->getRecentTiles($roomId, 50);
            foreach ($recent as $tile) {
                $hash = $tile['_hash'] ?? $tile['id'] ?? '';
                if ($hash && !in_array($hash, $seen)) {
                    $seen[] = $hash;
                    $callback($tile);
                }
            }

            // Sleep before next poll
            sleep(2);
        }
    }

    /**
     * Internal SSE streaming (if server supports /events).
     */
    private function streamTilesSSE(string $roomId, callable $callback): void
    {
        if (!function_exists('curl_init')) {
            throw PlatoException::connectionError($this->serverUrl);
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => "{$this->serverUrl}/events",
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_HTTPHEADER => $this->buildHeaders(),
        ]);

        // Set up callback for streaming
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function($ch, $data) use ($roomId, $callback) {
            // Parse SSE lines
            $lines = explode("\n", $data);
            foreach ($lines as $line) {
                if (str_starts_with($line, 'data: ')) {
                    $json = substr($line, 6);
                    $tile = json_decode($json, true);
                    if ($tile && ($tile['domain'] ?? '') === $roomId) {
                        $callback($tile);
                    }
                }
            }
            return strlen($data);
        });

        curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw PlatoException::connectionError($this->serverUrl, new \RuntimeException($error));
        }
    }

    // ─────────────────────────────────────────────────────────────────
    // Agent Operations
    // ─────────────────────────────────────────────────────────────────

    /**
     * Register a fleet agent with the server.
     *
     * @param string $agentId Unique agent identifier
     * @param array $capabilities List of agent capabilities
     * @return array Registration result
     */
    public function registerAgent(string $agentId, array $capabilities): array
    {
        return $this->request('POST', "/agents/{$agentId}", [
            'agent_id' => $agentId,
            'capabilities' => $capabilities,
        ]);
    }
}