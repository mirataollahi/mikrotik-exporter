<?php declare(strict_types=1);

namespace App\Server;

use App\Config\Config;
use App\Core\Application;
use App\Enums\RunningMode;
use App\Exporter\MikrotikExporter;
use App\Helpers\Helper;
use App\Logger\Logger;
use Swoole\Constant;
use Swoole\Http\Request;
use Swoole\Http\Response;
use Swoole\Http\Server;
use Throwable;

class HttpServer extends Server
{
    /** HTTP server logger instance */
    public Logger $logger;

    /** Create an instance of HTTP server */
    public function __construct()
    {
        $this->logger = new Logger('HTTP-SRV');
        parent::__construct(
            host: Config::$server_host,
            port: Config::$server_port,
            mode: SWOOLE_PROCESS,
            sock_type: SWOOLE_TCP
        );
        $this->initConfigs();
    }

    /**
     * Initialize HTTP server configs and event handlers
     * @return void
     */
    public function initConfigs(): void
    {
        $workerProcessCount = Config::$mode === RunningMode::PRODUCTION
            ? Config::$server_process_count : 1;
        $this->set([
            Constant::OPTION_OPEN_HTTP2_PROTOCOL => true,
            Constant::OPTION_WORKER_NUM => $workerProcessCount,
            Constant::OPTION_OPEN_TCP_KEEPALIVE => true,
            Constant::OPTION_TCP_FASTOPEN => true,
            Constant::OPTION_ENABLE_COROUTINE => true,
            Constant::OPTION_HOOK_FLAGS => SWOOLE_HOOK_ALL,
            Constant::OPTION_RELOAD_ASYNC => true,
            Constant::OPTION_MAX_WAIT_TIME => true,
        ]);
        $this->on(Constant::EVENT_REQUEST, [$this, 'onRequest']);
        $this->on(Constant::EVENT_START, [$this, 'onStart']);
        $this->on(Constant::EVENT_WORKER_START, [$this, 'onWorkerStart']);
        $this->on(Constant::EVENT_WORKER_STOP, [$this, 'onWorkerStop']);
        $this->on(Constant::EVENT_WORKER_ERROR, [$this, 'onWorkerError']);
        $this->on(Constant::EVENT_WORKER_EXIT, [$this, 'onWorkerExit']);
        $this->on(Constant::EVENT_MANAGER_START, [$this, 'onManagerStart']);
        $this->on(Constant::EVENT_MANAGER_STOP, [$this, 'onManagerStop']);
        $this->on(Constant::EVENT_BEFORE_RELOAD, [$this, 'onBeforeReload']);
        $this->on(Constant::EVENT_AFTER_RELOAD, [$this, 'onAfterReload']);
        $this->on(Constant::EVENT_CLOSE, [$this, 'onClose']);
        $this->on(Constant::EVENT_CONNECT, [$this, 'onConnect']);
    }

    /**
     * Handle incoming request in http2 server and route them to destination handler
     */
    public function onRequest(Request $request, Response $response): void
    {
        /** Handle chrome double request issue */
        if ($request->server['path_info'] == '/favicon.ico' || $request->server['request_uri'] == '/favicon.ico') {
            $response->end();
            return;
        }
        $path = trim($request->server['request_uri'], '/');
        $this->logger->success("Request received with path $path");

        try {
            $wantsJson = array_key_exists('json', $request->get ?: []);
            if (!$wantsJson) {
                $wantsJson = array_key_exists('json', $request->post ?: []);
            }

            if ($wantsJson) {
                $jsonResponse = app()->mikrotikExporter->getMikrotikMetricsJson($path);
                $response->setHeader('content-type', 'application/json');
                $response->end($jsonResponse);
                return;
            } else {
                $prometheusResponse = app()->mikrotikExporter->getMikrotikMetricsPrometheus($path);
                $response->setHeader('content-type', 'text/plain; version=0.0.4; charset=utf-8');
                $response->end($prometheusResponse);
            }
        } catch (Throwable $exception) {
            $this->logger->error("Error in handling remote logger http requests : $exception");
            $response->end('Error in process request');
        }
    }

    /**
     * Handle client requests wants to open js application
     */
    public function handleClientAppRequests(string|null $uri, Response $response): void
    {
        $clientDir = __DIR__ . "/../../web/dist";

        if (file_exists("$clientDir/$uri") && !empty($uri)) {
            $mimeType = Helper::getMimeType("$clientDir/$uri");
            $response->header('Content-Type', $mimeType);
            $responseContext = file_get_contents("$clientDir/$uri");
        } else {
            $responseContext = file_get_contents("$clientDir/index.html");
            $response->header('Content-Type', 'Text/Html');
        }
        $response->end($responseContext);
    }

    public function handleIndexPageRequest(Request $request, Response $response): void
    {
        $response->end('server');
    }

    /**
     * Websocket server start server event handler
     *
     * @param Server $server
     * @return void
     */
    public function onStart(Server $server): void
    {
        $this->logger->success("HTTP server started at $server->host:$server->port [master_pid:{$server->getMasterPid()}]");
    }

    /**
     * Server worker process started
     */
    public function onWorkerStart(Server $server, int $workerId): void
    {
        $this->logger->success("Worker $workerId started at with pid {$server->getWorkerPid()}");
        app()->registerServices($workerId);
    }

    /**
     * Server worker stopped
     */
    public function onWorkerStop(Server $server, int $workerId): void
    {
        $this->logger->warning("Server worker #$workerId stopped with pid {$server->getWorkerPid()}");
    }

    public function onWorkerExit(Server $server, int $workerId): void
    {
        $wid = $this->getWorkerId();
        $this->logger->warning("[wid:$wid]Worker $workerId with pid {$server->getWorkerPid()} exited");
    }

    public function onWorkerError(Server $server, int $workerId, int $workerPid, int $exitCode, int $signal): void
    {
        $this->logger->error("Worker Error : [worker_id:$workerId] [worker_pid:$workerPid] [exit_code:$exitCode] [signal:$signal] [server_port:$server->port]");
    }

    public function onManagerStart(Server $server): void
    {
        $this->logger->info("Manager process started with pid {$server->getManagerPid()}");
    }

    public function onManagerStop(Server $server): void
    {
        $this->logger->warning("Manager process stopped with pid {$server->getManagerPid()}");
    }

    public function onAfterReload(Server $server): void
    {
        $this->logger->warning("Reloading finished in worker {$server->getWorkerId()} and pid {$server->getWorkerPid()}");
    }

    public function onBeforeReload(Server $server): void
    {
        $this->logger->success("Reloading worker {$server->getWorkerId()} and pid {$server->getWorkerPid()}");
    }

    /**
     * Handle HTTP/2 client connected to server in TCP layer
     */
    public function onConnect(Server $server,int $fd): void
    {

    }


    /**
     * Websocket server Client close connection event handler
     * @param Server $server
     * @param int $fd
     * @return void
     */
    public function onClose(Server $server, int $fd): void
    {
        $this->logger->warning("Client #$fd closed [wid:{$server->getWorkerId()}]");
    }
}