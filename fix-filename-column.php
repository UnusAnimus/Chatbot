<?php
/**
 * Fix: Copy title to filename in chatbot_knowledge
 */

define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../../wp-load.php';

global $wpdb;
$docs_table = $wpdb->prefix . 'chatbot_knowledge';

echo "=== Kopiere title → filename ===\n\n";

$result = $wpdb->query("UPDATE {$docs_table} SET filename = title WHERE filename IS NULL OR filename = ''");

echo "Aktualisierte Zeilen: $result\n\n";

echo "=== Überprüfung ===\n";
$docs = $wpdb->get_results("SELECT id, title, filename, bot_type FROM {$docs_table} WHERE bot_type='advisor'", ARRAY_A);
foreach ($docs as $doc) {
    echo "ID {$doc['id']}: title={$doc['title']}, filename={$doc['filename']}\n";
}

echo "\nFertig!\n";
