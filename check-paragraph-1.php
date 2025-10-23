<?php
/**
 * Check which chunks contain "§ 1" or "§1"
 */

require_once __DIR__ . '/../../../wp-load.php';

global $wpdb;

$chunks_table = $wpdb->prefix . 'rag_chunks';

echo "=== Searching for chunks containing '§ 1' ===\n\n";

// Search for chunks containing § 1
$results = $wpdb->get_results("
    SELECT id, document_id, bot_type, 
           SUBSTRING(chunk_text, 1, 300) as preview,
           LENGTH(chunk_text) as length
    FROM {$chunks_table}
    WHERE chunk_text LIKE '%§ 1%' OR chunk_text LIKE '%§1%'
    ORDER BY id
    LIMIT 20
", ARRAY_A);

if (empty($results)) {
    echo "❌ No chunks found containing '§ 1'\n";
} else {
    echo "✅ Found " . count($results) . " chunks containing '§ 1':\n\n";
    foreach ($results as $row) {
        echo "Chunk #{$row['id']} (doc {$row['document_id']}, bot_type={$row['bot_type']}):\n";
        echo "Length: {$row['length']} chars\n";
        echo "Preview: " . $row['preview'] . "...\n\n";
        echo "---\n\n";
    }
}

// Also check if the symbol is encoded differently
echo "\n=== Checking for UTF-8 variations ===\n\n";
$results2 = $wpdb->get_results("
    SELECT id, SUBSTRING(chunk_text, 1, 100) as preview
    FROM {$chunks_table}
    WHERE chunk_text LIKE '%Sitz, Name%' OR chunk_text LIKE '%Tätigkeitsbereich%'
    ORDER BY id
    LIMIT 5
", ARRAY_A);

if (!empty($results2)) {
    echo "Found chunks with 'Sitz, Name' or 'Tätigkeitsbereich':\n";
    foreach ($results2 as $row) {
        echo "Chunk #{$row['id']}: {$row['preview']}...\n";
    }
}
