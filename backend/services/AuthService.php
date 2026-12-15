<?php
declare(strict_types=1);

final class AuthService
{
    public function __construct(
        private PDO $pdo,
        private UserDAO $users,
        private UserService $userService,
        private UserSettingsDAO $settings,
        private JwtService $jwt
    ) {}

    public static function fromConfiguration(PDO $pdo, array $config): self
    {
        $users = new UserDAO($pdo);
        return new self($pdo, $users, new UserService($users, $pdo), new UserSettingsDAO($pdo), new JwtService($config));
    }

    public function register(array $input): array
    {
        $allowed = ['full_name', 'email', 'password', 'password_confirmation'];
        foreach ($input as $field => $_) {
            if (!in_array($field, $allowed, true)) throw new ApiException(400, 'Unsupported registration field.');
        }
        foreach ($allowed as $field) {
            if (!isset($input[$field]) || !is_string($input[$field])) throw new ApiException(400, "{$field} is required.");
        }

        $fullName = trim($input['full_name']);
        $email = strtolower(trim($input['email']));
        if ($fullName === '' || mb_strlen($fullName) > 100) throw new ApiException(400, 'full_name must be 1 to 100 characters.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) throw new ApiException(400, 'Enter a valid email address.');
        if (strlen($input['password']) < 8 || strlen($input['password']) > 255) throw new ApiException(400, 'password must be 8 to 255 characters.');
        if (!hash_equals($input['password'], $input['password_confirmation'])) throw new ApiException(400, 'Password confirmation does not match.');
        if ($this->users->findByEmail($email) !== null) throw new ApiException(409, 'An account with this email cannot be registered.', 'email_conflict');

        $this->pdo->beginTransaction();
        try {
            $user = $this->userService->create([
                'full_name' => $fullName,
                'email' => $email,
                'password' => $input['password'],
            ]);
            $this->settings->create(['user_id' => (int) $user['id'], 'preferred_currency' => 'BAM']);
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            if ($error instanceof PDOException && (string) $error->getCode() === '23000') {
                throw new ApiException(409, 'An account with this email cannot be registered.', 'email_conflict');
            }
            throw $error;
        }

        Logger::info('registration_succeeded', ['user_id' => (int) $user['id']]);
        return $user;
    }

    public function login(array $input): array
    {
        $email = isset($input['email']) && is_string($input['email']) ? strtolower(trim($input['email'])) : '';
        $password = $input['password'] ?? null;
        $user = $email !== '' ? $this->users->findByEmail($email) : null;
        if (!is_string($password) || $user === null || !password_verify($password, (string) $user['password_hash'])) {
            Logger::error('login_failed');
            throw new ApiException(401, 'Invalid email or password.', 'invalid_credentials');
        }

        $safeUser = $this->userService->get((int) $user['id']);
        $issued = $this->jwt->issue($safeUser);
        Logger::info('login_succeeded', ['user_id' => (int) $safeUser['id'], 'role' => $safeUser['role']]);
        return ['user' => $safeUser, ...$issued];
    }

    public function jwt(): JwtService { return $this->jwt; }
}
