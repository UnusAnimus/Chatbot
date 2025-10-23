<?php
/**
 * Temporary script to check current message length settings
 * Access via: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/check-settings.php
 */

// Load WordPress
require_once('../../../wp-load.php');

// Check if user is admin
if (!current_user_can('manage_options')) {
    die('Access denied. You must be logged in as administrator.');
}

header('Content-Type: text/plain; charset=utf-8');

echo "=== Current Message Length Settings ===\n\n";

echo "FAQ Max Message Length (User Input):\n";
echo "  Value: " . get_option('dual_chatbot_faq_max_message_length', 'NOT SET') . " words\n";
echo "  Expected from Admin: 2000 words\n\n";

echo "Advisor Max Message Length (User Input):\n";
echo "  Value: " . get_option('dual_chatbot_advisor_max_message_length', 'NOT SET') . " words\n";
echo "  Expected from Admin: 2000 words\n\n";

echo "FAQ Max Response Length (Bot Output):\n";
echo "  Value: " . get_option('dual_chatbot_faq_max_response_length', 'NOT SET') . " words\n\n";

echo "Advisor Max Response Length (Bot Output):\n";
echo "  Value: " . get_option('dual_chatbot_advisor_max_response_length', 'NOT SET') . " words\n\n";

echo "Global Max Message Length (Deprecated):\n";
echo "  Value: " . get_option('dual_chatbot_max_message_length', 'NOT SET') . " words\n\n";

echo "\n=== All dual_chatbot_* options ===\n\n";
global $wpdb;
$results = $wpdb->get_results("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'dual_chatbot_%' ORDER BY option_name");
foreach ($results as $row) {
    echo sprintf("%-45s = %s\n", $row->option_name, substr($row->option_value, 0, 100));
}
