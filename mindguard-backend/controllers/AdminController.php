<?php

require_once __DIR__ . '/../models/Admin.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../utils/JWT.php';
require_once __DIR__ . '/../utils/Response.php';

class AdminController {
    private $adminModel;
    private $userModel;
    
    public function __construct() {
        $this->adminModel = new Admin();
        $this->userModel = new User();
    }
    
    private function requireAdminAuth() {
        $token = JWT::getTokenFromHeader();
        
        if (!$token) {
            Response::unauthorized('Authorization token required');
        }
        
        $payload = JWT::decode($token);
        
        if (!$payload) {
            Response::unauthorized('Invalid or expired token');
        }
        
        if ($payload['type'] !== 'admin') {
            Response::forbidden('Admin access required');
        }
        
        return $payload;
    }
    
    public function getProfile() {
        $auth = $this->requireAdminAuth();
        
        try {
            $profile = $this->adminModel->getProfile($auth['id']);
            
            if (!$profile) {
                Response::notFound('Admin profile not found');
            }
            
            Response::success('Admin profile retrieved successfully', $profile);
            
        } catch (Exception $e) {
            Response::serverError('Failed to get admin profile: ' . $e->getMessage());
        }
    }
    
    public function getDashboard() {
        $auth = $this->requireAdminAuth();
        
        try {
            // Get dashboard statistics
            $totalUsers = $this->adminModel->getUserCount();
            $recentUsers = $this->adminModel->getAllUsers(5, 0); // Last 5 users
            
            $dashboardData = [
                'total_users' => $totalUsers,
                'recent_users' => $recentUsers,
                'admin_info' => [
                    'id' => $auth['id'],
                    'email' => $auth['email'],
                    'company_id' => $auth['company_id']
                ]
            ];
            
            Response::success('Dashboard data retrieved successfully', $dashboardData);
            
        } catch (Exception $e) {
            Response::serverError('Failed to get dashboard data: ' . $e->getMessage());
        }
    }
    
    public function getAllUsers() {
        $auth = $this->requireAdminAuth();
        
        // Get query parameters
        $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
        $limit = isset($_GET['limit']) ? min(100, max(1, (int)$_GET['limit'])) : 20;
        $search = $_GET['search'] ?? '';
        
        $offset = ($page - 1) * $limit;
        
        try {
            $users = $this->adminModel->getAllUsers($limit, $offset, $search);
            $totalUsers = $this->adminModel->getUserCount($search);
            $totalPages = ceil($totalUsers / $limit);
            
            Response::success('Users retrieved successfully', [
                'users' => $users,
                'pagination' => [
                    'current_page' => $page,
                    'total_pages' => $totalPages,
                    'total_users' => $totalUsers,
                    'per_page' => $limit
                ]
            ]);
            
        } catch (Exception $e) {
            Response::serverError('Failed to get users: ' . $e->getMessage());
        }
    }
    
    public function getUserDetails($userId) {
        $auth = $this->requireAdminAuth();
        
        if (!is_numeric($userId)) {
            Response::error('Invalid user ID', null, 400);
        }
        
        try {
            $user = $this->userModel->getProfile((int)$userId);
            
            if (!$user) {
                Response::notFound('User not found');
            }
            
            Response::success('User details retrieved successfully', $user);
            
        } catch (Exception $e) {
            Response::serverError('Failed to get user details: ' . $e->getMessage());
        }
    }
    
    public function createUser() {
        $auth = $this->requireAdminAuth();
        $input = json_decode(file_get_contents('php://input'), true);
        
        // Validate required fields
        if (empty($input['full_name']) || empty($input['email']) || empty($input['password'])) {
            Response::error('Full name, email, and password are required', null, 400);
        }
        
        try {
            // Check if email already exists
            if ($this->userModel->emailExists($input['email']) || $this->adminModel->emailExists($input['email'])) {
                Response::error('Email address is already registered', null, 409);
            }
            
            // Prepare user data
            $userData = [
                'full_name' => trim($input['full_name']),
                'email' => strtolower(trim($input['email'])),
                'password_hash' => password_hash($input['password'], PASSWORD_DEFAULT),
                'age' => !empty($input['age']) ? (int)$input['age'] : null,
                'gender' => $input['gender'] ?? null,
                'company_name' => $input['company_name'] ?? null,
                'employee_id' => $input['employee_id'] ?? null,
                'department' => $input['department'] ?? null,
                'company_id' => $input['company_id'] ?? null,
                'emergency_contact_name' => $input['emergency_contact_name'] ?? null,
                'emergency_contact_number' => $input['emergency_contact_number'] ?? null
            ];
            
            // Create user
            $userId = $this->userModel->create($userData);
            $user = $this->userModel->findById($userId);
            
            Response::success('User created successfully', [
                'user' => [
                    'id' => $user['id'],
                    'name' => $user['full_name'],
                    'email' => $user['email']
                ]
            ], 201);
            
        } catch (Exception $e) {
            Response::serverError('Failed to create user: ' . $e->getMessage());
        }
    }
    
    public function updateUser() {
        $auth = $this->requireAdminAuth();
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (empty($input['user_id'])) {
            Response::error('User ID is required', null, 400);
        }
        
        $userId = (int)$input['user_id'];
        unset($input['user_id'], $input['id'], $input['email'], $input['password']);
        
        try {
            $updated = $this->userModel->update($userId, $input);
            
            if (!$updated) {
                Response::error('No valid fields provided for update or user not found', null, 400);
            }
            
            $user = $this->userModel->getProfile($userId);
            
            Response::success('User updated successfully', $user);
            
        } catch (Exception $e) {
            Response::serverError('Failed to update user: ' . $e->getMessage());
        }
    }
}
?>