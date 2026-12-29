<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, PUT, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Environment variables are already loaded by index.php
// Railway MySQL environment variables (when connected)
$DB_HOST = $_ENV['MYSQLHOST'] ?? $_ENV['DB_HOST'] ?? 'localhost';
$DB_PORT = $_ENV['MYSQLPORT'] ?? '3306';
$DB_NAME = $_ENV['MYSQLDATABASE'] ?? $_ENV['DB_NAME'] ?? 'mindguard_db';
$DB_USER = $_ENV['MYSQLUSER'] ?? $_ENV['DB_USER'] ?? 'root';
$DB_PASS = $_ENV['MYSQLPASSWORD'] ?? $_ENV['DB_PASS'] ?? '';

// JWT verification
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

$token = getAuthToken();
if (!$token) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Authorization token required']);
    exit;
}

$payload = verifyJWT($token);
if (!$payload) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Invalid token']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

try {
    $pdo = new PDO("mysql:host=$DB_HOST;port=$DB_PORT;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    if ($method === 'GET') {
        // Get profile
        $stmt = $pdo->prepare("SELECT id, full_name, email, age, gender, company_name, employee_id, 
                                    department, company_id, emergency_contact_name, emergency_contact_number, 
                                    role, created_at FROM users WHERE id = ?");
        $stmt->execute([$payload['id']]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'User not found']);
            exit;
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'Profile retrieved successfully',
            'data' => $user
        ], JSON_PRETTY_PRINT);
        
    } elseif ($method === 'PUT') {
        // Update profile
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        
        $fields = [];
        $values = [];
        
        $allowedFields = [
            'full_name', 'age', 'gender', 
            'company_name', 'employee_id', 'department', 'company_id',
            'emergency_contact_name', 'emergency_contact_number'
        ];
        
        foreach ($allowedFields as $field) {
            if (isset($input[$field])) {
                $fields[] = "$field = ?";
                if (in_array($field, ['full_name'])) {
                    $values[] = trim($input[$field]);
                } else {
                    $values[] = !empty($input[$field]) ? $input[$field] : null;
                }
            }
        }
        
        if (empty($fields)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'No fields to update']);
            exit;
        }
        
        $values[] = $payload['id'];
        
        $sql = "UPDATE users SET " . implode(', ', $fields) . " WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($values);
        
        echo json_encode([
            'success' => true,
            'message' => 'Profile updated successfully'
        ], JSON_PRETTY_PRINT);
        
    } else {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    }
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
?>