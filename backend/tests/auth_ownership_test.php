<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../dao/UserDAO.php';
require_once __DIR__ . '/../dao/UserSettingsDAO.php';
require_once __DIR__ . '/../dao/CategoryDAO.php';
require_once __DIR__ . '/../dao/TransactionDAO.php';
require_once __DIR__ . '/../dao/BudgetDAO.php';
require_once __DIR__ . '/../services/Logger.php';
require_once __DIR__ . '/../services/ApiException.php';
require_once __DIR__ . '/../services/EntityService.php';
require_once __DIR__ . '/../services/UserService.php';
require_once __DIR__ . '/../services/UserSettingsService.php';
require_once __DIR__ . '/../services/CategoryService.php';
require_once __DIR__ . '/../services/TransactionService.php';
require_once __DIR__ . '/../services/BudgetService.php';
require_once __DIR__ . '/../services/DashboardService.php';
require_once __DIR__ . '/../services/JwtService.php';
require_once __DIR__ . '/../services/AuthService.php';

$testLogDirectory = sys_get_temp_dir() . '/spendwise-auth-test-' . bin2hex(random_bytes(6));
Logger::setDirectoryOverride($testLogDirectory);

function check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function expectStatus(callable $operation, int $status, string $message): void
{
    try { $operation(); }
    catch (ApiException $error) {
        check($error->status === $status, $message . " (received {$error->status})");
        return;
    }
    throw new RuntimeException($message . ' (no exception)');
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, full_name TEXT NOT NULL, email TEXT NOT NULL UNIQUE, password_hash TEXT NOT NULL, role TEXT NOT NULL DEFAULT 'user' CHECK(role IN ('admin','user')), created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec('CREATE TABLE user_settings (user_id INTEGER PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE, preferred_currency TEXT NOT NULL, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$pdo->exec("CREATE TABLE categories (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, name TEXT NOT NULL, type TEXT NOT NULL CHECK(type IN ('income','expense')), UNIQUE(user_id,name,type))");
$pdo->exec("CREATE TABLE transactions (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, category_id INTEGER NOT NULL REFERENCES categories(id) ON DELETE CASCADE, amount NUMERIC NOT NULL, type TEXT NOT NULL, description TEXT NOT NULL, transaction_date TEXT NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE budgets (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, category_id INTEGER NOT NULL REFERENCES categories(id) ON DELETE CASCADE, amount_limit NUMERIC NOT NULL, month TEXT NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, UNIQUE(user_id,category_id,month))");

$secret = bin2hex(random_bytes(32));
$jwt = new JwtService(['jwt_secret' => $secret, 'jwt_ttl_seconds' => 3600, 'jwt_issuer' => 'test.spendwise']);
$userDao = new UserDAO($pdo);
$userService = new UserService($userDao, $pdo);
$auth = new AuthService($pdo, $userDao, $userService, new UserSettingsDAO($pdo), $jwt);

$first = $auth->register(['full_name' => 'User One', 'email' => 'one@example.test', 'password' => 'test-password-one', 'password_confirmation' => 'test-password-one']);
$second = $auth->register(['full_name' => 'User Two', 'email' => 'two@example.test', 'password' => 'test-password-two', 'password_confirmation' => 'test-password-two']);
check($first['role'] === 'user' && $second['role'] === 'user', 'Registration must create regular users.');
check(!array_key_exists('password_hash', $first), 'Registration must not return password hashes.');
check(password_verify('test-password-one', $userDao->findById((int) $first['id'])['password_hash']), 'Registration must store a password hash.');
expectStatus(fn() => $auth->register(['full_name' => 'Duplicate', 'email' => 'one@example.test', 'password' => 'test-password-one', 'password_confirmation' => 'test-password-one']), 409, 'Duplicate registration must conflict.');

$login = $auth->login(['email' => 'one@example.test', 'password' => 'test-password-one']);
check($jwt->verify($login['token']) === ['id' => (int) $first['id'], 'role' => 'user'], 'A successful login must return a verified token.');
expectStatus(fn() => $auth->login(['email' => 'one@example.test', 'password' => 'wrong-password']), 401, 'Invalid credentials must return 401.');
$segments = explode('.', $login['token']);
$segments[2][0] = $segments[2][0] === 'A' ? 'B' : 'A';
expectStatus(fn() => $jwt->verify(implode('.', $segments)), 401, 'A tampered JWT must be rejected.');
$expired = Firebase\JWT\JWT::encode(['iss' => 'test.spendwise', 'aud' => 'spendwise-api', 'sub' => (string) $first['id'], 'role' => 'user', 'iat' => time() - 20, 'nbf' => time() - 20, 'exp' => time() - 1], $secret, 'HS256');
expectStatus(fn() => $jwt->verify($expired), 401, 'An expired JWT must be rejected.');

$categories = new CategoryService(new CategoryDAO($pdo), $pdo);
$transactions = new TransactionService(new TransactionDAO($pdo), $pdo);
$budgets = new BudgetService(new BudgetDAO($pdo), $pdo);
$settings = new UserSettingsService(new UserSettingsDAO($pdo), $pdo);
$firstCategory = $categories->createForUser(['name' => 'Food', 'type' => 'expense'], (int) $first['id']);
$secondCategory = $categories->createForUser(['name' => 'Travel', 'type' => 'expense'], (int) $second['id']);
expectStatus(fn() => $categories->update((int) $firstCategory['id'], ['user_id' => (int) $second['id'], 'name' => 'Moved category']), 400, 'Category ownership must not change after creation.');
$firstTransaction = $transactions->createForUser(['category_id' => $firstCategory['id'], 'amount' => 25, 'type' => 'expense', 'description' => 'Lunch', 'transaction_date' => '2026-12-01'], (int) $first['id']);
$secondTransaction = $transactions->createForUser(['category_id' => $secondCategory['id'], 'amount' => 40, 'type' => 'expense', 'description' => 'Ticket', 'transaction_date' => '2026-12-02'], (int) $second['id']);
$budget = $budgets->createForUser(['category_id' => $firstCategory['id'], 'amount_limit' => 300, 'month' => '2026-12-01'], (int) $first['id']);
check(count($transactions->allForUser((int) $first['id'])) === 1, 'Collection reads must be owner-scoped.');
expectStatus(fn() => $transactions->getForUser((int) $secondTransaction['id'], (int) $first['id']), 404, 'A user must not read another user transaction.');
expectStatus(fn() => $transactions->createForUser(['user_id' => (int) $second['id'], 'category_id' => $firstCategory['id'], 'amount' => 4, 'type' => 'expense', 'description' => 'Wrong owner', 'transaction_date' => '2026-12-03'], (int) $first['id']), 403, 'A body user ID must not override the authenticated user.');
expectStatus(fn() => $transactions->createForUser(['category_id' => $secondCategory['id'], 'amount' => 4, 'type' => 'expense', 'description' => 'Wrong category', 'transaction_date' => '2026-12-03'], (int) $first['id']), 400, 'A transaction category must belong to its owner.');
check(count($categories->allForUser((int) $first['id'])) === 1, 'Category lists must be owner-scoped.');
check($budgets->getForUser((int) $budget['id'], (int) $first['id'])['id'] === $budget['id'], 'Budget owner access must work.');
check(count($settings->allForUser((int) $first['id'])) === 1, 'Settings list must be owner-scoped.');
$settings->updateForUser((int) $first['id'], ['preferred_currency' => 'EUR'], (int) $first['id']);
check($settings->getForUser((int) $first['id'], (int) $first['id'])['preferred_currency'] === 'EUR', 'A user must be able to update their own settings.');
expectStatus(fn() => $settings->getForUser((int) $first['id'], (int) $second['id']), 404, 'A user must not read another user settings.');

$userService->changeRole((int) $second['id'], 'admin');
check($userService->get((int) $second['id'])['role'] === 'admin', 'The application must distinguish admins.');
check(count(array_filter($userService->all(), static fn(array $user): bool => array_key_exists('password_hash', $user))) === 0, 'The admin user list must never expose password hashes.');
expectStatus(fn() => $userService->update((int) $first['id'], ['role' => 'admin']), 400, 'Generic user updates must not permit role changes.');
check((int) $firstTransaction['user_id'] === (int) $first['id'], 'Created transactions must be associated with their authenticated owner.');

$dashboard = new DashboardService($userService, $categories, $transactions, $budgets);
$firstOverview = $dashboard->overview(['id' => (int) $first['id'], 'role' => 'user']);
check($firstOverview['user']['id'] === (int) $first['id'], 'A regular user dashboard must identify its own account.');
check(count($firstOverview['transactions']) === 1 && $firstOverview['transactions'][0]['id'] === $firstTransaction['id'], 'A regular user dashboard must contain only its own transactions.');
check(count($firstOverview['categories']) === 1 && count($firstOverview['budgets']) === 1, 'A regular user dashboard must contain only its own categories and budgets.');
expectStatus(fn() => $dashboard->overview(['id' => (int) $first['id'], 'role' => 'user'], (int) $second['id']), 403, 'A regular user must not select another user dashboard.');
$adminOverview = $dashboard->overview(['id' => (int) $second['id'], 'role' => 'admin']);
check($adminOverview['user']['id'] === (int) $second['id'], 'An administrator default dashboard must show their own account.');
$selectedOverview = $dashboard->overview(['id' => (int) $second['id'], 'role' => 'admin'], (int) $first['id']);
check($selectedOverview['user']['id'] === (int) $first['id'] && count($selectedOverview['transactions']) === 1 && $selectedOverview['transactions'][0]['id'] === $firstTransaction['id'], 'An administrator may select another user isolated overview.');
expectStatus(fn() => $dashboard->overview(['id' => (int) $second['id'], 'role' => 'admin'], 999999), 404, 'Selecting a nonexistent user must return 404.');
check(!array_key_exists('password_hash', $selectedOverview['user']), 'Dashboard user details must not contain password hashes.');

foreach (glob($testLogDirectory . '/*') ?: [] as $logFile) unlink($logFile);
if (is_dir($testLogDirectory)) rmdir($testLogDirectory);
Logger::setDirectoryOverride(null);

echo "PASS: registration, password hashing, duplicate handling, login, JWT validity/expiry, default roles, role display, and owner-scoped settings/categories/transactions/budgets.\n";
