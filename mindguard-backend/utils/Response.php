<?php

class Response {
    public static function json($success, $message, $data = null, $code = 200) {
        http_response_code($code);
        
        $response = [
            'success' => $success,
            'message' => $message
        ];
        
        if ($data !== null) {
            $response['data'] = $data;
        }
        
        echo json_encode($response, JSON_PRETTY_PRINT);
        exit;
    }
    
    public static function success($message, $data = null, $code = 200) {
        self::json(true, $message, $data, $code);
    }
    
    public static function error($message, $data = null, $code = 400) {
        self::json(false, $message, $data, $code);
    }
    
    public static function unauthorized($message = 'Unauthorized') {
        self::error($message, null, 401);
    }
    
    public static function forbidden($message = 'Forbidden') {
        self::error($message, null, 403);
    }
    
    public static function notFound($message = 'Not found') {
        self::error($message, null, 404);
    }
    
    public static function serverError($message = 'Internal server error') {
        self::error($message, null, 500);
    }
    
    public static function setCorsHeaders() {
        require_once __DIR__ . '/../config/app.php';
        
        $origins = AppConfig::getCorsOrigins();
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        
        if (in_array($origin, $origins) || in_array('*', $origins)) {
            header("Access-Control-Allow-Origin: $origin");
        }
        
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
        header('Content-Type: application/json');
        
        // Handle preflight requests
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(200);
            exit;
        }
    }
}
?>