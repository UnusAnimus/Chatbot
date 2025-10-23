<?php
/**
 * Check max message length setting
 */

define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../../wp-load.php';

echo "=== Max Message Length Check ===\n\n";

$max = get_option('dual_chatbot_max_message_length', 'NOT SET');
echo "Current Setting: " . $max . "\n";

// Test the truncation
$test_message = "Was muss § 10 enthalten und warum braucht jeder Verein eine Projektbeschreibung?";
echo "\nTest Message: " . $test_message . "\n";
echo "Length: " . mb_strlen($test_message, 'UTF-8') . " characters\n";

if ($max !== 'NOT SET' && is_numeric($max)) {
    $max_int = (int) $max;
    echo "\nMax allowed: " . $max_int . " characters\n";
    
    if (mb_strlen($test_message, 'UTF-8') > $max_int) {
        $truncated = mb_substr($test_message, 0, $max_int, 'UTF-8');
        echo "\nWould be truncated to: " . $truncated . "\n";
        echo "Truncated length: " . mb_strlen($truncated, 'UTF-8') . "\n";
    } else {
        echo "\nMessage would NOT be truncated.\n";
    }
}
