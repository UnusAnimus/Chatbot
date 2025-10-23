<?php
/**
 * Test message truncation with new logic
 */

// Simulate the sanitize_message_field function
function test_sanitize($value, $max) {
    $v = is_string($value) ? $value : '';  // Simplified, no wp_kses_post for test
    $v = trim($v);
    if ($v === '') { return $v; }
    
    if (function_exists('mb_substr') && function_exists('mb_strlen')) {
        if (mb_strlen($v, 'UTF-8') > $max) { 
            $v = mb_substr($v, 0, $max, 'UTF-8'); 
        }
    } else {
        if (strlen($v) > $max) { 
            $v = substr($v, 0, $max); 
        }
    }
    return $v;
}

// Simulate validation
function test_validate($value, $max) {
    if (!is_string($value)) return false;
    
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8') <= $max;
    }
    return strlen($value) <= $max;
}

echo "=== Message Truncation Test ===\n\n";

$test_message = "Was muss § 10 enthalten und warum braucht jeder Verein eine Projektbeschreibung?";
echo "Original message:\n";
echo "  " . $test_message . "\n";
echo "  Length: " . mb_strlen($test_message, 'UTF-8') . " characters\n\n";

// Test with different limits
$limits = [50, 100, 400, 1000, 2000];

foreach ($limits as $limit) {
    echo "With max_length = $limit:\n";
    
    $valid = test_validate($test_message, $limit);
    echo "  Valid: " . ($valid ? "YES" : "NO") . "\n";
    
    $sanitized = test_sanitize($test_message, $limit);
    
    if ($sanitized !== $test_message) {
        echo "  🔴 TRUNCATED to: " . $sanitized . "\n";
        echo "  New length: " . mb_strlen($sanitized, 'UTF-8') . "\n";
    } else {
        echo "  ✅ NOT truncated\n";
    }
    echo "\n";
}

echo "\n=== NEW DEFAULTS ===\n";
echo "dual_chatbot_max_message_length: 2000 (Advisor)\n";
echo "dual_chatbot_faq_max_message_length: 1000 (FAQ)\n";
echo "\nWith new defaults, message of 82 chars will NOT be truncated.\n";
