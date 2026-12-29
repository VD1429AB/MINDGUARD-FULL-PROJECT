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

$input = json_decode(file_get_contents('php://input'), true) ?: [];

// Validate required fields
if (empty($input['full_name']) || empty($input['email']) || empty($input['password'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Full name, email, and password are required']);
    exit;
}

if ($input['password'] !== $input['confirm_password']) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Password confirmation does not match']);
    exit;
}

try {
    $pdo = new PDO("mysql:host=$DB_HOST;port=$DB_PORT;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Check if email exists
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
    $stmt->execute([$input['email']]);
    if ($stmt->fetchColumn() > 0) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'Email already registered']);
        exit;
    }
    
    // Insert new user
    $stmt = $pdo->prepare("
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
    
    $userId = $pdo->lastInsertId();
    
    http_response_code(201);
    echo json_encode([
        'success' => true,
        'message' => 'User registered successfully',
        'data' => [
            'user' => [
                'id' => $userId,
                'name' => $input['full_name'],
                'email' => $input['email'],
                'role' => 'user'
            ]
        ]
    ], JSON_PRETTY_PRINT);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Registration failed: ' . $e->getMessage()]);
}
?>