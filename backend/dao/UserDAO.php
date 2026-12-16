<?php
declare(strict_types=1);
require_once __DIR__ . '/BaseDAO.php';

final class UserDAO extends BaseDAO
{
    public function __construct(PDO $pdo)
    {
        parent::__construct($pdo, 'users', ['full_name', 'email', 'password_hash']);
    }

    public function findByEmail(string $email): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $statement->execute(['email' => $email]);
        $row = $statement->fetch();
        return $row === false ? null : $row;
    }

    public function setRole(int $id, string $role): bool
    {
        if (!in_array($role, ['admin', 'user'], true)) {
            throw new InvalidArgumentException('Unsupported user role.');
        }
        $statement = $this->pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
        $statement->execute(['role' => $role, 'id' => $id]);
        return $statement->rowCount() > 0 || $this->findById($id) !== null;
    }
}
