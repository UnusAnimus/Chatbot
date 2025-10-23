<?php
define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../../wp-load.php';

global $wpdb;
$chunks_table = $wpdb->prefix . 'rag_chunks';
$docs_table = $wpdb->prefix . 'chatbot_knowledge';

echo "=== Test der get_similar_chunks Query ===\n\n";

$sql = "SELECT c.id, c.chunk_text, c.embedding, k.title, k.bot_type as doc_bot_type, c.bot_type as chunk_bot_type
        FROM {$chunks_table} c
        INNER JOIN {$docs_table} k ON c.document_id = k.id
        WHERE c.bot_type = 'advisor' AND c.embedding IS NOT NULL AND c.embedding != ''
        LIMIT 10";

echo "Query:\n$sql\n\n";

$results = $wpdb->get_results($sql, ARRAY_A);

echo "Ergebnisse: " . count($results) . "\n\n";

if (!empty($results)) {
    foreach ($results as $i => $row) {
        echo "Chunk #{$row['id']}: {$row['title']} (doc_bot_type={$row['doc_bot_type']}, chunk_bot_type={$row['chunk_bot_type']})\n";
        echo "  Text: " . substr($row['chunk_text'], 0, 100) . "...\n";
        echo "  Embedding length: " . strlen($row['embedding']) . "\n\n";
    }
} else {
    echo "❌ Keine Ergebnisse!\n\n";
    
    // Debug: Check both tables separately
    echo "=== Debug: Chunks mit bot_type='advisor' ===\n";
    $chunks_count = $wpdb->get_var("SELECT COUNT(*) FROM {$chunks_table} WHERE bot_type='advisor' AND embedding IS NOT NULL");
    echo "Chunks: $chunks_count\n\n";
    
    echo "=== Debug: Dokumente mit bot_type='advisor' ===\n";
    $docs = $wpdb->get_results("SELECT id, filename, bot_type FROM {$docs_table} WHERE bot_type='advisor'", ARRAY_A);
    echo "Dokumente: " . count($docs) . "\n";
    foreach ($docs as $doc) {
        print_r($doc);
    }
}
