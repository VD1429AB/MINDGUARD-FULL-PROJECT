<?php
/**
 * MindGuard Chatbot Controller
 * 
 * Handles stress assessment chat sessions with sequential question flow:
 * - 3 Low stress questions (IDs 1-25)
 * - 3 Medium stress questions (IDs 26-50) 
 * - 4 High stress questions (IDs 51-75)
 * 
 * Scoring: A=1, B=2, C=3 points
 * Emergency trigger: >24 points (>80%)
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Environment variables are already loaded by index.php
$DB_HOST = $_ENV['MYSQLHOST'] ?? $_ENV['DB_HOST'] ?? 'localhost';
$DB_PORT = $_ENV['MYSQLPORT'] ?? '3306';
$DB_NAME = $_ENV['MYSQLDATABASE'] ?? $_ENV['DB_NAME'] ?? 'mindguard_db';
$DB_USER = $_ENV['MYSQLUSER'] ?? $_ENV['DB_USER'] ?? 'root';
$DB_PASS = $_ENV['MYSQLPASSWORD'] ?? $_ENV['DB_PASS'] ?? '';

try {
    $pdo = new PDO("mysql:host=$DB_HOST;port=$DB_PORT;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Get request method and action
    $method = $_SERVER['REQUEST_METHOD'];
    $action = $_GET['action'] ?? '';
    
    // JWT verification for authenticated endpoints
    function verifyJWT($token) {
        $parts = explode('.', $token);
        if (count($parts) !== 3) return false;
        
        $payload = base64_decode(str_replace(['-', '_'], ['+', '/'], $parts[1]));
        $data = json_decode($payload, true);
        
        if (!$data || $data['exp'] < time()) return false;
        return $data;
    }
    
    // Get user from token
    function getUserFromToken() {
        $headers = getallheaders();
        $authHeader = $headers['Authorization'] ?? '';
        
        if (!$authHeader || !str_starts_with($authHeader, 'Bearer ')) {
            throw new Exception('No valid authorization token provided');
        }
        
        $token = substr($authHeader, 7);
        $userData = verifyJWT($token);
        
        if (!$userData) {
            throw new Exception('Invalid or expired token');
        }
        
        return $userData;
    }
    
    // Route requests
    switch ($action) {
        case 'start':
            if ($method !== 'POST') {
                throw new Exception('Method not allowed');
            }
            startChatSession($pdo);
            break;
            
        case 'next-question':
            if ($method !== 'GET') {
                throw new Exception('Method not allowed');
            }
            getNextQuestion($pdo);
            break;
            
        case 'answer':
            if ($method !== 'POST') {
                throw new Exception('Method not allowed');
            }
            submitAnswer($pdo);
            break;
            
        case 'complete':
            if ($method !== 'POST') {
                throw new Exception('Method not allowed');
            }
            completeSession($pdo);
            break;
            
        case 'session':
            if ($method !== 'GET') {
                throw new Exception('Method not allowed');
            }
            getSessionDetails($pdo);
            break;
            
        default:
            throw new Exception('Invalid action specified');
    }
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}

/**
 * Start a new chat session
 */
