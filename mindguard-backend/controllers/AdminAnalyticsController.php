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
    
    // Get weekly overview data (last 7 days)
    $weekStartDate = date('Y-m-d H:i:s', strtotime('-7 days'));
    
    // Total assessments this week
    $totalAssessmentsSql = "SELECT COUNT(*) as total_assessments
        FROM stress_results sr
        INNER JOIN users u ON sr.user_id = u.id
        WHERE u.company_id = ? 
        AND u.role = 'user'
        AND sr.calculated_at >= ?";
    
    $totalAssessmentsResult = $db->fetch($totalAssessmentsSql, [$adminCompanyId, $weekStartDate]);
    $totalAssessments = (int)$totalAssessmentsResult['total_assessments'];
    
    // High stress users count (latest assessment per user)
    $highStressUsersSql = "SELECT COUNT(DISTINCT u.id) as high_stress_users
        FROM users u
        INNER JOIN (
            SELECT user_id, final_level,
                   ROW_NUMBER() OVER (PARTITION BY user_id ORDER BY calculated_at DESC) as rn
            FROM stress_results
        ) sr ON u.id = sr.user_id AND sr.rn = 1
        WHERE u.company_id = ? 
        AND u.role = 'user'
        AND sr.final_level = 'High'";
    
    $highStressUsersResult = $db->fetch($highStressUsersSql, [$adminCompanyId]);
    $highStressUsers = (int)$highStressUsersResult['high_stress_users'];
    
    // Average stress score (latest assessment per user)
    $averageScoreSql = "SELECT AVG(sr.total_score) as average_score
        FROM users u
        INNER JOIN (
            SELECT user_id, total_score,
                   ROW_NUMBER() OVER (PARTITION BY user_id ORDER BY calculated_at DESC) as rn
            FROM stress_results
        ) sr ON u.id = sr.user_id AND sr.rn = 1
        WHERE u.company_id = ? 
        AND u.role = 'user'";
    
    $averageScoreResult = $db->fetch($averageScoreSql, [$adminCompanyId]);
    $averageScore = round((float)$averageScoreResult['average_score']);
    
    // Most active department (most assessments this week)
    $mostActiveDeptSql = "SELECT u.department, COUNT(*) as assessment_count
        FROM stress_results sr
        INNER JOIN users u ON sr.user_id = u.id
        WHERE u.company_id = ? 
        AND u.role = 'user'
        AND u.department IS NOT NULL
        AND u.department != ''
        AND sr.calculated_at >= ?
        GROUP BY u.department
        ORDER BY assessment_count DESC
        LIMIT 1";
    
    $mostActiveDeptResult = $db->fetch($mostActiveDeptSql, [$adminCompanyId, $weekStartDate]);
    $mostActiveDepartment = $mostActiveDeptResult['department'] ?? 'N/A';
    
    // Department statistics (latest assessment per user, grouped by department)
    $departmentStatsSql = "SELECT 
        u.department,
        COUNT(DISTINCT u.id) as user_count,
        AVG(sr.total_score) as average_score,
        CASE 
            WHEN AVG(sr.total_score) >= 80 THEN 'HIGH'
            WHEN AVG(sr.total_score) >= 41 THEN 'MEDIUM'
            ELSE 'LOW'
        END as stress_level
        FROM users u
        INNER JOIN (
            SELECT user_id, total_score,
                   ROW_NUMBER() OVER (PARTITION BY user_id ORDER BY calculated_at DESC) as rn
            FROM stress_results
        ) sr ON u.id = sr.user_id AND sr.rn = 1
        WHERE u.company_id = ? 
        AND u.role = 'user'
        AND u.department IS NOT NULL
        AND u.department != ''
        GROUP BY u.department
        ORDER BY average_score DESC";
    
    $departmentStats = $db->fetchAll($departmentStatsSql, [$adminCompanyId]);
    
    // Format department stats
    $formattedDepartmentStats = [];
    foreach ($departmentStats as $dept) {
        $formattedDepartmentStats[] = [
            'name' => $dept['department'],
            'user_count' => (int)$dept['user_count'],
            'average_score' => round((float)$dept['average_score']),
            'stress_level' => $dept['stress_level']
        ];
    }
    
    // Prepare response data
    $analyticsData = [
        'weekly_overview' => [
            'total_assessments' => $totalAssessments,
            'high_stress_users' => $highStressUsers,
            'average_stress_score' => $averageScore,
            'most_active_department' => $mostActiveDepartment
        ],
        'department_stats' => $formattedDepartmentStats,
        'company_id' => $adminCompanyId,
        'week_start_date' => $weekStartDate
    ];
    
    echo json_encode([
        'success' => true,
        'message' => 'Analytics data retrieved successfully',
        'data' => $analyticsData
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to get analytics data: ' . $e->getMessage()
    ]);
}
?>