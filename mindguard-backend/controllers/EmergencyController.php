<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../utils/TwilioService.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../utils/JWT.php';

class EmergencyController {
    private $db;
    private $twilioService;
    
    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
        $this->twilioService = new TwilioService();
    }
    
    /**
     * Trigger emergency call when stress level is high
     * This method returns immediately and triggers the call asynchronously
     * 
     * @param int $userId
     * @param int $sessionId
     * @param float $stressScore
     * @param string $username
     * @return bool Success status (returns true immediately, call happens after 20 seconds)
     */
    public function triggerEmergencyCall($userId, $sessionId, $stressScore, $username) {
        try {
            // Get user's emergency contact
            $emergencyContact = $this->getUserEmergencyContact($userId);
            
            if (!$emergencyContact) {
                error_log("No emergency contact found for user ID: $userId");
                return false;
            }
            
            // Return true immediately - the actual call will be made
            // The 20-second delay will be handled by the app UI
            // Make the emergency call immediately (no delay on backend)
            $callSid = $this->twilioService->makeEmergencyCall($emergencyContact, $username);
            
            // Log the emergency call
            $this->logEmergencyCall($userId, $sessionId, $emergencyContact, $callSid, $stressScore, $username);
            
            // Update chat session
            $this->updateChatSession($sessionId, $callSid);
            
            return true;
            
        } catch (Exception $e) {
            error_log("Emergency call trigger failed: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get user's emergency contact
     * 
     * @param int $userId
     * @return string|null Emergency contact number
     */
    private function getUserEmergencyContact($userId) {
        $stmt = $this->db->prepare("SELECT emergency_contact_number FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$result || !$result['emergency_contact_number']) {
            return null;
        }
        
        // Format phone number to ensure +91 prefix for Indian numbers
        $phoneNumber = $result['emergency_contact_number'];
        return $this->formatIndianPhoneNumber($phoneNumber);
    }
    
    /**
     * Format phone number to ensure +91 prefix for Indian numbers
     * 
     * @param string $phoneNumber
     * @return string Formatted phone number with +91 prefix
     */
    private function formatIndianPhoneNumber($phoneNumber) {
        // Remove all non-numeric characters except +
        $cleaned = preg_replace('/[^0-9+]/', '', $phoneNumber);
        
        // If already has +91, return as is
        if (strpos($cleaned, '+91') === 0) {
            return $cleaned;
        }
        
        // If starts with 91 (without +), add +
        if (strpos($cleaned, '91') === 0 && strlen($cleaned) >= 12) {
            return '+' . $cleaned;
        }
        
        // If starts with 0, remove it and add +91
        if (strpos($cleaned, '0') === 0) {
            $cleaned = substr($cleaned, 1);
        }
        
        // If it's a 10-digit Indian number, add +91
        if (strlen($cleaned) == 10 && is_numeric($cleaned)) {
            return '+91' . $cleaned;
        }
        
        // If already has + prefix (other country), return as is
        if (strpos($cleaned, '+') === 0) {
            return $cleaned;
        }
        
        // Default: assume Indian number and add +91
        return '+91' . $cleaned;
    }
    
    /**
     * Log emergency call in database
     */
    private function logEmergencyCall($userId, $sessionId, $emergencyContact, $callSid, $stressScore, $username) {
        $stmt = $this->db->prepare("
            INSERT INTO emergency_calls 
            (user_id, session_id, emergency_contact, call_sid, stress_score, username) 
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([$userId, $sessionId, $emergencyContact, $callSid, $stressScore, $username]);
    }
    
    /**
     * Update chat session with emergency call info
     */
    private function updateChatSession($sessionId, $callSid) {
        $stmt = $this->db->prepare("
            UPDATE chat_sessions 
            SET is_high_stress_triggered = 1, 
                emergency_called_at = NOW(), 
                emergency_call_sid = ? 
            WHERE session_id = ?
        ");
        
        $stmt->execute([$callSid, $sessionId]);
    }
    
    /**
     * Update user's emergency contact
     * 
     * @param int $userId
     * @param string $emergencyContact
     * @return bool Success status
     */
    public function updateEmergencyContact($userId, $emergencyContact) {
        try {
            $stmt = $this->db->prepare("UPDATE users SET emergency_contact = ? WHERE id = ?");
            $result = $stmt->execute([$emergencyContact, $userId]);
            
            return $result;
        } catch (Exception $e) {
            error_log("Failed to update emergency contact: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get emergency call history for user
     * 
     * @param int $userId
     * @return array Emergency call history
     */
    public function getEmergencyHistory($userId) {
        $stmt = $this->db->prepare("
            SELECT ec.*, cs.created_at as session_date 
            FROM emergency_calls ec 
            JOIN chat_sessions cs ON ec.session_id = cs.id 
            WHERE ec.user_id = ? 
            ORDER BY ec.called_at DESC 
            LIMIT 10
        ");
        
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * Check if stress score triggers emergency call
     * 
     * @param float $stressScore
     * @return bool True if emergency should be triggered
     */
    public function shouldTriggerEmergency($stressScore) {
        return $stressScore > 80;
    }
}