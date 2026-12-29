<?php
/**
 * MindGuard Backend Entry Point for Railway
 */

// Load environment variables
function loadEnv($path) {
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos($line, '#') === 0) continue;
        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            $_ENV[trim($key)] = trim($value);
        }
    }
}

loadEnv(__DIR__ . '/.env');

// Get the request URI and remove query parameters
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Remove leading slash
$uri = ltrim($uri, '/');

// Remove 'mindguard-backend/' prefix for XAMPP compatibility
if (strpos($uri, 'mindguard-backend/') === 0) {
    $uri = substr($uri, strlen('mindguard-backend/'));
} elseif ($uri === 'mindguard-backend') {
    $uri = '';
}

// Route to appropriate controller/utility file
switch ($uri) {
    case '':
    case 'health':
    case 'health.php':
        include __DIR__ . '/utils/HealthCheck.php';
        break;
        
    case 'register':
        include __DIR__ . '/controllers/RegisterController.php';
        break;
        
    case 'login':
        include __DIR__ . '/controllers/LoginController.php';
        break;
        
    case 'profile':
        include __DIR__ . '/controllers/ProfileController.php';
        break;
        
    case 'dashboard':
        include __DIR__ . '/controllers/DashboardController.php';
        break;
        
    case 'stress-history':
        include __DIR__ . '/controllers/StressHistoryController.php';
        break;
        
    case 'admin-dashboard':
    case 'admin-dashboard-minimal':
        include __DIR__ . '/controllers/AdminDashboardController.php';
        break;
        
    case 'admin-alerts':
        include __DIR__ . '/controllers/AdminAlertsController.php';
        break;
        
    case 'admin-analytics':
        include __DIR__ . '/controllers/AdminAnalyticsController.php';
        break;
        
    case 'admin-chat-history':
        include __DIR__ . '/controllers/AdminChatHistoryController.php';
        break;
        
    case 'chat':
        include __DIR__ . '/controllers/ChatController.php';
        break;
        
    case 'voice-emergency':
        include __DIR__ . '/controllers/VoiceEmergencyController.php';
        break;
    
    case 'twilio/voice_message.php':
    case 'twilio/voice_message':
        include __DIR__ . '/twilio/voice_message.php';
        break;
        
    case 'api':
        include __DIR__ . '/routes/api_endpoints.php';
        break;
        
    case 'populate-questions':
        include __DIR__ . '/utils/PopulateQuestionBank.php';
        break;
        
    case 'populate-question-bank-standalone':
    case 'populate-question-bank-standalone.php':
        include __DIR__ . '/populate-question-bank-standalone.php';
        break;
        
    default:
        // Check for user/{id} pattern
        if (preg_match('#^user/(\d+)$#', $uri, $matches)) {
            $_GET['user_id'] = $matches[1];
            include __DIR__ . '/controllers/UserController.php';
        }
        // Check for admin-user-chat-history/{userId} pattern
        elseif (preg_match('#^admin-user-chat-history/(\d+)$#', $uri, $matches)) {
            include __DIR__ . '/controllers/AdminUserChatHistoryController.php';
        }
        // Check for admin-session-details/{sessionId} pattern
        elseif (preg_match('#^admin-session-details/(\d+)$#', $uri, $matches)) {
            include __DIR__ . '/controllers/AdminSessionDetailsController.php';
        } else {
            // Default 404 response
            header('Content-Type: application/json');
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'message' => "Endpoint not found: {$_SERVER['REQUEST_METHOD']} /$uri",
                'data' => [
                    'available_endpoints' => [
                        'GET /health - Health check',
                        'POST /register - Register user',
                        'POST /login - Login user/admin',
                        'GET /profile - Get profile (requires token)',
                        'PUT /profile - Update profile',
                        'GET /dashboard - Get dashboard data (requires token)',
                        'GET /user/{id} - Get user by ID',
                        'GET /admin-dashboard - Admin dashboard (requires admin token)',
                        'GET /api - API endpoints',
                        'GET /populate-questions - Populate question bank from SQL dump',
                        'POST /chat?action=start - Start chat session',
                        'GET /chat?action=next-question&session_id=X - Get next question',
                        'POST /chat?action=answer - Submit answer',
                        'POST /chat?action=complete - Complete session',
                        'GET /chat?action=session&session_id=X - Get session details',
                        'POST /voice-emergency - Send voice emergency with audio recording'
                    ]
                ]
            ], JSON_PRETTY_PRINT);
        }
        break;
}
?>