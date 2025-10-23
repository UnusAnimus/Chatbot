<?php
/**
 * Update max_message_length settings to new character-based defaults
 * 
 * This script updates the old word-based limits (400) to new character-based limits (2000)
 * to prevent message truncation issues.
 */

define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../../wp-load.php';

echo "=== Updating Message Length Settings ===\n\n";

// Options to update
$updates = [
    'dual_chatbot_max_message_length' => [
        'old_default' => 400,
        'new_default' => 2000,
        'name' => 'General Max Message Length'
    ],
    'dual_chatbot_faq_max_message_length' => [
        'old_default' => 200,
        'new_default' => 1000,
        'name' => 'FAQ Bot Max Message Length'
    ],
    'dual_chatbot_advisor_max_message_length' => [
        'old_default' => 400,
        'new_default' => 2000,
        'name' => 'Advisor Bot Max Message Length'
    ],
    'dual_chatbot_max_response_length' => [
        'old_default' => 800,
        'new_default' => 4000,
        'name' => 'Max Response Length'
    ],
    'dual_chatbot_faq_max_response_length' => [
        'old_default' => 800,
        'new_default' => 3000,
        'name' => 'FAQ Bot Max Response Length'
    ],
    'dual_chatbot_advisor_max_response_length' => [
        'old_default' => 2000,
        'new_default' => 8000,
        'name' => 'Advisor Bot Max Response Length'
    ],
];

foreach ($updates as $option_name => $config) {
    $current = get_option($option_name, false);
    
    echo $config['name'] . ":\n";
    echo "  Option: $option_name\n";
    
    if ($current === false) {
        echo "  Status: NOT SET (will use new default: {$config['new_default']})\n";
    } else {
        $current_int = (int) $current;
        echo "  Current: $current_int\n";
        
        // If current value is at or below old default, update to new default
        if ($current_int <= $config['old_default']) {
            $result = update_option($option_name, $config['new_default']);
            if ($result) {
                echo "  ✅ UPDATED to: {$config['new_default']}\n";
            } else {
                echo "  ⚠️  Already at new value or update failed\n";
            }
        } else {
            echo "  ℹ️  Custom value (higher than old default), keeping current value\n";
        }
    }
    echo "\n";
}

echo "\n=== Summary ===\n";
echo "Settings have been updated from word-based to character-based limits.\n";
echo "New defaults:\n";
echo "  - Advisor Bot: 2000 chars input, 8000 chars output\n";
echo "  - FAQ Bot: 1000 chars input, 3000 chars output\n";
echo "  - General: 2000 chars input, 4000 chars output\n";
echo "\nMessages like 'Was muss § 10 enthalten...' (80 chars) will NO LONGER be truncated.\n";
