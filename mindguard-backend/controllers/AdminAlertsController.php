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
    
    // Get users with HIGH or MEDIUM stress levels from the same company
    // Using subquery to get the latest stress result for each user
    $alertsSql = "SELECT 
        u.id,
        u.full_name as name,
        u.department,
        u.employee_id,
        u.gender,
        u.company_name,
        sr.total_score,
        sr.final_level as stress_level,
        sr.calculated_at,
        sr.triggered_emergency
    FROM users u
    INNER JOIN (
        SELECT 
            user_id,
            total_score,
            final_level,
            calculated_at,
            triggered_emergency,
            ROW_NUMBER() OVER (PARTITION BY user_id ORDER BY calculated_at DESC) as rn
        FROM stress_results 
        WHERE final_level IN ('Medium', 'High')
    ) sr ON u.id = sr.user_id AND sr.rn = 1
    WHERE u.company_id = ? 
    AND u.role = 'user'
    ORDER BY 
        CASE sr.final_level 
            WHEN 'High' THEN 1 
            WHEN 'Medium' THEN 2 
            ELSE 3 
        END,
        sr.calculated_at DESC";
    
    $alerts = $db->fetchAll($alertsSql, [$adminCompanyId]);
    
    // Get statistics
    $highStressCount = 0;
    $mediumStressCount = 0;
    
    foreach ($alerts as $alert) {
        if ($alert['stress_level'] === 'High') {
            $highStressCount++;
        } elseif ($alert['stress_level'] === 'Medium') {
            $mediumStressCount++;
        }
    }
    
    // Format the data for the frontend
    $formattedAlerts = [];
    foreach ($alerts as $alert) {
        $formattedAlerts[] = [
            'id' => (int)$alert['id'],
            'name' => $alert['name'],
            'department' => $alert['department'] ?: 'Not specified',
            'employee_id' => $alert['employee_id'] ?: 'N/A',
            'gender' => $alert['gender'] ?: 'Not specified',
            'company_name' => $alert['company_name'],
            'stress_level' => strtoupper($alert['stress_level']),
            'total_score' => (int)$alert['total_score'],
            'calculated_at' => $alert['calculated_at'],
            'triggered_emergency' => (bool)$alert['triggered_emergency']
        ];
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'Stress alerts retrieved successfully',
        'data' => [
            'alerts' => $formattedAlerts,
            'statistics' => [
                'high_stress_count' => $highStressCount,
                'medium_stress_count' => $mediumStressCount,
                'total_alerts' => count($formattedAlerts)
            ],
            'company_id' => $adminCompanyId
        ]
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to get stress alerts: ' . $e->getMessage()
    ]);
}
?>