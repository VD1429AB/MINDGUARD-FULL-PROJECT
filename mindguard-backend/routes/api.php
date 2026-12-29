<?php

require_once __DIR__ . '/../controllers/AuthController.php';
require_once __DIR__ . '/../controllers/UserController.php';
require_once __DIR__ . '/../controllers/AdminController.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../config/app.php';

class Router {
    private $authController;
    private $userController;
    private $adminController;
    
    public function __construct() {
        // Don't instantiate controllers immediately to avoid database connection issues
        // They will be created on-demand when needed
    }
    
    private function getAuthController() {
        if (!$this->authController) {
            $this->authController = new AuthController();
        }
        return $this->authController;
    }
    
    private function getUserController() {
        if (!$this->userController) {
            $this->userController = new UserController();
        }
        return $this->userController;
    }
    
    private function getAdminController() {
        if (!$this->adminController) {
            $this->adminController = new AdminController();
        }
        return $this->adminController;
    }
    
    public function handleRequest() {
        $method = $_SERVER['REQUEST_METHOD'];
        $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        
        // Remove leading slash
        $uri = ltrim($uri, '/');
        
        // Remove 'backend' prefix if present (for XAMPP subdirectory)
        if (strpos($uri, 'backend/') === 0) {
            $uri = substr($uri, 8);
        } elseif ($uri === 'backend') {
            $uri = '';
        }
        
        $segments = explode('/', $uri);
        
        try {
            // Health check
            if ($uri === 'health') {
                $this->healthCheck();
                return;
            }
            
            // Database setup
            if ($uri === 'test-db' || $uri === 'setup-db') {
                $this->setupDatabase();
                return;
            }
            
            // Authentication routes
            if ($segments[0] === 'register' && $method === 'POST') {
                $this->getAuthController()->register();
                return;
            }
            
            if ($segments[0] === 'login' && $method === 'POST') {
                $this->getAuthController()->login();
                return;
            }
            
            if ($segments[0] === 'logout' && $method === 'POST') {
                $this->getAuthController()->logout();
                return;
            }
            
            // User profile routes
            if ($segments[0] === 'profile') {
                if ($method === 'GET') {
                    $this->getUserController()->getProfile();
                } elseif ($method === 'PUT') {
                    $this->getUserController()->updateProfile();
                } else {
                    Response::error('Method not allowed', null, 405);
                }
                return;
            }
            
            // Change password
            if ($segments[0] === 'change-password' && $method === 'PUT') {
                $this->getUserController()->changePassword();
                return;
            }
            
            // User dashboard
            if ($segments[0] === 'dashboard' && $method === 'GET') {
                $this->getUserController()->getDashboard();
                return;
            }
            
            // Public user profile by ID
            if ($segments[0] === 'user' && isset($segments[1]) && $method === 'GET') {
                $this->getUserController()->getPublicProfile($segments[1]);
                return;
            }
            
            // Admin routes
            if ($segments[0] === 'admin') {
                $this->handleAdminRoutes($segments, $method);
                return;
            }
            
            // Default 404
            Response::notFound('Endpoint not found');
            
        } catch (Exception $e) {
            // Simple error handling without AppConfig dependency
            Response::serverError('Internal server error: ' . $e->getMessage());
        }
    }
    
    private function handleAdminRoutes($segments, $method) {
        if (!isset($segments[1])) {
            Response::notFound('Admin endpoint not found');
        }
        
        switch ($segments[1]) {
            case 'profile':
                if ($method === 'GET') {
                    $this->getAdminController()->getProfile();
                } else {
                    Response::error('Method not allowed', null, 405);
                }
                break;
                
            case 'dashboard':
                if ($method === 'GET') {
                    $this->getAdminController()->getDashboard();
                } else {
                    Response::error('Method not allowed', null, 405);
                }
                break;
                
            case 'users':
                if ($method === 'GET') {
                    if (isset($segments[2]) && is_numeric($segments[2])) {
                        // Get specific user details
                        $this->getAdminController()->getUserDetails($segments[2]);
                    } else {
                        // Get all users with pagination
                        $this->getAdminController()->getAllUsers();
                    }
                } elseif ($method === 'POST') {
                    $this->getAdminController()->createUser();
                } elseif ($method === 'PUT') {
                    $this->getAdminController()->updateUser();
                } else {
                    Response::error('Method not allowed', null, 405);
                }
                break;
                
            default:
                Response::notFound('Admin endpoint not found');
                break;
        }
    }
    
    private function healthCheck() {
        require_once __DIR__ . '/../config/app.php';
        
        // Get database connection info for debugging
        $dbInfo = [
            'host' => $_ENV['MYSQLHOST'] ?? 'not_set',
            'port' => $_ENV['MYSQLPORT'] ?? 'not_set',
            'database' => $_ENV['MYSQLDATABASE'] ?? 'not_set',
            'user' => $_ENV['MYSQLUSER'] ?? 'not_set',
            'password_set' => !empty($_ENV['MYSQLPASSWORD'])
        ];
        
        Response::success('MindGuard API is running!', [
            'php_version' => PHP_VERSION,
            'timestamp' => date('Y-m-d H:i:s'),
            'environment' => 'production',
            'server' => 'MindGuard Backend v2.0',
            'database_config' => $dbInfo,
            'extensions' => [
                'pdo' => extension_loaded('pdo'),
                'pdo_mysql' => extension_loaded('pdo_mysql'),
                'json' => extension_loaded('json')
            ]
        ]);
    }
    
    private function setupDatabase() {
        Response::success('Database setup endpoint - use dedicated setup scripts', [
            'message' => 'Database should be set up through Railway dashboard or dedicated setup scripts'
        ]);
    }
}
?>