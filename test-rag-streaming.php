
<?php
/**
 * Test: Simuliere eine echte Chat-Anfrage und zeige Debug-Output
 */

require_once __DIR__ . '/../../../wp-load.php';

header('Content-Type: text/html; charset=utf-8');

echo "<!DOCTYPE html><html><head><meta charset='utf-8'><title>RAG Streaming Test</title></head><body>";
echo "<h1>🔬 RAG Streaming Test</h1>";
echo "<pre>";

// Simuliere eine Anfrage an den Advisor Bot
$message = "Hast du Statuten in deiner Wissensdatenbank?";

echo "Test-Message: {$message}\n\n";
echo str_repeat('=', 80) . "\n";

// Teste die get_similar_chunks Funktion direkt
echo "1️⃣  Erstelle Embedding für Test-Nachricht...\n";

$api_key = get_option('dual_chatbot_openai_api_key');
if (empty($api_key)) {
    die("❌ Kein OpenAI API Key!\n");
}

// Erstelle Embedding via OpenAI API
$response = wp_remote_post('https://api.openai.com/v1/embeddings', [
    'timeout' => 30,
    'headers' => [
        'Authorization' => 'Bearer ' . $api_key,
        'Content-Type' => 'application/json',
    ],
    'body' => json_encode([
        'input' => $message,
        'model' => 'text-embedding-3-small'
    ])
]);

if (is_wp_error($response)) {
    die("❌ Fehler: " . $response->get_error_message() . "\n");
}

$body = json_decode(wp_remote_retrieve_body($response), true);
$query_embedding = $body['data'][0]['embedding'] ?? null;

if (empty($query_embedding)) {
    die("❌ Konnte kein Embedding erstellen!\n");
}

echo "✅ Embedding erstellt (" . count($query_embedding) . " Dimensionen)\n\n";

// Hole ähnliche Chunks DIREKT aus der Datenbank
echo "2️⃣  Suche ähnliche Chunks (RAG) - Direkt aus DB...\n";

global $wpdb;
$chunks_table = $wpdb->prefix . 'rag_chunks';
$docs_table = $wpdb->prefix . 'chatbot_knowledge';

$rows = $wpdb->get_results($wpdb->prepare("
    SELECT c.id, c.chunk_text, c.embedding, k.title
    FROM {$chunks_table} c
    INNER JOIN {$docs_table} k ON c.document_id = k.id
    WHERE c.bot_type = %s AND c.embedding IS NOT NULL AND c.embedding != ''
    LIMIT 100
", 'advisor'), ARRAY_A);

echo "Gefundene Chunks mit Embeddings: " . count($rows) . "\n\n";

if (empty($rows)) {
    echo "❌ KEINE CHUNKS GEFUNDEN!\n";
    echo "Das ist das Problem - JOIN findet keine Daten!\n\n";
    die();
}

// Berechne Similarity
$chunks = [];
foreach ($rows as $row) {
    $chunk_embedding = json_decode($row['embedding'], true);
    if (empty($chunk_embedding) || !is_array($chunk_embedding)) {
        continue;
    }
    
    // Cosine Similarity
    $dot = 0.0;
    $norm1 = 0.0;
    $norm2 = 0.0;
    for ($i = 0; $i < 1536; $i++) {
        $dot += $query_embedding[$i] * $chunk_embedding[$i];
        $norm1 += $query_embedding[$i] * $query_embedding[$i];
        $norm2 += $chunk_embedding[$i] * $chunk_embedding[$i];
    }
    $norm1 = sqrt($norm1);
    $norm2 = sqrt($norm2);
    $similarity = ($norm1 > 0 && $norm2 > 0) ? ($dot / ($norm1 * $norm2)) : 0.0;
    
    $chunks[] = [
        'chunk_text' => $row['chunk_text'],
        'similarity' => $similarity,
        'doc_title' => $row['title'],
    ];
}

usort($chunks, function($a, $b) {
    return $b['similarity'] <=> $a['similarity'];
});

$chunks = array_slice($chunks, 0, 3);

echo "Gefundene Chunks nach Similarity: " . count($chunks) . "\n\n";

if (!empty($chunks)) {
    echo "✅ Chunks gefunden!\n\n";
    
    foreach ($chunks as $i => $chunk) {
        echo "Chunk " . ($i + 1) . ":\n";
        echo "  Similarity: " . number_format($chunk['similarity'], 4) . "\n";
        echo "  Dokument: " . ($chunk['doc_title'] ?? 'N/A') . "\n";
        echo "  Text: " . substr($chunk['chunk_text'], 0, 200) . "...\n\n";
    }
    
    // Erstelle Kontext
    $context_text = '';
    foreach ($chunks as $chunk) {
        $context_text .= $chunk['chunk_text'] . "\n\n";
    }
    
    echo "3️⃣  Kontext-Text erstellt:\n";
    echo "Länge: " . strlen($context_text) . " Zeichen\n";
    echo "Vorschau: " . substr($context_text, 0, 300) . "...\n\n";
}

echo str_repeat('=', 80) . "\n";
echo "📊 FAZIT:\n\n";

if (!empty($chunks) && count($chunks) > 0) {
    $best_similarity = $chunks[0]['similarity'] ?? 0;
    if ($best_similarity > 0.5) {
        echo "✅ RAG funktioniert PERFEKT!\n";
        echo "   Similarity: {$best_similarity} (> 0.5 ist sehr gut)\n\n";
        echo "Der Chatbot SOLLTE diese Informationen verwenden.\n";
        echo "Falls er es nicht tut, liegt das Problem im Streaming-Code.\n";
    } else {
        echo "⚠️ RAG funktioniert, aber Similarity zu niedrig: {$best_similarity}\n";
        echo "Die gefundenen Chunks passen nicht gut zur Frage.\n";
    }
} else {
    echo "❌ RAG funktioniert NICHT!\n";
    echo "Keine Chunks werden gefunden.\n";
}

echo "</pre>";
echo "</body></html>";
