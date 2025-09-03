<?php

namespace App\Services\Helpers;

use App\Services\Logger\Logger;
use App\Services\Logger\LogLevel;
use Swoole\Coroutine;
use Throwable;

class Utils
{
    /** Rand string chars */
    public const RAND_CHARS = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /**
     * Check the $value is same as the $hex value in hexadecimal format or not
     */
    public static function hexCompare(string|int|null $value, string $hex): bool
    {
        if (empty($value))
            return false;
        try {
            $valueInHex = bin2hex($value);
            if (!$valueInHex)
                return false;
            $valueInHex = intval($valueInHex);
            return $valueInHex === hexdec($hex);
        } catch (Throwable $exception) {
            echo "Check hex error : {$exception->getMessage()} \n";
            return false;
        }
    }

    /**
     * Calculate or for some binary integer
     */
    public static function or(...$numbers): int
    {
        $result = 0;
        foreach ($numbers as $number) {
            $result |= $number; // Directly apply the bitwise OR
        }
        return $result;
    }

    /**
     * Calculate AND for some binary integers (log levels).
     */
    public static function and(...$numbers): int
    {
        $result = array_shift($numbers);
        foreach ($numbers as $number) {
            $result &= $number;
        }
        return $result;
    }

    public static function printf(string $template, array $data): string
    {
        foreach ($data as $key => $value) {
            $template = str_replace("%$key", $value, $template);
        }
        return $template;
    }

    /**
     * Convert a bytes integer value to human-readable size
     */
    public static function formatBytes(int|float $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB', 'EB', 'ZB', 'YB'];

        if ($bytes < 1) {
            return '0 B';
        }

        $exponent = (int)floor(log($bytes, 1024));
        $exponent = min($exponent, count($units) - 1);

        $size = $bytes / (1024 ** $exponent);

        return round($size, $precision) . ' ' . $units[$exponent];
    }

    /**
     * The method run a callable operation without any thrown exception
     */
    public static function safeCode(callable $callback): mixed
    {
        try {
            return call_user_func($callback);
        } catch (Throwable $exception) {
            Logger::echo(
                "Failed executing callback in safe code runner : {$exception}",
                LogLevel::WARNING);
            return false;
        }
    }

    /**
     * Check the code is running on swoole coroutine context or not
     */
    public static function isCoroutine(): bool
    {
        return Coroutine::exists(Coroutine::getCid());
    }

    /** Generate file path dynamically base on base app path directory */
    public static function path(?string $path = null): string
    {
        if (str_starts_with($path, '/')) {
            $path = trim(ltrim($path, '/'));
        }
        $basePath = BASE_DIR;
        return $path ? "{$basePath}/{$path}" : $basePath;
    }

    /** Get file content base on app base path directory */
    public static function getFileContent(string $path): string|false
    {
        try {
            $fullPath = static::path($path);
            if (file_exists($fullPath)) {
                return file_get_contents($fullPath);
            }
            return false;
        } catch (Throwable $exception) {
            Logger::echo("Error in get file content : {$exception->getMessage()}");
            return false;
        }
    }

    /** Safe convert json string to array */
    public static function safeJsonDecode(?string $json): array|false
    {
        try {
            if (empty($json)) {
                return [];
            }
            return json_decode($json, true);
        } catch (Throwable) {
            return false;
        }
    }

    /** Generate safe random integer high performance  */
    public static function randomInt(int $min, int $max): int
    {
        try {
            return random_int($min, $max);
        } catch (Throwable) {
            return rand($min, $max);
        }
    }

    /** Generate safe random string  */
    public static function randomString($length = 16): string
    {
        $charactersLength = strlen(self::RAND_CHARS);
        $randomString = '';
        for ($i = 0; $i < $length; $i++) {
            $randomIndex = self::randomInt(0, $charactersLength - 1);
            $randomString .= self::RAND_CHARS[$randomIndex];
        }

        return $randomString;
    }

    /** Generate safe random bytes  */
    public static function randomBytes(int $length): string
    {
        try {
            return random_bytes($length);
        } catch (Throwable) {
            return self::randomString($length);
        }
    }

    /** Generate unique micro time base uuid */
    public static function uuid(): string
    {
        $microTime = strval(microtime(true));
        $microTimeParts = explode('.', $microTime);
        $randomPart = Utils::randomInt(100000, 999999);
        return sprintf('%s-%s-%s-%s-%s',
            /** Timestamp as hexadecimal */
            dechex($microTimeParts[0]),
            /** Fractional part (microseconds) as hexadecimal */
            dechex($microTimeParts[1]),
            /** Random part as hexadecimal */
            dechex($randomPart),
            /** Process ID as hexadecimal (optional for uniqueness) */
            dechex(getmypid()),
            /** Additional random 4-byte for uniqueness (optional) */
            bin2hex(Utils::randomBytes(4))
        );
    }

    /** Converts the SHA-256 hash to Base62 */
    public static function normalizeUid(string $uuid): string
    {
        $hash = hash('sha256', $uuid);
        return Utils::base62Encode($hash);
    }

    /** Encode a hash string to base64 format */
    public static function base62Encode(string $input): string
    {
        $input = hex2bin($input);
        $encoded = '';
        $num = gmp_init(bin2hex($input), 16);
        while (gmp_cmp($num, 0) > 0) {
            $mod = gmp_mod($num, 62);
            $encoded = Utils::RAND_CHARS[gmp_intval($mod)] . $encoded;
            $num = gmp_div_q($num, 62);
        }
        return $encoded;
    }

}