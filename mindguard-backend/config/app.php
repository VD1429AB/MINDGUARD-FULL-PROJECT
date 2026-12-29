<?php

require_once __DIR__ . '/../utils/Env.php';

class AppConfig {
    public static function init() {
        Env::load();
        
        // Set error reporting based on environment
        if (Env::get('APP_DEBUG', 'true') === 'true') {
            error_reporting(E_ALL);
            ini_set('display_errors', 1);
        } else {
            error_reporting(0);
            ini_set('display_errors', 0);
        }
    }
    
    public static function get($key, $default = null) {
        return Env::get($key, $default);
    }
    
    public static function isDebug() {
        return Env::get('APP_DEBUG', 'true') === 'true';
    }
    
    public static function getEnv() {
        return Env::get('APP_ENV', 'development');
    }
    
    public static function getCorsOrigins() {
        $origins = Env::get('CORS_ORIGINS', 'http://localhost:3000');
        return explode(',', $origins);
    }
}
?>