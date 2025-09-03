<?php declare(strict_types=1);

namespace App\Core;

use App\Exporter\MikrotikExporter;
use App\Logger\Logger;
use App\Server\HttpServer;

class Application
{
    /**
     * App context logger instance
     */
    public Logger $logger;

    /**
     * HTTP server instance
     */
    public HttpServer $server;

    /**
     * Mikrotik exporter service
     */
    public MikrotikExporter $mikrotikExporter;

    /**
     * Create instance of application context and make base props
     */
    public function __construct()
    {
        $this->logger = new Logger();
        $this->server = new HttpServer();
    }


    /**
     * Run application base server and worker processes
     */
    public function boot(): void
    {
        $this->logger->info("Booting application...");
        $this->server->start();
    }


    /**
     * Register worker process layer services and classes
     */
    public function registerServices(int $workerId): void
    {
        $this->logger->success("Registering worker process $workerId services");
        safeCode(function (){
            $this->mikrotikExporter = new MikrotikExporter();
        });
    }
}