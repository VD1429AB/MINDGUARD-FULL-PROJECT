-- Add emergency contact field to users table
ALTER TABLE users ADD COLUMN emergency_contact VARCHAR(20) DEFAULT NULL;

-- Add emergency tracking fields to chat_sessions table
ALTER TABLE chat_sessions 
ADD COLUMN is_high_stress_triggered BOOLEAN DEFAULT FALSE,
ADD COLUMN emergency_called_at TIMESTAMP NULL DEFAULT NULL,
ADD COLUMN emergency_call_sid VARCHAR(50) DEFAULT NULL;

-- Add emergency trigger field to stress_results table (if it exists)
-- ALTER TABLE stress_results ADD COLUMN triggered_emergency BOOLEAN DEFAULT FALSE;

-- Create emergency_calls log table for tracking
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
    FOREIGN KEY (session_id) REFERENCES chat_sessions(id)
);