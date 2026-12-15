<?php
declare(strict_types=1);

final class Logger
{
    private static ?string $directoryOverride = null;

    public static function setDirectoryOverride(?string $directory): void
    {
        self::$directoryOverride = $directory;
    }

    public static function info(string $event, array $context = []): void
    {
        self::write('info', $event, $context);
    }

    public static function error(string $event, array $context = []): void
    {
        self::write('error', $event, $context);
    }

    private static function write(string $level, string $event, array $context): void
    {
        $directory = self::$directoryOverride ?? (__DIR__ . '/../logs');
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            error_log('SpendWise logger could not create its log directory.');
            return;
        }

        $entry = [
            'timestamp' => gmdate('c'),
            'level' => $level,
            'event' => $event,
            'context' => self::sanitize($context),
        ];
        $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($line === false || @file_put_contents($directory . '/' . $level . '.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX) === false) {
            error_log('SpendWise logger could not write a log entry.');
        }
    }

    private static function sanitize(array $context): array
    {
        $safe = [];
        foreach ($context as $key => $value) {
            if (preg_match('/password|hash|token|authorization|secret|body|credential/i', (string) $key)) {
                continue;
            }
            if (is_scalar($value) || $value === null) {
                $safe[$key] = $value;
            }
        }
        return $safe;
    }
}
