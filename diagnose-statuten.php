#!/usr/bin/env php
<?php
/**
 * Diagnose: Warum findet der Bot die Statuten nicht?
 */

// CLI-only
if (php_sapi_name() !== 'cli') {
    die("CLI only!\n");
}

// WordPress laden
require_once __DIR__ . '/../../../wp-load.php';

echo "🔍 Diagnose: Warum findet der Bot § 1 der Statuten nicht?\n";
echo str_repeat('=', 80) . "\n\n";

global $wpdb;

// 1. Prüfe Wissens-DB Tabelle
echo "1️⃣  Prüfe Wissensdatenbank-Dokumente...\n";
$knowledge_table = $wpdb->prefix . 'chatbot_knowledge';
$docs = $wpdb->get_results($wpdb->prepare(
    "SELECT id, title, bot_type, file_path, created_at FROM {$knowledge_table} WHERE bot_type = %s ORDER BY id DESC LIMIT 10",
    'advisor'
), ARRAY_A);

if (empty($docs)) {
    echo "❌ KEINE DOKUMENTE für Advisor-Bot gefunden!\n";
    echo "   Problem: Es wurden keine Statuten hochgeladen.\n";
    echo "   Lösung: Gehe zu WP-Admin > Dual Chatbot > Wissens-DB und lade die Statuten hoch.\n\n";
    exit(1);
}

echo "✅ Gefundene Dokumente für Advisor-Bot: " . count($docs) . "\n\n";
foreach ($docs as $doc) {
    echo "  📄 Doc #{$doc['id']}: {$doc['title']}\n";
    echo "     Bot-Type: {$doc['bot_type']}\n";
    echo "     Datei: {$doc['file_path']}\n";
    echo "     Erstellt: {$doc['created_at']}\n\n";
}

// 2. Prüfe RAG Chunks
echo "2️⃣  Prüfe RAG-Chunks...\n";
$chunks_table = $wpdb->prefix . 'rag_chunks';

foreach ($docs as $doc) {
    $chunk_count = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$chunks_table} WHERE document_id = %d",
        $doc['id']
    ));
    
    $with_embedding = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$chunks_table} WHERE document_id = %d AND embedding IS NOT NULL AND embedding != ''",
        $doc['id']
    ));
    
    echo "  📄 {$doc['title']}:\n";
    echo "     Total Chunks: {$chunk_count}\n";
    echo "     Mit Embeddings: {$with_embedding}\n";
    
    if ($chunk_count == 0) {
        echo "     ❌ KEINE CHUNKS! Dokument wurde nicht verarbeitet.\n";
    } elseif ($with_embedding == 0) {
        echo "     ❌ KEINE EMBEDDINGS! OpenAI-Verarbeitung fehlgeschlagen.\n";
    } else {
        echo "     ✅ OK\n";
        
        // Zeige Sample Chunks
        $sample_chunks = $wpdb->get_results($wpdb->prepare(
            "SELECT id, chunk_text FROM {$chunks_table} WHERE document_id = %d LIMIT 3",
            $doc['id']
        ), ARRAY_A);
        
        foreach ($sample_chunks as $i => $chunk) {
            $preview = substr($chunk['chunk_text'], 0, 100);
            echo "     Chunk #{$chunk['id']}: " . str_replace("\n", " ", $preview) . "...\n";
        }
    }
    echo "\n";
}

// 3. Suche nach "§ 1" oder "Paragraph 1" in den Chunks
echo "3️⃣  Suche nach '§ 1' in den Chunks...\n";
$paragraph_chunks = $wpdb->get_results(
    "SELECT c.id, c.document_id, c.chunk_text, k.title 
     FROM {$chunks_table} c
     INNER JOIN {$knowledge_table} k ON c.document_id = k.id
     WHERE c.bot_type = 'advisor' 
     AND (c.chunk_text LIKE '%§ 1%' OR c.chunk_text LIKE '%§1%' OR c.chunk_text LIKE '%Paragraph 1%')
     LIMIT 5",
    ARRAY_A
);

if (empty($paragraph_chunks)) {
    echo "❌ KEINE Chunks mit '§ 1' gefunden!\n";
    echo "   Problem: Entweder sind die Statuten nicht hochgeladen oder § 1 ist nicht enthalten.\n\n";
} else {
    echo "✅ Gefunden: " . count($paragraph_chunks) . " Chunks mit '§ 1'\n\n";
    foreach ($paragraph_chunks as $chunk) {
        echo "  📄 Dokument: {$chunk['title']}\n";
        echo "  🆔 Chunk-ID: {$chunk['id']}\n";
        
        // Zeige den relevanten Teil
        $text = $chunk['chunk_text'];
        $pos = stripos($text, '§');
        if ($pos !== false) {
            $excerpt = substr($text, max(0, $pos - 50), 300);
            echo "  📝 Excerpt: " . str_replace("\n", " ", $excerpt) . "...\n";
        }
        echo "\n";
    }
}

// 4. Teste RAG-Suche simuliert
echo "4️⃣  Simuliere RAG-Suche für 'Was steht in § 1 der Statuten?'...\n";

$api_key = get_option('dual_chatbot_openai_api_key');
if (empty($api_key)) {
    echo "❌ Kein OpenAI API Key konfiguriert!\n\n";
    exit(1);
}

$test_query = "Was steht in § 1 der Statuten?";
echo "Query: '{$test_query}'\n\n";

