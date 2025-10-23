<?php
/**
 * Test RAG search with actual similarity scores for "Was steht in § 1?"
 */

define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../../wp-load.php';

$query = "Was steht in § 1?";
echo "=== RAG-Suche Test ===\n";
echo "Frage: $query\n\n";

// Get API key
$api_key = get_option('dual_chatbot_openai_api_key', '');
if (empty($api_key)) {
    die("OpenAI API Key fehlt!\n");
}

// Create embedding for query
echo "Erstelle Query-Embedding...\n";
$response = wp_remote_post('https://api.openai.com/v1/embeddings', [
    'timeout' => 30,
    'headers' => [
        'Content-Type' => 'application/json',
        'Authorization' => 'Bearer ' . $api_key,
    ],
    'body' => json_encode([
        'model' => 'text-embedding-3-small',
        'input' => $query,
    ]),
]);

if (is_wp_error($response)) {
    die("Fehler: " . $response->get_error_message() . "\n");
}

$body = json_decode(wp_remote_retrieve_body($response), true);
$query_embedding = $body['data'][0]['embedding'] ?? null;

if (!$query_embedding) {
    die("Kein Embedding erhalten!\n");
}

echo "Query-Embedding erstellt (" . count($query_embedding) . " Dimensionen)\n\n";

// Get all advisor chunks with embeddings
global $wpdb;
$chunks_table = $wpdb->prefix . 'rag_chunks';
$docs_table = $wpdb->prefix . 'chatbot_knowledge';

$sql = "SELECT c.id, c.chunk_text, c.embedding, k.filename, c.chunk_index
        FROM {$chunks_table} c
        INNER JOIN {$docs_table} k ON c.document_id = k.id
        WHERE c.bot_type = 'advisor' AND c.embedding IS NOT NULL AND c.embedding != ''
        LIMIT 300";

$rows = $wpdb->get_results($sql, ARRAY_A);
echo "Gefundene Chunks: " . count($rows) . "\n\n";

// Calculate cosine similarity for each
function cosine_similarity($a, $b) {
    $dot = 0.0;
    $mag_a = 0.0;
    $mag_b = 0.0;
    $count = min(count($a), count($b));
    
    for ($i = 0; $i < $count; $i++) {
        $dot += $a[$i] * $b[$i];
        $mag_a += $a[$i] * $a[$i];
        $mag_b += $b[$i] * $b[$i];
    }
    
    if ($mag_a == 0 || $mag_b == 0) return 0.0;
    return $dot / (sqrt($mag_a) * sqrt($mag_b));
}

$scores = [];
foreach ($rows as $row) {
    $embedding = json_decode($row['embedding'], true);
    if (empty($embedding) || !is_array($embedding)) {
        continue;
    }
    
    $sim = cosine_similarity($query_embedding, $embedding);
    $scores[] = [
        'id' => $row['id'],
        'chunk_index' => $row['chunk_index'],
        'filename' => $row['filename'],
        'chunk_text' => $row['chunk_text'],
        'similarity' => $sim,
    ];
}

usort($scores, function($a, $b) {
    return $a['similarity'] < $b['similarity'] ? 1 : -1;
});

echo "=== Top-10 Chunks nach Similarity ===\n\n";
foreach (array_slice($scores, 0, 10) as $i => $score) {
    $num = $i + 1;
    $sim = round($score['similarity'], 4);
    $preview = substr($score['chunk_text'], 0, 120);
    
    echo "[$num] Score: $sim | Datei: {$score['filename']} | Chunk: {$score['chunk_index']}\n";
    echo "    Text: $preview...\n\n";
}

// Find where § 1 chunks rank
echo "\n=== Wo rangieren Chunks mit '§ 1'? ===\n\n";
$s1_found = false;
foreach ($scores as $rank => $score) {
    if (stripos($score['chunk_text'], '§ 1') !== false || stripos($score['chunk_text'], '§1') !== false) {
        $position = $rank + 1;
        $sim = round($score['similarity'], 4);
        echo "Position #$position: Score $sim | {$score['filename']} Chunk {$score['chunk_index']}\n";
        echo "Text: " . substr($score['chunk_text'], 0, 200) . "...\n\n";
        $s1_found = true;
        
        if ($position > 20) break; // Nur erste 20 Positionen zeigen
    }
}

if (!$s1_found) {
    echo "❌ Keine Chunks mit '§ 1' in Top-Positionen gefunden!\n";
}
