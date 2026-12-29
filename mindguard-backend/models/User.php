<?php

require_once __DIR__ . '/../config/database.php';

class User {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    public function create($data) {
        $sql = "INSERT INTO users (
            full_name, email, password_hash, age, gender, 
            company_name, employee_id, department, company_id,
            emergency_contact_name, emergency_contact_number
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        try {
            $this->db->query($sql, [
                $data['full_name'],
                $data['email'],
                $data['password_hash'],
                $data['age'] ?? null,
                $data['gender'] ?? null,
                $data['company_name'] ?? null,
                $data['employee_id'] ?? null,
                $data['department'] ?? null,
                $data['company_id'] ?? null,
                $data['emergency_contact_name'] ?? null,
                $data['emergency_contact_number'] ?? null
            ]);
            
            return $this->db->lastInsertId();
        } catch (Exception $e) {
            throw new Exception("Failed to create user: " . $e->getMessage());
        }
    }
    
    public function findByEmail($email) {
        $sql = "SELECT * FROM users WHERE email = ? AND is_active = 1";
        return $this->db->fetch($sql, [$email]);
    }
    
    public function findById($id) {
        $sql = "SELECT * FROM users WHERE id = ? AND is_active = 1";
        return $this->db->fetch($sql, [$id]);
    }
    
    public function emailExists($email) {
        $sql = "SELECT COUNT(*) as count FROM users WHERE email = ?";
        $result = $this->db->fetch($sql, [$email]);
        return $result['count'] > 0;
    }
    
    public function companyExists($companyId) {
        $sql = "SELECT COUNT(*) as count FROM companies WHERE company_id = ?";
        $result = $this->db->fetch($sql, [$companyId]);
        return $result['count'] > 0;
    }
    
    public function getProfile($id) {
        $sql = "SELECT 
            id, full_name, email, age, gender, company_name, 
            employee_id, department, company_id, emergency_contact_name, 
            emergency_contact_number, avatar_url, created_at, updated_at
        FROM users WHERE id = ? AND is_active = 1";
        
        return $this->db->fetch($sql, [$id]);
    }
    
    public function getPublicProfile($id) {
        $sql = "SELECT 
            id, full_name, company_name, department, avatar_url, created_at
        FROM users WHERE id = ? AND is_active = 1";
        
        return $this->db->fetch($sql, [$id]);
    }
    
    public function update($id, $data) {
        $allowedFields = [
            'full_name', 'age', 'gender', 'company_name', 'employee_id',
            'department', 'company_id', 'emergency_contact_name', 
            'emergency_contact_number', 'avatar_url'
        ];
        
        $updateFields = [];
        $params = [];
        
        foreach ($data as $field => $value) {
            if (in_array($field, $allowedFields)) {
                $updateFields[] = "$field = ?";
                $params[] = $value;
            }
        }
        
        if (empty($updateFields)) {
            return false;
        }
        
        $params[] = $id;
        $sql = "UPDATE users SET " . implode(', ', $updateFields) . " WHERE id = ?";
        
        try {
            $this->db->query($sql, $params);
            return true;
        } catch (Exception $e) {
            throw new Exception("Failed to update user: " . $e->getMessage());
        }
    }
    
    public function getDashboardData($userId) {
        try {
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
            
            $lastAssessment = $this->db->fetch($lastAssessmentSql, [$userId]);
            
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
            
            $recentActivities = $this->db->fetchAll($recentActivitiesSql, [$userId]);
            
            // Check if user has any assessments
            $hasAssessments = !empty($lastAssessment);
            
            return [
                'last_assessment' => $lastAssessment,
                'recent_activities' => $recentActivities ?: [],
                'has_assessments' => $hasAssessments
            ];
            
        } catch (Exception $e) {
            throw new Exception("Failed to get dashboard data: " . $e->getMessage());
        }
    }
}
?>