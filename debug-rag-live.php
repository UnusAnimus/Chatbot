<?php
/**
 * Debug RAG in Echtzeit
 */

require_once __DIR__ . '/../../../wp-load.php';

// Test-Nachricht
$test_message = "hast du statuten in deiner wissensdatenbank?";

echo "<h1>🔍 RAG Debug - Live Test</h1>";
echo "<pre>";

echo "Test-Nachricht: {$test_message}\n\n";
echo str_repeat('=', 80) . "\n";

// 1. OpenAI API Key prüfen
$api_key = get_option('dual_chatbot_openai_api_key');
if (empty($api_key)) {
    die("❌ Kein OpenAI API Key!\n");
}
echo "✅ OpenAI API Key vorhanden\n\n";

// 2. Query Embedding erstellen
echo "1️⃣  Erstelle Query Embedding...\n";

$response = wp_remote_post('https://api.openai.com/v1/embeddings', [
    'timeout' => 30,
    'headers' => [
        'Authorization' => 'Bearer ' . $api_key,
        'Content-Type' => 'application/json',
    ],
    'body' => json_encode([
        'input' => $test_message,
        'model' => 'text-embedding-3-small'
    ])
]);

if (is_wp_error($response)) {
    die("❌ Fehler: " . $response->get_error_message() . "\n");
}

$body = json_decode(wp_remote_retrieve_body($response), true);
$query_embedding = $body['data'][0]['embedding'] ?? null;

if (!$query_embedding) {
    die("❌ Konnte Embedding nicht erstellen\n");
}

echo "✅ Query Embedding erstellt (" . count($query_embedding) . " Dimensionen)\n\n";

// 3. RAG-Suche mit der GLEICHEN Methode wie im Plugin
echo "2️⃣  Führe RAG-Suche durch (wie im Plugin)...\n";

global $wpdb;

$chunks_table = $wpdb->prefix . 'rag_chunks';
$docs_table = $wpdb->prefix . 'chatbot_knowledge';
$bot_type = 'advisor';

// EXAKT der gleiche Query wie in rest-api.php
$rows = $wpdb->get_results($wpdb->prepare(
    "SELECT c.id, c.chunk_text, c.embedding, k.title
     FROM {$chunks_table} c
     INNER JOIN {$docs_table} k ON c.doc_id = k.id
     WHERE c.bot_type = %s AND c.embedding IS NOT NULL AND c.embedding != ''
     LIMIT 100",
    $bot_type
), ARRAY_A);

echo "Gefundene Chunks: " . count($rows) . "\n";

if (empty($rows)) {
    echo "❌ KEINE CHUNKS GEFUNDEN!\n";
    echo "\nDebug-Info:\n";
    echo "- Tabelle chunks: {$chunks_table}\n";
    echo "- Tabelle docs: {$docs_table}\n";
    echo "- Bot-Type: {$bot_type}\n";
    
    // Prüfe ob Daten existieren
    $chunk_count = $wpdb->get_var("SELECT COUNT(*) FROM {$chunks_table} WHERE bot_type = '{$bot_type}'");
    $embedded_count = $wpdb->get_var("SELECT COUNT(*) FROM {$chunks_table} WHERE bot_type = '{$bot_type}' AND embedding IS NOT NULL");
    
    echo "\nDatenbank-Status:\n";
    echo "- Chunks mit bot_type='advisor': {$chunk_count}\n";
    echo "- Chunks mit Embeddings: {$embedded_count}\n";
    
    die("\n❌ RAG-Suche findet keine Chunks!\n");
}

echo "✅ {$rows} Chunks geladen\n\n";

// 4. Similarity berechnen
echo "3️⃣  Berechne Similarity...\n";

function cosine_similarity($vec1, $vec2) {
    $dot = 0.0;
    $norm1 = 0.0;
    $norm2 = 0.0;
    $len = min(count($vec1), count($vec2));
    for ($i = 0; $i < $len; $i++) {
        $dot += $vec1[$i] * $vec2[$i];
        $norm1 += $vec1[$i] * $vec1[$i];
        $norm2 += $vec2[$i] * $vec2[$i];
    }
    $norm1 = sqrt($norm1);
    $norm2 = sqrt($norm2);
    if ($norm1 == 0 || $norm2 == 0) return 0.0;
    return $dot / ($norm1 * $norm2);
}

$scores = [];
foreach ($rows as $row) {
    $embedding = json_decode($row['embedding'], true);
    if (empty($embedding) || !is_array($embedding)) {
        continue;
    }
    $sim = cosine_similarity($query_embedding, $embedding);
    $scores[] = [
        'chunk_text' => $row['chunk_text'],
        'similarity' => $sim,
        'doc_title' => $row['title'],
    ];
}

usort($scores, function($a, $b) {
    return $a['similarity'] < $b['similarity'] ? 1 : -1;
});

$top_results = array_slice($scores, 0, 3);

echo "Top 3 Ergebnisse:\n";
foreach ($top_results as $i => $result) {
    echo "\n" . ($i + 1) . ". Similarity: " . number_format($result['similarity'], 4) . "\n";
    echo "   Dokument: {$result['doc_title']}\n";
    echo "   Text: " . substr($result['chunk_text'], 0, 200) . "...\n";
}

// 5. Kontext-String erstellen (wie im Plugin)
echo "\n4️⃣  Erstelle Kontext für OpenAI...\n";

$context_text = '';
foreach ($top_results as $result) {
    $context_text .= $result['chunk_text'] . "\n\n";
}

echo "Kontext-Länge: " . strlen($context_text) . " Zeichen\n";
echo "Kontext-Vorschau:\n";
echo substr($context_text, 0, 500) . "...\n";

echo "\n" . str_repeat('=', 80) . "\n";
echo "✅ RAG funktioniert!\n";
echo "\nWenn der Chatbot trotzdem 'Nein' sagt:\n";
echo "1. Cache leeren (Strg+Shift+Delete)\n";
echo "2. Inkognito-Fenster öffnen\n";
echo "3. WordPress-Object-Cache leeren (falls aktiv)\n";

echo "</pre>";
