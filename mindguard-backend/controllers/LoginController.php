<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Environment variables are already loaded by index.php
// Railway MySQL environment variables (when connected)
$DB_HOST = $_ENV['MYSQLHOST'] ?? $_ENV['DB_HOST'] ?? 'localhost';
$DB_PORT = $_ENV['MYSQLPORT'] ?? '3306';
$DB_NAME = $_ENV['MYSQLDATABASE'] ?? $_ENV['DB_NAME'] ?? 'mindguard_db';
$DB_USER = $_ENV['MYSQLUSER'] ?? $_ENV['DB_USER'] ?? 'root';
$DB_PASS = $_ENV['MYSQLPASSWORD'] ?? $_ENV['DB_PASS'] ?? '';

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

$input = json_decode(file_get_contents('php://input'), true) ?: [];

if (empty($input['email']) || empty($input['password'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Email and password are required']);
    exit;
}

try {
    $pdo = new PDO("mysql:host=$DB_HOST;port=$DB_PORT;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$input['email']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user || !password_verify($input['password'], $user['password_hash'])) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Invalid credentials']);
        exit;
    }
    
    // Check if user is admin but trying to login without admin credentials
    if ($user['role'] === 'admin' && (!isset($input['company_id']) || !isset($input['secret_code']))) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Admin users must provide company ID and secret code']);
        exit;
    }
    
    // Check if user is not admin but trying to login with admin credentials
    if ($user['role'] !== 'admin' && (isset($input['company_id']) || isset($input['secret_code']))) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Regular users cannot use admin login']);
        exit;
    }
    
    // For admin login, check additional fields
    if (isset($input['company_id']) && isset($input['secret_code'])) {
        if ($user['role'] !== 'admin') {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Admin access required']);
            exit;
        }
        if ($user['company_id'] !== $input['company_id']) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Invalid company ID']);
            exit;
        }
        
        // Verify secret code against companies table (not users table)
        $companyStmt = $pdo->prepare("SELECT secret_code FROM companies WHERE company_id = ? AND status = 'active'");
        $companyStmt->execute([$input['company_id']]);
        $company = $companyStmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$company) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Company not found or inactive']);
            exit;
        }
        
        if (!password_verify($input['secret_code'], $company['secret_code'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Invalid secret code']);
            exit;
        }
    }
    
    // Create JWT token
    $token = createJWT([
        'id' => $user['id'],
        'email' => $user['email'],
        'role' => $user['role'],
        'company_id' => $user['company_id'],
        'exp' => time() + 3600
    ]);
    
    echo json_encode([
        'success' => true,
        'message' => 'Login successful',
        'data' => [
            'token' => $token,
            'user' => [
                'id' => $user['id'],
                'name' => $user['full_name'],
                'email' => $user['email'],
                'role' => $user['role']
            ]
        ]
    ], JSON_PRETTY_PRINT);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Login failed: ' . $e->getMessage()]);
}
?>