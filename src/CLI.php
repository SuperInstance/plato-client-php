<?php

declare(strict_types=1);

namespace SuperInstance\PlatoClient;

use Throwable;

/**
 * Command-line interface for the PLATO client.
 *
 * Usage:
 *   php src/CLI.php status
 *   php src/CLI.php rooms [--limit 100]
 *   php src/CLI.php tiles <room_id> [--limit 20]
 *   php src/CLI.php submit <room_id> <question> <answer>
 *   php src/CLI.php query <room_id> <query> [--limit 20]
 *   php src/CLI.php stream <room_id>
 */
final class CLI
{
    private static string $serverUrl = 'http://localhost:8847';
    private static ?string $apiToken = null;

    public static function main(array $argv): int
    {
        // Allow config from environment
        self::$serverUrl = $_ENV['PLATO_SERVER_URL'] ?? 'http://localhost:8847';
        self::$apiToken = $_ENV['PLATO_API_TOKEN'] ?? null;

        if (php_sapi_name() !== 'cli') {
            fwrite(STDERR, "This script must be run from the command line.\n");
            return 1;
        }

        $args = self::parseArgs($argv);
        if ($args['command'] === null) {
            self::printUsage();
            return 0;
        }

        try {
            $client = new PlatoClient(self::$serverUrl, self::$apiToken);

            return match ($args['command']) {
                'status' => self::cmdStatus($client),
                'rooms' => self::cmdRooms($client, $args['options']),
                'tiles' => self::cmdTiles($client, $args['options']),
                'submit' => self::cmdSubmit($client, $args['options']),
                'query' => self::cmdQuery($client, $args['options']),
                'stream' => self::cmdStream($client, $args['options']),
                'agent' => self::cmdAgent($client, $args['options']),
                'help' => self::printUsage() ?? 0,
                default => self::printUsage() ?? 0,
            };
        } catch (PlatoException $e) {
            fwrite(STDERR, "\n  [ERROR] {$e->getErrorCode()->value}: {$e->getMessage()}\n\n");
            return 1;
        } catch (Throwable $e) {
            fwrite(STDERR, "\n  [FATAL] {$e->getMessage()}\n\n");
            return 1;
        }
    }

    private static function parseArgs(array $argv): array
    {
        $command = null;
        $positional = [];
        $options = [];

        for ($i = 1; $i < count($argv); $i++) {
            $arg = $argv[$i];

            if (str_starts_with($arg, '--')) {
                $parts = explode('=', substr($arg, 2), 2);
                $options[$parts[0]] = $parts[1] ?? true;
            } elseif ($arg[0] === '-' && strlen($arg) === 2) {
                $options[$arg[1]] = true;
            } elseif ($command === null) {
                $command = $arg;
            } else {
                $positional[] = $arg;
            }
        }

        return [
            'command' => $command,
            'positional' => $positional,
            'options' => array_merge($options, ['_positional' => $positional]),
        ];
    }

    private static function cmdStatus(PlatoClient $client): int
    {
        echo "\n";
        echo "  ╔══════════════════════════════════════╗\n";
        echo "  ║        PLATO SERVER STATUS           ║\n";
        echo "  ╚══════════════════════════════════════╝\n\n";

        $status = $client->getStatus();

        echo "  Status:    " . ($status['status'] ?? 'unknown') . "\n";
        echo "  Version:   " . ($status['version'] ?? 'unknown') . "\n";

        if (isset($status['rooms'])) {
            $roomCount = is_array($status['rooms'])
                ? count($status['rooms'])
                : $status['rooms'];
            echo "  Rooms:     {$roomCount}\n";
        }

        if (isset($status['total_tiles'])) {
            echo "  Tiles:     {$status['total_tiles']}\n";
        }

        if (isset($status['gate_stats'])) {
            $stats = $status['gate_stats'];
            echo "\n  Gate Statistics:\n";
            echo "    Accepted: {$stats['accepted']}\n";
            echo "    Rejected: {$stats['rejected']}\n";
        }

        if (isset($status['provenance'])) {
            echo "\n  Provenance Chain:\n";
            echo "    Chain length: {$status['provenance']['chain_length']}\n";
        }

        echo "\n";
        return 0;
    }

