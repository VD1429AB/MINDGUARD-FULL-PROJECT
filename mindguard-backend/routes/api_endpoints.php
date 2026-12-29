<?php
/**
 * Simple MindGuard API - Direct routing for XAMPP
 */

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// CORS headers
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Load environment variables
function loadEnv($path) {
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos($line, '#') === 0) continue;
        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            $_ENV[trim($key)] = trim($value);
        }
    }
}

loadEnv(__DIR__ . '/.env');

// Database config
$DB_HOST = $_ENV['DB_HOST'] ?? 'localhost';
$DB_NAME = $_ENV['DB_NAME'] ?? 'mindguard_db';
$DB_USER = $_ENV['DB_USER'] ?? 'root';
$DB_PASS = $_ENV['DB_PASS'] ?? '';

// Response function
function sendResponse($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ], JSON_PRETTY_PRINT);
    exit;
}

// Get database connection
function getDB() {
    global $DB_HOST, $DB_NAME, $DB_USER, $DB_PASS;
    try {
        $pdo = new PDO("mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    } catch (PDOException $e) {
        sendResponse(false, 'Database connection failed: ' . $e->getMessage(), null, 500);
    }
}

// JWT functions
function createJWT($payload) {
    $header = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
    $payload = json_encode($payload);
    $base64Header = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($header));
    $base64Payload = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($payload));
    $signature = hash_hmac('sha256', $base64Header . "." . $base64Payload, $_ENV['JWT_SECRET'] ?? 'secret', true);
    $base64Signature = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($signature));
    return $base64Header . "." . $base64Payload . "." . $base64Signature;
}

function verifyJWT($token) {
    $parts = explode('.', $token);
    if (count($parts) !== 3) return false;
    
    $header = base64_decode(str_replace(['-', '_'], ['+', '/'], $parts[0]));
    $payload = base64_decode(str_replace(['-', '_'], ['+', '/'], $parts[1]));
    $signature = $parts[2];
    
    $expectedSignature = str_replace(['+', '/', '='], ['-', '_', ''], 
        base64_encode(hash_hmac('sha256', $parts[0] . "." . $parts[1], $_ENV['JWT_SECRET'] ?? 'secret', true)));
    
    if ($signature === $expectedSignature) {
        return json_decode($payload, true);
    }
    return false;
}

function getAuthToken() {
    $headers = getallheaders();
    $authHeader = $headers['Authorization'] ?? '';
    if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
        return $matches[1];
    }
    return null;
}

// Simple routing based on query parameter
$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true) ?: [];

