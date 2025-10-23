<?php
/**
 * Test: Verbesserte RAG-Implementierung mit Context Expansion
 * 
 * Zeigt wie das neue System funktioniert:
 * 1. Similarity-Berechnung für alle Chunks
 * 2. Threshold-Filtering (nur Chunks mit >30% Match)
 * 3. Context Expansion (benachbarte Chunks aus gleichem Dokument)
 * 4. Detailliertes Logging
 */

require_once __DIR__ . '/../../../wp-load.php';

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Improved RAG Test</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; max-width: 1200px; margin: 20px auto; padding: 0 20px; }
        pre { background: #f5f5f5; padding: 15px; border-radius: 8px; overflow-x: auto; }
        .section { margin: 30px 0; padding: 20px; border: 1px solid #e0e0e0; border-radius: 8px; }
        .success { color: #22c55e; font-weight: bold; }
        .warning { color: #f59e0b; font-weight: bold; }
        .error { color: #ef4444; font-weight: bold; }
        .info { color: #3b82f6; font-weight: bold; }
        h1 { color: #1f2937; }
        h2 { color: #374151; border-bottom: 2px solid #e5e7eb; padding-bottom: 10px; }
        .chunk-preview { background: white; padding: 15px; margin: 10px 0; border-left: 4px solid #3b82f6; }
        .metric { display: inline-block; background: #eff6ff; padding: 8px 12px; border-radius: 6px; margin: 5px; }
        .step { background: #f9fafb; padding: 15px; margin: 10px 0; border-left: 4px solid #10b981; }
    </style>
</head>
<body>

<h1>🚀 Verbesserte RAG-Implementation Test</h1>

<?php
// Test-Fragen die §1 der Statuten betreffen
$test_questions = [
    "Was steht in § 1 der Statuten?",
    "Welchen Namen hat der Verein laut Statuten?",
    "Wie lautet der Vereinsname gemäß § 1?",
];

echo "<div class='section'>";
echo "<h2>📋 Test-Konfiguration</h2>";
echo "<div class='metric'><strong>Test-Fragen:</strong> " . count($test_questions) . "</div>";
echo "<div class='metric'><strong>Similarity Threshold:</strong> 0.3 (30%)</div>";
echo "<div class='metric'><strong>Context Expansion:</strong> aktiviert</div>";
echo "<div class='metric'><strong>Max Chunks/Dokument:</strong> 15</div>";
echo "</div>";

foreach ($test_questions as $q_index => $message) {
    echo "<div class='section'>";
    echo "<h2>🔍 Test " . ($q_index + 1) . ": " . htmlspecialchars($message) . "</h2>";
    
    // 1. Embedding erstellen
    echo "<div class='step'>";
    echo "<h3>Step 1: Embedding erstellen</h3>";
    
    $api_key = get_option('dual_chatbot_openai_api_key');
    if (empty($api_key)) {
        echo "<p class='error'>❌ Kein OpenAI API Key konfiguriert!</p>";
        echo "</div></div>";
        continue;
    }
    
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
        echo "<p class='error'>❌ API Fehler: " . $response->get_error_message() . "</p>";
        echo "</div></div>";
        continue;
    }
    
    $body = json_decode(wp_remote_retrieve_body($response), true);
    $query_embedding = $body['data'][0]['embedding'] ?? null;
    
    if (empty($query_embedding)) {
        echo "<p class='error'>❌ Konnte kein Embedding erstellen!</p>";
        echo "</div></div>";
        continue;
    }
    
    echo "<p class='success'>✅ Embedding erstellt (" . count($query_embedding) . " Dimensionen)</p>";
    echo "</div>";
    
    // 2. Chunks aus Datenbank laden
    echo "<div class='step'>";
    echo "<h3>Step 2: Chunks aus Datenbank laden</h3>";
    
    global $wpdb;
    $chunks_table = $wpdb->prefix . 'rag_chunks';
    $docs_table = $wpdb->prefix . 'chatbot_knowledge';
    
    $rows = $wpdb->get_results($wpdb->prepare("
        SELECT c.id, c.document_id, c.chunk_text, c.embedding, k.title
        FROM {$chunks_table} c
        INNER JOIN {$docs_table} k ON c.document_id = k.id
        WHERE c.bot_type = %s AND c.embedding IS NOT NULL AND c.embedding != ''
        ORDER BY c.document_id, c.id
        LIMIT 500
    ", 'advisor'), ARRAY_A);
    
    echo "<p class='info'>📊 Gefundene Chunks: " . count($rows) . "</p>";
    
    if (empty($rows)) {
        echo "<p class='error'>❌ KEINE CHUNKS in Datenbank!</p>";
        echo "</div></div>";
        continue;
    }
    
    // Zeige Dokument-Verteilung
    $doc_counts = [];
    foreach ($rows as $row) {
        $doc_id = $row['document_id'];
        $doc_title = $row['title'];
        if (!isset($doc_counts[$doc_id])) {
            $doc_counts[$doc_id] = ['title' => $doc_title, 'count' => 0];
        }
        $doc_counts[$doc_id]['count']++;
    }
    
    echo "<p><strong>Dokument-Verteilung:</strong></p><ul>";
    foreach ($doc_counts as $doc_id => $info) {
        echo "<li>Doc #{$doc_id}: <strong>" . htmlspecialchars($info['title']) . "</strong> - {$info['count']} Chunks</li>";
    }
    echo "</ul>";
    echo "</div>";
    
    // 3. Similarity berechnen
    echo "<div class='step'>";
    echo "<h3>Step 3: Similarity-Berechnung</h3>";
    
    $all_chunks = [];
    foreach ($rows as $row) {
        $embedding = json_decode($row['embedding'], true);
        if (empty($embedding) || !is_array($embedding)) {
            continue;
        }
        
        // Cosine Similarity
        $dot = $norm1 = $norm2 = 0.0;
        for ($i = 0; $i < 1536; $i++) {
            $dot += $query_embedding[$i] * $embedding[$i];
            $norm1 += $query_embedding[$i] ** 2;
            $norm2 += $embedding[$i] ** 2;
        }
        $similarity = ($norm1 && $norm2) ? ($dot / (sqrt($norm1) * sqrt($norm2))) : 0.0;
        
        $all_chunks[] = [
            'id' => (int)$row['id'],
            'document_id' => (int)$row['document_id'],
            'chunk_text' => $row['chunk_text'],
            'similarity' => $similarity,
            'doc_title' => $row['title'],
        ];
    }
    
    // Sortiere nach Similarity
    usort($all_chunks, function($a, $b) {
        return $b['similarity'] <=> $a['similarity'];
    });
    
    echo "<p class='success'>✅ Similarity berechnet für " . count($all_chunks) . " Chunks</p>";
    
    // Zeige Top-10
    echo "<p><strong>Top-10 Similarity Scores:</strong></p>";
    echo "<div style='display: flex; gap: 5px; flex-wrap: wrap;'>";
    foreach (array_slice($all_chunks, 0, 10) as $i => $chunk) {
        $color = $chunk['similarity'] > 0.5 ? '#22c55e' : ($chunk['similarity'] > 0.3 ? '#f59e0b' : '#ef4444');
        echo "<div style='background: {$color}; color: white; padding: 8px 12px; border-radius: 6px;'>";
        echo "#" . ($i+1) . ": " . number_format($chunk['similarity'], 4);
        echo "</div>";
    }
    echo "</div>";
    echo "</div>";
    
    // 4. Threshold Filtering
    echo "<div class='step'>";
    echo "<h3>Step 4: Threshold Filtering (>= 0.3)</h3>";
    
    $similarity_threshold = 0.3;
    $relevant_chunks = array_filter($all_chunks, function($chunk) use ($similarity_threshold) {
        return $chunk['similarity'] >= $similarity_threshold;
    });
    $relevant_chunks = array_values($relevant_chunks);
    
    echo "<p class='info'>📊 Nach Threshold-Filter: " . count($relevant_chunks) . " / " . count($all_chunks) . " Chunks</p>";
    
    if (empty($relevant_chunks)) {
        echo "<p class='error'>❌ Keine Chunks über Threshold!</p>";
        echo "</div></div>";
        continue;
    }
    echo "</div>";
    
    // 5. Context Expansion
    echo "<div class='step'>";
    echo "<h3>Step 5: Context Expansion</h3>";
    
    $initial_top_n = min(5, count($relevant_chunks));
    $top_chunks = array_slice($relevant_chunks, 0, $initial_top_n);
    
    echo "<p><strong>Top {$initial_top_n} relevante Chunks:</strong></p>";
    foreach ($top_chunks as $i => $chunk) {
        echo "<div class='chunk-preview'>";
        echo "<strong>Chunk #{$chunk['id']}</strong> - Similarity: <span style='color: #3b82f6;'>" . number_format($chunk['similarity'], 4) . "</span><br>";
        echo "<em>Dokument: " . htmlspecialchars($chunk['doc_title']) . " (ID: {$chunk['document_id']})</em><br>";
        echo "<small>" . htmlspecialchars(substr($chunk['chunk_text'], 0, 150)) . "...</small>";
        echo "</div>";
    }
    
    // Expandiere Context
    $expanded_chunks = [];
    $seen_ids = [];
    
    foreach ($top_chunks as $top_chunk) {
        // Finde alle Chunks aus dem gleichen Dokument
        $doc_chunks = array_filter($all_chunks, function($c) use ($top_chunk) {
            return $c['document_id'] === $top_chunk['document_id'];
        });
        $doc_chunks = array_values($doc_chunks);
        
        // Sortiere nach ID (chronologische Reihenfolge)
        usort($doc_chunks, function($a, $b) {
            return $a['id'] <=> $b['id'];
        });
        
        // Nehme bis zu 15 Chunks pro Dokument
        foreach (array_slice($doc_chunks, 0, 15) as $chunk) {
            if (!in_array($chunk['id'], $seen_ids, true)) {
                $expanded_chunks[] = $chunk;
                $seen_ids[] = $chunk['id'];
            }
        }
    }
    
    echo "<p class='success'>✅ Context Expansion: {$initial_top_n} → " . count($expanded_chunks) . " Chunks</p>";
    
    // Berechne Dokument-Verteilung in expandierten Chunks
    $expanded_docs = [];
    foreach ($expanded_chunks as $chunk) {
        $doc_id = $chunk['document_id'];
        if (!isset($expanded_docs[$doc_id])) {
            $expanded_docs[$doc_id] = ['title' => $chunk['doc_title'], 'chunks' => []];
        }
        $expanded_docs[$doc_id]['chunks'][] = $chunk;
    }
    
    echo "<p><strong>Expandierte Dokumente:</strong></p>";
    foreach ($expanded_docs as $doc_id => $info) {
        echo "<div style='background: #f0fdf4; padding: 10px; margin: 5px 0; border-radius: 6px;'>";
        echo "<strong>" . htmlspecialchars($info['title']) . "</strong> (Doc #{$doc_id})<br>";
        echo "Chunks: " . count($info['chunks']) . " | ";
        echo "Similarity Range: " . number_format(min(array_column($info['chunks'], 'similarity')), 4) . " - " . number_format(max(array_column($info['chunks'], 'similarity')), 4);
        echo "</div>";
    }
    
    echo "</div>";
    
    // 6. Finale Metriken
    echo "<div class='step'>";
    echo "<h3>Step 6: Finale Metriken</h3>";
    
    $total_chars = array_sum(array_map(function($c) { return strlen($c['chunk_text']); }, $expanded_chunks));
    $avg_similarity = array_sum(array_column($expanded_chunks, 'similarity')) / count($expanded_chunks);
    
    echo "<div style='display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;'>";
    echo "<div class='metric'><strong>Finale Chunks:</strong> " . count($expanded_chunks) . "</div>";
    echo "<div class='metric'><strong>Total Zeichen:</strong> " . number_format($total_chars) . "</div>";
    echo "<div class='metric'><strong>Geschätzte Tokens:</strong> ~" . number_format($total_chars / 4) . "</div>";
    echo "<div class='metric'><strong>Ø Similarity:</strong> " . number_format($avg_similarity, 4) . "</div>";
    echo "<div class='metric'><strong>Beste Similarity:</strong> " . number_format($expanded_chunks[0]['similarity'], 4) . "</div>";
    echo "</div>";
    
    // Context Preview
    $context_text = '';
    foreach ($expanded_chunks as $chunk) {
        $context_text .= $chunk['chunk_text'] . "\n\n";
    }
    
    echo "<p><strong>Context-Preview (erste 800 Zeichen):</strong></p>";
    echo "<pre style='max-height: 300px; overflow-y: auto;'>" . htmlspecialchars(substr($context_text, 0, 800)) . "...</pre>";
    
    echo "</div>";
    
    // 7. Bewertung
    echo "<div class='step'>";
    echo "<h3>✨ Bewertung</h3>";
    
    $best_similarity = $expanded_chunks[0]['similarity'] ?? 0;
    
    if ($best_similarity >= 0.7) {
        echo "<p class='success'>🎯 <strong>EXZELLENT!</strong> Similarity > 0.7 - Perfekte semantische Übereinstimmung!</p>";
    } elseif ($best_similarity >= 0.5) {
        echo "<p class='success'>✅ <strong>SEHR GUT!</strong> Similarity > 0.5 - Starke semantische Übereinstimmung!</p>";
    } elseif ($best_similarity >= 0.3) {
        echo "<p class='warning'>⚠️ <strong>GUT</strong> Similarity > 0.3 - Relevante Chunks gefunden.</p>";
    } else {
        echo "<p class='error'>❌ <strong>SCHWACH</strong> Similarity < 0.3 - Chunks passen nicht gut zur Frage.</p>";
    }
    
    if (count($expanded_chunks) >= 10) {
        echo "<p class='success'>✅ Ausreichend Context (" . count($expanded_chunks) . " Chunks) für vollständige Antwort!</p>";
    } else {
        echo "<p class='warning'>⚠️ Wenig Context (" . count($expanded_chunks) . " Chunks) - eventuell unvollständige Antwort.</p>";
    }
    
    // Prüfe ob "§ 1" oder "Paragraph 1" im Context vorkommt
    if (preg_match('/§\s*1\b|Paragraph\s*1\b/i', $context_text)) {
        echo "<p class='success'>🎯 <strong>§ 1 GEFUNDEN</strong> im Context! Der Bot sollte die Frage beantworten können!</p>";
    } else {
        echo "<p class='warning'>⚠️ § 1 wurde nicht explizit im Context gefunden. Möglicherweise ist es über mehrere Chunks verteilt.</p>";
    }
    
    echo "</div>";
    echo "</div>"; // End section
}
?>

<div class='section'>
    <h2>📊 Zusammenfassung</h2>
    <p><strong>Verbesserungen im neuen System:</strong></p>
    <ul>
        <li>✅ <strong>Context Expansion:</strong> Findet benachbarte Chunks aus dem gleichen Dokument</li>
        <li>✅ <strong>Similarity Threshold:</strong> Filtert irrelevante Chunks (< 30% Match)</li>
        <li>✅ <strong>Mehr Chunks:</strong> 25 statt 10 Chunks für Advisor-Bot</li>
        <li>✅ <strong>Größere DB-Abfrage:</strong> LIMIT 500 statt 100 für vollständige Dokumente</li>
        <li>✅ <strong>Besseres Logging:</strong> Detaillierte Metriken für Debugging</li>
        <li>✅ <strong>Konfigurierbar:</strong> Alle Werte via Filter anpassbar</li>
    </ul>
    
    <p><strong>Nächste Schritte:</strong></p>
    <ol>
        <li>Teste den Chatbot mit den obigen Fragen</li>
        <li>Prüfe die Debug-Logs in <code>wp-content/debug.log</code></li>
        <li>Falls § 1 immer noch nicht gefunden wird: Prüfe ob das Dokument korrekt hochgeladen wurde</li>
    </ol>
</div>

</body>
</html>
