<?php declare(strict_types=1);

namespace App\Core;

use App\Config\Config;
use App\Services\Logger\Logger;
use App\Services\Logger\LogLevel;
use Throwable;

/**
 * Class Bootstrap
 *
 * Responsible for initializing and running the mikrotik Exporter
 * application. It manages the application lifecycle, including
 * creating the core application context, starting the Swoole server,
 * and handling startup errors.
 */
final class Bootstrap
{
    /**
     * Static application context instance
     *
     * @var Application Singleton instance of app context in running process
     */
    public static Application $appContext;

    /**
     * Configure base PHP runtime environment.
     *
     * Applies recommended runtime settings for high-performance,
     * long-running Swoole applications.
     *
     * @return void
     */
    private static function configureEnvironment(): void
    {
        ini_set('memory_limit', '-1');
        date_default_timezone_set('Asia/Tehran');
        set_time_limit(0);
        require_once BASE_DIR . '/src/Helpers/functions.php';
        Config::init();
    }

    /**
     * Initialize and run the application.
     *
     * Creates the application context (if not already created),
     * starts the Swoole HTTP server, and returns the running
     * application instance.
     *
     * @return Application|false Returns the Application instance on success, or false on failure.
     */
    public static function run(): Application|false
    {
        try {
            self::configureEnvironment();
            $app = self::getAppContext();
            $app->boot();
            return $app;
        } catch (Throwable $exception) {
            self::handleStartupException($exception);
            return false;
        }
    }

    /**
     * Retrieve the application context.
     *
     * Ensures the Application is created only once (singleton).
     *
     * @return Application Create or get app context instance
     */
    public static function getAppContext(): Application
    {
        if (!isset(self::$appContext)) {
            self::$appContext = new Application();
        }
        return self::$appContext;
    }

    /**
     * Handle exceptions thrown during application startup.
     *
     * Logs the error message to the console with ERROR severity.
     *
     * @param Throwable $exception The exception that occurred during startup.
     * @return void
     */
    private static function handleStartupException(Throwable $exception): void
    {
        Logger::echo(
            sprintf("Application startup error: %s", $exception->getMessage()),
            LogLevel::ERROR
        );
    }
}