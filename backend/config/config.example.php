<?php
declare(strict_types=1);

/**
 * Copy this file to config.php and set local values.
 * config.php is ignored by Git; never place real credentials in this template.
 */
return [
    'dsn' => 'mysql:host=127.0.0.1;port=3306;dbname=spendwise;charset=utf8mb4',
    'username' => 'spendwise_user',
    'password' => 'replace-with-your-local-password',
    // Generate with: php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
    'jwt_secret' => '',
    'jwt_ttl_seconds' => 3600,
    'jwt_issuer' => 'spendwise.local',
];
