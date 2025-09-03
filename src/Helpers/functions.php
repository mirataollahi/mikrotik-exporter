<?php declare(strict_types=1);


use App\Core\Application;
use App\Core\Bootstrap;

if (!function_exists('app')){
    /**
     * Get the global application instance.
     *
     * This helper provides access to the singleton application context,
     * allowing you to call methods, access properties, or retrieve services
     * from anywhere in the code.
     *
     * @return Application Returns the static singleton instance of the Application.
     */
    function app(): Application
    {
        return Bootstrap::getAppContext();
    }
}


if (!function_exists('safeCode')) {
    /**
     * Safely execute a callback without allowing exceptions to bubble up.
     *
     * This helper ensures your application does not crash due to unexpected
     * exceptions. It executes the given callback and, if an exception occurs,
     * it optionally delegates handling to a custom error handler.
     *
     * @param callable $callback The code block to execute safely.
     * @param callable|null $onError Optional error handler. Receives the
     *                               thrown Throwable as its only argument.
     *
     * @return mixed The return value of the callback on success,
     *               the return value of $onError if provided,
     *               or `false` if an exception occurred and no handler is given.
     */
    function safeCode(callable $callback, ?callable $onError = null): mixed
    {
        try {
            return $callback();
        } catch (Throwable $e) {
            return $onError
                ? $onError($e)
                : false;
        }
    }
}