<?php
define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../../wp-load.php';

global $wpdb;
$chunks_table = $wpdb->prefix . 'rag_chunks';

echo "=== Struktur der rag_chunks Tabelle ===\n\n";
$columns = $wpdb->get_results("DESCRIBE {$chunks_table}", ARRAY_A);
foreach ($columns as $col) {
    echo "{$col['Field']}: {$col['Type']} {$col['Null']} {$col['Key']}\n";
}

echo "\n=== Sample Chunks (erste 3) ===\n\n";
$samples = $wpdb->get_results("SELECT id, document_id, chunk_index, bot_type, LENGTH(chunk_text) as text_len, LENGTH(embedding) as emb_len FROM {$chunks_table} LIMIT 3", ARRAY_A);
foreach ($samples as $s) {
    print_r($s);
}
