<?php
declare(strict_types=1);

function authenticatedUser(): array
{
    $user = Flight::get('auth.user');
    if (!is_array($user)) throw new ApiException(401, 'Authentication is required.', 'missing_token');
    return $user;
}

function entityService(string $resource): EntityService
{
    return ServiceFactory::forResource($resource);
}

function readEntityCollection(string $resource): array
{
    $user = authenticatedUser();
    $service = entityService($resource);
    return $user['role'] === 'admin' ? $service->all() : $service->allForUser((int) $user['id']);
}

function readEntity(string $resource, string $rawId): array
{
    $user = authenticatedUser();
    $id = apiId($rawId);
    $service = entityService($resource);
    return $user['role'] === 'admin' ? $service->get($id) : $service->getForUser($id, (int) $user['id']);
}

function createEntity(string $resource, array $data): array
{
    $user = authenticatedUser();
    $service = entityService($resource);
    $created = $user['role'] === 'admin' ? $service->create($data) : $service->createForUser($data, (int) $user['id']);
    Logger::info('entity_created', ['resource' => $resource, 'resource_id' => $created['id'] ?? $created['user_id'], 'user_id' => $user['id'], 'role' => $user['role']]);
    return $created;
}

function updateEntity(string $resource, string $rawId, array $data): array
{
    $user = authenticatedUser();
    $id = apiId($rawId);
    $service = entityService($resource);
    $updated = $user['role'] === 'admin' ? $service->update($id, $data) : $service->updateForUser($id, $data, (int) $user['id']);
    Logger::info('entity_updated', ['resource' => $resource, 'resource_id' => $id, 'user_id' => $user['id'], 'role' => $user['role']]);
    return $updated;
}

function deleteEntity(string $resource, string $rawId): void
{
    $user = authenticatedUser();
    $id = apiId($rawId);
    if ($resource === 'users' && $id === (int) $user['id']) {
        throw new ApiException(400, 'You cannot delete the account currently in use.', 'self_delete_not_allowed');
    }
    $service = entityService($resource);
    if ($user['role'] === 'admin') $service->delete($id);
    else $service->deleteForUser($id, (int) $user['id']);
    Logger::info('entity_deleted', ['resource' => $resource, 'resource_id' => $id, 'user_id' => $user['id'], 'role' => $user['role']]);
}

function registerEntityRoutes(string $resource): void
{
    $base = '/' . $resource;
    Flight::route('GET ' . $base, function () use ($resource): void {
        apiRun(fn() => Flight::json(['data' => readEntityCollection($resource)]));
    });
    Flight::route('GET ' . $base . '/@id', function (string $id) use ($resource): void {
        apiRun(fn() => Flight::json(['data' => readEntity($resource, $id)]));
    });
    Flight::route('POST ' . $base, function () use ($resource): void {
        apiRun(function () use ($resource): void {
            $created = createEntity($resource, apiBody());
            $id = $created['id'] ?? $created['user_id'];
            Flight::response()->header('Location', rtrim(Flight::request()->url, '/') . '/' . $id);
            Flight::json(['data' => $created], 201);
        });
    });
    foreach (['PUT', 'PATCH'] as $method) {
        Flight::route($method . ' ' . $base . '/@id', function (string $id) use ($resource): void {
            apiRun(fn() => Flight::json(['data' => updateEntity($resource, $id, apiBody())]));
        });
    }
    Flight::route('DELETE ' . $base . '/@id', function (string $id) use ($resource): void {
        apiRun(function () use ($resource, $id): void {
            deleteEntity($resource, $id);
            Flight::json(['message' => 'Record deleted.']);
        });
    });
}

Flight::group('/api', function (): void {
    Flight::route('POST /auth/register', function (): void {
        apiRun(function (): void {
            $auth = AuthService::fromConfiguration(spendwisePdo(), spendwiseConfig());
            Flight::json(['data' => $auth->register(apiBody())], 201);
        });
    });

    Flight::route('POST /auth/login', function (): void {
        apiRun(function (): void {
            $body = apiBody();
            $auth = AuthService::fromConfiguration(spendwisePdo(), spendwiseConfig());
            Flight::json(['data' => $auth->login($body)]);
        });
    });

    Flight::group('', function (): void {
        Flight::route('GET /auth/me', function (): void {
            apiRun(fn() => Flight::json(['data' => entityService('users')->get((int) authenticatedUser()['id'])]));
        });
        Flight::route('PATCH /auth/me', function (): void {
            apiRun(function (): void {
                $user = authenticatedUser();
                $profile = entityService('users')->update((int) $user['id'], apiBody());
                Logger::info('profile_updated', ['user_id' => $user['id'], 'role' => $user['role']]);
                Flight::json(['data' => $profile]);
            });
        });
        Flight::route('POST /auth/logout', function (): void {
            apiRun(function (): void {
                Logger::info('logout_succeeded', ['user_id' => (int) authenticatedUser()['id']]);
                Flight::json(['message' => 'Logged out. Discard the access token.']);
            });
        });

        Flight::route('GET /dashboard/overview', function (): void {
            apiRun(function (): void {
                $query = Flight::request()->query;
                $requestedUserId = null;
                if (isset($query['user_id'])) {
                    $requestedUserId = filter_var($query['user_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if ($requestedUserId === false) throw new ApiException(400, 'user_id must be a positive integer.');
                }
                $overview = ServiceFactory::dashboard()->overview(authenticatedUser(), $requestedUserId);
                Flight::json(['data' => $overview]);
            });
        });

        Flight::group('', function (): void {
            Flight::route('PATCH /users/@id/role', function (string $id): void {
                apiRun(function () use ($id): void {
                    $body = apiBody();
                    if (array_keys($body) !== ['role'] || !is_string($body['role'])) throw new ApiException(400, 'Only a role field is accepted.');
                    $service = entityService('users');
                    if (!$service instanceof UserService) throw new RuntimeException('User service is unavailable.');
                    Flight::json(['data' => $service->changeRole(apiId($id), $body['role'])]);
                });
            });
            registerEntityRoutes('users');
        }, [new RoleMiddleware(['admin'])]);

        foreach (['user-settings', 'categories', 'transactions', 'budgets'] as $resource) {
            registerEntityRoutes($resource);
        }

        Flight::route('GET /exchange/convert', function (): void {
            apiRun(function (): void {
                $query = Flight::request()->query;
                foreach (['from', 'to', 'amount'] as $required) {
                    if (!isset($query[$required])) throw new ApiException(400, "Missing required query parameter: {$required}.");
                }
                if (!is_numeric($query['amount'])) throw new ApiException(400, 'amount must be a number.');
                Logger::info('external_api_call', ['provider' => 'frankfurter', 'operation' => 'exchange_rates']);
                try {
                    $result = (new ExchangeRateService())->convert((string) $query['from'], (string) $query['to'], (float) $query['amount']);
                } catch (Throwable $error) {
                    Logger::error('external_api_failure', ['provider' => 'frankfurter', 'exception' => get_class($error)]);
                    throw $error;
                }
                Flight::json(['data' => $result]);
            });
        });
    }, [AuthMiddleware::class]);
}, [RequestLogMiddleware::class]);
