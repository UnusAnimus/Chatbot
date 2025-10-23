<?php
/**
 * Quick refresh script to reload plugin menu
 * 
 * Run this from command line: php refresh-plugin.php
 * Or access via browser: /wp-content/plugins/dual-chatbot-plugin-main/refresh-plugin.php
 */

// Load WordPress
require_once __DIR__ . '/../../../wp-load.php';

if (!current_user_can('manage_options')) {
    die('Access denied - Admin privileges required');
}

echo "🔄 Refreshing Dual Chatbot Plugin...\n\n";

// Flush rewrite rules
flush_rewrite_rules();
echo "✓ Rewrite rules flushed\n";

// Clear transients
delete_transient('dcb_webhook_test');
echo "✓ Transients cleared\n";

// Re-initialize database schema
require_once __DIR__ . '/includes/db-schema.php';
DCB_Database_Schema::init();
DCB_Database_Schema::create_webhook_log_table();
echo "✓ Database schema updated\n";

// Check if webhook files exist
$webhook_file = __DIR__ . '/includes/webhooks.php';
$admin_file = __DIR__ . '/includes/admin/webhook-settings.php';

if (file_exists($webhook_file)) {
    echo "✓ Webhook manager file exists\n";
} else {
    echo "✗ Webhook manager file NOT found\n";
}

if (file_exists($admin_file)) {
    echo "✓ Webhook admin file exists\n";
} else {
    echo "✗ Webhook admin file NOT found\n";
}

// Check if functions are defined
if (function_exists('dcb_capture_lead')) {
    echo "✓ dcb_capture_lead() function available\n";
} else {
    echo "✗ dcb_capture_lead() function NOT available\n";
}

if (function_exists('dcb_register_webhook_admin_menu')) {
    echo "✓ dcb_register_webhook_admin_menu() function available\n";
} else {
    echo "✗ dcb_register_webhook_admin_menu() function NOT available\n";
}

// Check admin_menu hooks
global $wp_filter;
if (isset($wp_filter['admin_menu'])) {
    echo "\n📋 Admin Menu Hooks:\n";
    foreach ($wp_filter['admin_menu']->callbacks as $priority => $callbacks) {
        foreach ($callbacks as $callback) {
            if (is_array($callback['function'])) {
                $name = is_object($callback['function'][0]) 
                    ? get_class($callback['function'][0]) . '::' . $callback['function'][1]
                    : $callback['function'][0] . '::' . $callback['function'][1];
            } else {
                $name = $callback['function'];
            }
            if (strpos($name, 'webhook') !== false || strpos($name, 'dcb') !== false) {
                echo "  Priority $priority: $name\n";
            }
        }
    }
}

echo "\n✅ Plugin refresh complete!\n";
echo "\n🔄 Please reload your WordPress Admin page now.\n";
