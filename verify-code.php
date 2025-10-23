<?php
/**
 * Test if rest-api.php has the RAG code
 */
echo "<h1>🔍 Code-Verifikation</h1>";

$file = __DIR__ . '/includes/rest-api.php';
$content = file_get_contents($file);

echo "<h2>Datei: rest-api.php</h2>";
echo "<p><strong>Größe:</strong> " . number_format(strlen($content)) . " bytes</p>";
echo "<p><strong>Zeilen:</strong> " . number_format(substr_count($content, "\n")) . "</p>";

// Check for key RAG code
$checks = array(
    'deserialize_vector Methode' => 'private function deserialize_vector',
    'RAG Integration Comment' => '// RAG Integration for Advisor Bot',
    'create_embedding Aufruf' => '$embedding = $this->create_embedding($message);',
    'get_similar_chunks Aufruf (advisor)' => "get_similar_chunks(\$embedding, 3, 'advisor')",
    'ADVISOR RAG Log' => '[ADVISOR RAG] Found',
    'Context hinzufügen' => 'Relevante Auszüge aus der Wissensdatenbank',
);

echo "<h2>Code-Checks:</h2>";
echo "<table border='1' cellpadding='10' style='border-collapse: collapse;'>";
echo "<tr><th>Check</th><th>Status</th><th>Position</th></tr>";

foreach ($checks as $name => $search) {
    $pos = strpos($content, $search);
    if ($pos !== false) {
        $line = substr_count(substr($content, 0, $pos), "\n") + 1;
        echo "<tr>";
        echo "<td>{$name}</td>";
        echo "<td style='color: green;'><strong>✅ GEFUNDEN</strong></td>";
        echo "<td>Zeile ~{$line}</td>";
        echo "</tr>";
    } else {
        echo "<tr>";
        echo "<td>{$name}</td>";
        echo "<td style='color: red;'><strong>❌ FEHLT</strong></td>";
        echo "<td>-</td>";
        echo "</tr>";
    }
}

echo "</table>";

echo "<hr>";
echo "<h2>💡 Empfehlung</h2>";
if (strpos($content, 'deserialize_vector') !== false && strpos($content, 'RAG Integration for Advisor Bot') !== false) {
    echo "<p style='color: green;'><strong>✅ Alle RAG-Änderungen sind im Code vorhanden!</strong></p>";
    echo "<p>Das Problem liegt NICHT am Code, sondern:</p>";
    echo "<ul>";
    echo "<li>PHP cached die alte Version (OPcache/WinCache)</li>";
    echo "<li>WordPress cached die Datei</li>";
    echo "<li>Browser cached die Anfrage</li>";
    echo "</ul>";
    echo "<p><strong>Lösung:</strong></p>";
    echo "<ol>";
    echo "<li>Starten Sie XAMPP komplett neu (Stop → Start)</li>";
    echo "<li>Leeren Sie den Browser-Cache (Strg+Shift+Delete)</li>";
    echo "<li>Testen Sie erneut</li>";
    echo "</ol>";
} else {
    echo "<p style='color: red;'><strong>❌ Code-Änderungen fehlen!</strong></p>";
    echo "<p>Die Datei muss neu bearbeitet werden.</p>";
}

echo "<p>Letzte Änderung: " . date('Y-m-d H:i:s', filemtime($file)) . "</p>";
