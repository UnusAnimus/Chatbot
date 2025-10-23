<?php
/**
 * Test RAG Search
 */

// Load WordPress
require_once(__DIR__ . '/../../../wp-load.php');

header('Content-Type: text/html; charset=utf-8');

echo "<h1>🔍 RAG-Suche testen</h1>";
echo "<style>
    body { font-family: Arial, sans-serif; margin: 20px; }
    .success { color: green; font-weight: bold; }
    .error { color: red; font-weight: bold; }
    pre { background: #f4f4f4; padding: 10px; border-radius: 4px; overflow-x: auto; }
</style>";

global $wpdb;

$chunks_table = $wpdb->prefix . 'rag_chunks';
$docs_table = $wpdb->prefix . 'chatbot_knowledge';

// Test query
$test_query = "Vereinsstatuten Mitgliedschaft";

echo "<h2>1️⃣ Datenbank Status</h2>";
echo "<table border='1' cellpadding='5'>";
echo "<tr><th>Tabelle</th><th>Anzahl</th></tr>";

$doc_count = $wpdb->get_var("SELECT COUNT(*) FROM {$docs_table}");
echo "<tr><td>Dokumente (chatbot_knowledge)</td><td>{$doc_count}</td></tr>";

$chunk_count = $wpdb->get_var("SELECT COUNT(*) FROM {$chunks_table}");
echo "<tr><td>Chunks (rag_chunks)</td><td>{$chunk_count}</td></tr>";

$advisor_chunks = $wpdb->get_var("SELECT COUNT(*) FROM {$chunks_table} WHERE bot_type = 'advisor'");
echo "<tr><td>Advisor Chunks</td><td>{$advisor_chunks}</td></tr>";

$chunks_with_embeddings = $wpdb->get_var("SELECT COUNT(*) FROM {$chunks_table} WHERE embedding IS NOT NULL AND embedding != ''");
echo "<tr><td>Chunks mit Embeddings</td><td>{$chunks_with_embeddings}</td></tr>";

$advisor_with_embeddings = $wpdb->get_var("SELECT COUNT(*) FROM {$chunks_table} WHERE bot_type = 'advisor' AND embedding IS NOT NULL AND embedding != ''");
echo "<tr><td>Advisor Chunks mit Embeddings</td><td class='" . ($advisor_with_embeddings > 0 ? 'success' : 'error') . "'>{$advisor_with_embeddings}</td></tr>";

echo "</table>";

if ($advisor_with_embeddings === 0) {
    echo "<p class='error'>❌ <strong>Problem:</strong> Keine Advisor-Chunks mit Embeddings gefunden!</p>";
    echo "<p>Alle Chunks haben bot_type='" . $wpdb->get_var("SELECT DISTINCT bot_type FROM {$chunks_table} LIMIT 1") . "'</p>";
    exit;
}

echo "<hr>";
echo "<h2>2️⃣ Test RAG-Suche</h2>";
echo "<p>Suche nach: <strong>{$test_query}</strong></p>";

// Simulate what the chatbot does
$api_key = get_option('dual_chatbot_openai_api_key', '');

if (empty($api_key)) {
    echo "<p class='error'>❌ OpenAI API Key fehlt!</p>";
    exit;
}

// Create embedding for test query
$url = 'https://api.openai.com/v1/embeddings';
$data = array(
    'model' => 'text-embedding-3-small',
    'input' => $test_query,
);

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_HTTPHEADER, array(
    'Content-Type: application/json',
    'Authorization: Bearer ' . $api_key,
));

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($http_code !== 200) {
    echo "<p class='error'>❌ OpenAI API Fehler: HTTP {$http_code}</p>";
    echo "<pre>" . htmlspecialchars($response) . "</pre>";
    exit;
}

$result = json_decode($response, true);
$query_embedding = $result['data'][0]['embedding'];

echo "<p class='success'>✅ Query Embedding erstellt (" . count($query_embedding) . " dimensions)</p>";

// Fetch chunks
$rows = $wpdb->get_results($wpdb->prepare(
    "SELECT c.id, c.chunk_text, c.embedding, k.title
     FROM {$chunks_table} c
     INNER JOIN {$docs_table} k ON c.document_id = k.id
     WHERE c.bot_type = %s AND c.embedding IS NOT NULL AND c.embedding != ''
     LIMIT 100",
    'advisor'
), ARRAY_A);

echo "<p>Gefundene Chunks: <strong>" . count($rows) . "</strong></p>";

if (empty($rows)) {
    echo "<p class='error'>❌ Keine Chunks gefunden!</p>";
    exit;
}

// Calculate similarities
$scores = [];
foreach ($rows as $row) {
    $embedding = json_decode($row['embedding'], true);
    if (empty($embedding) || !is_array($embedding)) {
        continue;
    }
    
    // Cosine similarity
    $dot_product = 0.0;
    $norm_a = 0.0;
    $norm_b = 0.0;
    
    for ($i = 0; $i < count($query_embedding); $i++) {
        $dot_product += $query_embedding[$i] * $embedding[$i];
        $norm_a += $query_embedding[$i] * $query_embedding[$i];
        $norm_b += $embedding[$i] * $embedding[$i];
    }
    
    $similarity = $dot_product / (sqrt($norm_a) * sqrt($norm_b));
    
    $scores[] = [
        'chunk_text' => $row['chunk_text'],
        'similarity' => $similarity,
        'doc_title' => $row['title'],
    ];
}

usort($scores, function($a, $b) {
    return $a['similarity'] < $b['similarity'] ? 1 : -1;
});

$top_results = array_slice($scores, 0, 3);

echo "<h3>🎯 Top 3 Ergebnisse:</h3>";
echo "<table border='1' cellpadding='10' style='width: 100%;'>";
echo "<tr><th>Rank</th><th>Similarity</th><th>Dokument</th><th>Text (Vorschau)</th></tr>";

foreach ($top_results as $i => $result) {
    echo "<tr>";
    echo "<td><strong>#" . ($i + 1) . "</strong></td>";
    echo "<td>" . number_format($result['similarity'], 4) . "</td>";
    echo "<td>" . htmlspecialchars($result['doc_title']) . "</td>";
    echo "<td>" . htmlspecialchars(substr($result['chunk_text'], 0, 200)) . "...</td>";
    echo "</tr>";
}

echo "</table>";

echo "<hr>";
echo "<h2>✅ Zusammenfassung</h2>";
if (!empty($top_results) && $top_results[0]['similarity'] > 0.5) {
    echo "<p class='success'><strong>✅ RAG-Suche funktioniert!</strong></p>";
    echo "<p>Die Chunks wurden gefunden und haben gute Similarity-Scores.</p>";
    echo "<p><strong>Problem:</strong> Der Chatbot lädt diese Änderungen nicht. Bitte:</p>";
    echo "<ol>";
    echo "<li><strong>XAMPP komplett neu starten</strong> (Stop → Start)</li>";
    echo "<li><strong>Browser-Cache leeren</strong> (Strg+Shift+Delete)</li>";
    echo "<li><strong>Chatbot erneut testen</strong></li>";
    echo "</ol>";
} else {
    echo "<p class='error'>❌ RAG-Suche findet keine relevanten Ergebnisse</p>";
}
