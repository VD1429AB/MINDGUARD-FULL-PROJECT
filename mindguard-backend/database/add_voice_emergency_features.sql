-- Migration: Add voice emergency features to emergency_calls table
-- Run this SQL on your Railway database to enable voice message transcription

-- Add voice_transcription column to store Whisper transcription
ALTER TABLE emergency_calls 
ADD COLUMN voice_transcription TEXT DEFAULT NULL;

-- Add call_type column to distinguish between automatic and voice calls
ALTER TABLE emergency_calls 
ADD COLUMN call_type ENUM('automatic', 'voice') DEFAULT 'automatic';

-- Make call_sid nullable for cases where call fails
ALTER TABLE emergency_calls 
MODIFY COLUMN call_sid VARCHAR(50) DEFAULT NULL;

-- Verify the changes
DESCRIBE emergency_calls;
