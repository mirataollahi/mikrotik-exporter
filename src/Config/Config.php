<?php declare(strict_types=1);

namespace App\Config;

use App\Enums\RunningMode;
use App\Logger\Logger;
use App\Logger\LogLevel;
use ReflectionClass;
use ReflectionNamedType;
use RouterOS\Laravel\Facade;
use Throwable;
use UnitEnum;

/**
 * Application base configuration.
 *
 * Values can be overridden via environment variables (.env or server env).
 */
class Config
{
    /**
     * @var RunningMode Exporter application process name
     */
    public static RunningMode $mode = RunningMode::PRODUCTION;

    /**
     * @var string Exporter HTTP server binding ip address
     */
    public static string $server_host = '0.0.0.0';

    /**
     * @var int Exporter HTTP server binding port number
     */
    public static int $server_port = 8900;

    /**
     * @var int HTTP server worker process count
     */
    public static int $server_process_count = 1;

    /**
     * @var string Target mikrotik router host or ip address
     */
    public static string $mikrotik_host = "192.168.88.1";

    /**
     * @var int Target mikrotik router port number
     */
    public static int $mikrotik_port = 8728;

    /**
     * @var string Mikrotik router auth username
     */
    public static string $mikrotik_username = "admin";

    /**
     * @var string Mikrotik router auth password
     */
    public static string $mikrotik_password = "v3640114r@wp+81Q7F+k3QY12!tUJ4rm2";


    /** @var array Parsed .env values */
    protected static array $envFile = [];

    /** the .env file directory path  */
    protected static string $envFilePath = BASE_DIR;

    /**
     * Initialize app configs base on defined envs or default values
     *
     * @return void
     */
    public static function init(): void
    {
        try {
            // Read and import .env file if exist
            static::loadEnvFile();

            $reflection = new ReflectionClass(self::class);

            foreach ($reflection->getStaticProperties() as $propName => $_current) {
                $envKey = self::toEnvKey($propName);

                if (!self::isEnvDefined($envKey)) {
                    continue;
                }

                $envValue = self::getEnv($envKey);

                /** @var ReflectionNamedType|null $type */
                $type = $reflection->getProperty($propName)->getType();
                $typeName = $type instanceof ReflectionNamedType ? $type->getName() : null;

                switch ($typeName) {
                    case 'int':
                        self::$$propName = (int) (is_array($envValue) ? 0 : $envValue);
                        break;

                    case 'bool':
                        // getEnv already returns bool for typical boolean strings
                        self::$$propName = (bool) (is_array($envValue) ? !empty($envValue) : $envValue);
                        break;

                    case 'float':
                        self::$$propName = (float) (is_array($envValue) ? 0.0 : $envValue);
                        break;

                    case 'string':
                        self::$$propName = is_array($envValue) ? implode(',', $envValue) : (string) $envValue;
                        break;

                    case RunningMode::class:
                        $enum = self::toEnum(RunningMode::class, $envValue);
                        if ($enum !== null) {
                            self::$$propName = $enum;
                        }
                        // If mapping fails, keep default
                        break;

                    default:
                        // For untyped or other types, assign as-is
                        self::$$propName = $envValue;
                        break;
                }
            }
        } catch (Throwable $e) {
            Logger::echo(
                "Initialize config service error: {$e->getMessage()}",
                LogLevel::ERR
            );
        }
    }

    /**
     * Load .env file values into static memory
     */
    private static function loadEnvFile(): void
    {
        $envFileNames = [
            '.env.production',
            '.env' ,
            // Other .env file name can define
        ];

        $exisingEnvPath = null;
        foreach ($envFileNames as $fileName) {
            $envPath = self::$envFilePath."/$fileName";
            if (file_exists($envPath)) {
                $exisingEnvPath = $envPath;
                break;
            }
        }

        $lines = file($exisingEnvPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            if (str_starts_with(trim($line), '#')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode('=', $line, 2));
            self::$envFile[$key] = trim($value, "\"'");
        }
    }

