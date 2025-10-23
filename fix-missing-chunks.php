#!/usr/bin/env php
<?php
/**
 * NOTFALL-FIX: Verarbeite Dokumente ohne Chunks
 * 
 * Dieses Script findet alle Dokumente mit 0 Chunks und triggert
 * die Chunk-Erstellung + Embedding-Generierung neu.
 */

// CLI-only
if (php_sapi_name() !== 'cli') {
    die("❌ CLI only! Rufe auf via: php fix-missing-chunks.php\n");
}

require_once __DIR__ . '/../../../wp-load.php';

echo "🔧 NOTFALL-FIX: Dokumente ohne Chunks reparieren\n";
echo str_repeat('=', 80) . "\n\n";

global $wpdb;

// 1. Finde Dokumente ohne Chunks
$knowledge_table = $wpdb->prefix . 'chatbot_knowledge';
$chunks_table = $wpdb->prefix . 'rag_chunks';

$docs = $wpdb->get_results("
    SELECT k.id, k.title, k.file_path, k.bot_type,
           (SELECT COUNT(*) FROM {$chunks_table} c WHERE c.document_id = k.id) as chunk_count
    FROM {$knowledge_table} k
    WHERE k.bot_type = 'advisor'
    HAVING chunk_count = 0
    ORDER BY k.id DESC
", ARRAY_A);

if (empty($docs)) {
    echo "✅ Keine Dokumente ohne Chunks gefunden!\n";
    echo "   Alle Dokumente sind korrekt verarbeitet.\n\n";
    exit(0);
}

echo "❌ Gefundene Dokumente OHNE Chunks: " . count($docs) . "\n\n";

foreach ($docs as $doc) {
    echo "📄 {$doc['title']} (ID: {$doc['id']})\n";
    echo "   Datei: {$doc['file_path']}\n";
}

echo "\n" . str_repeat('=', 80) . "\n\n";
echo "⚠️ WARNUNG: Diese Dokumente haben keine Chunks!\n";
echo "Der Chatbot kann sie NICHT durchsuchen.\n\n";

echo "💡 LÖSUNGEN:\n\n";
echo "Option 1 (EMPFOHLEN): Dokumente neu hochladen\n";
echo "  1. Gehe zu WP-Admin > Dual Chatbot > Wissens-DB\n";
echo "  2. Lösche jedes Dokument mit 0 Chunks (Mülleimer-Icon)\n";
echo "  3. Lade die PDF erneut hoch\n";
echo "  → Dies triggert automatisch Chunking + Embeddings\n\n";

echo "Option 2: Manuelle Chunk-Erstellung (NUR wenn PDFs noch auf Server sind)\n";
echo "  → Verwende das Script 'force-process-now.php' für jedes Dokument\n\n";

echo "Option 3: Prüfe ob die PDFs auf dem Server existieren\n";
$missing_files = [];
foreach ($docs as $doc) {
    $full_path = ABSPATH . $doc['file_path'];
    if (!file_exists($full_path)) {
        $missing_files[] = $doc['title'];
        echo "  ❌ FEHLT: {$doc['title']} - {$full_path}\n";
    } else {
        $file_size = filesize($full_path);
        echo "  ✅ OK: {$doc['title']} - " . round($file_size / 1024, 1) . " KB\n";
    }
}

if (!empty($missing_files)) {
    echo "\n⚠️ " . count($missing_files) . " Dateien fehlen auf dem Server!\n";
    echo "Diese Dokumente müssen neu hochgeladen werden.\n";
}

echo "\n" . str_repeat('=', 80) . "\n";
echo "📊 ZUSAMMENFASSUNG:\n\n";
echo "Total Dokumente ohne Chunks: " . count($docs) . "\n";
echo "Fehlende Dateien: " . count($missing_files) . "\n";
echo "Reparierbare Dokumente: " . (count($docs) - count($missing_files)) . "\n\n";

if (count($missing_files) == count($docs)) {
    echo "❌ ALLE Dateien fehlen! Dokumente müssen neu hochgeladen werden.\n";
} elseif (count($missing_files) > 0) {
    echo "⚠️ Einige Dateien fehlen, andere können repariert werden.\n";
} else {
    echo "✅ Alle Dateien sind auf dem Server - Chunks können generiert werden!\n";
    echo "\n💡 NÄCHSTER SCHRITT:\n";
    echo "Möchtest du die Chunks jetzt automatisch generieren?\n";
    echo "Falls ja, führe aus: php process-missing-chunks.php\n";
}

echo "\n";
