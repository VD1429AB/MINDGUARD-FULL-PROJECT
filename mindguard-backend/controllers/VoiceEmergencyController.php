<?php
/**
 * Voice Emergency Controller
 * 
 * Handles voice message recording for emergency calls:
 * 1. Receives audio file from the Android or web app
 * 2. Transcribes using OpenAI Whisper API
 * 3. Triggers Twilio call with dynamic message
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../utils/JWT.php';
require_once __DIR__ . '/../utils/Env.php';

class VoiceEmergencyController {
    
    private $db;
    private $openaiApiKey;
    private $twimlBinUrl;
    
    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
        Env::load();
        $this->openaiApiKey = Env::get('OPENAI_API_KEY');
        $this->twimlBinUrl = Env::get('TWILIO_TWIML_BIN_URL');
    }
    
    /**
     * Handle voice emergency call with transcription
     */
    public function handleVoiceEmergency() {
        try {
            // Verify JWT token
            $userData = $this->verifyToken();
            if (!$userData) {
                Response::error('Unauthorized', 401);
                return;
            }
            
            // Check if audio file was uploaded
            if (!isset($_FILES['audio']) || $_FILES['audio']['error'] !== UPLOAD_ERR_OK) {
                Response::error('No audio file uploaded or upload error', 400);
                return;
            }
            
            // Get session_id from POST data
            $sessionId = $_POST['session_id'] ?? null;
            if (!$sessionId) {
                Response::error('Session ID required', 400);
                return;
            }
            
            // Get user details
            $userDetails = $this->getUserDetails($userData['id']);
            if (!$userDetails || !$userDetails['emergency_contact_number']) {
                Response::error('No emergency contact configured', 400);
                return;
            }
            
            // Get session details for stress score
            $sessionDetails = $this->getSessionDetails($sessionId);
            $stressScore = $sessionDetails['total_score'] ?? 0;
            
            // Step 1: Transcribe audio with Whisper
            $audioFile = $_FILES['audio']['tmp_name'];
            $audioSize = $_FILES['audio']['size'] ?? 0;
            $audioExtension = strtolower(pathinfo(basename($_FILES['audio']['name'] ?? 'emergency.m4a'), PATHINFO_EXTENSION));
            $audioFormats = [
                'm4a' => ['mime' => 'audio/mp4', 'extension' => 'm4a'],
                'mp4' => ['mime' => 'audio/mp4', 'extension' => 'mp4'],
                'webm' => ['mime' => 'audio/webm', 'extension' => 'webm'],
                'ogg' => ['mime' => 'audio/ogg', 'extension' => 'ogg'],
                'wav' => ['mime' => 'audio/wav', 'extension' => 'wav'],
                'mp3' => ['mime' => 'audio/mpeg', 'extension' => 'mp3'],
                'mpeg' => ['mime' => 'audio/mpeg', 'extension' => 'mpeg'],
                'mpga' => ['mime' => 'audio/mpeg', 'extension' => 'mpga'],
                'flac' => ['mime' => 'audio/flac', 'extension' => 'flac']
            ];
            if (!isset($audioFormats[$audioExtension])) {
                Response::error('Unsupported audio recording format', 400);
                return;
            }
            
            // Only try transcription if file has content (not empty/silent)
            $transcription = null;
            if ($audioSize > 1000) { // More than 1KB means actual audio
                $transcription = $this->transcribeWithWhisper(
                    $audioFile,
                    $audioFormats[$audioExtension]['mime'],
                    $audioFormats[$audioExtension]['extension']
                );
            }
            
            if (!$transcription) {
                // Dynamic fallback message with user name and stress score
                $userName = $userDetails['full_name'] ?? 'A user';
                $transcription = "This is an emergency alert from MindGuard. {$userName} has completed a stress assessment with a score of {$stressScore} out of 100, indicating high stress levels. Please check on them immediately. They may need your support right now.";
            }
            
            // Step 2: Make Twilio call with dynamic message
            $callResult = $this->makeEmergencyCallWithMessage(
                $userDetails['emergency_contact_number'],
                $userDetails['full_name'],
                $transcription
            );
            
            // Step 3: Log the emergency call
            $this->logVoiceEmergencyCall(
                $userData['id'],
                $sessionId,
                $userDetails['emergency_contact_number'],
                $callResult['call_sid'] ?? null,
                $transcription,
                $stressScore
            );
            
            $responseMessage = $callResult['success'] 
                ? 'Emergency call initiated with your voice message' 
                : 'Emergency call failed - please contact manually';
            
            Response::success($responseMessage, [
                'call_initiated' => $callResult['success'],
                'call_sid' => $callResult['call_sid'] ?? null,
                'transcription' => $transcription,
                'emergency_contact' => $userDetails['emergency_contact_number'],
                'message' => $responseMessage
            ]);
            
        } catch (Exception $e) {
            error_log("Voice Emergency Error: " . $e->getMessage());
            Response::error('Failed to process voice emergency: ' . $e->getMessage(), 500);
        }
    }
    
    /**
     * Transcribe audio using Qubrid Whisper API (or fallback to OpenAI)
     */
    private function transcribeWithWhisper($audioFilePath, $audioMimeType, $audioExtension) {
        if (!$this->openaiApiKey) {
            error_log("API key not configured");
            return null;
        }
        
        // Try Qubrid API first (if key starts with k_), otherwise use OpenAI
        $useQubrid = strpos($this->openaiApiKey, 'k_') === 0;
        
        try {
            $curl = curl_init();
            
            // Prepare the file for upload
            $cFile = new CURLFile($audioFilePath, $audioMimeType, 'audio.' . $audioExtension);
            
            if ($useQubrid) {
                // Qubrid API
                $postFields = [
                    'file' => $cFile,
                    'model' => 'openai/whisper-large-v3'
                ];
                $apiUrl = 'https://platform.qubrid.com/api/v1/qubridai/audio/transcribe';
            } else {
                // OpenAI API
                $postFields = [
                    'file' => $cFile,
                    'model' => 'whisper-1',
                    'language' => 'en'
                ];
                $apiUrl = 'https://api.openai.com/v1/audio/transcriptions';
            }
            
            curl_setopt_array($curl, [
                CURLOPT_URL => $apiUrl,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $postFields,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $this->openaiApiKey
                ],
                CURLOPT_TIMEOUT => 60
            ]);
            
            $response = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $error = curl_error($curl);
            curl_close($curl);
            
            if ($error) {
                error_log("Whisper API cURL error: " . $error);
                return null;
            }
            
            if ($httpCode !== 200) {
                error_log("Whisper API HTTP error: " . $httpCode . " - " . $response);
                return null;
            }
            
            $data = json_decode($response, true);
            error_log("Whisper API response: " . json_encode($data));
            return $data['text'] ?? null;
            
        } catch (Exception $e) {
            error_log("Whisper transcription error: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Make emergency call with dynamic voice message using TwiML Bin
     */
    private function makeEmergencyCallWithMessage($emergencyNumber, $username, $message) {
        try {
            $accountSid = Env::get('TWILIO_ACCOUNT_SID');
            $authToken = Env::get('TWILIO_AUTH_TOKEN');
            $twilioNumber = Env::get('TWILIO_PHONE_NUMBER');
            
            if (!$accountSid || !$authToken || !$twilioNumber) {
                throw new Exception('Twilio credentials not configured');
            }
            
            // Format phone number
            $emergencyNumber = $this->formatPhoneNumber($emergencyNumber);
            
            // Build TwiML URL - use TwiML Bin if configured, otherwise use inline TwiML
            if ($this->twimlBinUrl) {
                $twimlUrl = $this->twimlBinUrl . '?' . http_build_query([
                    'dynamic_message' => $message,
                    'username' => $username
                ]);
                
                // Make Twilio API call with URL
                $curl = curl_init();
                
                $postFields = http_build_query([
                    'To' => $emergencyNumber,
                    'From' => $twilioNumber,
                    'Url' => $twimlUrl,
                    'Method' => 'GET'
                ]);
            } else {
                // Use inline TwiML (no external URL needed)
                $twiml = '<?xml version="1.0" encoding="UTF-8"?>' .
                         '<Response>' .
                         '<Say voice="alice" language="en-US">Emergency Alert from MindGuard. The user ' . htmlspecialchars($username) . ' has sent the following message:</Say>' .
                         '<Pause length="1"/>' .
                         '<Say voice="alice" language="en-US">' . htmlspecialchars($message) . '</Say>' .
                         '<Pause length="1"/>' .
                         '<Say voice="alice" language="en-US">Please check on them immediately. This is an automated emergency alert.</Say>' .
                         '<Hangup/>' .
                         '</Response>';
                
                // Make Twilio API call with inline TwiML
                $curl = curl_init();
                
                $postFields = http_build_query([
                    'To' => $emergencyNumber,
                    'From' => $twilioNumber,
                    'Twiml' => $twiml
                ]);
            }
            
            curl_setopt_array($curl, [
                CURLOPT_URL => "https://api.twilio.com/2010-04-01/Accounts/{$accountSid}/Calls.json",
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $postFields,
                CURLOPT_USERPWD => "{$accountSid}:{$authToken}",
                CURLOPT_TIMEOUT => 30
            ]);
            
            $response = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $error = curl_error($curl);
            curl_close($curl);
            
            if ($error) {
                error_log("Twilio API cURL error: " . $error);
                return ['success' => false, 'error' => $error];
            }
            
            $data = json_decode($response, true);
            
            if ($httpCode >= 200 && $httpCode < 300 && isset($data['sid'])) {
                return [
                    'success' => true,
                    'call_sid' => $data['sid']
                ];
            } else {
                error_log("Twilio API error: " . $response);
                return [
                    'success' => false,
                    'error' => $data['message'] ?? 'Unknown error'
                ];
            }
            
        } catch (Exception $e) {
            error_log("Emergency call error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * Format phone number to E.164 format
     */
    private function formatPhoneNumber($phoneNumber) {
        $cleaned = preg_replace('/[^0-9+]/', '', $phoneNumber);
        
        // If already has + prefix, return as is
        if (strpos($cleaned, '+') === 0) {
            return $cleaned;
        }
        
        // If starts with 91 (India), add +
        if (strpos($cleaned, '91') === 0 && strlen($cleaned) >= 12) {
            return '+' . $cleaned;
        }
        
        // If 10 digits, assume Indian number
        if (strlen($cleaned) == 10) {
            return '+91' . $cleaned;
        }
        
        return '+' . $cleaned;
    }
    
    /**
     * Log voice emergency call to database
     */
    private function logVoiceEmergencyCall($userId, $sessionId, $emergencyContact, $callSid, $transcription, $stressScore = 0) {
        // Ensure call_sid is not null (database requires it)
        $callSidValue = $callSid ?: 'PENDING_' . time();
        
        try {
            // Try to insert with voice_transcription column (if migration was run)
            $stmt = $this->db->prepare("
                INSERT INTO emergency_calls 
                (user_id, session_id, emergency_contact, call_sid, stress_score, username, voice_transcription, call_type) 
                VALUES (?, ?, ?, ?, ?, 'Voice Emergency', ?, 'voice')
            ");
            $stmt->execute([$userId, $sessionId, $emergencyContact, $callSidValue, $stressScore, $transcription]);
            error_log("Voice emergency call logged with transcription");
        } catch (Exception $e) {
            error_log("Insert with voice_transcription failed: " . $e->getMessage());
            // Fallback: insert without voice_transcription column (for backwards compatibility)
            try {
                $stmt = $this->db->prepare("
                    INSERT INTO emergency_calls 
                    (user_id, session_id, emergency_contact, call_sid, stress_score, username) 
                    VALUES (?, ?, ?, ?, ?, 'Voice Emergency')
                ");
                $stmt->execute([$userId, $sessionId, $emergencyContact, $callSidValue, $stressScore]);
                error_log("Voice emergency call logged without transcription (fallback)");
            } catch (Exception $e2) {
                error_log("Failed to log voice emergency call (fallback): " . $e2->getMessage());
            }
        }
        
        // Update chat session - use session_id column (primary key of chat_sessions)
        if ($callSid) {
            try {
                $updateStmt = $this->db->prepare("
                    UPDATE chat_sessions 
                    SET emergency_called_at = NOW(), emergency_call_sid = ? 
                    WHERE session_id = ?
                ");
                $updateStmt->execute([$callSid, $sessionId]);
                error_log("Chat session updated with emergency call info");
            } catch (Exception $e) {
                error_log("Failed to update chat session: " . $e->getMessage());
            }
        }
    }
    
    /**
     * Get session details including stress score
     */
    private function getSessionDetails($sessionId) {
        $stmt = $this->db->prepare("
            SELECT session_id, user_id, total_score, status 
            FROM chat_sessions WHERE session_id = ?
        ");
        $stmt->execute([$sessionId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    /**
     * Get user details including emergency contact
     */
    private function getUserDetails($userId) {
        $stmt = $this->db->prepare("
            SELECT id, full_name, email, emergency_contact_number 
            FROM users WHERE id = ?
        ");
        $stmt->execute([$userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    /**
     * Verify JWT token and return user data
     */
    private function verifyToken() {
        $headers = getallheaders();
        $authHeader = $headers['Authorization'] ?? '';
        
        if (!$authHeader || !str_starts_with($authHeader, 'Bearer ')) {
            return null;
        }
        
        $token = substr($authHeader, 7);
        return JWT::decode($token);
    }
}

// Handle the request
$controller = new VoiceEmergencyController();
$controller->handleVoiceEmergency();
