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
    
    // Get chat sessions for users from the same company
    $chatHistorySql = "SELECT 
        cs.session_id,
        cs.start_time,
        cs.end_time,
        cs.status,
        cs.total_score,
        cs.is_high_stress_triggered,
        cs.emergency_called_at,
        u.full_name as user_name,
        u.department,
        u.employee_id,
        sr.final_level as stress_level
    FROM chat_sessions cs
    INNER JOIN users u ON cs.user_id = u.id
    LEFT JOIN stress_results sr ON cs.session_id = sr.session_id
    WHERE u.company_id = ? 
    AND u.role = 'user'
    ORDER BY cs.start_time DESC";
    
    $chatHistory = $db->fetchAll($chatHistorySql, [$adminCompanyId]);
    
    // Format the data for the frontend
    $formattedChatHistory = [];
    foreach ($chatHistory as $session) {
        $startTime = new DateTime($session['start_time']);
        $formattedDate = $startTime->format('F jS');
        $formattedTime = $startTime->format('g:i A');
        
        $formattedChatHistory[] = [
            'session_id' => (int)$session['session_id'],
            'user_name' => $session['user_name'],
            'employee_id' => $session['employee_id'] ?: 'N/A',
            'department' => $session['department'] ?: 'Not specified',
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
    
    // Get statistics
    $totalSessions = count($formattedChatHistory);
    $completedSessions = count(array_filter($formattedChatHistory, function($session) {
        return $session['status'] === 'completed';
    }));
    $highStressSessions = count(array_filter($formattedChatHistory, function($session) {
        return $session['is_high_stress_triggered'];
    }));
    
    echo json_encode([
        'success' => true,
        'message' => 'Chat history retrieved successfully',
        'data' => [
            'chat_history' => $formattedChatHistory,
            'statistics' => [
                'total_sessions' => $totalSessions,
                'completed_sessions' => $completedSessions,
                'high_stress_sessions' => $highStressSessions
            ],
            'company_id' => $adminCompanyId
        ]
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to get chat history: ' . $e->getMessage()
    ]);
}
?>