<?php
/**
 * Direkte Chunk-Analyse
 */

require_once __DIR__ . '/../../../wp-load.php';

global $wpdb;

$chunks_table = $wpdb->prefix . 'rag_chunks';
$docs_table = $wpdb->prefix . 'chatbot_knowledge';

echo "<h1>🔍 Direkte Chunk-Analyse</h1>";
echo "<pre>";

// 1. Alle Spalten in rag_chunks anzeigen
echo "1️⃣  Spalten in rag_chunks:\n";
$columns = $wpdb->get_results("SHOW COLUMNS FROM {$chunks_table}");
foreach ($columns as $col) {
    echo "  - {$col->Field} ({$col->Type})\n";
}

// 2. Erste 10 Chunks mit ALLEN Spalten
echo "\n2️⃣  Erste 10 Chunks (alle Felder):\n";
$chunks = $wpdb->get_results("
    SELECT * 
    FROM {$chunks_table} 
    WHERE bot_type = 'advisor'
    LIMIT 10
", ARRAY_A);

if (empty($chunks)) {
    echo "❌ Keine Chunks gefunden!\n";
} else {
    foreach ($chunks as $i => $chunk) {
        echo "\nChunk " . ($i + 1) . ":\n";
        foreach ($chunk as $key => $value) {
            if ($key === 'embedding') {
                $val_display = $value ? '(vorhanden: ' . strlen($value) . ' bytes)' : '(leer)';
            } else if ($key === 'chunk_text') {
                $val_display = substr($value, 0, 100) . '...';
            } else {
                $val_display = $value;
            }
            echo "  {$key}: {$val_display}\n";
        }
    }
}

// 3. doc_id Statistik
echo "\n3️⃣  doc_id Statistik:\n";
$stats = $wpdb->get_results("
    SELECT 
        doc_id,
        COUNT(*) as count,
        SUM(CASE WHEN embedding IS NOT NULL THEN 1 ELSE 0 END) as with_embedding
    FROM {$chunks_table}
    WHERE bot_type = 'advisor'
    GROUP BY doc_id
    ORDER BY doc_id
");

if (empty($stats)) {
    echo "❌ Keine Statistik verfügbar!\n";
} else {
    foreach ($stats as $stat) {
        echo "  doc_id {$stat->doc_id}: {$stat->count} Chunks ({$stat->with_embedding} mit Embeddings)\n";
    }
}

// 4. JOIN Test mit expliziten Spalten
echo "\n4️⃣  JOIN Test (explizit):\n";
$join_result = $wpdb->get_results("
    SELECT 
        c.id as chunk_id,
        c.doc_id,
        c.bot_type,
        k.id as doc_table_id,
        k.title
    FROM {$chunks_table} c
    INNER JOIN {$docs_table} k ON c.doc_id = k.id
    WHERE c.bot_type = 'advisor' AND c.embedding IS NOT NULL
    LIMIT 5
");

if (empty($join_result)) {
    echo "❌ JOIN liefert KEINE Ergebnisse!\n";
    
    // Debug: Warum nicht?
    echo "\nDebug - Prüfe Einzelwerte:\n";
    
    $sample_chunk = $wpdb->get_row("SELECT id, doc_id FROM {$chunks_table} WHERE bot_type = 'advisor' LIMIT 1", ARRAY_A);
    if ($sample_chunk) {
        echo "  Beispiel-Chunk: id={$sample_chunk['id']}, doc_id={$sample_chunk['doc_id']}\n";
        echo "  doc_id Typ: " . gettype($sample_chunk['doc_id']) . "\n";
        echo "  doc_id Wert: '" . $sample_chunk['doc_id'] . "'\n";
        
        $doc_exists = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$docs_table} WHERE id = %d", $sample_chunk['doc_id']));
        echo "  Dokument mit dieser ID existiert: " . ($doc_exists ? 'JA' : 'NEIN') . "\n";
        
        if (!$doc_exists) {
            echo "\n  ❌ PROBLEM: doc_id {$sample_chunk['doc_id']} existiert nicht in chatbot_knowledge!\n";
        }
    }
    
} else {
    echo "✅ JOIN funktioniert! {$join_result->rowcount} Ergebnisse:\n";
    foreach ($join_result as $row) {
        echo "  Chunk {$row->chunk_id} -> doc_id {$row->doc_id} -> Doc {$row->doc_table_id} ({$row->title})\n";
    }
}

echo "</pre>";
