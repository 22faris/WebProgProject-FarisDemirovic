<?php
declare(strict_types=1);

final class DashboardService
{
    public function __construct(
        private UserService $users,
        private CategoryService $categories,
        private TransactionService $transactions,
        private BudgetService $budgets
    ) {}

    /**
     * Return a financial overview for the authenticated account, or for another
     * account when the authenticated administrator explicitly selects it.
     *
     * @param array{id:int, role:string} $identity Identity populated by AuthMiddleware.
     * @return array{user:array{id:int,full_name:string},categories:array,transactions:array,budgets:array}
     */
    public function overview(array $identity, ?int $requestedUserId = null): array
    {
        $actorId = filter_var($identity['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $actorRole = $identity['role'] ?? null;
        if ($actorId === false || !in_array($actorRole, ['admin', 'user'], true)) {
            throw new ApiException(401, 'Authentication is required.', 'missing_token');
        }

        $targetId = $requestedUserId ?? $actorId;
        if ($actorRole !== 'admin' && $targetId !== $actorId) {
            throw new ApiException(403, 'You cannot view another user’s financial overview.', 'forbidden');
        }

        $user = $this->users->get($targetId);
        return [
            'user' => ['id' => (int) $user['id'], 'full_name' => (string) $user['full_name']],
            'categories' => $this->categories->allForUser($targetId),
            'transactions' => $this->transactions->allForUser($targetId),
            'budgets' => $this->budgets->allForUser($targetId),
        ];
    }
}
