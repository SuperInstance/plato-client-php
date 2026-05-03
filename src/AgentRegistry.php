<?php

declare(strict_types=1);

namespace SuperInstance\PlatoClient;

/**
 * Helper class for fleet agent registration and heartbeat operations.
 */
final class AgentRegistry
{
    /**
     * Register an agent with a PLATO room server.
     *
     * @param PlatoClient $client The PLATO client
     * @param string $agentId Unique agent identifier (e.g., "oracle1", "jetsonclaw1")
     * @param array $capabilities List of agent capabilities
     * @return array Registration result
     */
    public static function registerAgent(
        PlatoClient $client,
        string $agentId,
        array $capabilities
    ): array {
        return $client->registerAgent($agentId, $capabilities);
    }

    /**
     * Send a heartbeat for an agent to keep it alive in the fleet registry.
     *
     * @param PlatoClient $client The PLATO client
     * @param string $agentId Agent identifier
     * @return bool True if heartbeat was successful
     */
    public static function heartbeat(PlatoClient $client, string $agentId): bool
    {
        try {
            $response = $client->request('POST', "/agents/{$agentId}/heartbeat", [
                'agent_id' => $agentId,
                'timestamp' => time(),
            ]);
            return ($response['status'] ?? '') === 'ok';
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Get current status of an agent from the server.
     *
     * @param PlatoClient $client The PLATO client
     * @param string $agentId Agent identifier
     * @return array Agent status data
     */
    public static function getAgentStatus(PlatoClient $client, string $agentId): array
    {
        try {
            return $client->request('GET', "/agents/{$agentId}");
        } catch (PlatoException $e) {
            return [
                'agent_id' => $agentId,
                'status' => 'unknown',
                'error' => $e->getMessage(),
            ];
        }
    }
}