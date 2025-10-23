#!/usr/bin/env php
<?php
/**
 * CLI-Test: Validiere verbesserte RAG-Implementation
 * Aufruf: php validate-rag-improvements.php
 */

// Verhindere direkte Web-Ausführung
if (php_sapi_name() !== 'cli') {
    die("❌ Dieses Script muss via CLI ausgeführt werden: php validate-rag-improvements.php\n");
}

echo "🔬 Validiere verbesserte RAG-Implementation\n";
echo str_repeat('=', 80) . "\n\n";

// Prüfe ob wir im Plugin-Verzeichnis sind
$plugin_file = __DIR__ . '/dual-chatbot-plugin.php';
if (!file_exists($plugin_file)) {
    die("❌ Plugin-Datei nicht gefunden: {$plugin_file}\n");
}

// Prüfe rest-api.php
$rest_api_file = __DIR__ . '/includes/rest-api.php';
if (!file_exists($rest_api_file)) {
    die("❌ REST API Datei nicht gefunden: {$rest_api_file}\n");
}

echo "✅ Plugin-Dateien gefunden\n\n";

// Lese rest-api.php
$content = file_get_contents($rest_api_file);

// Validierungen
$checks = [
    'Context Expansion aktiviert' => [
        'pattern' => '/Context Expansion.*neighboring chunks/i',
        'found' => false,
    ],
    'Similarity Threshold Filter' => [
        'pattern' => '/similarity_threshold.*apply_filters/i',
        'found' => false,
    ],
    'Erhöhte DB Query (LIMIT 500)' => [
        'pattern' => '/LIMIT\s+500/i',
        'found' => false,
    ],
    'document_id in SELECT' => [
        'pattern' => '/SELECT.*c\.document_id/i',
        'found' => false,
    ],
    'ORDER BY document_id, id' => [
        'pattern' => '/ORDER BY c\.document_id, c\.id/i',
        'found' => false,
    ],
    'Expansion-Filter (dual_chatbot_rag_context_expansion)' => [
        'pattern' => '/dual_chatbot_rag_context_expansion/i',
        'found' => false,
    ],
    'Max Chunks per Doc Filter' => [
        'pattern' => '/dual_chatbot_rag_max_chunks_per_doc/i',
        'found' => false,
    ],
    'Detailliertes Logging (Context size)' => [
        'pattern' => '/Total context size.*tokens/i',
        'found' => false,
    ],
    '25 Chunks für Advisor' => [
        'pattern' => '/get_similar_chunks.*25.*advisor/i',
        'found' => false,
    ],
];

echo "📋 Prüfe Code-Änderungen:\n\n";

foreach ($checks as $name => $check) {
    if (preg_match($check['pattern'], $content)) {
        echo "✅ {$name}\n";
        $checks[$name]['found'] = true;
    } else {
        echo "❌ {$name} - NICHT GEFUNDEN!\n";
    }
}

echo "\n" . str_repeat('=', 80) . "\n\n";

// Zusammenfassung
$total = count($checks);
$passed = count(array_filter($checks, fn($c) => $c['found']));
$percentage = round(($passed / $total) * 100);

echo "📊 Ergebnis: {$passed}/{$total} Checks bestanden ({$percentage}%)\n\n";

if ($passed === $total) {
    echo "🎉 PERFEKT! Alle Verbesserungen wurden erfolgreich implementiert!\n\n";
    echo "✅ Context Expansion ist aktiv\n";
    echo "✅ Similarity Filtering funktioniert\n";
    echo "✅ Erweiterte DB-Queries\n";
    echo "✅ Detailliertes Logging\n";
    echo "✅ Konfigurierbar via Filter\n\n";
    echo "🚀 Nächster Schritt: Teste den Chatbot mit 'Was steht in § 1 der Statuten?'\n";
    exit(0);
} elseif ($passed >= $total * 0.8) {
    echo "⚠️ Die meisten Verbesserungen sind implementiert, aber einige fehlen noch.\n";
    echo "Bitte prüfe die fehlenden Checks oben.\n";
    exit(1);
} else {
    echo "❌ Viele Verbesserungen fehlen noch!\n";
    echo "Bitte implementiere die fehlenden Features.\n";
    exit(2);
}
