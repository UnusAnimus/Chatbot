<?php
/**
 * Debug: Check Custom Instructions storage
 */

require_once(__DIR__ . '/../../../wp-load.php');

echo "=== Custom Instructions Debug ===\n\n";

// Check if option exists
$value = get_option('dual_chatbot_custom_instructions', false);

if ($value === false) {
    echo "❌ Option does NOT exist in database\n";
} else {
    echo "✅ Option exists in database\n";
    echo "Length: " . strlen($value) . " chars\n";
    echo "First 200 chars:\n";
    echo substr($value, 0, 200) . "...\n\n";
}

// Check settings registration
global $wp_registered_settings;
if (isset($wp_registered_settings['dual_chatbot_custom_instructions'])) {
    echo "✅ Setting is registered\n";
    echo "Schema:\n";
    print_r($wp_registered_settings['dual_chatbot_custom_instructions']);
} else {
    echo "❌ Setting is NOT registered\n";
}

// Try to manually save test data
echo "\n=== Testing manual save ===\n";
$test_data = "TEST CUSTOM INSTRUCTIONS " . time();
$result = update_option('dual_chatbot_custom_instructions', $test_data);
echo "update_option result: " . ($result ? 'SUCCESS' : 'FAILED') . "\n";

// Re-check
$verify = get_option('dual_chatbot_custom_instructions');
echo "Verification: " . ($verify === $test_data ? '✅ MATCHES' : '❌ MISMATCH') . "\n";
echo "Retrieved: " . $verify . "\n";