    /**
     * Just check the env name is defined in system env variables
     *
     * @return bool result of existing the env os runtime console environment
     * @var string $name Env variable name
     */
    /**
     * Check if an env is defined in OS or .env
     */
    public static function isEnvDefined(string $name): bool
    {
        $upper = strtoupper($name);
        return getenv($upper) !== false || array_key_exists($upper, self::$envFile);
    }

    /**
     * Convert a property name to ENV_STYLE (camelCase/snake_case → SNAKE_CASE).
     * Examples:
     *  - httpHost        → HTTP_HOST
     */
    private static function toEnvKey(string $propName): string
    {
        $snake = preg_replace('/([a-z\d])([A-Z])/', '$1_$2', $propName) ?? $propName;
        $snake = preg_replace('/_{2,}/', '_', $snake) ?? $snake;
        return strtoupper($snake);
    }

    /**
     * Retrieve an environment variable with automatic type casting.
     *
     * This function extends PHP's native get env by casting the returned
     * string to an appropriate PHP type (int, float, bool, or string).
     *
     * @param string $name The environment variable name.
     * @param mixed $default Fallback value if not set.
     *
     * @return string|int|float|bool|null|array
     */
    public static function getEnv(string $name, mixed $default = null): string|int|float|bool|null|array
    {
        $upper = strtoupper($name);
        $value = getenv($upper);

        if ($value === false && array_key_exists($upper, self::$envFile)) {
            $value = self::$envFile[$upper];
        }

        if ($value === false) {
            return $default;
        }

        $trimmed = trim((string)$value);
        $lower = strtolower($trimmed);

        if (in_array($lower, ['true', 'yes', 'on'], true)) {
            return true;
        }
        if (in_array($lower, ['false', 'no', 'off'], true)) {
            return false;
        }
        if ((str_starts_with($trimmed, '[') && str_ends_with($trimmed, ']')) ||
            (str_starts_with($trimmed, '{') && str_ends_with($trimmed, '}'))) {
            $decoded = json_decode($trimmed, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }
        if (str_contains($trimmed, ',')) {
            return array_map('trim', explode(',', $trimmed));
        }
        if (is_numeric($trimmed)) {
            return str_contains($trimmed, '.') ? (float)$trimmed : (int)$trimmed;
        }

        return $trimmed;
    }

    /**
     * Map a raw env value to an enum case (supports backed and pure enums).
     *
     * - If enum is backed: tryFrom on the original and lowercased string.
     * - Otherwise: match by case name (case-insensitive).
     *
     * @template T of UnitEnum
     * @param class-string<T> $enumClass
     * @param mixed           $value
     * @return UnitEnum|null|false
     */
    private static function toEnum(string $enumClass, mixed $value): UnitEnum|null|false
    {
        if (!enum_exists($enumClass)) {
            return null;
        }

        // If already an enum instance of the same type
        if ($value instanceof $enumClass) {
            return false;
        }

        // Work with strings only
        $raw = is_scalar($value) ? (string) $value : null;
        if ($raw === null) {
            return null;
        }

        // Backed enum?
        if (method_exists($enumClass, 'tryFrom')) {
            // Try original, lower, upper
            $candidate = $enumClass::tryFrom($raw)
                ?? $enumClass::tryFrom(strtolower($raw))
                ?? $enumClass::tryFrom(strtoupper($raw));

            if ($candidate !== null) {
                return $candidate;
            }
        }

        // Fallback: match by case name (case-insensitive)
        foreach ($enumClass::cases() as $case) {
            if (strcasecmp($case->name, $raw) === 0) {
                return $case;
            }
        }

        return null;
    }


    /**
     * Config manager service internal debug log
     *
     * @param string $message Log text message
     * @param LogLevel $level Log level
     * @return void
     */
    public function log(string $message,LogLevel $level = LogLevel::INFO): void
    {
        Logger::echo($message, $level);
    }
}