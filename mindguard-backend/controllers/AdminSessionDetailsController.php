<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../utils/JWT.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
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

// Get session ID from URL path
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$uri = ltrim($uri, '/');

// Remove 'mindguard-backend/' prefix if present (for XAMPP subdirectory)
if (strpos($uri, 'mindguard-backend/') === 0) {
    $uri = substr($uri, strlen('mindguard-backend/'));
} elseif ($uri === 'mindguard-backend') {
    $uri = '';
}

// Extract session ID from the path (admin-session-details/{sessionId})
$pathParts = explode('/', $uri);
$sessionId = null;

if (count($pathParts) >= 2 && $pathParts[0] === 'admin-session-details') {
    $sessionId = $pathParts[1];
}

if (!$sessionId || !is_numeric($sessionId)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Session ID is required and must be numeric'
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
    
    // Get session details with user info (company-based security)
    $sessionSql = "SELECT 
        cs.session_id,
        cs.user_id,
        cs.start_time,
        cs.end_time,
        cs.total_score,
        cs.status,
        cs.is_high_stress_triggered,
        cs.emergency_called_at,
        u.full_name,
        u.employee_id,
        u.department,
        u.company_id,
        sr.final_level
    FROM chat_sessions cs
    JOIN users u ON cs.user_id = u.id
    LEFT JOIN stress_results sr ON cs.session_id = sr.session_id
    WHERE cs.session_id = ? AND u.company_id = ? AND u.role = 'user'";
    
    $session = $db->fetch($sessionSql, [$sessionId, $adminCompanyId]);
    
    if (!$session) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Session not found or access denied'
        ]);
        exit();
    }
    
    // Get all questions and answers for this session
    $questionsSql = "SELECT 
        aq.asked_order,
        aq.question_text,
        aq.answer_text
    FROM asked_questions aq
    WHERE aq.session_id = ?
    ORDER BY aq.asked_order ASC";
    
    $questions = $db->fetchAll($questionsSql, [$sessionId]);
    
    // Format session info
    $startTime = new DateTime($session['start_time']);
    $endTime = $session['end_time'] ? new DateTime($session['end_time']) : null;
    
    $sessionInfo = [
        'session_id' => (int)$session['session_id'],
        'user_name' => $session['full_name'],
        'employee_id' => $session['employee_id'] ?: 'N/A',
        'department' => $session['department'] ?: 'Not specified',
        'start_time' => $startTime->format('F jS, Y g:i A'),
        'end_time' => $endTime ? $endTime->format('F jS, Y g:i A') : null,
        'duration' => $endTime ? $endTime->diff($startTime)->format('%i minutes') : 'In progress',
        'total_score' => (int)$session['total_score'],
        'final_level' => $session['final_level'] ?: 'Not assessed',
        'status' => $session['status'],
        'emergency_triggered' => (bool)$session['is_high_stress_triggered'],
        'emergency_time' => $session['emergency_called_at']
    ];
    
    // Format questions and answers
    $questionsAndAnswers = [];
    foreach ($questions as $question) {
        $questionsAndAnswers[] = [
            'question_order' => (int)$question['asked_order'],
            'question_text' => $question['question_text'],
            'user_answer' => $question['answer_text']
        ];
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'Session details retrieved successfully',
        'data' => [
            'session_info' => $sessionInfo,
            'questions_and_answers' => $questionsAndAnswers,
            'total_questions' => count($questionsAndAnswers)
        ]
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to get session details: ' . $e->getMessage()
    ]);
}
?>