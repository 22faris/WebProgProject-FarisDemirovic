<?php
declare(strict_types=1);

final class RoleMiddleware
{
    /** @param list<string> $allowedRoles */
    public function __construct(private array $allowedRoles) {}

    public function before(array $params): void
    {
        $identity = Flight::get('auth.user');
        if (!is_array($identity) || !in_array($identity['role'] ?? null, $this->allowedRoles, true)) {
            Logger::error('authorization_rejected', [
                'user_id' => is_array($identity) ? $identity['id'] : null,
                'role' => is_array($identity) ? $identity['role'] : null,
            ]);
            throw new ApiException(403, 'You do not have permission to perform this action.', 'forbidden');
        }
    }
}
