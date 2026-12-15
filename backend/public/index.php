<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../services/Logger.php';
require_once __DIR__ . '/../dao/UserDAO.php';
require_once __DIR__ . '/../dao/UserSettingsDAO.php';
require_once __DIR__ . '/../dao/CategoryDAO.php';
require_once __DIR__ . '/../dao/TransactionDAO.php';
require_once __DIR__ . '/../dao/BudgetDAO.php';
foreach (['ApiException', 'EntityService', 'UserService', 'UserSettingsService', 'CategoryService', 'TransactionService', 'BudgetService', 'DashboardService', 'JwtService', 'AuthService', 'ExchangeRateService', 'ServiceFactory'] as $file) {
    require_once __DIR__ . '/../services/' . $file . '.php';
}
foreach (['RequestLogMiddleware', 'AuthMiddleware', 'RoleMiddleware', 'ErrorHandlingMiddleware'] as $file) {
    require_once __DIR__ . '/../middleware/' . $file . '.php';
}

$errorHandler = new ErrorHandlingMiddleware();
Flight::set('flight.debug', false);
Flight::set('flight.log_errors', false);
Flight::map('error', [$errorHandler, 'handle']);
Flight::map('notFound', [$errorHandler, 'notFound']);
Flight::map('methodNotFound', [$errorHandler, 'methodNotFound']);

function apiBody(): array
{
    $raw = Flight::request()->getBody();
    try {
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new ApiException(400, 'Request body must be valid JSON.', 'malformed_json');
    }
    if (!is_array($data) || array_is_list($data)) throw new ApiException(400, 'Request body must be a JSON object.');
    return $data;
}

function apiId(string $raw): int
{
    $id = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) throw new ApiException(400, 'ID must be a positive integer.');
    return $id;
}

function apiRun(callable $operation): void
{
    try {
        $operation();
    } catch (Throwable $error) {
        Flight::error($error);
    }
}

require __DIR__ . '/../routes/api.php';
try {
    Flight::start();
} catch (Throwable $error) {
    // Flight middleware runs before the route callback. Catch those failures
    // inside dispatch so the centralized handler's JSON body/status is sent.
    $errorHandler->handle($error);
    Flight::stop();
}
