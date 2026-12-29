<?php
/**
 * Database Migration Script for Emergency Call System
 * Run this once to update Railway database schema
 */

// Load environment variables
$DB_HOST = $_ENV['MYSQLHOST'] ?? $_ENV['DB_HOST'] ?? 'localhost';
$DB_PORT = $_ENV['MYSQLPORT'] ?? '3306';
$DB_NAME = $_ENV['MYSQLDATABASE'] ?? $_ENV['DB_NAME'] ?? 'mindguard_db';
$DB_USER = $_ENV['MYSQLUSER'] ?? $_ENV['DB_USER'] ?? 'root';
$DB_PASS = $_ENV['MYSQLPASSWORD'] ?? $_ENV['DB_PASS'] ?? '';

try {
    $pdo = new PDO("mysql:host=$DB_HOST;port=$DB_PORT;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "🚀 Starting database migration for emergency call system...\n\n";
    
    // Migration 1: Add emergency_contact column to users table
    echo "📝 Migration 1: Adding emergency_contact column to users table...\n";
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN emergency_contact VARCHAR(20) DEFAULT NULL");
        echo "✅ emergency_contact column added successfully\n";
    } catch (Exception $e) {
        if (strpos($e->getMessage(), 'Duplicate column name') !== false) {
            echo "ℹ️ emergency_contact column already exists\n";
        } else {
            throw $e;
        }
    }
    
    // Migration 2: Add emergency_call_sid column to chat_sessions table
    echo "\n📝 Migration 2: Adding emergency_call_sid column to chat_sessions table...\n";
    try {
        $pdo->exec("ALTER TABLE chat_sessions ADD COLUMN emergency_call_sid VARCHAR(50) DEFAULT NULL");
        echo "✅ emergency_call_sid column added successfully\n";
    } catch (Exception $e) {
        if (strpos($e->getMessage(), 'Duplicate column name') !== false) {
            echo "ℹ️ emergency_call_sid column already exists\n";
        } else {
            throw $e;
        }
    }
    
    // Migration 3: Create emergency_calls table
    echo "\n📝 Migration 3: Creating emergency_calls table...\n";
    $createTableSQL = "
        CREATE TABLE IF NOT EXISTS emergency_calls (
            id INT PRIMARY KEY AUTO_INCREMENT,
            user_id INT NOT NULL,
            session_id INT NOT NULL,
            emergency_contact VARCHAR(20) NOT NULL,
            call_sid VARCHAR(50) NOT NULL,
            call_status VARCHAR(20) DEFAULT 'initiated',
            stress_score DECIMAL(5,2) NOT NULL,
            username VARCHAR(100) NOT NULL,
            called_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            completed_at TIMESTAMP NULL DEFAULT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id),
            FOREIGN KEY (session_id) REFERENCES chat_sessions(session_id)
        )
    ";
    $pdo->exec($createTableSQL);
    echo "✅ emergency_calls table created successfully\n";
    
    // Migration 4: Set emergency contact for test user
    echo "\n📝 Migration 4: Setting emergency contact for test user...\n";
    $stmt = $pdo->prepare("UPDATE users SET emergency_contact = ? WHERE id = 1");
    $result = $stmt->execute(['+18072946216']);
    
    if ($result) {
        echo "✅ Emergency contact set for user ID 1: +18072946216\n";
    } else {
        echo "⚠️ Could not set emergency contact (user ID 1 might not exist)\n";
    }
    
    // Verification: Check final database state
    echo "\n🔍 Verifying database schema...\n";
    
    // Check users table
    $stmt = $pdo->query("DESCRIBE users");
    $userColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $hasEmergencyContact = in_array('emergency_contact', $userColumns);
    echo $hasEmergencyContact ? "✅ users.emergency_contact exists\n" : "❌ users.emergency_contact missing\n";
    
    // Check chat_sessions table
    $stmt = $pdo->query("DESCRIBE chat_sessions");
    $sessionColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $hasCallSid = in_array('emergency_call_sid', $sessionColumns);
    echo $hasCallSid ? "✅ chat_sessions.emergency_call_sid exists\n" : "❌ chat_sessions.emergency_call_sid missing\n";
    
    // Check emergency_calls table
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM emergency_calls");
        echo "✅ emergency_calls table exists\n";
    } catch (Exception $e) {
        echo "❌ emergency_calls table missing\n";
    }
    
    // Check emergency contacts
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM users WHERE emergency_contact IS NOT NULL");
    $contactCount = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    echo "📞 Users with emergency contacts: $contactCount\n";
    
    echo "\n" . str_repeat("=", 60) . "\n";
    echo "🎉 DATABASE MIGRATION COMPLETED SUCCESSFULLY!\n";
    echo str_repeat("=", 60) . "\n";
    echo "✅ Emergency call system database schema is now ready\n";
    echo "📱 Emergency calls will be made from: (419) 862-8948\n";
    echo "📞 Emergency calls will go to: (807) 294-6216\n";
    echo "\nNext steps:\n";
    echo "1. Add Twilio environment variables to Railway\n";
    echo "2. Configure Twilio webhook URL\n";
    echo "3. Test the emergency call system\n";
    
} catch (Exception $e) {
    echo "❌ Migration failed: " . $e->getMessage() . "\n";
    echo "Please check your database connection and try again.\n";
}
?>