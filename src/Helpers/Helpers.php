<?php

namespace App\Helpers;

use DateTime;
use Swoole\Coroutine;
use Swoole\Http\Request;
use Throwable;

class Helper
{
    public static function timestampToDate(?int $timestamp): ?string
    {
        try {
            if (!is_null($timestamp)) {
                $dateTime = new DateTime();
                $dateTime->setTimestamp($timestamp);
                return $dateTime->format('Y-m-d H:i:s');
            }
            return null;
        } catch (Throwable $exception) {
            echo "Error in converting timestamp to date time : {$exception->getMessage()} \n";
            return null;
        }
    }

    public static function safeCallback(callable $callback): void
    {
        try {
            call_user_func($callback);
        } catch (Throwable $exception) {
            echo "Error in running safe callback : {$exception->getMessage()} \n";
        }
    }

    /**
     * Get file mime type base on file path
     * @param string $filePath
     * @return string|null
     */
    public static function getMimeType(string $filePath): ?string
    {
        $extension = pathinfo($filePath, PATHINFO_EXTENSION);
        $mimeTypes = [
            'html' => 'text/html',
            'css' => 'text/css',
            'js' => 'application/javascript',
            'json' => 'application/json',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
            'txt' => 'text/plain',
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            'ttf' => 'font/ttf',
        ];
        return array_key_exists($extension, $mimeTypes) ? $mimeTypes[$extension] : 'application/octet-stream';
    }

    /**
     * Run a callback function in coroutine if is in the context
     */
    public static function safeCoroutine(callable $function): void
    {
        if (Coroutine::exists(Coroutine::getCid())) {
            Coroutine::create(function () use ($function) {
                call_user_func($function);
            });
        } else call_user_func($function);
    }

    /**
     * Add app environment variable if already do not exists
     *
     * @param string $env Environment unique key
     * @param string|null $value Environment value
     */
    public static function putEnv(string $env, string|null $value = ''): void
    {
        if (getenv($env) === false) {
            if (is_numeric($value)) {
                $value = "$value";
            } else if (is_bool($value)) {
                if ($value === true) {
                    $value = 'true';
                } else
                    $value = 'false';
            } else if (is_array($value)){
                $value = json_encode($value);
            }
            putenv("$env=$value");
        }
    }

    public static function getEnv(string $name, mixed $default = null): mixed
    {
        $value = getenv($name);
        if (!empty($value)) {
            if (is_string($value)) {
                if ($value === 'true')
                    return true;
                else if ($value === 'false')
                    return false;
                else if (is_numeric($value))
                    return intval($value);
                else return $value;
            }
            return $value;
        }
        return $default ?: false;
    }

    public static function getRequestInput(Request $request,string $name ,?string $method = null):string|int|null|false
    {
        $method = strtolower($method);
        if ($method === 'post'){
            $inputs = $request->post ?: [];
        } else if ($method === 'get'){
            $inputs = $request->get ?: [];
        } else {
            $getInputs = $request->get ?: [];
            $postInputs = $request->post ?: [];
            $inputs = array_merge($getInputs, $postInputs);
        }

        if (!is_array($inputs)) {
            return false;
        }
        if (array_key_exists($name, $inputs)) {
            return $inputs[$name];
        }
        return false;
    }

    public static function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB', 'EB', 'ZB', 'YB'];

        if ($bytes < 1) {
            return '0 B';
        }

        $exponent = (int) floor(log($bytes, 1024));
        $exponent = min($exponent, count($units) - 1);

        $size = $bytes / (1024 ** $exponent);

        return round($size, $precision) . ' ' . $units[$exponent];
    }

    public static function formatPrometheusMetrics(array $metrics): string
    {
        $output = [];

        foreach ($metrics as $name => $value) {
            $output[] = "{$name} {$value}";
        }

        return implode("\n", $output) . "\n";
    }


}