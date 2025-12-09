<?php
namespace Lib;

class ErrorHandler {
    public static function initialize() {
        error_reporting(E_ALL);
        ini_set('display_errors', 0);
        ini_set('log_errors', 1);
        ini_set('error_log', __DIR__ . '/../logs/error.log');
        
        set_error_handler([self::class, 'handleError']);
        set_exception_handler([self::class, 'handleException']);
        register_shutdown_function([self::class, 'handleShutdown']);
    }
    
    public static function handleError($errno, $errstr, $errfile, $errline) {
        if (!(error_reporting() & $errno)) {
            return false;
        }
        
        $error_message = date('Y-m-d H:i:s') . " Error: [$errno] $errstr in $errfile on line $errline\n";
        error_log($error_message);
        
        if (ini_get('display_errors')) {
            echo nl2br(htmlspecialchars($error_message));
        }
        
        return true;
    }
    
    public static function handleException($exception) {
        $error_message = date('Y-m-d H:i:s') . " Exception: " . $exception->getMessage() . 
                        "\nFile: " . $exception->getFile() . 
                        "\nLine: " . $exception->getLine() . 
                        "\nTrace: " . $exception->getTraceAsString() . "\n";
        
        error_log($error_message);
        
        if (ini_get('display_errors')) {
            echo nl2br(htmlspecialchars($error_message));
        } else {
            echo "An error occurred. Please try again later.";
        }
    }
    
    public static function handleShutdown() {
        $error = error_get_last();
        if ($error !== null && in_array($error['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE])) {
            self::handleError($error['type'], $error['message'], $error['file'], $error['line']);
        }
    }
}