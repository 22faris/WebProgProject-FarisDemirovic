<?php
declare(strict_types=1);

final class ErrorHandlingMiddleware
{
    public function handle(Throwable $error): void
    {
        $status = 500;
        $code = 'server_error';
        $message = 'An unexpected server error occurred.';

        if ($error instanceof ApiException) {
            $status = $error->status;
            $code = $error->errorCode;
            $message = $error->getMessage();
        } elseif ($error instanceof PDOException) {
            $sqlState = (string) $error->getCode();
            Logger::error('database_error', ['sqlstate' => $sqlState, 'exception' => get_class($error)]);
            if ($sqlState === '23000') {
                $status = 400;
                $code = 'constraint_violation';
                $message = 'The request conflicts with an existing record or database relationship.';
            }
        } else {
            Logger::error('unhandled_exception', ['exception' => get_class($error), 'code' => (string) $error->getCode()]);
        }

        if ($status >= 400) {
            Logger::error('request_rejected', ['status' => $status, 'error_code' => $code]);
        }
        Flight::json(['error' => ['code' => $code, 'message' => $message]], $status);
        RequestLogMiddleware::finish($status);
    }

    public function notFound(): void
    {
        $this->handle(new ApiException(404, 'API route not found.', 'not_found'));
    }

    public function methodNotFound(mixed $route = null): void
    {
        $this->handle(new ApiException(405, 'HTTP method is not supported for this route.', 'method_not_allowed'));
    }
}
