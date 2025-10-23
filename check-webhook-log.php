<?php
/**
 * Check Webhook Log for recent submissions
 */

require_once('../../../wp-load.php');

global $wpdb;
$table = $wpdb->prefix . 'chatbot_webhook_log';

echo "=== Recent Webhook Log Entries ===\n\n";

$results = $wpdb->get_results(
    "SELECT * FROM $table ORDER BY created_at DESC LIMIT 10",
    ARRAY_A
);

if (empty($results)) {
    echo "❌ Keine Einträge gefunden\n";
} else {
    foreach ($results as $row) {
        echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
        echo "ID: " . $row['id'] . "\n";
        echo "Event: " . $row['event_type'] . "\n";
        echo "Status: " . $row['status'] . "\n";
        echo "Method: " . $row['delivery_method'] . "\n";
        echo "Payload: " . substr($row['payload'], 0, 200) . "\n";
        echo "Response: " . ($row['response'] ?: 'N/A') . "\n";
        echo "Error: " . ($row['error_message'] ?: 'N/A') . "\n";
        echo "Created: " . $row['created_at'] . "\n";
    }
}

echo "\n=== Webhook Settings ===\n";
echo "Lead Capture URL: " . (get_option('dcb_webhook_lead_url') ?: 'NICHT GESETZT') . "\n";
echo "Event Registration URL: " . (get_option('dcb_webhook_event_url') ?: 'NICHT GESETZT') . "\n";
echo "Fallback Email: " . (get_option('dcb_webhook_fallback_email') ?: 'NICHT GESETZT') . "\n";

echo "\n=== SMTP/Mail Settings ===\n";
echo "WordPress SMTP configured: " . (defined('SMTP_HOST') ? 'YES' : 'NO') . "\n";
echo "wp_mail available: " . (function_exists('wp_mail') ? 'YES' : 'NO') . "\n";

// Test if mail would work
echo "\n=== Testing wp_mail() ===\n";
$test_result = wp_mail(
    'test@example.com',
    'Test Subject',
    'Test Body',
    [],
    [],
    true // Return WP_Error on failure
);

if (is_wp_error($test_result)) {
    echo "❌ wp_mail() Error: " . $test_result->get_error_message() . "\n";
} else {
    echo "✅ wp_mail() would work (but test email not actually sent)\n";
}
