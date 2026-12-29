<?php

// Emergency Contact Management API
// GET: Get user's emergency contact
// POST: Update user's emergency contact

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once 'config/database.php';
require_once 'utils/Response.php';
require_once 'utils/JWT.php';

try {
    $db = Database::getConnection();
    
    // JWT verification
    function getUserFromToken() {
        $headers = getallheaders();
        $authHeader = $headers['Authorization'] ?? '';
        
        if (!$authHeader || !str_starts_with($authHeader, 'Bearer ')) {
            throw new Exception('No valid authorization token provided');
        }
        
        $token = substr($authHeader, 7);
        $userData = JWT::decode($token);
        
        if (!$userData) {
            throw new Exception('Invalid or expired token');
        }
        
        return $userData;
    }
    
    $user = getUserFromToken();
    $method = $_SERVER['REQUEST_METHOD'];
    
    if ($method === 'GET') {
        // Get user's emergency contact
        $stmt = $db->prepare("
            SELECT emergency_contact, username 
            FROM users 
            WHERE id = ?
        ");
        $stmt->execute([$user['id']]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        Response::success([
            'emergency_contact' => $result['emergency_contact'],
            'username' => $result['username'],
            'has_emergency_contact' => !empty($result['emergency_contact'])
        ]);
        
    } elseif ($method === 'POST') {
        // Update user's emergency contact
        $input = json_decode(file_get_contents('php://input'), true);
        $emergencyContact = $input['emergency_contact'] ?? '';
        
        // Validate phone number format
        $cleanedNumber = preg_replace('/[^0-9+]/', '', $emergencyContact);
        
        if (empty($cleanedNumber) || strlen($cleanedNumber) < 10) {
            Response::error('Please provide a valid phone number');
        }
        
        // Format to E.164 if needed
        if (!str_starts_with($cleanedNumber, '+')) {
            if (strlen($cleanedNumber) === 10) {
                $cleanedNumber = '+1' . $cleanedNumber; // US number
            } else {
                $cleanedNumber = '+' . $cleanedNumber;
            }
        }
        
        // Update database
        $stmt = $db->prepare("
            UPDATE users 
            SET emergency_contact = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $result = $stmt->execute([$cleanedNumber, $user['id']]);
        
        if ($result) {
            Response::success([
                'message' => 'Emergency contact updated successfully',
                'emergency_contact' => $cleanedNumber
            ]);
        } else {
            Response::error('Failed to update emergency contact');
        }
        
    } else {
        Response::error('Method not allowed', 405);
    }
    
} catch (Exception $e) {
    error_log("Emergency contact API error: " . $e->getMessage());
    Response::error($e->getMessage());
}

?>