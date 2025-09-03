<?php declare(strict_types=1);


/**
 * Mikrotik Exporter - High Performance PHP Swoole
 *
 * The front controller for the application.
 * It loads the framework, configures the environment,
 * and starts the Swoole HTTP server to expose
 * Mikrotik metrics and statistics.
 */

/**
 * Define base constants
 * Register composer class autoloader
 */
const BASE_DIR = __DIR__;
require_once BASE_DIR . '/vendor/autoload.php';

/**
 * Bootstrap configuration and environment
 * Create application context and run app core and services
 */
\App\Core\Bootstrap::run();
