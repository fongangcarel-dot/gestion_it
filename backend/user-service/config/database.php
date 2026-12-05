<?php

declare(strict_types=1);

/** Separate service database settings. No project config is loaded here. */
function userServicePdo(): PDO
{
    $host = getenv('USER_SERVICE_DB_HOST') ?: '';
    $name = getenv('USER_SERVICE_DB_NAME') ?: '';
    $user = getenv('USER_SERVICE_DB_USER') ?: '';
    $password = getenv('USER_SERVICE_DB_PASSWORD');
    $port = getenv('USER_SERVICE_DB_PORT') ?: '3306';

    if ($host === '' || $name === '' || $user === '' || $password === false) {
        throw new RuntimeException('User service database is not configured');
    }

    return new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}