    private static function cmdRooms(PlatoClient $client, array $options): int
    {
        $limit = (int) ($options['limit'] ?? 100);
        $rooms = $client->listRooms($limit);

        echo "\n";
        echo "  Rooms ({$limit} max)\n";
        echo "  " . str_repeat('─', 50) . "\n\n";

        if (empty($rooms)) {
            echo "  No rooms found.\n\n";
            return 0;
        }

        foreach ($rooms as $name => $meta) {
            $count = $meta['tile_count'] ?? 0;
            $created = $meta['created'] ?? 'unknown';
            echo "  📦 {$name}\n";
            echo "     Tiles: {$count}  |  Created: {$created}\n\n";
        }

        return 0;
    }

    private static function cmdTiles(PlatoClient $client, array $options): int
    {
        $roomId = $options['room_id'] ?? $options['_positional'][0] ?? null;
        $limit = (int) ($options['limit'] ?? 20);

        if (!$roomId) {
            fwrite(STDERR, "  Error: room_id required\n\n");
            return 1;
        }

        try {
            $tiles = $client->getRecentTiles($roomId, $limit);

            echo "\n";
            echo "  Tiles in '{$roomId}' (limit: {$limit})\n";
            echo "  " . str_repeat('─', 50) . "\n\n";

            if (empty($tiles)) {
                echo "  No tiles found in this room.\n\n";
                return 0;
            }

            foreach ($tiles as $i => $tile) {
                $question = substr($tile['question'] ?? '', 0, 60);
                $author = $tile['source'] ?? $tile['author'] ?? 'unknown';
                $conf = isset($tile['confidence']) ? round($tile['confidence'], 2) : '?';
                $hash = substr($tile['_hash'] ?? $tile['id'] ?? '', 0, 8);

                echo "  [{$i}] {$question}...\n";
                echo "      Author: {$author}  |  Conf: {$conf}  |  Hash: {$hash}\n\n";
            }

            return 0;
        } catch (PlatoException $e) {
            fwrite(STDERR, "  Error: {$e->getMessage()}\n\n");
            return 1;
        }
    }

    private static function cmdSubmit(PlatoClient $client, array $options): int
    {
        $positional = $options['_positional'];
        $roomId = $positional[0] ?? $options['room_id'] ?? null;
        $question = $positional[1] ?? $options['question'] ?? null;
        $answer = $positional[2] ?? $options['answer'] ?? null;

        if (!$roomId || !$question || !$answer) {
            fwrite(STDERR, "  Error: room_id, question, and answer are required\n\n");
            fwrite(STDERR, "  Usage: php src/CLI.php submit <room_id> <question> <answer>\n\n");
            return 1;
        }

        // Collect optional metadata
        $metadata = [];
        if (isset($options['confidence'])) {
            $metadata['confidence'] = (float) $options['confidence'];
        }
        if (isset($options['author'])) {
            $metadata['source'] = $options['author'];
        }

        try {
            $result = $client->submitTile($roomId, $question, $answer, $metadata);

            echo "\n";
            echo "  OKMARK Tile submitted successfully!\n";
            echo "  Room: {$roomId}\n";
            $hash = $result['tile_hash'] ?? 'unknown';
            echo "  Hash: {$hash}\n";

            if (isset($result['room_tile_count'])) {
                echo "  Room now has {$result['room_tile_count']} tiles\n";
            }

            echo "\n";
            return 0;
        } catch (PlatoException $e) {
            fwrite(STDERR, "  Error: {$e->getMessage()}\n\n");
            return 1;
        }
    }

    private static function cmdQuery(PlatoClient $client, array $options): int
    {
        $positional = $options['_positional'];
        $roomId = $positional[0] ?? '';
        $query = $positional[1] ?? $options['query'] ?? null;
        $limit = (int) ($options['limit'] ?? 20);

        if (!$query) {
            fwrite(STDERR, "  Error: query string required\n\n");
            fwrite(STDERR, "  Usage: php src/CLI.php query <room_id> <query> [--limit 20]\n\n");
            return 1;
        }

        try {
            $results = $client->queryTiles($roomId, $query, $limit);

            echo "\n";
            echo "  Search results for: \"{$query}\"\n";
            echo "  " . str_repeat('─', 50) . "\n\n";

            if (empty($results)) {
                echo "  No matching tiles found.\n\n";
                return 0;
            }

            foreach ($results as $tile) {
                $q = substr($tile['question'] ?? '', 0, 60);
                $room = $tile['domain'] ?? $tile['room_id'] ?? 'unknown';
                echo "  📌 [{$room}] {$q}...\n";
                echo "     Answer: " . substr($tile['answer'] ?? '', 0, 80) . "...\n\n";
            }

            echo "  Found " . count($results) . " result(s)\n\n";
            return 0;
        } catch (PlatoException $e) {
            fwrite(STDERR, "  Error: {$e->getMessage()}\n\n");
            return 1;
        }
    }

