<?php

declare(strict_types=1);

namespace SuperInstance\PlatoClient;

/**
 * Error codes for PLATO client operations.
 */
enum PlatoErrorCode: string
{
    case CONNECTION_ERROR = 'CONNECTION_ERROR';
    case AUTH_ERROR = 'AUTH_ERROR';
    case ROOM_NOT_FOUND = 'ROOM_NOT_FOUND';
    case TILE_NOT_FOUND = 'TILE_NOT_FOUND';
    case QUERY_ERROR = 'QUERY_ERROR';
    case SERVER_ERROR = 'SERVER_ERROR';
    case TIMEOUT = 'TIMEOUT';
}