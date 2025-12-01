<?php

class Logger {
    private $logName;
    private $logFile;

    public function __construct($logName) {
        $this->logName = $logName;
        $this->logFile = __DIR__ . '/../logs/app.log';
    }

    private function writeLog($message, $level) {
        $timestamp = date('Y-m-d H:i:s');
        $logEntry = "[{$timestamp}] [{$this->logName}] [{$level}] {$message}" . PHP_EOL;
        file_put_contents($this->logFile, $logEntry, FILE_APPEND);
    }

    public function info($message) {
        $this->writeLog($message, 'INFO');
    }

    public function warning($message) {
        $this->writeLog($message, 'WARNING');
    }

        public function error($message) {

            $this->writeLog($message, 'ERROR');

        }

    

        public static function log($message, $level = 'INFO') {

            // Default to a generic name for static calls

            $logger = new self('StaticLogger');

            switch (strtoupper($level)) {

                case 'INFO':

                    $logger->info($message);

                    break;

                case 'WARNING':

                    $logger->warning($message);

                    break;

                case 'ERROR':

                    $logger->error($message);

                    break;

                default:

                    $logger->info($message);

                    break;

            }

        }

    }

    