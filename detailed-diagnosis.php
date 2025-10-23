<?php
/**
 * Detaillierte Diagnose der RAG-Datenbank
 */

// WordPress laden
require_once __DIR__ . '/../../../wp-load.php';

global $wpdb;

?>
<!DOCTYPE html>
<html>
<head>
    <title>RAG Detaillierte Diagnose</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        table { border-collapse: collapse; width: 100%; margin: 20px 0; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #4CAF50; color: white; }
        .bad { background-color: #ffcccc; }
        .good { background-color: #ccffcc; }
        .warning { background-color: #fff3cd; }
        h2 { color: #333; border-bottom: 2px solid #4CAF50; padding-bottom: 5px; }
        pre { background: #f4f4f4; padding: 10px; border-radius: 4px; overflow-x: auto; }
    </style>
</head>
<body>

<h1>🔬 RAG Detaillierte Diagnose</h1>

<?php

// 1. DOKUMENTE ANALYSIEREN
echo "<h2>📄 Dokumente in chatbot_knowledge (bot_type='advisor')</h2>";

$docs = $wpdb->get_results("
    SELECT id, title, filename, 
           LENGTH(extracted_text) as text_length,
           SUBSTRING(extracted_text, 1, 300) as text_preview,
           created_at
    FROM {$wpdb->prefix}chatbot_knowledge 
    WHERE bot_type = 'advisor'
    ORDER BY id
");

if (empty($docs)) {
    echo "<p style='color: red;'>❌ Keine Dokumente gefunden!</p>";
} else {
    echo "<table>";
    echo "<tr><th>ID</th><th>Titel</th><th>Dateiname</th><th>Text-Länge</th><th>Platzhalter?</th><th>Text-Vorschau (erste 300 Zeichen)</th></tr>";
    
    foreach ($docs as $doc) {
        $is_placeholder = (strpos($doc->text_preview, '[PDF -') !== false);
        $class = $is_placeholder ? 'bad' : 'good';
        $status = $is_placeholder ? '❌ JA (Platzhalter!)' : '✅ NEIN (Echter Text)';
        
        echo "<tr class='{$class}'>";
        echo "<td><strong>{$doc->id}</strong></td>";
        echo "<td>" . esc_html($doc->title) . "</td>";
        echo "<td>" . esc_html($doc->filename) . "</td>";
        echo "<td>" . number_format($doc->text_length) . " Zeichen</td>";
        echo "<td><strong>{$status}</strong></td>";
        echo "<td><pre>" . esc_html($doc->text_preview) . "</pre></td>";
        echo "</tr>";
    }
    echo "</table>";
}

// 2. CHUNKS ANALYSIEREN
echo "<h2>📦 Chunks in rag_chunks (bot_type='advisor')</h2>";

$chunk_stats = $wpdb->get_results("
    SELECT 
        c.doc_id,
        d.title,
        COUNT(*) as total_chunks,
        SUM(CASE WHEN c.embedding IS NOT NULL THEN 1 ELSE 0 END) as chunks_with_embeddings,
        MIN(LENGTH(c.chunk_text)) as min_chunk_length,
        MAX(LENGTH(c.chunk_text)) as max_chunk_length,
        AVG(LENGTH(c.chunk_text)) as avg_chunk_length
    FROM {$wpdb->prefix}rag_chunks c
    LEFT JOIN {$wpdb->prefix}chatbot_knowledge d ON c.doc_id = d.id
    WHERE c.bot_type = 'advisor'
    GROUP BY c.doc_id
    ORDER BY c.doc_id
");

if (empty($chunk_stats)) {
    echo "<p style='color: red;'>❌ Keine Chunks gefunden!</p>";
} else {
    echo "<table>";
    echo "<tr><th>Doc ID</th><th>Titel</th><th>Chunks Gesamt</th><th>Mit Embeddings</th><th>Min Länge</th><th>Avg Länge</th><th>Max Länge</th></tr>";
    
    foreach ($chunk_stats as $stat) {
        echo "<tr>";
        echo "<td><strong>{$stat->doc_id}</strong></td>";
        echo "<td>" . esc_html($stat->title) . "</td>";
        echo "<td>{$stat->total_chunks}</td>";
        echo "<td>{$stat->chunks_with_embeddings}</td>";
        echo "<td>" . number_format($stat->min_chunk_length) . "</td>";
        echo "<td>" . number_format($stat->avg_chunk_length, 0) . "</td>";
        echo "<td>" . number_format($stat->max_chunk_length) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// 3. CHUNK-TEXT SAMPLES PRÜFEN
echo "<h2>🔍 Chunk-Text Samples (erste 5 Chunks mit Embeddings)</h2>";

$sample_chunks = $wpdb->get_results("
    SELECT c.id, c.doc_id, d.title, 
           SUBSTRING(c.chunk_text, 1, 400) as text_sample,
           LENGTH(c.chunk_text) as text_length
    FROM {$wpdb->prefix}rag_chunks c
    LEFT JOIN {$wpdb->prefix}chatbot_knowledge d ON c.doc_id = d.id
    WHERE c.bot_type = 'advisor' AND c.embedding IS NOT NULL
    ORDER BY c.id
    LIMIT 5
");

if (empty($sample_chunks)) {
    echo "<p style='color: red;'>❌ Keine Chunks mit Embeddings gefunden!</p>";
} else {
    echo "<table>";
    echo "<tr><th>Chunk ID</th><th>Doc ID</th><th>Dokument</th><th>Text-Länge</th><th>Platzhalter?</th><th>Text Sample (erste 400 Zeichen)</th></tr>";
    
    foreach ($sample_chunks as $chunk) {
        $is_placeholder = (strpos($chunk->text_sample, '[PDF -') !== false);
        $class = $is_placeholder ? 'bad' : 'good';
        $status = $is_placeholder ? '❌ JA (Platzhalter!)' : '✅ NEIN';
        
        echo "<tr class='{$class}'>";
        echo "<td>{$chunk->id}</td>";
        echo "<td><strong>{$chunk->doc_id}</strong></td>";
        echo "<td>" . esc_html($chunk->title) . "</td>";
        echo "<td>" . number_format($chunk->text_length) . " Zeichen</td>";
        echo "<td><strong>{$status}</strong></td>";
        echo "<td><pre>" . esc_html($chunk->text_sample) . "</pre></td>";
        echo "</tr>";
    }
    echo "</table>";
}

// 4. EMBEDDING FORMAT PRÜFEN
echo "<h2>🧮 Embedding Format Check (erste 3 Embeddings)</h2>";

$embedding_samples = $wpdb->get_results("
    SELECT id, doc_id, 
           LEFT(embedding, 100) as embedding_preview,
           LENGTH(embedding) as embedding_size
    FROM {$wpdb->prefix}rag_chunks
    WHERE bot_type = 'advisor' AND embedding IS NOT NULL
    LIMIT 3
");

if (empty($embedding_samples)) {
    echo "<p style='color: red;'>❌ Keine Embeddings gefunden!</p>";
} else {
    echo "<table>";
    echo "<tr><th>Chunk ID</th><th>Doc ID</th><th>Embedding Size</th><th>Format OK?</th><th>Embedding Preview</th></tr>";
    
    foreach ($embedding_samples as $emb) {
        $is_json = (substr($emb->embedding_preview, 0, 1) === '[');
        $class = $is_json ? 'good' : 'bad';
        $status = $is_json ? '✅ JSON Array' : '❌ Kein JSON';
        
        echo "<tr class='{$class}'>";
        echo "<td>{$emb->id}</td>";
        echo "<td>{$emb->doc_id}</td>";
        echo "<td>" . number_format($emb->embedding_size) . " bytes</td>";
        echo "<td><strong>{$status}</strong></td>";
        echo "<td><code>" . esc_html($emb->embedding_preview) . "...</code></td>";
        echo "</tr>";
    }
    echo "</table>";
}

// 5. ZUSAMMENFASSUNG UND EMPFEHLUNG
echo "<h2>🎯 Zusammenfassung und Empfehlung</h2>";

$total_docs = count($docs);
$placeholder_docs = 0;
$real_docs = 0;

foreach ($docs as $doc) {
    if (strpos($doc->text_preview, '[PDF -') !== false) {
        $placeholder_docs++;
    } else {
        $real_docs++;
    }
}

echo "<table>";
echo "<tr><th>Metrik</th><th>Wert</th><th>Status</th></tr>";
echo "<tr><td>Dokumente Gesamt</td><td><strong>{$total_docs}</strong></td><td>" . ($total_docs > 0 ? '✅' : '❌') . "</td></tr>";
echo "<tr class='bad'><td>Dokumente mit Platzhalter-Text</td><td><strong>{$placeholder_docs}</strong></td><td>" . ($placeholder_docs == 0 ? '✅' : '❌') . "</td></tr>";
echo "<tr class='good'><td>Dokumente mit echtem Text</td><td><strong>{$real_docs}</strong></td><td>" . ($real_docs > 0 ? '✅' : '❌') . "</td></tr>";
echo "</table>";

echo "<div style='background: #fff3cd; border: 2px solid #ffc107; padding: 15px; border-radius: 5px; margin: 20px 0;'>";
echo "<h3>💡 Empfehlung:</h3>";

if ($placeholder_docs > 0) {
    echo "<p style='color: red; font-weight: bold;'>❌ Problem gefunden: Es gibt noch {$placeholder_docs} Dokument(e) mit Platzhalter-Text!</p>";
    echo "<p><strong>Lösung:</strong> Diese Dokumente müssen gelöscht werden:</p>";
    echo "<ol>";
    
    foreach ($docs as $doc) {
        if (strpos($doc->text_preview, '[PDF -') !== false) {
            echo "<li>Dokument ID {$doc->id}: {$doc->title}</li>";
        }
    }
    
    echo "</ol>";
    echo "<p><strong>Führen Sie aus:</strong></p>";
    echo "<pre>DELETE FROM {$wpdb->prefix}chatbot_knowledge WHERE id IN (" . implode(',', array_map(function($d) { 
        return strpos($d->text_preview, '[PDF -') !== false ? $d->id : null; 
    }, array_filter($docs))) . ");</pre>";
} else {
    echo "<p style='color: green; font-weight: bold;'>✅ Alle Dokumente haben echten Text!</p>";
    echo "<p>Das Problem liegt woanders. Mögliche Ursachen:</p>";
    echo "<ul>";
    echo "<li>Embeddings sind nicht korrekt erstellt</li>";
    echo "<li>Query-Embedding passt nicht zu Document-Embeddings</li>";
    echo "<li>Chunks sind zu kurz oder unvollständig</li>";
    echo "</ul>";
}

echo "</div>";

?>

<hr>
<p><a href="./">← Zurück zum Plugin-Verzeichnis</a></p>

</body>
</html>
