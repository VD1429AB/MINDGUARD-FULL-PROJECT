<?php

/**
 * HTTP-based Twilio service that doesn't require the SDK
 * Backup solution for emergency calls
 */
class TwilioHTTP {
    private $accountSid;
    private $authToken;
    private $twilioNumber;
    
    public function __construct() {
        $this->accountSid = $_ENV['TWILIO_ACCOUNT_SID'];
        $this->authToken = $_ENV['TWILIO_AUTH_TOKEN'];
        $this->twilioNumber = $_ENV['TWILIO_PHONE_NUMBER'];
        
        if (!$this->accountSid || !$this->authToken || !$this->twilioNumber) {
            throw new Exception('Twilio credentials not configured properly');
        }
    }
    
    /**
     * Make emergency call using HTTP API (no SDK required)
     */
    public function makeEmergencyCall($emergencyNumber, $username) {
        try {
            // Clean phone number format
            $emergencyNumber = $this->formatPhoneNumber($emergencyNumber);
            
            // Create webhook URL - must be publicly accessible
            $webhookUrl = 'https://mindguard-backend-production.up.railway.app/twilio/voice_message.php?username=' . urlencode($username);
            
            // Twilio API endpoint
            $url = "https://api.twilio.com/2010-04-01/Accounts/{$this->accountSid}/Calls.json";
            
            // POST data
            $postData = http_build_query([
                'To' => $emergencyNumber,
                'From' => $this->twilioNumber,
                'Url' => $webhookUrl,
                'Method' => 'POST'
            ]);
            
            // Use cURL for better reliability
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $postData,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_USERPWD => $this->accountSid . ':' . $this->authToken,
                CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
                CURLOPT_TIMEOUT => 30,
                CURLOPT_SSL_VERIFYPEER => true
            ]);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);
            
            if ($curlError) {
                throw new Exception('cURL error: ' . $curlError);
            }
            
            // Parse response
            $responseData = json_decode($response, true);
            
            // Log for debugging
            error_log("Twilio API Response (HTTP $httpCode): " . $response);
            
            if ($httpCode >= 200 && $httpCode < 300 && isset($responseData['sid'])) {
                return $responseData['sid'];
            } else {
                $errorMsg = $responseData['message'] ?? $responseData['error_message'] ?? 'Unknown error';
                $errorCode = $responseData['code'] ?? $responseData['error_code'] ?? $httpCode;
                throw new Exception("Twilio API error ($errorCode): $errorMsg");
            }
            
        } catch (Exception $e) {
            error_log("Twilio HTTP Emergency Call Error: " . $e->getMessage());
            throw new Exception("Failed to make emergency call: " . $e->getMessage());
        }
    }
    
    /**
     * Format phone number to E.164 format
     */
    private function formatPhoneNumber($phoneNumber) {
        // Remove all non-numeric characters
        $cleaned = preg_replace('/[^0-9]/', '', $phoneNumber);
        
        // Add +1 if it's a US number without country code
        if (strlen($cleaned) == 10) {
            $cleaned = '1' . $cleaned;
        }
        
        // Add + prefix
        return '+' . $cleaned;
    }
    
    /**
     * Test connection
     */
    public function testConnection() {
        try {
            $url = "https://api.twilio.com/2010-04-01/Accounts/{$this->accountSid}.json";
            
            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'header' => 'Authorization: Basic ' . base64_encode($this->accountSid . ':' . $this->authToken),
                    'timeout' => 10
                ]
            ]);
            
            $response = file_get_contents($url, false, $context);
            $data = json_decode($response, true);
            
            return isset($data['status']) && $data['status'] === 'active';
        } catch (Exception $e) {
            return false;
        }
    }
}