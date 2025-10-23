<?php
define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../../wp-load.php';

global $wpdb;
$chunks_table = $wpdb->prefix . 'rag_chunks';
$docs_table = $wpdb->prefix . 'chatbot_knowledge';

echo "=== Überprüfung document_id vs. Dokumente ===\n\n";

// Get a sample chunk
$sample = $wpdb->get_row("SELECT id, document_id, chunk_text FROM {$chunks_table} WHERE bot_type='advisor' LIMIT 1", ARRAY_A);

echo "Sample Chunk:\n";
print_r($sample);

echo "\n=== Suche nach document_id={$sample['document_id']} in chatbot_knowledge ===\n";
$doc = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$docs_table} WHERE id=%d", $sample['document_id']), ARRAY_A);

if ($doc) {
    echo "Dokument gefunden:\n";
    print_r($doc);
} else {
    echo "❌ KEIN Dokument gefunden für document_id={$sample['document_id']}!\n\n";
    
    echo "=== Alle Dokumente in chatbot_knowledge ===\n";
    $all_docs = $wpdb->get_results("SELECT id, filename, title, bot_type FROM {$docs_table}", ARRAY_A);
    foreach ($all_docs as $d) {
        print_r($d);
    }
    
    echo "\n=== Document IDs in Chunks ===\n";
    $chunk_doc_ids = $wpdb->get_results("SELECT DISTINCT document_id FROM {$chunks_table}", ARRAY_A);
    foreach ($chunk_doc_ids as $cdi) {
        echo "document_id: {$cdi['document_id']}\n";
    }
}
