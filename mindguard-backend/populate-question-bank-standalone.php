<?php
/**
 * Standalone Question Bank Population Script for Railway Database
 * 
 * Run this directly: https://mindguard-backend-production.up.railway.app/populate-question-bank-standalone
 */

// Environment variables are already loaded by index.php when routed
header('Content-Type: text/plain; charset=utf-8');
header('Access-Control-Allow-Origin: *');

try {
    // Environment variables
    $DB_HOST = $_ENV['MYSQLHOST'] ?? $_ENV['DB_HOST'] ?? 'localhost';
    $DB_PORT = $_ENV['MYSQLPORT'] ?? '3306';
    $DB_NAME = $_ENV['MYSQLDATABASE'] ?? $_ENV['DB_NAME'] ?? 'mindguard_db';
    $DB_USER = $_ENV['MYSQLUSER'] ?? $_ENV['DB_USER'] ?? 'root';
    $DB_PASS = $_ENV['MYSQLPASSWORD'] ?? $_ENV['DB_PASS'] ?? '';

    echo "🚀 MindGuard Question Bank Population Script\n";
    echo str_repeat("=", 60) . "\n";
    echo "🔍 Connecting to Railway database...\n";
    echo "Host: $DB_HOST:$DB_PORT\n";
    echo "Database: $DB_NAME\n\n";

    // Connect to database
    $pdo = new PDO("mysql:host=$DB_HOST;port=$DB_PORT;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "✅ Connected successfully!\n\n";
    
    // Check existing questions
    $existingQuery = "SELECT question_id, question_text, level FROM question_bank ORDER BY question_id";
    $existingStmt = $pdo->prepare($existingQuery);
    $existingStmt->execute();
    $existingQuestions = $existingStmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "📊 Current questions in Railway database: " . count($existingQuestions) . "\n";
    
    if (count($existingQuestions) > 0) {
        echo "Existing question IDs: ";
        $existingIds = array_column($existingQuestions, 'question_id');
        echo implode(', ', array_slice($existingIds, 0, 10));
        if (count($existingIds) > 10) {
            echo "... (+" . (count($existingIds) - 10) . " more)";
        }
        echo "\n\n";
    } else {
        echo "No existing questions found.\n\n";
    }
    
    // Create a map of existing questions
    $existingIds = array_column($existingQuestions, 'question_id');
    $existingTexts = array_map(function($q) {
        return strtolower(trim($q['question_text']));
    }, $existingQuestions);
    
    // Define all questions from the SQL dump
    $questionsToInsert = [
        // LOW LEVEL QUESTIONS (1-25)
        [1, 'How do you feel about starting your work today?', 'low'],
        [2, 'Did you feel comfortable with your workload today?', 'low'],
        [3, 'How was your energy level during work hours today?', 'low'],
        [4, 'Were you able to focus on your tasks easily today?', 'low'],
        [5, 'Did you feel relaxed while working today?', 'low'],
        [6, 'How satisfied are you with today\'s work pace?', 'low'],
        [7, 'Did you feel mentally fresh during most of the day?', 'low'],
        [8, 'Were your tasks clear and well-defined today?', 'low'],
        [9, 'Did you feel supported by your work environment today?', 'low'],
        [10, 'How calm did you feel while completing your tasks?', 'low'],
        [11, 'Did you experience any mild pressure today?', 'low'],
        [12, 'How comfortable was your interaction with colleagues today?', 'low'],
        [13, 'Did you feel positive about your work today?', 'low'],
        [14, 'Were you able to take short breaks comfortably today?', 'low'],
        [15, 'How manageable was your to-do list today?', 'low'],
        [16, 'Did you feel motivated while working today?', 'low'],
        [17, 'How balanced did your workday feel today?', 'low'],
        [18, 'Did you feel in control of your work today?', 'low'],
        [19, 'How peaceful was your mind during work today?', 'low'],
        [20, 'Did your workday feel routine and stable today?', 'low'],
        [21, 'How confident did you feel handling your tasks today?', 'low'],
        [22, 'Did you feel physically relaxed while working today?', 'low'],
        [23, 'How enjoyable was your workday overall?', 'low'],
        [24, 'Did you feel emotionally steady during work today?', 'low'],
        [25, 'How satisfied are you with how today went at work?', 'low'],
        
        // MEDIUM LEVEL QUESTIONS (26-50)
        [26, 'Did you feel pressured to complete tasks today?', 'medium'],
        [27, 'How often did you feel mentally tired during work today?', 'medium'],
        [28, 'Did you feel stressed due to deadlines today?', 'medium'],
        [29, 'Were you worried about meeting expectations today?', 'medium'],
        [30, 'Did work-related thoughts disturb your peace today?', 'medium'],
        [31, 'How difficult was it to manage your workload today?', 'medium'],
        [32, 'Did you feel overwhelmed at any point today?', 'medium'],
        [33, 'How tense did you feel during busy hours today?', 'medium'],
        [34, 'Did you feel anxious while handling responsibilities today?', 'medium'],
        [35, 'Were you concerned about your work performance today?', 'medium'],
        [36, 'Did you feel emotionally drained by the end of the day?', 'medium'],
        [37, 'How challenging was balancing multiple tasks today?', 'medium'],
        [38, 'Did work pressure affect your mood today?', 'medium'],
        [39, 'How stressful were your interactions at work today?', 'medium'],
        [40, 'Did you feel restless because of work today?', 'medium'],
        [41, 'How difficult was it to relax after work today?', 'medium'],
        [42, 'Did you experience mental strain during work hours today?', 'medium'],
        [43, 'How pressured did you feel by responsibilities today?', 'medium'],
        [44, 'Did work interfere with your peace of mind today?', 'medium'],
        [45, 'How uneasy did you feel about unfinished tasks today?', 'medium'],
        [46, 'Did you feel constant worry related to work today?', 'medium'],
        [47, 'How hard was it to stay calm throughout the day?', 'medium'],
        [48, 'Did you feel mentally overloaded today?', 'medium'],
        [49, 'How stressful was today compared to a normal workday?', 'medium'],
        [50, 'Did work demands feel heavier than usual today?', 'medium'],
        
        // HIGH LEVEL QUESTIONS (51-75)
        [51, 'Did you feel extremely stressed during work today?', 'high'],
        [52, 'Did work pressure feel unbearable today?', 'high'],
        [53, 'Did you feel emotionally exhausted today?', 'high'],
        [54, 'Did you feel unable to handle today\'s workload?', 'high'],
        [55, 'Did you experience panic or intense anxiety today?', 'high'],
        [56, 'Did work stress affect your physical health today?', 'high'],
        [57, 'Did you feel hopeless about your work today?', 'high'],
        [58, 'Did you feel constantly overwhelmed today?', 'high'],
        [59, 'Did you feel like giving up on tasks today?', 'high'],
        [60, 'Did work stress affect your sleep or appetite today?', 'high'],
        [61, 'Did you feel extreme mental pressure today?', 'high'],
        [62, 'Did you feel isolated due to work stress today?', 'high'],
        [63, 'Did you feel emotionally unstable today?', 'high'],
        [64, 'Did work stress make you feel helpless today?', 'high'],
        [65, 'Did you feel intense frustration at work today?', 'high'],
        [66, 'Did you feel mentally broken today?', 'high'],
        [67, 'Did you struggle to function properly due to stress today?', 'high'],
        [68, 'Did you feel severe anxiety while working today?', 'high'],
        [69, 'Did you feel unable to cope with work today?', 'high'],
        [70, 'Did work stress dominate your entire day today?', 'high'],
        [71, 'Did you feel mentally unsafe today?', 'high'],
        [72, 'Did you experience extreme burnout today?', 'high'],
        [73, 'Did you feel a loss of control due to work today?', 'high'],
        [74, 'Did you feel deeply distressed because of work today?', 'high'],
        [75, 'Did work stress feel overwhelming beyond control today?', 'high']
    ];
    
    echo "📝 Total questions to process: " . count($questionsToInsert) . "\n";
    echo "📊 Breakdown by level:\n";
    echo "   • Low stress: 25 questions (IDs 1-25)\n";
    echo "   • Medium stress: 25 questions (IDs 26-50)\n";
    echo "   • High stress: 25 questions (IDs 51-75)\n\n";
    
    // Prepare insert statement
    $insertQuery = "INSERT INTO question_bank (question_id, question_text, level, is_active, is_default, created_by, created_at) 
                    VALUES (?, ?, ?, 1, 1, 'system', NOW())";
    $insertStmt = $pdo->prepare($insertQuery);
    
    $inserted = 0;
    $skipped = 0;
    $errors = 0;
    
    echo "🔄 Processing questions...\n";
    echo str_repeat("-", 60) . "\n";
    
    foreach ($questionsToInsert as $question) {
        $questionId = $question[0];
        $questionText = $question[1];
        $level = $question[2];
        
        // Check if question already exists by ID
        if (in_array($questionId, $existingIds)) {
            echo "⏭️  ID $questionId: Already exists\n";
            $skipped++;
            continue;
        }
        
        // Check for similar text (optional - can be removed if you want to allow similar questions)
        $questionTextLower = strtolower(trim($questionText));
        if (in_array($questionTextLower, $existingTexts)) {
            echo "⏭️  ID $questionId: Similar text exists\n";
            $skipped++;
            continue;
        }
        
        try {
            $insertStmt->execute([$questionId, $questionText, $level]);
            echo "✅ ID $questionId ($level): \"" . substr($questionText, 0, 40) . "...\"\n";
            $inserted++;
            
            // Add to existing arrays to prevent duplicates in this run
            $existingIds[] = $questionId;
            $existingTexts[] = $questionTextLower;
            
        } catch (PDOException $e) {
            echo "❌ ID $questionId: Error - " . $e->getMessage() . "\n";
            $errors++;
        }
    }
    
    echo str_repeat("-", 60) . "\n";
    echo "\n🎯 FINAL RESULTS:\n";
    echo str_repeat("=", 60) . "\n";
    echo "✅ Questions inserted: $inserted\n";
    echo "⏭️  Questions skipped: $skipped\n";
    echo "❌ Errors encountered: $errors\n";
    echo "📝 Total processed: " . ($inserted + $skipped + $errors) . "\n";
    
    // Final count check
    $finalCountStmt = $pdo->prepare("SELECT COUNT(*) as total FROM question_bank");
    $finalCountStmt->execute();
    $finalCount = $finalCountStmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    echo "🏆 Final question count in Railway database: $finalCount\n";
    
    // Show breakdown by level
    $levelCountStmt = $pdo->prepare("SELECT level, COUNT(*) as count FROM question_bank GROUP BY level ORDER BY level");
    $levelCountStmt->execute();
    $levelCounts = $levelCountStmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "\n📊 Questions by stress level:\n";
    foreach ($levelCounts as $levelCount) {
        echo "   • " . ucfirst($levelCount['level']) . " stress: " . $levelCount['count'] . " questions\n";
    }
    
    echo "\n" . str_repeat("=", 60) . "\n";
    
    if ($inserted > 0) {
        echo "🎉 SUCCESS! Question bank has been populated successfully.\n";
        echo "The MindGuard chatbot now has access to all stress assessment questions.\n";
    } else if ($skipped > 0 && $errors == 0) {
        echo "ℹ️  All questions were already present in the database.\n";
        echo "No new questions needed to be added.\n";
    } else {
        echo "⚠️  Some issues occurred during the population process.\n";
        echo "Please check the error messages above.\n";
    }
    
    echo "\n🔗 You can now test the chatbot functionality in the MindGuard app!\n";
    
} catch (Exception $e) {
    echo "\n💥 FATAL ERROR:\n";
    echo str_repeat("=", 60) . "\n";
    echo "Error: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . "\n";
    echo "Line: " . $e->getLine() . "\n";
    echo "\nPlease check your database connection and try again.\n";
}
?>