<?php
/**
 * Finale RAG-Diagnose: Teste ob Chunks gefunden werden
 */

require_once __DIR__ . '/../../../wp-load.php';

header('Content-Type: text/html; charset=utf-8');

global $wpdb;

echo "<!DOCTYPE html><html><head><meta charset='utf-8'><title>RAG Final Check</title></head><body>";
echo "<h1>🔍 RAG Finale Diagnose</h1>";
echo "<pre>";

$chunks_table = $wpdb->prefix . 'rag_chunks';
$docs_table = $wpdb->prefix . 'chatbot_knowledge';

// Test Query
$test_query = "Hast du Statuten in deiner Wissensdatenbank?";
echo "Test-Frage: {$test_query}\n\n";

// 1. Direkter JOIN-Test
echo "1️⃣  Teste JOIN mit document_id:\n";

$join_test = $wpdb->get_results("
    SELECT c.id, c.document_id, k.id as doc_id, k.title, 
           SUBSTRING(c.chunk_text, 1, 100) as text_preview
    FROM {$chunks_table} c
    INNER JOIN {$docs_table} k ON c.document_id = k.id
    WHERE c.bot_type = 'advisor' AND c.embedding IS NOT NULL
    LIMIT 5
");

if (empty($join_test)) {
    echo "❌ JOIN liefert KEINE Ergebnisse!\n";
    echo "Problem: Chunks können nicht mit Dokumenten verknüpft werden\n\n";
    
    // Debug
    $sample = $wpdb->get_row("SELECT document_id FROM {$chunks_table} WHERE bot_type='advisor' LIMIT 1");
    if ($sample) {
        echo "Beispiel document_id aus Chunk: {$sample->document_id}\n";
        
        $doc_exists = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$docs_table} WHERE id = %d",
            $sample->document_id
        ));
        echo "Dokument mit ID {$sample->document_id} existiert: " . ($doc_exists ? 'JA' : 'NEIN') . "\n\n";
    }
    
} else {
    echo "✅ JOIN funktioniert! Gefunden: " . count($join_test) . " Chunks\n\n";
    foreach ($join_test as $row) {
        echo "Chunk {$row->id}: document_id={$row->document_id} -> Doc {$row->doc_id} ({$row->title})\n";
        echo "   Text: {$row->text_preview}...\n\n";
    }
}

// 2. Simuliere RAG-Suche (ohne Embedding-Berechnung)
echo "2️⃣  Chunks mit Embeddings:\n";

$chunks_with_emb = $wpdb->get_var("
    SELECT COUNT(*) 
    FROM {$chunks_table} c
    INNER JOIN {$docs_table} k ON c.document_id = k.id
    WHERE c.bot_type = 'advisor' AND c.embedding IS NOT NULL
");

echo "Chunks mit Embeddings (die der Chatbot finden kann): {$chunks_with_emb}\n\n";

if ($chunks_with_emb == 0) {
    echo "❌ PROBLEM: Keine Chunks mit Embeddings gefunden!\n";
    echo "Der Chatbot hat keine Daten zum Suchen.\n\n";
} else {
    echo "✅ {$chunks_with_emb} Chunks verfügbar für RAG-Suche\n\n";
}

// 3. Fazit
echo str_repeat('=', 80) . "\n";
echo "📊 FAZIT:\n\n";

if (count($join_test) > 0 && $chunks_with_emb > 0) {
    echo "✅ RAG ist serverseitig BEREIT!\n\n";
    echo "Das Problem ist wahrscheinlich:\n";
    echo "1. Browser-Cache lädt alte JavaScript-Version\n";
    echo "2. Service Worker cached alte Dateien\n\n";
    echo "LÖSUNG:\n";
    echo "- Drücken Sie F12 (Developer Tools)\n";
    echo "- Gehen Sie zu 'Application' Tab\n";
    echo "- Links: 'Service Workers' → 'Unregister'\n";
    echo "- Dann: 'Storage' → 'Clear site data'\n";
    echo "- Seite neu laden (F5)\n";
} else {
    echo "❌ RAG funktioniert NICHT!\n";
    echo "Chunks können nicht mit Dokumenten verknüpft werden.\n";
}

echo "</pre>";
echo "</body></html>";
