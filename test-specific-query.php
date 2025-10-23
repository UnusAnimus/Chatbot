<?php
/**
 * Test RAG search for specific query about § 1
 */

require_once __DIR__ . '/../../../wp-load.php';

// Get API key
$api_key = get_option('dual_chatbot_openai_api_key', '');
if (empty($api_key)) {
    die("OpenAI API Key fehlt!\n");
}

// Test query
$query = "Was steht in § 1 der Statuten über Sitz und Name?";
echo "=== RAG Test für spezifische Frage ===\n";
echo "Frage: $query\n\n";

// Create embedding
echo "Erstelle Embedding...\n";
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
    die("Fehler beim Erstellen des Embeddings: " . $response->get_error_message() . "\n");
}

$body = json_decode(wp_remote_retrieve_body($response), true);
$embedding = $body['data'][0]['embedding'] ?? null;

if (!$embedding) {
    die("Kein Embedding erhalten!\n");
}

echo "Embedding erstellt (" . count($embedding) . " Dimensionen)\n\n";

// Search in database
global $wpdb;
$chunks_table = $wpdb->prefix . 'rag_chunks';
$docs_table = $wpdb->prefix . 'chatbot_knowledge';

$embedding_json = json_encode($embedding);

$sql = "
    SELECT 
        c.id,
        c.chunk_text,
        c.chunk_index,
        k.filename,
        (1 - (c.embedding <=> '$embedding_json')) as similarity
    FROM {$chunks_table} c
    INNER JOIN {$docs_table} k ON c.document_id = k.id
    WHERE c.embedding IS NOT NULL
      AND k.bot_type = 'advisor'
    ORDER BY similarity DESC
    LIMIT 10
";

echo "Suche Top-10 ähnlichste Chunks...\n\n";
$results = $wpdb->get_results($sql, ARRAY_A);

if (empty($results)) {
    die("Keine Ergebnisse gefunden!\n");
}

echo "=== Top-10 Ergebnisse ===\n\n";
foreach ($results as $i => $row) {
    $num = $i + 1;
    $sim = round($row['similarity'], 4);
    $preview = substr($row['chunk_text'], 0, 200);
    
    echo "[$num] Similarity: $sim | Datei: {$row['filename']} | Chunk: {$row['chunk_index']}\n";
    echo "Text-Vorschau: $preview...\n\n";
}

// Show what's actually in § 1
echo "\n=== Suche nach Chunks mit '§ 1' im Text ===\n\n";
$sql_s1 = "
    SELECT 
        c.chunk_text,
        c.chunk_index,
        k.filename
    FROM {$chunks_table} c
    INNER JOIN {$docs_table} k ON c.document_id = k.id
    WHERE c.chunk_text LIKE '%§ 1%'
      AND k.bot_type = 'advisor'
    LIMIT 5
";

$s1_results = $wpdb->get_results($sql_s1, ARRAY_A);
if (!empty($s1_results)) {
    foreach ($s1_results as $i => $row) {
        $num = $i + 1;
        echo "[$num] Datei: {$row['filename']} | Chunk: {$row['chunk_index']}\n";
        echo "Text: {$row['chunk_text']}\n\n";
    }
} else {
    echo "Keine Chunks mit '§ 1' gefunden!\n";
}