// Erstelle Embedding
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
    echo "❌ Embedding-Fehler: " . $response->get_error_message() . "\n\n";
    exit(1);
}

$body = json_decode(wp_remote_retrieve_body($response), true);
$query_embedding = $body['data'][0]['embedding'] ?? null;

if (!$query_embedding) {
    echo "❌ Konnte kein Embedding erstellen!\n\n";
    exit(1);
}

echo "✅ Embedding erstellt\n";

// Hole alle Chunks mit Embeddings
$all_chunks = $wpdb->get_results(
    "SELECT c.id, c.document_id, c.chunk_text, c.embedding, k.title
     FROM {$chunks_table} c
     INNER JOIN {$knowledge_table} k ON c.document_id = k.id
     WHERE c.bot_type = 'advisor' AND c.embedding IS NOT NULL AND c.embedding != ''
     ORDER BY c.document_id, c.id
     LIMIT 500",
    ARRAY_A
);

echo "✅ " . count($all_chunks) . " Chunks mit Embeddings geladen\n";

// Berechne Similarities
$scored_chunks = [];
foreach ($all_chunks as $row) {
    $embedding = json_decode($row['embedding'], true);
    if (empty($embedding)) continue;
    
    // Cosine Similarity
    $dot = $norm1 = $norm2 = 0.0;
    for ($i = 0; $i < 1536; $i++) {
        $dot += $query_embedding[$i] * $embedding[$i];
        $norm1 += $query_embedding[$i] ** 2;
        $norm2 += $embedding[$i] ** 2;
    }
    $similarity = ($norm1 && $norm2) ? ($dot / (sqrt($norm1) * sqrt($norm2))) : 0.0;
    
    $scored_chunks[] = [
        'id' => $row['id'],
        'doc_id' => $row['document_id'],
        'title' => $row['title'],
        'text' => $row['chunk_text'],
        'similarity' => $similarity,
    ];
}

// Sortiere nach Similarity
usort($scored_chunks, fn($a, $b) => $b['similarity'] <=> $a['similarity']);

echo "✅ Similarities berechnet\n\n";

// Zeige Top-10
echo "📊 Top-10 Chunks:\n";
foreach (array_slice($scored_chunks, 0, 10) as $i => $chunk) {
    $preview = substr($chunk['text'], 0, 80);
    $has_paragraph = preg_match('/§\s*1\b/i', $chunk['text']) ? '🎯' : '  ';
    
    echo sprintf(
        "%s #%d: %.4f - %s - %s...\n",
        $has_paragraph,
        $i + 1,
        $chunk['similarity'],
        $chunk['title'],
        str_replace("\n", " ", $preview)
    );
}
echo "\n";

// Prüfe ob § 1 in Top-10 ist
$top_10 = array_slice($scored_chunks, 0, 10);
$has_paragraph_1 = false;
foreach ($top_10 as $chunk) {
    if (preg_match('/§\s*1\b/i', $chunk['text'])) {
        $has_paragraph_1 = true;
        break;
    }
}

// Prüfe ob § 1 in Top-25 ist (mit neuer Context Expansion)
$top_25 = array_slice($scored_chunks, 0, 25);
$paragraph_1_in_top_25 = false;
foreach ($top_25 as $chunk) {
    if (preg_match('/§\s*1\b/i', $chunk['text'])) {
        $paragraph_1_in_top_25 = true;
        break;
    }
}

echo str_repeat('=', 80) . "\n";
echo "📊 DIAGNOSE-ERGEBNIS:\n\n";

if ($has_paragraph_1) {
    echo "✅ § 1 IST IN DEN TOP-10 CHUNKS!\n";
    echo "   Der RAG sollte funktionieren.\n\n";
} elseif ($paragraph_1_in_top_25) {
    echo "⚠️ § 1 ist in Top-25, aber NICHT in Top-10\n";
    echo "   Mit der neuen Context Expansion (25 Chunks) sollte es funktionieren!\n\n";
} else {
    echo "❌ § 1 IST NICHT in den Top-25 relevantesten Chunks!\n";
    echo "   Problem: Die Frage passt semantisch nicht gut zu den Statuten-Chunks.\n\n";
    
    // Finde wo § 1 ist
    foreach ($scored_chunks as $i => $chunk) {
        if (preg_match('/§\s*1\b/i', $chunk['text'])) {
            echo "   § 1 gefunden an Position #" . ($i + 1) . " (Similarity: " . round($chunk['similarity'], 4) . ")\n";
            break;
        }
    }
    echo "\n";
}

// Empfehlungen
echo "💡 EMPFEHLUNGEN:\n\n";

if (count($docs) == 0) {
    echo "1. Lade die Statuten hoch in WP-Admin > Dual Chatbot > Wissens-DB\n";
}

if (!$has_paragraph_1 && !$paragraph_1_in_top_25) {
    echo "1. Prüfe ob die hochgeladene PDF wirklich § 1 enthält\n";
    echo "2. Versuche mit spezifischeren Fragen: 'Nenne mir den Namen des Vereins'\n";
    echo "3. Senke den Similarity-Threshold (aktuell 0.3):\n";
    echo "   add_filter('dual_chatbot_rag_similarity_threshold', fn() => 0.2);\n";
}

if ($paragraph_1_in_top_25 && !$has_paragraph_1) {
    echo "1. Die Context Expansion sollte jetzt funktionieren (25 Chunks statt 10)\n";
    echo "2. Teste den Chatbot erneut\n";
}

echo "\n✅ Diagnose abgeschlossen!\n";
