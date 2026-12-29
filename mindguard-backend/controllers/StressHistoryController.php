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
    
    // Get all stress assessments for the user, ordered by date (newest first)
    $stressHistorySql = "SELECT 
        total_score, 
        final_level, 
        calculated_at, 
        session_id
    FROM stress_results 
    WHERE user_id = ? 
    ORDER BY calculated_at DESC";
    
    $stressHistory = $db->fetchAll($stressHistorySql, [$userId]);
    
    // Format the data for the frontend
    $formattedHistory = [];
    foreach ($stressHistory as $entry) {
        $formattedHistory[] = [
            'date' => $entry['calculated_at'],
            'level' => $entry['final_level'],
            'score' => $entry['total_score'],
            'session_id' => $entry['session_id']
        ];
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'Stress history retrieved successfully',
        'data' => [
            'history' => $formattedHistory,
            'total_count' => count($formattedHistory)
        ]
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to get stress history: ' . $e->getMessage()
    ]);
}
?>