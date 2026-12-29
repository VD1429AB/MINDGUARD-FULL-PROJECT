<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Environment variables are already loaded by index.php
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
        base64_encode(hash_hmac('sha256', $parts[0] . "." . $parts[1], $_ENV['JWT_SECRET'] ?? 'mindguard-super-secret-jwt-key-2025', true)));
    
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

// Verify admin authentication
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

// Check if user is admin
if ($payload['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Admin access required']);
    exit;
}

// Check if this is a users list request
$action = $_GET['action'] ?? 'dashboard';

if ($action === 'users') {
    // Handle users list request
    $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $limit = isset($_GET['limit']) ? max(1, min(100, intval($_GET['limit']))) : 20;
    $search = isset($_GET['search']) ? trim($_GET['search']) : '';
    $department = isset($_GET['department']) ? trim($_GET['department']) : '';
    $offset = ($page - 1) * $limit;
    
    try {
        $pdo = new PDO("mysql:host=$DB_HOST;port=$DB_PORT;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        // Get admin's company_id from JWT payload
        $adminCompanyId = $payload['company_id'] ?? null;
        
        // If admin doesn't have company_id in JWT, get it from database
        if (!$adminCompanyId) {
            $adminStmt = $pdo->prepare("SELECT company_id FROM users WHERE id = ? AND role = 'admin'");
            $adminStmt->execute([$payload['id']]);
            $adminData = $adminStmt->fetch(PDO::FETCH_ASSOC);
            $adminCompanyId = $adminData['company_id'] ?? null;
        }
        
        // Build company filter - only show users from same company as admin
        $companyFilter = '';
        $companyParams = [];
        if ($adminCompanyId) {
            $companyFilter = "AND company_id = ?";
            $companyParams = [$adminCompanyId];
        }
        
        // Build search filter
        $searchFilter = '';
        $searchParams = [];
        if (!empty($search)) {
            $searchFilter = "AND (full_name LIKE ? OR email LIKE ? OR department LIKE ? OR employee_id LIKE ?)";
            $searchTerm = "%$search%";
            $searchParams = [$searchTerm, $searchTerm, $searchTerm, $searchTerm];
        }
        
        // Build department filter
        $departmentFilter = '';
        $departmentParams = [];
        if (!empty($department) && $department !== 'All Departments') {
            $departmentFilter = "AND department = ?";
            $departmentParams = [$department];
        }
        
        // Combine all filters
        $whereClause = "WHERE role = 'user' $companyFilter $searchFilter $departmentFilter";
        $allParams = array_merge($companyParams, $searchParams, $departmentParams);
        
        // Count query with search
        $countQuery = "SELECT COUNT(*) FROM users $whereClause";
        $countStmt = $pdo->prepare($countQuery);
        $countStmt->execute($allParams);
        $totalUsers = $countStmt->fetchColumn();
        
        // Get users with pagination, company filtering, and search
        $query = "SELECT 
            id,
            full_name,
            email,
            age,
            gender,
            company_name,
            employee_id,
            department,
            company_id,
            emergency_contact_name,
            emergency_contact_number,
            created_at
        FROM users 
        $whereClause
        ORDER BY created_at DESC 
        LIMIT $limit OFFSET $offset";
        
        $stmt = $pdo->prepare($query);
        $stmt->execute($allParams);
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Format users data
        $formattedUsers = array_map(function($user) {
            return [
                'id' => (int)$user['id'],
                'full_name' => $user['full_name'],
                'email' => $user['email'],
                'age' => $user['age'] ? (int)$user['age'] : null,
                'gender' => $user['gender'],
                'company_name' => $user['company_name'],
                'employee_id' => $user['employee_id'],
                'department' => $user['department'] ?: 'Not specified',
                'company_id' => $user['company_id'],
                'emergency_contact_name' => $user['emergency_contact_name'],
                'emergency_contact_number' => $user['emergency_contact_number'],
                'created_at' => $user['created_at'],
                'status' => 'Active'
            ];
        }, $users);
        
        $totalPages = ceil($totalUsers / $limit);
        
        echo json_encode([
            'success' => true,
            'message' => 'Users retrieved successfully',
            'data' => [
                'users' => $formattedUsers,
                'pagination' => [
                    'current_page' => $page,
                    'total_pages' => $totalPages,
                    'total_users' => (int)$totalUsers,
                    'per_page' => $limit,
                    'has_next' => $page < $totalPages,
                    'has_prev' => $page > 1
                ]
            ]
        ], JSON_PRETTY_PRINT);
        
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false, 
            'message' => 'Database error: ' . $e->getMessage()
        ]);
    }
    exit;
}

