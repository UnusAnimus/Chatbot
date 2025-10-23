<?php
/**
 * Clear PHP OPcache und prüfe Code-Version
 */
if (function_exists('opcache_reset')) {
    opcache_reset();
    echo "✅ OPcache geleert!<br>";
} else {
    echo "ℹ️ OPcache nicht aktiv<br>";
}

// Also clear file status cache
clearstatcache(true);
echo "✅ File stat cache geleert!<br><br>";

// Code-Version prüfen
$file = __DIR__ . '/includes/rest-api.php';
$content = file_get_contents($file);

echo "<strong>Code-Version Check:</strong><br>";
if (strpos($content, 'c.document_id = k.id') !== false) {
    echo "✅ Code verwendet 'document_id' (RICHTIG)<br>";
} else if (strpos($content, 'c.doc_id = k.id') !== false) {
    echo "❌ Code verwendet noch 'doc_id' (FALSCH - Änderung nicht gespeichert!)<br>";
} else {
    echo "⚠️ JOIN-Zeile nicht gefunden<br>";
}

echo "<br><strong>Nächste Schritte:</strong><br>";
echo "1. Browser-Cache leeren (Strg+Shift+Delete) oder Inkognito-Fenster<br>";
echo "2. <a href='http://localhost/wordpress/'>Chatbot testen</a><br>";
echo "3. <a href='debug-rag-live.php'>RAG Debug aufrufen</a>";

