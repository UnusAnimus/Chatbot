<?php
/**
 * Check which paragraphs are actually in the chunks
 */

define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../../wp-load.php';

global $wpdb;
$chunks_table = $wpdb->prefix . 'rag_chunks';
$docs_table = $wpdb->prefix . 'chatbot_knowledge';

echo "=== Überprüfung der Paragraphen-Abdeckung ===\n\n";

// Get all chunks with paragraph markers
$sql = "
    SELECT 
        c.id,
        c.chunk_index,
        c.chunk_text,
        k.filename
    FROM {$chunks_table} c
    INNER JOIN {$docs_table} k ON c.document_id = k.id
    WHERE k.bot_type = 'advisor'
      AND c.chunk_text LIKE '%§%'
    ORDER BY k.id, c.chunk_index
";

$results = $wpdb->get_results($sql, ARRAY_A);

if (empty($results)) {
    die("Keine Chunks mit § gefunden!\n");
}

echo "Gefundene Chunks mit §-Zeichen: " . count($results) . "\n\n";

// Extract paragraph numbers
$paragraphs = [];
foreach ($results as $row) {
    preg_match_all('/§\s*(\d+)/', $row['chunk_text'], $matches);
    foreach ($matches[1] as $num) {
        if (!isset($paragraphs[$num])) {
            $paragraphs[$num] = [];
        }
        $paragraphs[$num][] = [
            'file' => $row['filename'],
            'chunk' => $row['chunk_index'],
            'preview' => substr($row['chunk_text'], 0, 100)
        ];
    }
}

ksort($paragraphs, SORT_NUMERIC);

echo "=== Gefundene Paragraphen (sortiert) ===\n\n";
foreach ($paragraphs as $num => $occurrences) {
    echo "§ $num: " . count($occurrences) . " Vorkommen\n";
    foreach ($occurrences as $i => $occ) {
        if ($i < 2) { // Nur erste 2 zeigen
            echo "  - Datei: {$occ['file']}, Chunk: {$occ['chunk']}\n";
            echo "    Vorschau: " . str_replace("\n", " ", $occ['preview']) . "...\n";
        }
    }
    echo "\n";
}

// Check for § 1 specifically
echo "\n=== Detailsuche nach § 1 ===\n\n";
$sql_s1 = "
    SELECT 
        c.chunk_text,
        c.chunk_index,
        k.filename,
        LENGTH(c.chunk_text) as text_length
    FROM {$chunks_table} c
    INNER JOIN {$docs_table} k ON c.document_id = k.id
    WHERE k.bot_type = 'advisor'
      AND (c.chunk_text LIKE '%§ 1 %' OR c.chunk_text LIKE '%§ 1:%' OR c.chunk_text LIKE '%§1%')
    LIMIT 10
";

$s1_results = $wpdb->get_results($sql_s1, ARRAY_A);

if (!empty($s1_results)) {
    echo "§ 1 Chunks gefunden: " . count($s1_results) . "\n\n";
    foreach ($s1_results as $i => $row) {
        echo "Chunk #{$row['chunk_index']} aus {$row['filename']} ({$row['text_length']} Zeichen)\n";
        echo "Text:\n" . $row['chunk_text'] . "\n";
        echo str_repeat("-", 80) . "\n\n";
    }
} else {
    echo "❌ Keine Chunks mit § 1 gefunden!\n\n";
    echo "Das bedeutet: Die ersten Seiten der PDFs wurden nicht gechunkt oder § 1 steht anders geschrieben.\n";
}

// Check first chunks of each document
echo "\n=== Erste 3 Chunks jedes Dokuments ===\n\n";
$sql_first = "
    SELECT 
        k.filename,
        c.chunk_index,
        LEFT(c.chunk_text, 200) as preview
    FROM {$docs_table} k
    LEFT JOIN {$chunks_table} c ON c.document_id = k.id
    WHERE k.bot_type = 'advisor'
      AND c.chunk_index <= 2
    ORDER BY k.id, c.chunk_index
";

$first_results = $wpdb->get_results($sql_first, ARRAY_A);
if (!empty($first_results)) {
    $current_file = null;
    foreach ($first_results as $row) {
        if ($current_file !== $row['filename']) {
            $current_file = $row['filename'];
            echo "\n📄 {$row['filename']}:\n";
        }
        echo "  Chunk {$row['chunk_index']}: " . str_replace("\n", " ", $row['preview']) . "...\n";
    }
}