// Routes
switch ($action) {
    case 'health':
        sendResponse(true, 'MindGuard API is running!', [
            'php_version' => PHP_VERSION,
            'timestamp' => date('Y-m-d H:i:s'),
            'server' => 'XAMPP Backend'
        ]);
        break;

    case 'setup':
        try {
            $pdo = new PDO("mysql:host=$DB_HOST;charset=utf8mb4", $DB_USER, $DB_PASS);
            
            // Create database
            $pdo->exec("CREATE DATABASE IF NOT EXISTS $DB_NAME");
            $pdo->exec("USE $DB_NAME");
            
            // Create users table
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS users (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    full_name VARCHAR(255) NOT NULL,
                    email VARCHAR(255) UNIQUE NOT NULL,
                    password_hash VARCHAR(255) NOT NULL,
                    age INT,
                    gender ENUM('Male', 'Female', 'Other'),
                    company_name VARCHAR(255),
                    employee_id VARCHAR(100),
                    department VARCHAR(255),
                    company_id VARCHAR(100),
                    emergency_contact_name VARCHAR(255),
                    emergency_contact_number VARCHAR(20),
                    role ENUM('user', 'admin') DEFAULT 'user',
                    secret_code VARCHAR(255) NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )
            ");
            
            // Insert default admin
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
            $stmt->execute(['admin@mindguard.com']);
            if ($stmt->fetchColumn() == 0) {
                $adminPassword = password_hash('admin123', PASSWORD_DEFAULT);
                $adminSecret = password_hash('admin123', PASSWORD_DEFAULT);
                $pdo->prepare("
                    INSERT INTO users (full_name, email, password_hash, role, company_id, secret_code) 
                    VALUES (?, ?, ?, ?, ?, ?)
                ")->execute(['Admin User', 'admin@mindguard.com', $adminPassword, 'admin', 'MINDGUARD001', $adminSecret]);
            }
            
            sendResponse(true, 'Database setup complete!', [
                'database' => $DB_NAME,
                'tables_created' => true,
                'admin_created' => true
            ]);
        } catch (PDOException $e) {
            sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
        }
        break;

    case 'register':
        if ($method !== 'POST') {
            sendResponse(false, 'Method not allowed', null, 405);
        }
        
        if (empty($input['full_name']) || empty($input['email']) || empty($input['password'])) {
            sendResponse(false, 'Full name, email, and password are required', null, 400);
        }
        
        if ($input['password'] !== $input['confirm_password']) {
            sendResponse(false, 'Password confirmation does not match', null, 400);
        }
        
        try {
            $db = getDB();
            
            // Check if email exists
            $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
            $stmt->execute([$input['email']]);
            if ($stmt->fetchColumn() > 0) {
                sendResponse(false, 'Email already registered', null, 409);
            }
            
            // Insert new user
            $stmt = $db->prepare("
                INSERT INTO users (full_name, email, password_hash, age, gender, company_name, 
                                 employee_id, department, company_id, emergency_contact_name, 
                                 emergency_contact_number, role) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'user')
            ");
            
            $stmt->execute([
                $input['full_name'],
                $input['email'],
                password_hash($input['password'], PASSWORD_DEFAULT),
                !empty($input['age']) ? (int)$input['age'] : null,
                !empty($input['gender']) ? $input['gender'] : null,
                !empty($input['company_name']) ? $input['company_name'] : null,
                !empty($input['employee_id']) ? $input['employee_id'] : null,
                !empty($input['department']) ? $input['department'] : null,
                !empty($input['company_id']) ? $input['company_id'] : null,
                !empty($input['emergency_contact_name']) ? $input['emergency_contact_name'] : null,
                !empty($input['emergency_contact_number']) ? $input['emergency_contact_number'] : null
            ]);
            
            $userId = $db->lastInsertId();
            
            sendResponse(true, 'User registered successfully', [
                'user' => [
                    'id' => $userId,
                    'name' => $input['full_name'],
                    'email' => $input['email'],
                    'role' => 'user'
                ]
            ], 201);
            
        } catch (PDOException $e) {
            sendResponse(false, 'Registration failed: ' . $e->getMessage(), null, 500);
        }
        break;

    case 'login':
        if ($method !== 'POST') {
            sendResponse(false, 'Method not allowed', null, 405);
        }
        
        if (empty($input['email']) || empty($input['password'])) {
            sendResponse(false, 'Email and password are required', null, 400);
        }
        
        try {
            $db = getDB();
            $stmt = $db->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->execute([$input['email']]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$user || !password_verify($input['password'], $user['password_hash'])) {
                sendResponse(false, 'Invalid credentials', null, 401);
            }
            
            // For admin login, check additional fields
            if (isset($input['company_id']) && isset($input['secret_code'])) {
                if ($user['role'] !== 'admin') {
                    sendResponse(false, 'Admin access required', null, 401);
                }
                if ($user['company_id'] !== $input['company_id']) {
                    sendResponse(false, 'Invalid company ID', null, 401);
                }
                if (!password_verify($input['secret_code'], $user['secret_code'])) {
                    sendResponse(false, 'Invalid secret code', null, 401);
                }
            }
            
            // Create JWT token
            $token = createJWT([
                'id' => $user['id'],
                'email' => $user['email'],
                'role' => $user['role'],
                'exp' => time() + 3600
            ]);
            
            sendResponse(true, 'Login successful', [
                'token' => $token,
                'user' => [
                    'id' => $user['id'],
                    'name' => $user['full_name'],
                    'email' => $user['email'],
                    'role' => $user['role']
                ]
            ]);
            
        } catch (PDOException $e) {
            sendResponse(false, 'Login failed: ' . $e->getMessage(), null, 500);
        }
        break;

    case 'profile':
        $token = getAuthToken();
        if (!$token) {
            sendResponse(false, 'Authorization token required', null, 401);
        }
        
        $payload = verifyJWT($token);
        if (!$payload) {
            sendResponse(false, 'Invalid token', null, 401);
        }
        
        if ($method === 'GET') {
            try {
                $db = getDB();
                $stmt = $db->prepare("SELECT id, full_name, email, age, gender, company_name, employee_id, 
                                            department, company_id, emergency_contact_name, emergency_contact_number, 
                                            role, created_at FROM users WHERE id = ?");
                $stmt->execute([$payload['id']]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$user) {
                    sendResponse(false, 'User not found', null, 404);
                }
                
                sendResponse(true, 'Profile retrieved successfully', $user);
                
            } catch (PDOException $e) {
                sendResponse(false, 'Failed to get profile: ' . $e->getMessage(), null, 500);
            }
        }
        break;

    default:
        sendResponse(false, "Unknown action: $action", [
            'available_actions' => [
                'health - Health check',
                'setup - Setup database',
                'register - Register user (POST)',
                'login - Login user/admin (POST)',
                'profile - Get profile (GET, requires token)'
            ]
        ], 404);
}
?>