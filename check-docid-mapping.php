<?php
/**
 * Prüfe doc_id Verknüpfung
 */

require_once __DIR__ . '/../../../wp-load.php';

global $wpdb;

echo "<h1>🔍 Prüfe doc_id Verknüpfung</h1>";
echo "<pre>";

$chunks_table = $wpdb->prefix . 'rag_chunks';
$docs_table = $wpdb->prefix . 'chatbot_knowledge';

// 1. Dokument-IDs in chatbot_knowledge
echo "1️⃣  Dokument-IDs in chatbot_knowledge:\n";
$docs = $wpdb->get_results("SELECT id, title FROM {$docs_table} WHERE bot_type = 'advisor' ORDER BY id");

if (empty($docs)) {
    echo "❌ Keine Dokumente gefunden!\n";
} else {
    foreach ($docs as $doc) {
        echo "   ID {$doc->id}: {$doc->title}\n";
    }
}

// 2. doc_id Werte in rag_chunks
echo "\n2️⃣  doc_id Werte in rag_chunks (DISTINCT):\n";
$chunk_doc_ids = $wpdb->get_results("SELECT DISTINCT doc_id, COUNT(*) as count FROM {$chunks_table} WHERE bot_type = 'advisor' GROUP BY doc_id ORDER BY doc_id");

if (empty($chunk_doc_ids)) {
    echo "❌ Keine Chunks gefunden!\n";
} else {
    foreach ($chunk_doc_ids as $row) {
        echo "   doc_id {$row->doc_id}: {$row->count} Chunks\n";
    }
}

// 3. Prüfe ob JOIN funktioniert
echo "\n3️⃣  Test JOIN:\n";
$join_test = $wpdb->get_results("
    SELECT c.doc_id, k.id, k.title, COUNT(*) as chunk_count
    FROM {$chunks_table} c
    LEFT JOIN {$docs_table} k ON c.doc_id = k.id
    WHERE c.bot_type = 'advisor'
    GROUP BY c.doc_id, k.id, k.title
");

if (empty($join_test)) {
    echo "❌ JOIN liefert keine Ergebnisse!\n";
} else {
    echo "JOIN Ergebnisse:\n";
    foreach ($join_test as $row) {
        if ($row->id === null) {
            echo "   ❌ doc_id {$row->doc_id}: NICHT GEFUNDEN in chatbot_knowledge ({$row->chunk_count} Chunks)\n";
        } else {
            echo "   ✅ doc_id {$row->doc_id} = knowledge.id {$row->id}: {$row->title} ({$row->chunk_count} Chunks)\n";
        }
    }
}

// 4. Lösung: doc_id korrigieren
echo "\n4️⃣  Mögliche Lösungen:\n";

if (!empty($docs) && !empty($chunk_doc_ids)) {
    $doc_ids = array_map(function($d) { return $d->id; }, $docs);
    $chunk_ids = array_map(function($c) { return $c->doc_id; }, $chunk_doc_ids);
    
    $missing = array_diff($chunk_ids, $doc_ids);
    
    if (!empty($missing)) {
        echo "⚠️  Chunks referenzieren nicht-existierende doc_ids: " . implode(', ', $missing) . "\n";
        echo "\nLösung 1: Chunks mit falschen doc_ids löschen\n";
        echo "DELETE FROM {$chunks_table} WHERE doc_id NOT IN (" . implode(',', $doc_ids) . ");\n";
        
        echo "\nLösung 2: doc_ids in Chunks aktualisieren (falls Mapping bekannt)\n";
        echo "UPDATE {$chunks_table} SET doc_id = X WHERE doc_id = Y;\n";
    } else {
        echo "✅ Alle doc_ids sind gültig!\n";
        echo "\nProblem liegt woanders. Prüfe Spaltentypen:\n";
        
        // Spaltentypen prüfen
        $chunks_cols = $wpdb->get_results("SHOW COLUMNS FROM {$chunks_table} WHERE Field = 'doc_id'");
        $docs_cols = $wpdb->get_results("SHOW COLUMNS FROM {$docs_table} WHERE Field = 'id'");
        
        echo "\nSpaltentyp doc_id in rag_chunks: " . $chunks_cols[0]->Type . "\n";
        echo "Spaltentyp id in chatbot_knowledge: " . $docs_cols[0]->Type . "\n";
    }
}

echo "</pre>";
