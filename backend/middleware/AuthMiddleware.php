<?php
declare(strict_types=1);

use flight\Engine;

final class AuthMiddleware
{
    public function __construct(private Engine $app) {}

    public function before(array $params): void
    {
        $authorization = $this->app->request()->getHeader('Authorization');
        if (!preg_match('/^Bearer\s+([A-Za-z0-9._~-]+)$/i', trim($authorization), $matches)) {
            throw new ApiException(401, 'Authentication is required.', 'missing_token');
        }

        $claims = (new JwtService(spendwiseConfig()))->verify($matches[1]);
        try {
            $current = ServiceFactory::forResource('users')->get($claims['id']);
        } catch (ApiException $error) {
            if ($error->status === 404) throw new ApiException(401, 'The authentication token is invalid or expired.', 'invalid_token');
            throw $error;
        }

        if (($current['role'] ?? null) !== $claims['role']) {
            throw new ApiException(401, 'The authentication token is no longer valid.', 'invalid_token');
        }

        $this->app->set('auth.user', [
            'id' => (int) $current['id'],
            'role' => (string) $current['role'],
            'full_name' => (string) $current['full_name'],
            'email' => (string) $current['email'],
        ]);
    }
}
