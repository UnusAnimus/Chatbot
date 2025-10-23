<?php
/**
 * Direct REST API test - bypasses JavaScript to test PHP sanitization fix
 * 
 * Usage: php test-rest-api-direct.php
 */

// Load WordPress
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/wp-load.php';

echo "=== DIRECT REST API TEST ===\n\n";

// Test 1: Check current sanitization in edit_bot_message endpoint
echo "Test 1: Checking edit_bot_message endpoint...\n";
$long_text = "Ich beantworte Fragen zum österreichischen Gemeinnützigkeits- und Vereinsrecht sehr ausführlich mit vielen Details und Erklärungen die definitiv länger als 50 Zeichen sind.";
echo "Original text length: " . strlen($long_text) . " chars\n";
echo "Original text: " . $long_text . "\n\n";

// Simulate what the REST API does
$sanitized_text = wp_kses_post($long_text);
echo "After wp_kses_post: " . strlen($sanitized_text) . " chars\n";
echo "Text: " . $sanitized_text . "\n\n";

// Test 2: Check what sanitize_textarea_field does (OLD METHOD)
$old_sanitized = sanitize_textarea_field($long_text);
echo "After sanitize_textarea_field (OLD): " . strlen($old_sanitized) . " chars\n";
echo "Text: " . $old_sanitized . "\n\n";

// Test 3: Check database table schema
global $wpdb;
$history_table = $wpdb->prefix . 'chatbot_history';
$column_info = $wpdb->get_results("SHOW COLUMNS FROM $history_table WHERE Field = 'message_content'");
if ($column_info) {
    echo "Database column info:\n";
    echo "  Type: " . $column_info[0]->Type . "\n";
    echo "  Null: " . $column_info[0]->Null . "\n\n";
}

// Test 4: Create a test history entry
echo "Test 4: Creating test database entry...\n";
$session_id = 'test-' . uniqid();
$insert_result = $wpdb->insert(
    $history_table,
    [
        'user_id' => 0,
        'session_id' => $session_id,
        'sender' => 'bot',
        'message_content' => $long_text,
        'context' => 'faq',
        'timestamp' => current_time('mysql', 1),
    ],
    ['%d', '%s', '%s', '%s', '%s', '%s']
);

if ($insert_result) {
    $insert_id = $wpdb->insert_id;
    echo "  Insert ID: $insert_id\n";
    
    // Read it back
    $row = $wpdb->get_row($wpdb->prepare("SELECT message_content FROM $history_table WHERE id = %d", $insert_id));
    if ($row) {
        echo "  Retrieved length: " . strlen($row->message_content) . " chars\n";
        echo "  Retrieved text: " . $row->message_content . "\n\n";
        
        // Clean up
        $wpdb->delete($history_table, ['id' => $insert_id], ['%d']);
        echo "  Test entry deleted.\n\n";
    }
} else {
    echo "  ERROR: " . $wpdb->last_error . "\n\n";
}

echo "=== TEST COMPLETE ===\n";
echo "\nIf wp_kses_post preserves the full text but sanitize_textarea_field truncates,\n";
echo "then the fix is working correctly in PHP.\n\n";
echo "If you still see truncation in the browser:\n";
echo "1. Clear browser cache (Ctrl+Shift+R)\n";
echo "2. Check browser console for JavaScript errors\n";
echo "3. Verify which chatbot mode you're using (FAQ vs Advisor)\n";
echo "4. Check if any reverse proxy/CDN is caching responses\n";
