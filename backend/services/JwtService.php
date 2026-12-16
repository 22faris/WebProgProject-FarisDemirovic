<?php
declare(strict_types=1);

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

final class JwtService
{
    private string $secret;
    private string $issuer;
    private int $ttl;

    public function __construct(array $config)
    {
        $this->secret = (string) (getenv('SPENDWISE_JWT_SECRET') ?: ($config['jwt_secret'] ?? ''));
        $this->issuer = (string) ($config['jwt_issuer'] ?? 'spendwise.local');
        $this->ttl = filter_var($config['jwt_ttl_seconds'] ?? 3600, FILTER_VALIDATE_INT) ?: 3600;

        if (strlen($this->secret) < 64 || str_contains($this->secret, 'replace-with')) {
            throw new RuntimeException('Configure a randomly generated JWT secret of at least 32 bytes.');
        }
        if ($this->ttl < 300 || $this->ttl > 86400 || $this->issuer === '') {
            throw new RuntimeException('JWT expiration or issuer configuration is invalid.');
        }
    }

    /** @return array{token: string, expires_in: int} */
    public function issue(array $user): array
    {
        $now = time();
        $token = JWT::encode([
            'iss' => $this->issuer,
            'aud' => 'spendwise-api',
            'sub' => (string) $user['id'],
            'role' => $user['role'],
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + $this->ttl,
            'jti' => bin2hex(random_bytes(16)),
        ], $this->secret, 'HS256');

        return ['token' => $token, 'expires_in' => $this->ttl];
    }

    /** @return array{id: int, role: string} */
    public function verify(string $token): array
    {
        try {
            $claims = JWT::decode($token, new Key($this->secret, 'HS256'));
        } catch (Throwable) {
            throw new ApiException(401, 'The authentication token is invalid or expired.', 'invalid_token');
        }

        $id = filter_var($claims->sub ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $role = $claims->role ?? null;
        if (($claims->iss ?? null) !== $this->issuer
            || ($claims->aud ?? null) !== 'spendwise-api'
            || $id === false
            || !in_array($role, ['admin', 'user'], true)) {
            throw new ApiException(401, 'The authentication token is invalid or expired.', 'invalid_token');
        }

        return ['id' => $id, 'role' => $role];
    }
}
