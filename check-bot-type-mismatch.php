<?php
define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../../wp-load.php';

global $wpdb;
$table = $wpdb->prefix . 'chatbot_knowledge';

echo "=== Bot-Type Werte in chatbot_knowledge ===\n\n";
$counts = $wpdb->get_results("SELECT bot_type, COUNT(*) as count FROM {$table} GROUP BY bot_type", ARRAY_A);
foreach ($counts as $c) {
    echo "bot_type='{$c['bot_type']}': {$c['count']} Dokumente\n";
}

echo "\n=== Admin erwartet bot='members' für Advisor ===\n";
echo "Problem: Dokumente haben bot_type='advisor', aber Admin sucht nach bot='members'\n";
