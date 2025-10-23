<?php
/**
 * Aktueller Zustand nach Cleanup
 */

// WordPress laden
require_once __DIR__ . '/../../../wp-load.php';

global $wpdb;

echo "<h2>📊 Aktueller Zustand der Datenbank</h2>";

// 1. Dokumente zählen
$doc_count = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}chatbot_knowledge WHERE bot_type = 'advisor'");
echo "<h3>Dokumente: {$doc_count}</h3>";

if ($doc_count > 0) {
    $docs = $wpdb->get_results("
        SELECT id, title, filename, LENGTH(extracted_text) as text_length, 
               SUBSTRING(extracted_text, 1, 100) as text_preview
        FROM {$wpdb->prefix}chatbot_knowledge 
        WHERE bot_type = 'advisor'
        ORDER BY id
    ");
    
    echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
    echo "<tr><th>ID</th><th>Titel</th><th>Dateiname</th><th>Text-Länge</th><th>Text-Vorschau</th></tr>";
    
    foreach ($docs as $doc) {
        $is_placeholder = (strpos($doc->text_preview, '[PDF -') !== false);
        $style = $is_placeholder ? "background-color: #ffcccc;" : "background-color: #ccffcc;";
        
        echo "<tr style='{$style}'>";
        echo "<td>{$doc->id}</td>";
        echo "<td>" . esc_html($doc->title) . "</td>";
        echo "<td>" . esc_html($doc->filename) . "</td>";
        echo "<td>{$doc->text_length} Zeichen</td>";
        echo "<td>" . esc_html($doc->text_preview) . "...</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// 2. Chunks zählen
$chunk_count = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}rag_chunks WHERE bot_type = 'advisor'");
$embedded_count = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}rag_chunks WHERE bot_type = 'advisor' AND embedding IS NOT NULL");

echo "<h3>Chunks: {$chunk_count} (davon {$embedded_count} mit Embeddings)</h3>";

// 3. RAG-Suche testen
echo "<h2>🔍 RAG-Suche Test</h2>";

$test_query = "Welche Vereinsstatuten gibt es?";
echo "<p><strong>Test-Frage:</strong> {$test_query}</p>";

// OpenAI API Key
$api_key = get_option('dual_chatbot_openai_api_key');
if (!$api_key) {
    die("<p style='color: red;'>❌ Kein OpenAI API Key konfiguriert!</p>");
}

// Query Embedding erstellen
$response = wp_remote_post('https://api.openai.com/v1/embeddings', [
    'timeout' => 30,
    'headers' => [
        'Authorization' => 'Bearer ' . $api_key,
        'Content-Type' => 'application/json',
    ],
    'body' => json_encode([
        'input' => $test_query,
        'model' => 'text-embedding-3-small'
    ])
]);

if (is_wp_error($response)) {
    die("<p style='color: red;'>❌ Fehler beim Erstellen des Query-Embeddings: " . $response->get_error_message() . "</p>");
}

$body = json_decode(wp_remote_retrieve_body($response), true);
$query_embedding = $body['data'][0]['embedding'] ?? null;

if (!$query_embedding) {
    die("<p style='color: red;'>❌ Konnte Query-Embedding nicht erstellen</p>");
}

echo "<p>✅ Query-Embedding erstellt (" . count($query_embedding) . " Dimensionen)</p>";

// Ähnliche Chunks finden
$chunks = $wpdb->get_results($wpdb->prepare("
    SELECT c.id, c.doc_id, c.chunk_text, c.embedding, d.title, d.filename
    FROM {$wpdb->prefix}rag_chunks c
    JOIN {$wpdb->prefix}chatbot_knowledge d ON c.doc_id = d.id
    WHERE c.bot_type = %s AND c.embedding IS NOT NULL
    LIMIT 100
", 'advisor'));

echo "<p>Durchsuche {$chunks->rowcount} Chunks...</p>";

$results = [];
foreach ($chunks as $chunk) {
    $chunk_embedding = json_decode($chunk->embedding, true);
    if (!$chunk_embedding || count($chunk_embedding) !== 1536) {
        continue;
    }
    
    // Cosine Similarity berechnen
    $dot_product = 0.0;
    $magnitude_a = 0.0;
    $magnitude_b = 0.0;
    
    for ($i = 0; $i < 1536; $i++) {
        $dot_product += $query_embedding[$i] * $chunk_embedding[$i];
        $magnitude_a += $query_embedding[$i] * $query_embedding[$i];
        $magnitude_b += $chunk_embedding[$i] * $chunk_embedding[$i];
    }
    
    $magnitude_a = sqrt($magnitude_a);
    $magnitude_b = sqrt($magnitude_b);
    
    if ($magnitude_a > 0 && $magnitude_b > 0) {
        $similarity = $dot_product / ($magnitude_a * $magnitude_b);
        
        $results[] = [
            'chunk_id' => $chunk->id,
            'doc_id' => $chunk->doc_id,
            'title' => $chunk->title,
            'filename' => $chunk->filename,
            'similarity' => $similarity,
            'text_preview' => substr($chunk->chunk_text, 0, 200)
        ];
    }
}

// Sortieren nach Similarity
usort($results, function($a, $b) {
    return $b['similarity'] <=> $a['similarity'];
});

// Top 5 anzeigen
echo "<h3>Top 5 Ergebnisse:</h3>";
echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
echo "<tr><th>Rang</th><th>Similarity</th><th>Dokument</th><th>Text-Vorschau</th></tr>";

foreach (array_slice($results, 0, 5) as $i => $result) {
    $color = $result['similarity'] > 0.5 ? 'green' : ($result['similarity'] > 0.3 ? 'orange' : 'red');
    
    echo "<tr>";
    echo "<td>" . ($i + 1) . "</td>";
    echo "<td style='color: {$color}; font-weight: bold;'>" . number_format($result['similarity'], 4) . "</td>";
    echo "<td>" . esc_html($result['title']) . "<br><small>" . esc_html($result['filename']) . "</small></td>";
    echo "<td>" . esc_html($result['text_preview']) . "...</td>";
    echo "</tr>";
}

echo "</table>";

// Bewertung
$best_score = $results[0]['similarity'] ?? 0;
echo "<h3>🎯 Bewertung:</h3>";

if ($best_score > 0.5) {
    echo "<p style='color: green; font-weight: bold;'>✅ Ausgezeichnet! Similarity > 0.5 - RAG funktioniert!</p>";
} elseif ($best_score > 0.3) {
    echo "<p style='color: orange; font-weight: bold;'>⚠️ Mittel: Similarity > 0.3 - RAG findet relevante Chunks, aber nicht optimal</p>";
} else {
    echo "<p style='color: red; font-weight: bold;'>❌ Schlecht: Similarity < 0.3 - RAG findet keine relevanten Chunks</p>";
}

echo "<hr><p><a href='./'>← Zurück zum Plugin-Verzeichnis</a></p>";
