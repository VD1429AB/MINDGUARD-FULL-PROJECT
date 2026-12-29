<?php
// Get port from environment variable or use default
$port = $_ENV['PORT'] ?? getenv('PORT') ?: '8080';
$host = '0.0.0.0';

echo "Starting MindGuard server on {$host}:{$port}\n";

// Start the built-in PHP server
$command = "php -S {$host}:{$port} -t .";
echo "Executing: {$command}\n";

// Execute the command
passthru($command);
?>