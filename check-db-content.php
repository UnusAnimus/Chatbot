<?php
/**
 * Check what's actually in the database
 */

// Increase memory limit
ini_set('memory_limit', '256M');

// Load WordPress
require_once(__DIR__ . '/../../../wp-load.php');

if (!current_user_can('manage_options')) {
    wp_die('Keine Berechtigung');
}

header('Content-Type: text/html; charset=utf-8');

echo "<h1>🔍 Datenbank Inhalt prüfen</h1>";
echo "<style>
    body { font-family: Arial, sans-serif; margin: 20px; }
    table { border-collapse: collapse; width: 100%; }
    th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
    th { background: #f0f0f0; }
    .error { color: red; font-weight: bold; }
</style>";

global $wpdb;

$docs_table = $wpdb->prefix . 'chatbot_knowledge';

echo "<h2>📊 Dokumente in Datenbank</h2>";

$docs = $wpdb->get_results("SELECT id, title, bot_type, visibility, uploaded_at, LENGTH(content) as content_length, SUBSTRING(content, 1, 200) as content_preview FROM {$docs_table} ORDER BY uploaded_at DESC");

if (empty($docs)) {
    echo "<p class='error'>Keine Dokumente gefunden!</p>";
    exit;
}

echo "<table>";
echo "<tr><th>ID</th><th>Titel</th><th>Content Länge</th><th>Content Vorschau</th></tr>";

foreach ($docs as $doc) {
    echo "<tr>";
    echo "<td><strong>#{$doc->id}</strong></td>";
    echo "<td>" . esc_html($doc->title) . "</td>";
    echo "<td>" . number_format($doc->content_length) . " bytes</td>";
    echo "<td><small>" . esc_html(substr($doc->content_preview, 0, 100)) . "...</small></td>";
    echo "</tr>";
}

echo "</table>";

echo "<hr>";

// Check if content is actually text or placeholder
$problematic_docs = array();

foreach ($docs as $doc) {
    if ($doc->content_length < 50 || strpos($doc->content_preview, '[PDF') !== false) {
        $problematic_docs[] = $doc;
    }
}

if (!empty($problematic_docs)) {
    echo "<h2 class='error'>⚠️ Problematische Dokumente gefunden!</h2>";
    echo "<p>Diese Dokumente haben keinen extrahierten Text:</p>";
    echo "<ul>";
    foreach ($problematic_docs as $doc) {
        echo "<li><strong>#{$doc->id}</strong> - {$doc->title} - Content: " . esc_html($doc->content_preview) . "</li>";
    }
    echo "</ul>";
    
    echo "<h3>🔧 Lösung:</h3>";
    echo "<p>Die PDFs wurden nicht korrekt verarbeitet. Sie müssen:</p>";
    echo "<ol>";
    echo "<li><strong>Alle Dokumente löschen</strong> (im Admin)</li>";
    echo "<li><strong>PDFs mit Text-Extraktion hochladen</strong></li>";
    echo "</ol>";
    
    echo "<p><a href='" . admin_url('admin.php?page=dual-chatbot-settings') . "' style='padding: 15px 30px; background: #dc3545; color: white; text-decoration: none; border-radius: 4px; display: inline-block;'>→ Dokumente löschen</a></p>";
}

echo "<p><small>Geprüft: " . date('Y-m-d H:i:s') . "</small></p>";