    private static function cmdStream(PlatoClient $client, array $options): int
    {
        $roomId = $options['room_id'] ?? $options['_positional'][0] ?? null;

        if (!$roomId) {
            fwrite(STDERR, "  Error: room_id required\n\n");
            return 1;
        }

        echo "\n";
        echo "  Streaming tiles from '{$roomId}'...\n";
        echo "  Press Ctrl+C to stop.\n";
        echo "  " . str_repeat('─', 50) . "\n\n";

        $count = 0;
        $client->streamTiles($roomId, function(array $tile) use (&$count) {
            $count++;
            $q = substr($tile['question'] ?? 'unknown', 0, 50);
            $hash = substr($tile['_hash'] ?? $tile['id'] ?? '', 0, 8);
            $time = date('H:i:s');

            echo "  [{$time}] #{$count} {$q}... (hash: {$hash})\n";
        });

        return 0;
    }

    private static function cmdAgent(PlatoClient $client, array $options): int
    {
        $positional = $options['_positional'];
        $action = $positional[0] ?? 'register';
        $agentId = $options['agent_id'] ?? gethostname() . '-php';

        try {
            echo "\n";

            match ($action) {
                'register' => self::agentRegister($client, $agentId, $options),
                'heartbeat' => self::agentHeartbeat($client, $agentId),
                'status' => self::agentStatus($client, $agentId),
                default => fwrite(STDERR, "  Unknown agent action: {$action}\n"),
            };

            return 0;
        } catch (PlatoException $e) {
            fwrite(STDERR, "  Error: {$e->getMessage()}\n\n");
            return 1;
        }
    }

    private static function agentRegister(PlatoClient $client, string $agentId, array $options): void
    {
        $capabilities = [];
        if (isset($options['capabilities'])) {
            $capabilities = array_map('trim', explode(',', $options['capabilities']));
        }

        $result = AgentRegistry::registerAgent($client, $agentId, $capabilities);

        echo "  OKMARK Agent '{$agentId}' registered\n";
        if (isset($result['agent_id'])) {
            echo "  Agent ID: {$result['agent_id']}\n";
        }
        echo "\n";
    }

    private static function agentHeartbeat(PlatoClient $client, string $agentId): void
    {
        $ok = AgentRegistry::heartbeat($client, $agentId);
        echo $ok
            ? "  💓 Heartbeat sent successfully\n\n"
            : "  ⚠️  Heartbeat failed\n\n";
    }

    private static function agentStatus(PlatoClient $client, string $agentId): void
    {
        $status = AgentRegistry::getAgentStatus($client, $agentId);
        echo "  Agent: {$status['agent_id']}\n";
        echo "  Status: " . ($status['status'] ?? 'unknown') . "\n";
        if (isset($status['capabilities'])) {
            echo "  Capabilities: " . implode(', ', $status['capabilities']) . "\n";
        }
        echo "\n";
    }

    private static function printUsage(): void
    {
        echo <<<'USAGE'

  PLATO Client PHP — Command-line interface

  Environment variables:
    PLATO_SERVER_URL  Base URL of PLATO server (default: http://localhost:8847)
    PLATO_API_TOKEN   Optional API token for authentication

  Commands:
    status                    Show server status and statistics
    rooms [--limit N]         List all rooms
    tiles <room_id> [--limit N]  List tiles in a room
    submit <room_id> <question> <answer>  Submit a new tile
    query <room_id> <query> [--limit N]  Search tiles
    stream <room_id>          Stream tiles in real-time (SSE/long-poll)
    agent <action> [--agent-id ID]  Agent management (register|heartbeat|status)

  Options:
    --limit=N       Limit number of results (default: 20 or 100)
    --confidence=N  Set confidence for tile submission (0.0-1.0)
    --author=NAME   Set author/source for tile
    --capabilities=LIST  Comma-separated list of agent capabilities

  Examples:
    php src/CLI.php status
    php src/CLI.php rooms
    php src/CLI.php tiles fleet_orchestration --limit 50
    php src/CLI.php submit my_room "What is Phi?" "Phi measures knowledge integration."
    php src/CLI.php query fleet_orchestration "consciousness"
    php src/CLI.php stream oracle1_history
    php src/CLI.php agent register --agent-id=my-agent --capabilities=search,submit

USAGE;
    }
}

// Run if executed directly
if (realpath($argv[0] ?? '') === realpath(__FILE__)) {
    exit(CLI::main($argv));
}