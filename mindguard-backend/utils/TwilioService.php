<?php

require_once __DIR__ . '/Env.php';
require_once __DIR__ . '/TwilioHTTP.php';

// Try to load Twilio SDK, fallback to HTTP if not available
$useTwilioSDK = false;
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
    $useTwilioSDK = true;
}

// Use statement must be at top level
if ($useTwilioSDK && class_exists('Twilio\Rest\Client')) {
    // SDK is available
} else {
    $useTwilioSDK = false;
}

class TwilioService {
    private $accountSid;
    private $authToken;
    private $twilioNumber;
    private $client;
    private $httpService;
    private $useSDK;
    
    public function __construct() {
        Env::load();
        
        $this->accountSid = Env::get('TWILIO_ACCOUNT_SID');
        $this->authToken = Env::get('TWILIO_AUTH_TOKEN');
        $this->twilioNumber = Env::get('TWILIO_PHONE_NUMBER');
        
        if (!$this->accountSid || !$this->authToken || !$this->twilioNumber) {
            throw new Exception('Twilio credentials not configured properly');
        }
        
        // Try to use SDK first, fallback to HTTP
        global $useTwilioSDK;
        $this->useSDK = $useTwilioSDK;
        
        if ($this->useSDK) {
            $this->client = new \Twilio\Rest\Client($this->accountSid, $this->authToken);
        } else {
            $this->httpService = new TwilioHTTP();
        }
    }
    
    /**
     * Make emergency call to specified number
     * 
     * @param string $emergencyNumber The number to call
     * @param string $username The user's name for the message
     * @return string Call SID if successful
     * @throws Exception if call fails
     */
    public function makeEmergencyCall($emergencyNumber, $username) {
        if ($this->useSDK) {
            return $this->makeCallWithSDK($emergencyNumber, $username);
        } else {
            return $this->httpService->makeEmergencyCall($emergencyNumber, $username);
        }
    }
    
    /**
     * Make call using Twilio SDK
     */
    private function makeCallWithSDK($emergencyNumber, $username) {
        try {
            // Clean phone number format
            $emergencyNumber = $this->formatPhoneNumber($emergencyNumber);
            
            // Create webhook URL with username parameter
            $webhookUrl = Env::get('APP_URL') . '/twilio/voice_message.php?username=' . urlencode($username);
            
            // Make the call
            $call = $this->client->calls->create(
                $emergencyNumber, // To number
                $this->twilioNumber, // From number (your Twilio number)
                [
                    'url' => $webhookUrl,
                    'method' => 'POST',
                    'timeout' => 60,
                    'record' => false // No recording needed
                ]
            );
            
            return $call->sid;
            
        } catch (Exception $e) {
            error_log("Twilio SDK Emergency Call Error: " . $e->getMessage());
            throw new Exception("Failed to make emergency call: " . $e->getMessage());
        }
    }
    
    /**
     * Format phone number to E.164 format
     * 
     * @param string $phoneNumber
     * @return string Formatted phone number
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
     * Get call status
     * 
     * @param string $callSid
     * @return string Call status
     */
    public function getCallStatus($callSid) {
        try {
            $call = $this->client->calls($callSid)->fetch();
            return $call->status;
        } catch (Exception $e) {
            error_log("Error fetching call status: " . $e->getMessage());
            return 'unknown';
        }
    }
    
    /**
     * Test Twilio connection
     * 
     * @return bool True if connection is working
     */
    public function testConnection() {
        if ($this->useSDK) {
            try {
                // Try to fetch account info
                $account = $this->client->api->v2010->accounts($this->accountSid)->fetch();
                return $account->status === 'active';
            } catch (Exception $e) {
                error_log("Twilio SDK connection test failed: " . $e->getMessage());
                return false;
            }
        } else {
            return $this->httpService->testConnection();
        }
    }
}