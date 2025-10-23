<?php
/**
 * Temporary script to manually set message length limits
 * Access via: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/set-limits.php
 */

// Load WordPress
require_once('../../../wp-load.php');

// Check if user is admin
if (!current_user_can('manage_options')) {
    die('Access denied. You must be logged in as administrator.');
}

header('Content-Type: text/plain; charset=utf-8');

echo "=== Setting Message Length Limits ===\n\n";

// Set FAQ limits
$faq_input = 2000;
$faq_output = 4000;
update_option('dual_chatbot_faq_max_message_length', $faq_input);
update_option('dual_chatbot_faq_max_response_length', $faq_output);
echo "FAQ Max Message Length (Input): SET TO {$faq_input} words\n";
echo "FAQ Max Response Length (Output): SET TO {$faq_output} words\n\n";

// Set Advisor limits
$advisor_input = 2000;
$advisor_output = 4000;
update_option('dual_chatbot_advisor_max_message_length', $advisor_input);
update_option('dual_chatbot_advisor_max_response_length', $advisor_output);
echo "Advisor Max Message Length (Input): SET TO {$advisor_input} words\n";
echo "Advisor Max Response Length (Output): SET TO {$advisor_output} words\n\n";

echo "\n=== Verification ===\n\n";
echo "FAQ Input: " . get_option('dual_chatbot_faq_max_message_length', 'ERROR') . " words\n";
echo "FAQ Output: " . get_option('dual_chatbot_faq_max_response_length', 'ERROR') . " words\n";
echo "Advisor Input: " . get_option('dual_chatbot_advisor_max_message_length', 'ERROR') . " words\n";
echo "Advisor Output: " . get_option('dual_chatbot_advisor_max_response_length', 'ERROR') . " words\n";

echo "\n✅ DONE! Reload your frontend page (F5) and test with 2001 words.\n";
