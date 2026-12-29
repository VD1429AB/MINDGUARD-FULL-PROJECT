<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../utils/JWT.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed'
    ]);
    exit();
}

// Get user ID from URL path
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$uri = ltrim($uri, '/');

// Remove 'mindguard-backend/' prefix if present (for XAMPP subdirectory)
if (strpos($uri, 'mindguard-backend/') === 0) {
    $uri = substr($uri, strlen('mindguard-backend/'));
} elseif ($uri === 'mindguard-backend') {
    $uri = '';
}

// Extract user ID from the path (admin-user-chat-history/{userId})
$pathParts = explode('/', $uri);
$userId = null;

if (count($pathParts) >= 2 && $pathParts[0] === 'admin-user-chat-history') {
    $userId = $pathParts[1];
}

if (!$userId || !is_numeric($userId)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'User ID is required and must be numeric'
    ]);
    exit();
}

// Get authorization header
$headers = getallheaders();
$authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';

if (empty($authHeader) || !preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Authorization token required'
    ]);
    exit();
}

$token = $matches[1];

// Decode JWT token
$payload = JWT::decode($token);

if (!$payload || !isset($payload['role']) || $payload['role'] !== 'admin') {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Admin access required'
    ]);
    exit();
}

$adminCompanyId = $payload['company_id'];

try {
    $db = Database::getInstance();
    
    // First verify that the user belongs to the admin's company
    $userCheckSql = "SELECT id, full_name, department, employee_id, company_id 
                     FROM users 
                     WHERE id = ? AND company_id = ? AND role = 'user'";
    
    $user = $db->fetch($userCheckSql, [$userId, $adminCompanyId]);
    
    if (!$user) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'User not found or access denied'
        ]);
        exit();
    }
    
    // Get chat sessions for this specific user
    $chatHistorySql = "SELECT 
        cs.session_id,
        cs.start_time,
        cs.end_time,
        cs.status,
        cs.total_score,
        cs.is_high_stress_triggered,
        cs.emergency_called_at,
        sr.final_level as stress_level
    FROM chat_sessions cs
    LEFT JOIN stress_results sr ON cs.session_id = sr.session_id
    WHERE cs.user_id = ?
    ORDER BY cs.start_time DESC";
    
    $chatHistory = $db->fetchAll($chatHistorySql, [$userId]);
    
    // Format the data for the frontend
    $formattedChatHistory = [];
    foreach ($chatHistory as $session) {
        $startTime = new DateTime($session['start_time']);
        $formattedDate = $startTime->format('F jS');
        $formattedTime = $startTime->format('g:i A');
        
        $formattedChatHistory[] = [
            'session_id' => (int)$session['session_id'],
            'date' => $formattedDate,
            'time' => $formattedTime,
            'start_time' => $session['start_time'],
            'end_time' => $session['end_time'],
            'status' => $session['status'],
            'total_score' => $session['total_score'] ? (int)$session['total_score'] : 0,
            'stress_level' => $session['stress_level'] ?: 'Not assessed',
            'is_high_stress_triggered' => (bool)$session['is_high_stress_triggered'],
            'emergency_called_at' => $session['emergency_called_at']
        ];
    }
    
    // Get statistics for this user
    $totalSessions = count($formattedChatHistory);
    $completedSessions = count(array_filter($formattedChatHistory, function($session) {
        return $session['status'] === 'completed';
    }));
    $highStressSessions = count(array_filter($formattedChatHistory, function($session) {
        return $session['is_high_stress_triggered'];
    }));
    
    echo json_encode([
        'success' => true,
        'message' => 'User chat history retrieved successfully',
        'data' => [
            'user_info' => [
                'id' => (int)$user['id'],
                'name' => $user['full_name'],
                'department' => $user['department'] ?: 'Not specified',
                'employee_id' => $user['employee_id'] ?: 'N/A'
            ],
            'chat_history' => $formattedChatHistory,
            'statistics' => [
                'total_sessions' => $totalSessions,
                'completed_sessions' => $completedSessions,
                'high_stress_sessions' => $highStressSessions
            ]
        ]
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to get user chat history: ' . $e->getMessage()
    ]);
}
?>