function startChatSession($pdo) {
    $user = getUserFromToken();
    
    // Check if user has an active session
    $checkStmt = $pdo->prepare("
        SELECT session_id FROM chat_sessions 
        WHERE user_id = ? AND status = 'open'
        ORDER BY created_at DESC LIMIT 1
    ");
    $checkStmt->execute([$user['id']]);
    $existingSession = $checkStmt->fetch(PDO::FETCH_ASSOC);
    
    if ($existingSession) {
        echo json_encode([
            'success' => true,
            'message' => 'Resuming existing session',
            'data' => [
                'session_id' => $existingSession['session_id'],
                'is_new' => false
            ]
        ]);
        return;
    }
    
    // Get user's company_id
    $userStmt = $pdo->prepare("SELECT company_id FROM users WHERE id = ?");
    $userStmt->execute([$user['id']]);
    $userData = $userStmt->fetch(PDO::FETCH_ASSOC);
    
    // Create new session
    $insertStmt = $pdo->prepare("
        INSERT INTO chat_sessions (user_id, company_id, current_question_index, current_level, status)
        VALUES (?, ?, 0, 'low', 'open')
    ");
    $insertStmt->execute([$user['id'], $userData['company_id']]);
    
    $sessionId = $pdo->lastInsertId();
    
    echo json_encode([
        'success' => true,
        'message' => 'New chat session started',
        'data' => [
            'session_id' => $sessionId,
            'is_new' => true,
            'total_questions' => 10,
            'current_question' => 0
        ]
    ]);
}

/**
 * Get next question in sequence
 */
function getNextQuestion($pdo) {
    $user = getUserFromToken();
    $sessionId = $_GET['session_id'] ?? null;
    
    if (!$sessionId) {
        throw new Exception('Session ID required');
    }
    
    // Get session details
    $sessionStmt = $pdo->prepare("
        SELECT * FROM chat_sessions 
        WHERE session_id = ? AND user_id = ? AND status = 'open'
    ");
    $sessionStmt->execute([$sessionId, $user['id']]);
    $session = $sessionStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$session) {
        throw new Exception('Session not found or already completed');
    }
    
    $currentIndex = $session['current_question_index'];
    
    // Check if session is complete
    if ($currentIndex >= 10) {
        echo json_encode([
            'success' => true,
            'message' => 'Session complete',
            'data' => [
                'is_complete' => true,
                'session_id' => $sessionId
            ]
        ]);
        return;
    }
    
    // Determine question level and ID range based on index
    $questionLevel = '';
    $questionIdRange = [];
    
    if ($currentIndex < 3) {
        // Questions 1-3: Low stress (IDs 1-25)
        $questionLevel = 'low';
        $questionIdRange = [1, 25];
    } elseif ($currentIndex < 6) {
        // Questions 4-6: Medium stress (IDs 26-50)
        $questionLevel = 'medium';
        $questionIdRange = [26, 50];
    } else {
        // Questions 7-10: High stress (IDs 51-75)
        $questionLevel = 'high';
        $questionIdRange = [51, 75];
    }
    
    // Get random question from the appropriate level that hasn't been asked
    $askedStmt = $pdo->prepare("
        SELECT question_id FROM asked_questions 
        WHERE session_id = ?
    ");
    $askedStmt->execute([$sessionId]);
    $askedQuestions = $askedStmt->fetchAll(PDO::FETCH_COLUMN);
    
    $excludeClause = '';
    $params = [$questionIdRange[0], $questionIdRange[1]];
    
    if (!empty($askedQuestions)) {
        $placeholders = str_repeat('?,', count($askedQuestions) - 1) . '?';
        $excludeClause = " AND question_id NOT IN ($placeholders)";
        $params = array_merge($params, $askedQuestions);
    }
    
    $questionStmt = $pdo->prepare("
        SELECT * FROM question_bank 
        WHERE question_id BETWEEN ? AND ? 
        AND level = '$questionLevel' 
        AND is_active = 1 
        $excludeClause
        ORDER BY RAND() 
        LIMIT 1
    ");
    $questionStmt->execute($params);
    $question = $questionStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$question) {
        throw new Exception('No more questions available for this level');
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'Next question retrieved',
        'data' => [
            'session_id' => $sessionId,
            'question_id' => $question['question_id'],
            'question_text' => $question['question_text'],
            'question_number' => $currentIndex + 1,
            'total_questions' => 10,
            'options' => [
                'A' => 'I am feeling generally calm and able to manage my work without significant stress.',
                'B' => 'I am experiencing some stress and pressure, but I am still managing my responsibilities.', 
                'C' => 'I am feeling highly stressed and overwhelmed, and it is affecting my ability to cope.'
            ]
        ]
    ]);
}

/**
 * Submit answer and calculate score
 */
function submitAnswer($pdo) {
    $user = getUserFromToken();
    $input = json_decode(file_get_contents('php://input'), true);
    
    $sessionId = $input['session_id'] ?? null;
    $questionId = $input['question_id'] ?? null;
    $answer = strtoupper($input['answer'] ?? ''); // A, B, or C
    
    if (!$sessionId || !$questionId || !in_array($answer, ['A', 'B', 'C'])) {
        throw new Exception('Session ID, question ID, and valid answer (A/B/C) required');
    }
    
    // Verify session
    $sessionStmt = $pdo->prepare("
        SELECT * FROM chat_sessions 
        WHERE session_id = ? AND user_id = ? AND status = 'open'
    ");
    $sessionStmt->execute([$sessionId, $user['id']]);
    $session = $sessionStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$session) {
        throw new Exception('Session not found or already completed');
    }
    
    // Calculate score based on answer (new 100-point system)
    $score = match($answer) {
        'A' => 4,  // Calm and managing well
        'B' => 8,  // Some stress but managing  
        'C' => 10  // Highly stressed and overwhelmed
    };
    
    // Record the asked question and answer
    $insertStmt = $pdo->prepare("
        INSERT INTO asked_questions 
        (session_id, question_id, question_text, answer_text, score_generated, asked_order, created_at)
        SELECT ?, ?, question_text, ?, ?, ?, NOW()
        FROM question_bank WHERE question_id = ?
    ");
    $insertStmt->execute([
        $sessionId, 
        $questionId, 
        $answer, 
        $score, 
        $session['current_question_index'] + 1,
        $questionId
    ]);
    
    // Update session progress and total score
    $newIndex = $session['current_question_index'] + 1;
    $newTotalScore = $session['total_score'] + $score;
    
    $updateStmt = $pdo->prepare("
        UPDATE chat_sessions 
        SET current_question_index = ?, total_score = ?, updated_at = NOW()
        WHERE session_id = ?
    ");
    $updateStmt->execute([$newIndex, $newTotalScore, $sessionId]);
    
    echo json_encode([
        'success' => true,
        'message' => 'Answer recorded successfully',
        'data' => [
            'session_id' => $sessionId,
            'question_number' => $newIndex,
            'total_questions' => 10,
            'score_for_answer' => $score,
            'total_score' => $newTotalScore,
            'is_complete' => $newIndex >= 10
        ]
    ]);
}

/**
 * Complete session and calculate final result
 */
function completeSession($pdo) {
    $user = getUserFromToken();
    $input = json_decode(file_get_contents('php://input'), true);
    $sessionId = $input['session_id'] ?? null;
    
    if (!$sessionId) {
        throw new Exception('Session ID required');
    }
    
    // Get session details
    $sessionStmt = $pdo->prepare("
        SELECT * FROM chat_sessions 
        WHERE session_id = ? AND user_id = ?
    ");
    $sessionStmt->execute([$sessionId, $user['id']]);
    $session = $sessionStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$session) {
        throw new Exception('Session not found');
    }
    
    $totalScore = $session['total_score'];
    
    // Calculate stress level based on score (100-point system)
    $stressLevel = 'Low';
    $isEmergency = false;
    
    if ($totalScore >= 80) {
        $stressLevel = 'High';
        $isEmergency = true;
    } elseif ($totalScore >= 41) {
        $stressLevel = 'Medium';
    }
    
    // Update session status
    $updateSessionStmt = $pdo->prepare("
        UPDATE chat_sessions 
        SET status = 'completed', end_time = NOW(), is_high_stress_triggered = ?
        WHERE session_id = ?
    ");
    $updateSessionStmt->execute([$isEmergency ? 1 : 0, $sessionId]);
    
    // Create stress result record
    $resultStmt = $pdo->prepare("
        INSERT INTO stress_results 
        (session_id, user_id, company_id, total_score, final_level, triggered_emergency, calculated_at)
        VALUES (?, ?, ?, ?, ?, ?, NOW())
    ");
    $resultStmt->execute([
        $sessionId, 
        $user['id'], 
        $session['company_id'], 
        $totalScore, 
        $stressLevel, 
        $isEmergency ? 1 : 0
    ]);
    
    // Get user details for emergency contact
    $userStmt = $pdo->prepare("
        SELECT full_name, emergency_contact_number 
        FROM users WHERE id = ?
    ");
    $userStmt->execute([$user['id']]);
    $userData = $userStmt->fetch(PDO::FETCH_ASSOC);
    
    $emergencyCallResult = null;
    
    // 🚨 EMERGENCY - Score >= 80
    // NOTE: Emergency call is NO LONGER auto-triggered here
    // The call will be triggered by the Android app after voice recording
    // This allows the user to record a custom voice message
    if ($isEmergency && $userData['emergency_contact_number']) {
        $emergencyCallResult = [
            'call_initiated' => false,
            'emergency_contact' => $userData['emergency_contact_number'],
            'message' => 'Emergency detected - please record your voice message',
            'requires_voice_recording' => true
        ];
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'Session completed successfully',
        'data' => [
            'session_id' => $sessionId,
            'total_score' => $totalScore,
            'max_score' => 100,
            'percentage' => round(($totalScore / 100) * 100, 1),
            'stress_level' => $stressLevel,
            'is_emergency' => $isEmergency,
            'emergency_call' => $emergencyCallResult,
            'recommendations' => getRecommendations($stressLevel)
        ]
    ]);
}

/**
 * Get session details
 */
function getSessionDetails($pdo) {
    $user = getUserFromToken();
    $sessionId = $_GET['session_id'] ?? null;
    
    if (!$sessionId) {
        throw new Exception('Session ID required');
    }
    
    $sessionStmt = $pdo->prepare("
        SELECT s.*, COUNT(aq.asked_id) as questions_answered
        FROM chat_sessions s
        LEFT JOIN asked_questions aq ON s.session_id = aq.session_id
        WHERE s.session_id = ? AND s.user_id = ?
        GROUP BY s.session_id
    ");
    $sessionStmt->execute([$sessionId, $user['id']]);
    $session = $sessionStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$session) {
        throw new Exception('Session not found');
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'Session details retrieved',
        'data' => $session
    ]);
}

/**
 * Get recommendations based on stress level
 */
function getRecommendations($stressLevel) {
    switch ($stressLevel) {
        case 'Low':
            return [
                'Keep up the good work!',
                'Continue your current stress management practices',
                'Consider regular check-ins to maintain your well-being'
            ];
        case 'Medium':
            return [
                'Consider taking short breaks during work',
                'Practice deep breathing exercises',
                'Talk to a supervisor about workload management',
                'Consider stress management techniques'
            ];
        case 'High':
            return [
                'Immediate attention required',
                'Contact your supervisor or HR immediately',
                'Consider speaking with a mental health professional',
                'Emergency contact has been notified',
                'Take time off if needed'
            ];
        default:
            return [];
    }
}
?>