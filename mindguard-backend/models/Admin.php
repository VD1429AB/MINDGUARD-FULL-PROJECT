<?php

require_once __DIR__ . '/../config/database.php';

class Admin {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    public function findByEmail($email) {
        $sql = "SELECT * FROM admins WHERE email = ? AND is_active = 1";
        return $this->db->fetch($sql, [$email]);
    }
    
    public function findById($id) {
        $sql = "SELECT * FROM admins WHERE id = ? AND is_active = 1";
        return $this->db->fetch($sql, [$id]);
    }
    
    public function verifyCredentials($email, $password, $companyId, $secretCode) {
        $admin = $this->findByEmail($email);
        
        if (!$admin) {
            return false;
        }
        
        // Verify password
        if (!password_verify($password, $admin['password_hash'])) {
            return false;
        }
        
        // Verify company ID
        if ($admin['company_id'] !== $companyId) {
            return false;
        }
        
        // Verify secret code
        if (!password_verify($secretCode, $admin['secret_code_hash'])) {
            return false;
        }
        
        return $admin;
    }
    
    public function getProfile($id) {
        $sql = "SELECT 
            id, full_name, email, company_id, permissions, 
            created_at, updated_at
        FROM admins WHERE id = ? AND is_active = 1";
        
        return $this->db->fetch($sql, [$id]);
    }
    
    public function create($data) {
        $sql = "INSERT INTO admins (
            full_name, email, password_hash, company_id, secret_code_hash, permissions
        ) VALUES (?, ?, ?, ?, ?, ?)";
        
        try {
            $this->db->query($sql, [
                $data['full_name'],
                $data['email'],
                $data['password_hash'],
                $data['company_id'],
                $data['secret_code_hash'],
                $data['permissions'] ?? null
            ]);
            
            return $this->db->lastInsertId();
        } catch (Exception $e) {
            throw new Exception("Failed to create admin: " . $e->getMessage());
        }
    }
    
    public function emailExists($email) {
        $sql = "SELECT COUNT(*) as count FROM admins WHERE email = ?";
        $result = $this->db->fetch($sql, [$email]);
        return $result['count'] > 0;
    }
    
    public function getAllUsers($limit = 50, $offset = 0, $search = '') {
        $sql = "SELECT 
            id, full_name, email, company_name, department, 
            is_active, created_at
        FROM users";
        
        $params = [];
        
        if (!empty($search)) {
            $sql .= " WHERE full_name LIKE ? OR email LIKE ? OR company_name LIKE ?";
            $searchTerm = "%$search%";
            $params = [$searchTerm, $searchTerm, $searchTerm];
        }
        
        $sql .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        return $this->db->fetchAll($sql, $params);
    }
    
    public function getUserCount($search = '') {
        $sql = "SELECT COUNT(*) as count FROM users";
        $params = [];
        
        if (!empty($search)) {
            $sql .= " WHERE full_name LIKE ? OR email LIKE ? OR company_name LIKE ?";
            $searchTerm = "%$search%";
            $params = [$searchTerm, $searchTerm, $searchTerm];
        }
        
        $result = $this->db->fetch($sql, $params);
        return $result['count'];
    }
}
?>