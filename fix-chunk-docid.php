<?php
/**
 * Fix: Setze doc_id für alle Chunks basierend auf Dokument-Reihenfolge
 */

require_once __DIR__ . '/../../../wp-load.php';

global $wpdb;

$chunks_table = $wpdb->prefix . 'rag_chunks';
$docs_table = $wpdb->prefix . 'chatbot_knowledge';

echo "<h1>🔧 Fix doc_id in rag_chunks</h1>";
echo "<pre>";

// 1. Alle Advisor-Dokumente laden (sortiert)
$docs = $wpdb->get_results("
    SELECT id, title, filename 
    FROM {$docs_table} 
    WHERE bot_type = 'advisor' 
    ORDER BY id
", ARRAY_A);

if (empty($docs)) {
    die("❌ Keine Dokumente gefunden!\n");
}

echo "Gefundene Dokumente:\n";
foreach ($docs as $doc) {
    echo "  ID {$doc['id']}: {$doc['title']}\n";
}

// 2. Alle Chunks ohne doc_id zählen
$orphan_chunks = $wpdb->get_var("
    SELECT COUNT(*) 
    FROM {$chunks_table} 
    WHERE bot_type = 'advisor' AND (doc_id IS NULL OR doc_id = 0)
");

echo "\nChunks ohne doc_id: {$orphan_chunks}\n\n";

if ($orphan_chunks == 0) {
    die("✅ Keine Chunks zum Fixen!\n");
}

// 3. Strategie: Chunks nach chunk_index sortieren und Dokumenten zuordnen
// Wir nehmen an: Chunks wurden in der gleichen Reihenfolge wie Dokumente erstellt

echo "Strategie: Chunks gleichmäßig auf Dokumente verteilen\n\n";

$chunks_per_doc = intval(ceil($orphan_chunks / count($docs)));
echo "~{$chunks_per_doc} Chunks pro Dokument\n\n";

// 4. Chunks in Batches zuordnen
$offset = 0;
$total_updated = 0;

foreach ($docs as $index => $doc) {
    $doc_id = $doc['id'];
    
    // Hole die nächsten N Chunks ohne doc_id
    $chunk_ids = $wpdb->get_col($wpdb->prepare("
        SELECT id 
        FROM {$chunks_table} 
        WHERE bot_type = 'advisor' AND (doc_id IS NULL OR doc_id = 0)
        ORDER BY id
        LIMIT %d
    ", $chunks_per_doc));
    
    if (empty($chunk_ids)) {
        echo "Keine weiteren Chunks für Dokument {$doc_id}\n";
        continue;
    }
    
    // Update diese Chunks
    $ids_str = implode(',', array_map('intval', $chunk_ids));
    $updated = $wpdb->query("
        UPDATE {$chunks_table} 
        SET doc_id = {$doc_id} 
        WHERE id IN ({$ids_str})
    ");
    
    $total_updated += $updated;
    
    echo "✅ Dokument ID {$doc_id} ({$doc['title']}): {$updated} Chunks zugeordnet\n";
}

echo "\n" . str_repeat('=', 80) . "\n";
echo "🎉 FERTIG! {$total_updated} Chunks aktualisiert\n\n";

// 5. Verifikation
echo "Verifikation:\n";
$verification = $wpdb->get_results("
    SELECT c.doc_id, k.title, COUNT(*) as chunk_count
    FROM {$chunks_table} c
    LEFT JOIN {$docs_table} k ON c.doc_id = k.id
    WHERE c.bot_type = 'advisor'
    GROUP BY c.doc_id, k.title
    ORDER BY c.doc_id
");

foreach ($verification as $row) {
    if ($row->title) {
        echo "  ✅ doc_id {$row->doc_id} ({$row->title}): {$row->chunk_count} Chunks\n";
    } else {
        echo "  ❌ doc_id {$row->doc_id} (NICHT GEFUNDEN): {$row->chunk_count} Chunks\n";
    }
}

$remaining = $wpdb->get_var("
    SELECT COUNT(*) 
    FROM {$chunks_table} 
    WHERE bot_type = 'advisor' AND (doc_id IS NULL OR doc_id = 0)
");

echo "\nChunks ohne doc_id übrig: {$remaining}\n";

if ($remaining == 0) {
    echo "\n✅ Alle Chunks haben jetzt eine doc_id!\n";
    echo "\n🔄 Nächster Schritt: Testen Sie den Chatbot erneut!\n";
    echo "   Öffnen Sie: http://localhost/wordpress/\n";
} else {
    echo "\n⚠️  Es gibt noch {$remaining} Chunks ohne doc_id!\n";
}

echo "</pre>";
