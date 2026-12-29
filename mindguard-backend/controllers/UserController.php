<?php

require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../utils/JWT.php';
require_once __DIR__ . '/../utils/Response.php';

class UserController {
    private $userModel;
    
    public function __construct() {
        $this->userModel = new User();
    }
    
    private function requireAuth($allowedTypes = ['user']) {
        $token = JWT::getTokenFromHeader();
        
        if (!$token) {
            Response::unauthorized('Authorization token required');
        }
        
        $payload = JWT::decode($token);
        
        if (!$payload) {
            Response::unauthorized('Invalid or expired token');
        }
        
        if (!in_array($payload['type'], $allowedTypes)) {
            Response::forbidden('Insufficient permissions');
        }
        
        return $payload;
    }
    
    public function getProfile() {
        $auth = $this->requireAuth(['user']);
        
        try {
            $profile = $this->userModel->getProfile($auth['id']);
            
            if (!$profile) {
                Response::notFound('Profile not found');
            }
            
            Response::success('Profile retrieved successfully', $profile);
            
        } catch (Exception $e) {
            Response::serverError('Failed to get profile: ' . $e->getMessage());
        }
    }
    
    public function updateProfile() {
        $auth = $this->requireAuth(['user']);
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (empty($input)) {
            Response::error('No data provided for update', null, 400);
        }
        
        // Remove sensitive fields that shouldn't be updated via this endpoint
        unset($input['id'], $input['email'], $input['password'], $input['password_hash']);
        
        try {
            $updated = $this->userModel->update($auth['id'], $input);
            
            if (!$updated) {
                Response::error('No valid fields provided for update', null, 400);
            }
            
            // Get updated profile
            $profile = $this->userModel->getProfile($auth['id']);
            
            Response::success('Profile updated successfully', $profile);
            
        } catch (Exception $e) {
            Response::serverError('Failed to update profile: ' . $e->getMessage());
        }
    }
    
    public function getPublicProfile($userId) {
        if (!is_numeric($userId)) {
            Response::error('Invalid user ID', null, 400);
        }
        
        try {
            $profile = $this->userModel->getPublicProfile((int)$userId);
            
            if (!$profile) {
                Response::notFound('User not found');
            }
            
            Response::success('User profile retrieved successfully', $profile);
            
        } catch (Exception $e) {
            Response::serverError('Failed to get user profile: ' . $e->getMessage());
        }
    }
    
    public function changePassword() {
        $auth = $this->requireAuth(['user']);
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (empty($input['current_password']) || empty($input['new_password'])) {
            Response::error('Current password and new password are required', null, 400);
        }
        
        if (strlen($input['new_password']) < 6) {
            Response::error('New password must be at least 6 characters long', null, 400);
        }
        
        try {
            // Get current user
            $user = $this->userModel->findById($auth['id']);
            
            if (!$user || !password_verify($input['current_password'], $user['password_hash'])) {
                Response::error('Current password is incorrect', null, 400);
            }
            
            // Update password
            $newPasswordHash = password_hash($input['new_password'], PASSWORD_DEFAULT);
            $this->userModel->update($auth['id'], ['password_hash' => $newPasswordHash]);
            
            Response::success('Password changed successfully');
            
        } catch (Exception $e) {
            Response::serverError('Failed to change password: ' . $e->getMessage());
        }
    }
    
    public function getDashboard() {
        $auth = $this->requireAuth(['user']);
        
        try {
            $dashboardData = $this->userModel->getDashboardData($auth['id']);
            
            Response::success('Dashboard data retrieved successfully', $dashboardData);
            
        } catch (Exception $e) {
            Response::serverError('Failed to get dashboard data: ' . $e->getMessage());
        }
    }
}
?>