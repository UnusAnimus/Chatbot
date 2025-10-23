<?php
/**
 * Clean up old chunks and keep only new ones
 */

// Load WordPress
require_once(__DIR__ . '/../../../wp-load.php');

if (!current_user_can('manage_options')) {
    wp_die('Keine Berechtigung');
}

header('Content-Type: text/html; charset=utf-8');

echo "<h1>🧹 Alte Chunks bereinigen</h1>";
echo "<style>body{font-family:Arial;margin:20px;}.success{color:green;font-weight:bold;}.error{color:red;font-weight:bold;}</style>";

global $wpdb;

$docs_table = $wpdb->prefix . 'chatbot_knowledge';
$chunks_table = $wpdb->prefix . 'rag_chunks';

// Find documents with placeholder content
$docs = $wpdb->get_results("
    SELECT id, title, LENGTH(content) as content_len, SUBSTRING(content, 1, 50) as preview
    FROM {$docs_table}
    ORDER BY uploaded_at DESC
");

echo "<h2>📚 Alle Dokumente:</h2>";
echo "<table border='1' cellpadding='5' style='border-collapse:collapse;width:100%;'>";
echo "<tr><th>ID</th><th>Titel</th><th>Content Länge</th><th>Vorschau</th><th>Status</th></tr>";

$good_docs = array();
$bad_docs = array();

foreach ($docs as $doc) {
    $is_placeholder = (strpos($doc->preview, '[PDF') !== false || $doc->content_len < 100);
    
    echo "<tr>";
    echo "<td>#{$doc->id}</td>";
    echo "<td>{$doc->title}</td>";
    echo "<td>" . number_format($doc->content_len) . "</td>";
    echo "<td>" . htmlspecialchars($doc->preview) . "</td>";
    
    if ($is_placeholder) {
        echo "<td class='error'>❌ Platzhalter</td>";
        $bad_docs[] = $doc->id;
    } else {
        echo "<td class='success'>✅ Echter Text</td>";
        $good_docs[] = $doc->id;
    }
    echo "</tr>";
}

echo "</table>";

echo "<hr>";
echo "<h2>🎯 Aktion:</h2>";

if (empty($bad_docs)) {
    echo "<p class='success'>✅ Alle Dokumente haben echten Text!</p>";
} else {
    echo "<p class='error'>❌ " . count($bad_docs) . " Dokumente mit Platzhalter gefunden: " . implode(', ', $bad_docs) . "</p>";
    echo "<p class='success'>✅ " . count($good_docs) . " Dokumente mit echtem Text: " . implode(', ', $good_docs) . "</p>";
    
    if (!isset($_POST['clean'])) {
        echo "<form method='POST'>";
        echo "<p><strong>Möchten Sie die Platzhalter-Dokumente löschen?</strong></p>";
        echo "<button type='submit' name='clean' style='padding:15px 30px;background:#dc3545;color:white;border:none;border-radius:4px;cursor:pointer;font-size:16px;'>";
        echo "🗑️ Platzhalter-Dokumente löschen (" . count($bad_docs) . " Docs)";
        echo "</button>";
        echo "</form>";
    } else {
        // Delete bad docs and their chunks
        echo "<h3>🗑️ Lösche Platzhalter-Dokumente...</h3>";
        
        foreach ($bad_docs as $doc_id) {
            // Delete chunks
            $chunks_deleted = $wpdb->delete($chunks_table, array('document_id' => $doc_id), array('%d'));
            // Delete document
            $doc_deleted = $wpdb->delete($docs_table, array('id' => $doc_id), array('%d'));
            
            echo "<p>Doc #{$doc_id}: {$chunks_deleted} Chunks gelöscht, Dokument gelöscht: " . ($doc_deleted ? '✅' : '❌') . "</p>";
        }
        
        echo "<p class='success'><strong>✅ Bereinigung abgeschlossen!</strong></p>";
        echo "<p><a href='test-rag-search.php'>→ RAG-Suche erneut testen</a></p>";
    }
}

echo "<hr>";
echo "<p><a href='" . admin_url('admin.php?page=dual-chatbot-settings') . "'>→ Zurück zur Wissensdatenbank</a></p>";
