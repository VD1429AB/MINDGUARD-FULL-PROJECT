<?php

require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Admin.php';
require_once __DIR__ . '/../utils/JWT.php';
require_once __DIR__ . '/../utils/Response.php';

class AuthController {
    private $userModel;
    private $adminModel;
    
    public function __construct() {
        $this->userModel = new User();
        $this->adminModel = new Admin();
    }
    
    public function register() {
        // Debug: Log that we reached here
        file_put_contents(__DIR__ . '/../debug.log', date('[Y-m-d H:i:s] ') . "Register endpoint hit\n", FILE_APPEND);

        $input = json_decode(file_get_contents('php://input'), true);
        
        // Debug: Log input
        file_put_contents(__DIR__ . '/../debug.log', date('[Y-m-d H:i:s] ') . "Input: " . print_r($input, true) . "\n", FILE_APPEND);
        
        // Validate required fields
        if (empty($input['full_name']) || empty($input['email']) || empty($input['password'])) {
            Response::error('Full name, email, and password are required', null, 400);
        }
        
        // Validate email format
        if (!filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
            Response::error('Invalid email format', null, 400);
        }
        
        // Check password confirmation
        if (isset($input['confirm_password']) && $input['password'] !== $input['confirm_password']) {
            Response::error('Password confirmation does not match', null, 400);
        }
        
        // Validate password strength
        if (strlen($input['password']) < 6) {
            Response::error('Password must be at least 6 characters long', null, 400);
        }
        
        try {
            if ($this->userModel->emailExists($input['email']) || $this->adminModel->emailExists($input['email'])) {
                Response::error('Email address is already registered', null, 409);
            }
            
            // Verify company ID exists if provided
            if (!empty($input['company_id'])) {
                if (!$this->userModel->companyExists($input['company_id'])) {
                    Response::error('Invalid company ID. Please contact your administrator.', null, 400);
                }
            }
            
            // Prepare user data
            $userData = [
                'full_name' => trim($input['full_name']),
                'email' => strtolower(trim($input['email'])),
                'password_hash' => password_hash($input['password'], PASSWORD_DEFAULT),
                'age' => !empty($input['age']) ? (int)$input['age'] : null,
                'gender' => !empty($input['gender']) ? $input['gender'] : null,
                'company_name' => !empty($input['company_name']) ? $input['company_name'] : null,
                'employee_id' => !empty($input['employee_id']) ? $input['employee_id'] : null,
                'department' => !empty($input['department']) ? $input['department'] : null,
                'company_id' => !empty($input['company_id']) ? $input['company_id'] : null,
                'emergency_contact_name' => !empty($input['emergency_contact_name']) ? $input['emergency_contact_name'] : null,
                'emergency_contact_number' => !empty($input['emergency_contact_number']) ? $input['emergency_contact_number'] : null
            ];
            
            // Create user
            $userId = $this->userModel->create($userData);
            
            // Get created user data
            $user = $this->userModel->findById($userId);
            
            Response::success('User registered successfully', [
                'user' => [
                    'id' => $user['id'],
                    'name' => $user['full_name'],
                    'email' => $user['email'],
                    'type' => 'user'
                ]
            ], 201);
            
        } catch (Exception $e) {
            file_put_contents(__DIR__ . '/../debug.log', date('[Y-m-d H:i:s] ') . "Register Error: " . $e->getMessage() . "\n", FILE_APPEND);
            
            if (strpos($e->getMessage(), 'Integrity constraint violation') !== false && strpos($e->getMessage(), 'company_id') !== false) {
                 Response::error('Invalid Company ID provided', null, 400);
            }
            
            Response::serverError('Registration failed: ' . $e->getMessage());
        }
    }
    
    public function login() {
        $input = json_decode(file_get_contents('php://input'), true);
        
        // Validate required fields
        if (empty($input['email']) || empty($input['password'])) {
            Response::error('Email and password are required', null, 400);
        }
        
        $email = strtolower(trim($input['email']));
        $password = $input['password'];
        
        try {
            // Check if this is an admin login (has company_id and secret_code)
            if (isset($input['company_id']) && isset($input['secret_code'])) {
                return $this->loginAdmin($email, $password, $input['company_id'], $input['secret_code']);
            }
            
            // Regular user login
            return $this->loginUser($email, $password);
            
        } catch (Exception $e) {
            Response::serverError('Login failed: ' . $e->getMessage());
        }
    }
    
    private function loginUser($email, $password) {
        $user = $this->userModel->findByEmail($email);
        
        if (!$user || !password_verify($password, $user['password_hash'])) {
            Response::unauthorized('Invalid credentials');
        }
        
        // Generate JWT token
        $tokenPayload = [
            'id' => $user['id'],
            'email' => $user['email'],
            'type' => 'user'
        ];
        
        $token = JWT::encode($tokenPayload);
        
        Response::success('Login successful', [
            'token' => $token,
            'user' => [
                'id' => $user['id'],
                'name' => $user['full_name'],
                'email' => $user['email'],
                'type' => 'user'
            ]
        ]);
    }
    
    private function loginAdmin($email, $password, $companyId, $secretCode) {
        $admin = $this->adminModel->verifyCredentials($email, $password, $companyId, $secretCode);
        
        if (!$admin) {
            Response::unauthorized('Invalid admin credentials');
        }
        
        // Generate JWT token
        $tokenPayload = [
            'id' => $admin['id'],
            'email' => $admin['email'],
            'type' => 'admin',
            'company_id' => $admin['company_id']
        ];
        
        $token = JWT::encode($tokenPayload);
        
        Response::success('Admin login successful', [
            'token' => $token,
            'user' => [
                'id' => $admin['id'],
                'name' => $admin['full_name'],
                'email' => $admin['email'],
                'type' => 'admin',
                'company_id' => $admin['company_id']
            ]
        ]);
    }
    
    public function logout() {
        // For JWT, logout is handled client-side by removing the token
        // Here we could implement token blacklisting if needed
        Response::success('Logged out successfully');
    }
}
?>