<?php
declare(strict_types=1);

use flight\Engine;

final class RequestLogMiddleware
{
    public function __construct(private Engine $app) {}

    public function before(array $params): void
    {
        $this->app->set('spendwise.request_started_at', microtime(true));
    }

    public function after(array $params): void
    {
        self::finish($this->app->response()->status());
    }

    public static function finish(?int $status = null): void
    {
        if (Flight::get('spendwise.request_logged') === true) return;

        $request = Flight::request();
        $identity = Flight::get('auth.user');
        $path = parse_url($request->url, PHP_URL_PATH) ?: '/';
        $startedAt = Flight::has('spendwise.request_started_at')
            ? (float) Flight::get('spendwise.request_started_at')
            : microtime(true);
        Logger::info('request', [
            'method' => $request->method,
            'route' => $path,
            'status' => $status ?? Flight::response()->status(),
            'user_id' => is_array($identity) ? $identity['id'] : null,
            'role' => is_array($identity) ? $identity['role'] : null,
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
        ]);
        Flight::set('spendwise.request_logged', true);
    }
}
