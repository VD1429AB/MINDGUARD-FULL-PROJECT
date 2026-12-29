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

if (!$payload || !isset($payload['role']) || $payload['role'] !== 'user') {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid or expired token'
    ]);
    exit();
}

$userId = $payload['id'];

try {
    $db = Database::getInstance();
    
    // Get last assessment
    $lastAssessmentSql = "SELECT 
        total_score, 
        final_level, 
        calculated_at, 
        session_id
    FROM stress_results 
    WHERE user_id = ? 
    ORDER BY calculated_at DESC 
    LIMIT 1";
    
    $lastAssessment = $db->fetch($lastAssessmentSql, [$userId]);
    
    // Get recent activities (last 3 assessments)
    $recentActivitiesSql = "SELECT 
        total_score, 
        final_level, 
        calculated_at, 
        session_id
    FROM stress_results 
    WHERE user_id = ? 
    ORDER BY calculated_at DESC 
    LIMIT 3";
    
    $recentActivities = $db->fetchAll($recentActivitiesSql, [$userId]);
    
    // Check if user has any assessments
    $hasAssessments = !empty($lastAssessment);
    
    $dashboardData = [
        'last_assessment' => $lastAssessment,
        'recent_activities' => $recentActivities ?: [],
        'has_assessments' => $hasAssessments
    ];
    
    echo json_encode([
        'success' => true,
        'message' => 'Dashboard data retrieved successfully',
        'data' => $dashboardData
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to get dashboard data: ' . $e->getMessage()
    ]);
}
?>