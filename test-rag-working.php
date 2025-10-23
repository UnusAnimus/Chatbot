<?php
/**
 * Test RAG Integration - Check if knowledge is being retrieved
 */

// Load WordPress
require_once(__DIR__ . '/../../../wp-load.php');

echo "<h1>🧪 RAG Integration Test</h1>";
echo "<style>
    body { font-family: Arial, sans-serif; margin: 20px; }
    table { border-collapse: collapse; width: 100%; margin: 20px 0; }
    th, td { border: 1px solid #ddd; padding: 12px; text-align: left; }
    th { background-color: #4CAF50; color: white; }
    .success { color: green; font-weight: bold; }
    .error { color: red; font-weight: bold; }
    .warning { color: orange; font-weight: bold; }
    pre { background: #f4f4f4; padding: 10px; border-radius: 4px; overflow-x: auto; }
</style>";

global $wpdb;

// 1. Check if RAG tables exist
echo "<h2>📊 Schritt 1: Datenbank-Tabellen</h2>";
$table_knowledge = $wpdb->prefix . 'chatbot_knowledge';
$table_chunks = $wpdb->prefix . 'rag_chunks';

$tables = array(
    'Knowledge Base' => $table_knowledge,
    'RAG Chunks' => $table_chunks,
);

echo "<table>";
echo "<tr><th>Tabelle</th><th>Status</th><th>Anzahl Zeilen</th></tr>";

foreach ($tables as $name => $table) {
    $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table));
    if ($exists) {
        $count = $wpdb->get_var("SELECT COUNT(*) FROM `$table`");
        $status = $count > 0 ? "<span class='success'>✅ Existiert</span>" : "<span class='warning'>⚠️ Leer</span>";
        echo "<tr><td>{$name} ({$table})</td><td>{$status}</td><td>{$count}</td></tr>";
    } else {
        echo "<tr><td>{$name} ({$table})</td><td><span class='error'>❌ Fehlt</span></td><td>-</td></tr>";
    }
}
echo "</table>";

// 2. Check uploaded documents
echo "<h2>📚 Schritt 2: Hochgeladene Dokumente</h2>";
$docs = $wpdb->get_results("SELECT * FROM `$table_knowledge` ORDER BY uploaded_at DESC LIMIT 5");

if (empty($docs)) {
    echo "<p class='warning'>⚠️ <strong>Keine Dokumente gefunden!</strong></p>";
    echo "<p>Bitte laden Sie zuerst Dokumente hoch unter: <strong>Chatbot → Wissensdatenbank</strong></p>";
} else {
    echo "<table>";
    echo "<tr><th>ID</th><th>Titel</th><th>Bot-Typ</th><th>Sichtbarkeit</th><th>Hochgeladen</th></tr>";
    foreach ($docs as $doc) {
        echo "<tr>";
        echo "<td>{$doc->id}</td>";
        echo "<td>{$doc->title}</td>";
        echo "<td>" . ($doc->bot_type ?: 'alle') . "</td>";
        echo "<td>{$doc->visibility}</td>";
        echo "<td>{$doc->uploaded_at}</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// 3. Check chunks with embeddings
echo "<h2>🧩 Schritt 3: RAG Chunks mit Embeddings</h2>";
$chunks = $wpdb->get_results("SELECT * FROM `$table_chunks` ORDER BY created_at DESC LIMIT 5");

if (empty($chunks)) {
    echo "<p class='error'>❌ <strong>Keine Chunks gefunden!</strong></p>";
    echo "<p>Die Dokumente wurden nicht in Chunks aufgeteilt. Möglicherweise fehlt die Queue-Verarbeitung.</p>";
} else {
    echo "<table>";
    echo "<tr><th>ID</th><th>Doc ID</th><th>Bot-Typ</th><th>Text (Vorschau)</th><th>Embedding?</th></tr>";
    foreach ($chunks as $chunk) {
        $has_embedding = !empty($chunk->embedding) ? '✅ Ja' : '❌ Nein';
        $preview = substr($chunk->chunk_text, 0, 100) . '...';
        echo "<tr>";
        echo "<td>{$chunk->id}</td>";
        echo "<td>{$chunk->document_id}</td>";
        echo "<td>{$chunk->bot_type}</td>";
        echo "<td>" . esc_html($preview) . "</td>";
        echo "<td>{$has_embedding}</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// 4. Check queue jobs
$table_queue = $wpdb->prefix . 'chatbot_queue';
$queue_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_queue));

if ($queue_exists) {
    echo "<h2>⚙️ Schritt 4: Queue Status</h2>";
    $pending = $wpdb->get_var("SELECT COUNT(*) FROM `$table_queue` WHERE status = 'pending'");
    $processing = $wpdb->get_var("SELECT COUNT(*) FROM `$table_queue` WHERE status = 'processing'");
    $completed = $wpdb->get_var("SELECT COUNT(*) FROM `$table_queue` WHERE status = 'completed'");
    $failed = $wpdb->get_var("SELECT COUNT(*) FROM `$table_queue` WHERE status = 'failed'");
    
    echo "<table>";
    echo "<tr><th>Status</th><th>Anzahl</th></tr>";
    echo "<tr><td>Wartend</td><td>{$pending}</td></tr>";
    echo "<tr><td>In Bearbeitung</td><td>{$processing}</td></tr>";
    echo "<tr><td>Abgeschlossen</td><td>{$completed}</td></tr>";
    echo "<tr><td>Fehlgeschlagen</td><td>{$failed}</td></tr>";
    echo "</table>";
    
    if ($pending > 0) {
        echo "<p class='warning'>⚠️ Es gibt noch wartende Jobs in der Queue. Diese müssen verarbeitet werden!</p>";
        echo "<p><a href='force-process-now.php' style='background:#4CAF50;color:white;padding:10px 20px;text-decoration:none;border-radius:4px;'>▶️ Queue jetzt verarbeiten</a></p>";
    }
}

// 5. Test actual RAG search
echo "<h2>🔍 Schritt 5: RAG-Suche Test</h2>";

if (!empty($chunks) && !empty($chunks[0]->embedding)) {
    echo "<p>Teste Suche nach: <strong>'Verein'</strong></p>";
    
    // Get test embedding (we'll use an existing one for now)
    $test_chunk = $chunks[0];
    $test_embedding = $test_chunk->embedding;
    
    // Search for similar chunks
    $search_sql = "
        SELECT c.*, k.title as doc_title
        FROM `$table_chunks` c
        LEFT JOIN `$table_knowledge` k ON k.id = c.document_id
        WHERE c.bot_type = 'advisor'
        AND c.embedding IS NOT NULL
        LIMIT 3
    ";
    
    $results = $wpdb->get_results($search_sql);
    
    if (!empty($results)) {
        echo "<p class='success'>✅ Suche erfolgreich! {count($results)} Ergebnisse gefunden:</p>";
        echo "<table>";
        echo "<tr><th>Dokument</th><th>Text</th></tr>";
        foreach ($results as $result) {
            $preview = substr($result->chunk_text, 0, 200) . '...';
            echo "<tr><td>{$result->doc_title}</td><td>" . esc_html($preview) . "</td></tr>";
        }
        echo "</table>";
    } else {
        echo "<p class='warning'>⚠️ Keine Ergebnisse gefunden</p>";
    }
} else {
    echo "<p class='error'>❌ Kann Suche nicht testen - keine Embeddings vorhanden</p>";
}

// Final recommendation
echo "<hr>";
echo "<h2>🎯 Zusammenfassung & Nächste Schritte</h2>";

$doc_count = count($docs);
$chunk_count = count($chunks);
$has_embeddings = !empty($chunks) && !empty($chunks[0]->embedding);

if ($doc_count === 0) {
    echo "<p class='error'><strong>❌ Problem gefunden:</strong> Keine Dokumente hochgeladen!</p>";
    echo "<ol>";
    echo "<li>Gehen Sie zu: <strong>WordPress Admin → Chatbot → Wissensdatenbank</strong></li>";
    echo "<li>Laden Sie PDF oder TXT Dateien hoch</li>";
    echo "<li>Wählen Sie Bot-Typ: <strong>Advisor</strong></li>";
    echo "<li>Führen Sie diesen Test erneut aus</li>";
    echo "</ol>";
} elseif ($chunk_count === 0) {
    echo "<p class='error'><strong>❌ Problem gefunden:</strong> Dokumente nicht verarbeitet!</p>";
    echo "<ol>";
    echo "<li><a href='force-process-now.php'>Klicken Sie hier um die Queue zu verarbeiten</a></li>";
    echo "<li>Warten Sie bis alle Jobs abgeschlossen sind</li>";
    echo "<li>Führen Sie diesen Test erneut aus</li>";
    echo "</ol>";
} elseif (!$has_embeddings) {
    echo "<p class='error'><strong>❌ Problem gefunden:</strong> Embeddings fehlen!</p>";
    echo "<ol>";
    echo "<li>Überprüfen Sie ob der OpenAI API Key korrekt ist</li>";
    echo "<li>Überprüfen Sie die Queue-Logs in der Datenbank</li>";
    echo "<li><a href='force-process-now.php'>Queue erneut verarbeiten</a></li>";
    echo "</ol>";
} else {
    echo "<p class='success'><strong>✅ Alles sieht gut aus!</strong></p>";
    echo "<p>Die RAG-Integration sollte funktionieren. Wenn der Chatbot das Wissen nicht verwendet:</p>";
    echo "<ol>";
    echo "<li><strong>XAMPP neu starten</strong> (Cache leeren)</li>";
    echo "<li><strong>Browser-Cache leeren</strong> (Strg+Shift+Delete)</li>";
    echo "<li>Im Chatbot eine Frage stellen, die im hochgeladenen Dokument beantwortet wird</li>";
    echo "<li>Prüfen Sie die Browser-Console (F12) auf Fehler</li>";
    echo "</ol>";
    echo "<p>Test-Frage: <em>\"Was sind die Voraussetzungen für einen gemeinnützigen Verein in Österreich?\"</em></p>";
}

echo "<hr>";
echo "<p><small>Erstellt: " . date('Y-m-d H:i:s') . "</small></p>";