// Default dashboard request
try {
    $pdo = new PDO("mysql:host=$DB_HOST;port=$DB_PORT;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Get admin's company_id from JWT payload
    $adminCompanyId = $payload['company_id'] ?? null;
    
    // If admin doesn't have company_id in JWT, get it from database
    if (!$adminCompanyId) {
        $adminStmt = $pdo->prepare("SELECT company_id FROM users WHERE id = ? AND role = 'admin'");
        $adminStmt->execute([$payload['id']]);
        $adminData = $adminStmt->fetch(PDO::FETCH_ASSOC);
        $adminCompanyId = $adminData['company_id'] ?? null;
    }
    
    // Build company filter
    $companyFilter = '';
    $companyParams = [];
    if ($adminCompanyId) {
        $companyFilter = "AND u.company_id = ?";
        $companyParams = [$adminCompanyId];
    }
    
    // Get total users count (only from admin's company)
    if ($adminCompanyId) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'user' AND company_id = ?");
        $stmt->execute([$adminCompanyId]);
    } else {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'user'");
        $stmt->execute();
    }
    $totalUsers = $stmt->fetchColumn();
    
    // Get active users (users who logged in within last 7 days from admin's company)
    if ($adminCompanyId) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'user' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) AND company_id = ?");
        $stmt->execute([$adminCompanyId]);
    } else {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'user' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
        $stmt->execute();
    }
    $activeUsers = $stmt->fetchColumn();
    
    // Get reports count (completed stress assessments from admin's company)
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM stress_results sr 
        JOIN users u ON sr.user_id = u.id 
        WHERE u.role = 'user' $companyFilter
    ");
    $stmt->execute($companyParams);
    $reports = $stmt->fetchColumn();
    
    // Get high alerts count (users with HIGH stress level from admin's company)
    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT sr.user_id) 
        FROM stress_results sr 
        JOIN users u ON sr.user_id = u.id 
        WHERE u.role = 'user' AND sr.final_level = 'HIGH' $companyFilter
    ");
    $stmt->execute($companyParams);
    $highAlerts = $stmt->fetchColumn();
    
    // Get recent users (last 5 registered from admin's company)
    if ($adminCompanyId) {
        $stmt = $pdo->prepare("
            SELECT id, full_name, email, created_at, 
                   CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 'Active' ELSE 'Inactive' END as status
            FROM users 
            WHERE role = 'user' AND company_id = ?
            ORDER BY created_at DESC 
            LIMIT 5
        ");
        $stmt->execute([$adminCompanyId]);
    } else {
        $stmt = $pdo->prepare("
            SELECT id, full_name, email, created_at, 
                   CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 'Active' ELSE 'Inactive' END as status
            FROM users 
            WHERE role = 'user'
            ORDER BY created_at DESC 
            LIMIT 5
        ");
        $stmt->execute();
    }
    $recentUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format recent users data
    $formattedRecentUsers = array_map(function($user) {
        return [
            'id' => $user['id'],
            'name' => $user['full_name'],
            'email' => $user['email'],
            'status' => $user['status'],
            'joinedDate' => date('Y-m-d', strtotime($user['created_at']))
        ];
    }, $recentUsers);
    
    $dashboardData = [
        'totalUsers' => (int)$totalUsers,
        'activeUsers' => (int)$activeUsers,
        'reports' => (int)$reports,
        'highAlerts' => (int)$highAlerts,
        'recentUsers' => $formattedRecentUsers,
        'adminInfo' => [
            'id' => $payload['id'],
            'email' => $payload['email']
        ]
    ];
    
    echo json_encode([
        'success' => true,
        'message' => 'Admin dashboard data retrieved successfully',
        'data' => $dashboardData
    ], JSON_PRETTY_PRINT);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>