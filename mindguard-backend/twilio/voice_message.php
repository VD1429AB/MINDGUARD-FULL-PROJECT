<?php
/**
 * TwiML Voice Message Generator
 * 
 * Supports two modes:
 * 1. Dynamic message from Whisper transcription (via dynamic_message param)
 * 2. Default emergency alert (fallback)
 */
header('Content-Type: text/xml');

$username = $_GET['username'] ?? $_POST['username'] ?? 'Unknown User';
$dynamicMessage = $_GET['dynamic_message'] ?? $_POST['dynamic_message'] ?? null;

echo '<?xml version="1.0" encoding="UTF-8"?>';
?>
<Response>
<?php if ($dynamicMessage): ?>
    <Say voice="alice" language="en-US">
        Emergency Alert from MindGuard. The user <?php echo htmlspecialchars($username); ?> has recorded the following message:
    </Say>
    <Pause length="1"/>
    <Say voice="alice" language="en-US">
        <?php echo htmlspecialchars($dynamicMessage); ?>
    </Say>
    <Pause length="1"/>
    <Say voice="alice" language="en-US">
        Please check on them immediately. This is an automated emergency alert.
    </Say>
<?php else: ?>
    <Say voice="alice" language="en-US">
        Emergency Alert! The user <?php echo htmlspecialchars($username); ?> is experiencing high stress levels and needs immediate assistance. Please check on them now. This is an automated alert from MindGuard.
    </Say>
<?php endif; ?>
    <Hangup/>
</Response>