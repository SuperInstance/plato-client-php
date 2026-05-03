<?php

declare(strict_types=1);

namespace SuperInstance\PlatoClient;

use Throwable;

/**
 * Exception class for PLATO client operations.
 */
final class PlatoException extends \Exception
{
    private PlatoErrorCode $errorCode;

    public function __construct(
        PlatoErrorCode $code,
        string $message = '',
        int $httpCode = 0,
        ?Throwable $previous = null
    ) {
        $this->errorCode = $code;
        parent::__construct($httpCode > 0 ? "[{$httpCode}] {$message}" : $message, 0, $previous);
    }

    public function getErrorCode(): PlatoErrorCode
    {
        return $this->errorCode;
    }

    public static function connectionError(string $url, ?Throwable $previous = null): self
    {
        return new self(
            PlatoErrorCode::CONNECTION_ERROR,
            "Failed to connect to PLATO server at {$url}",
            0,
            $previous
        );
    }

    public static function connectionRefused(string $url): self
    {
        return new self(
            PlatoErrorCode::CONNECTION_ERROR,
            "Connection refused to {$url}",
            0
        );
    }

    public static function timeout(string $url, int $timeoutSecs): self
    {
        return new self(
            PlatoErrorCode::TIMEOUT,
            "Request to {$url} timed out after {$timeoutSecs} seconds",
            408
        );
    }

    public static function authError(string $message = 'Authentication failed'): self
    {
        return new self(
            PlatoErrorCode::AUTH_ERROR,
            $message,
            401
        );
    }

    public static function roomNotFound(string $roomId): self
    {
        return new self(
            PlatoErrorCode::ROOM_NOT_FOUND,
            "Room not found: {$roomId}",
            404
        );
    }

    public static function tileNotFound(string $roomId, string $tileId): self
    {
        return new self(
            PlatoErrorCode::TILE_NOT_FOUND,
            "Tile not found: {$tileId} in room {$roomId}",
            404
        );
    }

    public static function queryError(string $reason): self
    {
        return new self(
            PlatoErrorCode::QUERY_ERROR,
            $reason,
            400
        );
    }

    public static function serverError(string $message, int $httpCode = 500): self
    {
        return new self(
            PlatoErrorCode::SERVER_ERROR,
            $message,
            $httpCode
        );
    }
}