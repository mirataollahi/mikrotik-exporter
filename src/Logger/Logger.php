<?php

namespace App\Logger;

use Swoole\Coroutine;
use Throwable;

class Logger
{
    const INFO = 2;
    const SUCCESS = 4;
    const WARNING = 8;
    const ERROR = 16;
    const COLORS = [
        'RESET' => '0',
        'BLACK' => '30',
        'RED' => '31',
        'GREEN' => '32',
        'YELLOW' => '33',
        'BLUE' => '34',
        'MAGENTA' => '35',
        'CYAN' => '36',
        'WHITE' => '37',
    ];

    public ?string $prefix = null;

    public static int $logLevel = self::INFO | self::SUCCESS | self::WARNING | self::ERROR;

    public bool $concurrentPrintInCli = false;
    public static bool $storeLogs = true;

    public static array $hiddenTags = [
        'REMOTE_SERV','DATABASE'
    ];

    public static Logger $generalInstance;


    public function __construct(?string $logPrefix = null)
    {
        $this->prefix = $logPrefix;
        static::$logLevel = self::SUCCESS | self::WARNING | self::ERROR | self::INFO;
    }
    public static function enableAllLogLevels(): void
    {
        static::$logLevel = self::SUCCESS | self::WARNING | self::ERROR;
    }
    /**
     * Colorize the output string in command line
     */
    private function colorize(string $string, string $color , string $type = ' INFO  '): string
    {
        $dateTime = date('Y-m-d H:i:s');
        $sectionPrefix = $this->prefix ? " [$this->prefix] " : null;
        $this->storeLogItem("[$type] [$dateTime] {$sectionPrefix}➡ $string");
        return "\033[{$color}m [$type] [$dateTime] {$sectionPrefix}➡ $string\033[0m";
    }

    public function info(string $message): void
    {
        if ($this->isLevelEnable(self::INFO)) {
            $this->print(
                $this->colorize($message, self::COLORS['BLUE']) . PHP_EOL
            );
        }
    }

    public function success(string $message): void
    {
        if ($this->isLevelEnable(self::SUCCESS)) {
            $this->print(
                $this->colorize($message, self::COLORS['GREEN'],'SUCCESS') . PHP_EOL
            );
        }
    }

    public function warning(string $message): void
    {
        if ($this->isLevelEnable(self::WARNING)) {
            $this->print(
                $this->colorize($message, self::COLORS['YELLOW'] , 'WARNING') . PHP_EOL
            );
        }
    }

    public function error(string $message): void
    {
        if ($this->isLevelEnable(self::ERROR)) {
            $this->print(
                $this->colorize($message, self::COLORS['RED'] , ' ERROR ') . PHP_EOL
            );
        }
    }

    public function exception(Throwable $exception , bool $trace = false): void
    {
        $this->error("Exception happened :");
        $this->error("\tError Message : {$exception->getMessage()}");
        $this->error("\tError File : {$exception->getFile()}");
        $this->error("\tError Line : {$exception->getLine()}");

        if ($trace){
            $errorTrace = $exception->getTrace();
            $errorTrace = json_encode($errorTrace,JSON_PRETTY_PRINT);
            $this->error("\tError Trace :\n {$errorTrace}");
        }
    }

    public function isLevelEnable(int $logLevel): bool
    {
        $isLevelActive = self::$logLevel & $logLevel;
        $isTagHidden = in_array($this->prefix, self::$hiddenTags);
        return $isLevelActive && !$isTagHidden;
    }

    public function print(string|null $message = null): void
    {
        if ($this->concurrentPrintInCli)
            Coroutine::create(function () use($message){
                echo $message;
            });
        echo $message;
    }

    public function storeLogItem(string $message = null): void
    {
        if (!self::$storeLogs){
            return;
        }
    }

    public static function echo(string|int|array|bool|object $message,LogLevel $level = LogLevel::INFO): void
    {
        if (!isset(self::$generalInstance)){
            self::$generalInstance = new self('GENERAL');
        }
        if ($message instanceof Throwable){
            self::$generalInstance->exception($message);
            return;
        }
        if (is_array($message)){
            $message = json_encode($message);
        } else if (is_object($message)){
            var_dump($message);
            return;
        }
        match ($level) {
            LogLevel::SUCCESS => self::$generalInstance->success($message),
            LogLevel::WARN => self::$generalInstance->warning($message),
            LogLevel::ERR => self::$generalInstance->error($message),
            default => self::$generalInstance->info($message),
        };
    }

}