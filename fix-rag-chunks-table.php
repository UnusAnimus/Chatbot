<?php
/**
 * Fix missing RAG chunks table
 */

// Load WordPress
require_once(__DIR__ . '/../../../wp-load.php');

echo "<h1>🔧 RAG Chunks Tabelle Reparatur</h1>";
echo "<style>
    body { font-family: Arial, sans-serif; margin: 20px; }
    .success { color: green; font-weight: bold; }
    .error { color: red; font-weight: bold; }
    pre { background: #f4f4f4; padding: 10px; border-radius: 4px; overflow-x: auto; }
</style>";

global $wpdb;

$table_name = $wpdb->prefix . 'rag_chunks';
$charset_collate = $wpdb->get_charset_collate();

// Check if table exists
$table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name));

if ($table_exists) {
    echo "<p class='success'>✅ Tabelle existiert bereits: {$table_name}</p>";
} else {
    echo "<p class='error'>❌ Tabelle fehlt: {$table_name}</p>";
    echo "<p>Erstelle Tabelle...</p>";
    
    $sql = "CREATE TABLE `{$table_name}` (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        document_id bigint(20) unsigned NOT NULL,
        chunk_text text NOT NULL,
        chunk_index int(11) NOT NULL DEFAULT 0,
        embedding longtext DEFAULT NULL,
        bot_type varchar(50) DEFAULT 'faq',
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY document_id (document_id),
        KEY bot_type (bot_type),
        KEY created_at (created_at)
    ) {$charset_collate};";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
    
    // Verify creation
    $table_exists_now = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name));
    
    if ($table_exists_now) {
        echo "<p class='success'>✅ Tabelle erfolgreich erstellt!</p>";
        
        // Show table structure
        $columns = $wpdb->get_results("DESCRIBE `{$table_name}`");
        echo "<h3>Tabellen-Struktur:</h3>";
        echo "<pre>";
        foreach ($columns as $col) {
            echo "{$col->Field} - {$col->Type}\n";
        }
        echo "</pre>";
    } else {
        echo "<p class='error'>❌ Fehler beim Erstellen der Tabelle!</p>";
        echo "<p>MySQL Fehler: " . $wpdb->last_error . "</p>";
    }
}

// Now check wp_chatbot_knowledge table structure
echo "<hr>";
echo "<h2>📊 Knowledge Base Tabelle prüfen</h2>";

$kb_table = $wpdb->prefix . 'chatbot_knowledge';
$kb_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $kb_table));

if ($kb_exists) {
    echo "<p class='success'>✅ Tabelle existiert: {$kb_table}</p>";
    
    // Check columns
    $columns = $wpdb->get_results("DESCRIBE `{$kb_table}`");
    $has_bot_type = false;
    $has_visibility = false;
    
    echo "<h3>Spalten:</h3><ul>";
    foreach ($columns as $col) {
        echo "<li>{$col->Field} ({$col->Type})</li>";
        if ($col->Field === 'bot_type') $has_bot_type = true;
        if ($col->Field === 'visibility') $has_visibility = true;
    }
    echo "</ul>";
    
    if (!$has_bot_type) {
        echo "<p class='error'>⚠️ Spalte 'bot_type' fehlt!</p>";
        echo "<p>Füge Spalte hinzu...</p>";
        $wpdb->query("ALTER TABLE `{$kb_table}` ADD COLUMN bot_type VARCHAR(50) DEFAULT 'faq' AFTER content");
        echo "<p class='success'>✅ Spalte hinzugefügt!</p>";
    }
    
    if (!$has_visibility) {
        echo "<p class='error'>⚠️ Spalte 'visibility' fehlt!</p>";
        echo "<p>Füge Spalte hinzu...</p>";
        $wpdb->query("ALTER TABLE `{$kb_table}` ADD COLUMN visibility VARCHAR(50) DEFAULT 'visible' AFTER bot_type");
        echo "<p class='success'>✅ Spalte hinzugefügt!</p>";
    }
    
    // Count documents
    $count = $wpdb->get_var("SELECT COUNT(*) FROM `{$kb_table}`");
    echo "<p>Anzahl Dokumente: <strong>{$count}</strong></p>";
    
    if ($count > 0) {
        $docs = $wpdb->get_results("SELECT id, title, bot_type, visibility FROM `{$kb_table}` LIMIT 5");
        echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
        echo "<tr><th>ID</th><th>Titel</th><th>Bot-Typ</th><th>Sichtbarkeit</th></tr>";
        foreach ($docs as $doc) {
            echo "<tr>";
            echo "<td>{$doc->id}</td>";
            echo "<td>{$doc->title}</td>";
            echo "<td>" . ($doc->bot_type ?: 'nicht gesetzt') . "</td>";
            echo "<td>" . ($doc->visibility ?: 'nicht gesetzt') . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
} else {
    echo "<p class='error'>❌ Knowledge Base Tabelle fehlt komplett!</p>";
    echo "<p>Erstelle Tabelle...</p>";
    
    $sql = "CREATE TABLE `{$kb_table}` (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        title varchar(255) NOT NULL,
        content longtext NOT NULL,
        bot_type varchar(50) DEFAULT 'faq',
        visibility varchar(50) DEFAULT 'visible',
        uploaded_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY bot_type (bot_type),
        KEY visibility (visibility)
    ) {$charset_collate};";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
    
    echo "<p class='success'>✅ Tabelle erstellt!</p>";
}

// Check queue table
echo "<hr>";
echo "<h2>⚙️ Queue Tabelle prüfen</h2>";

$queue_table = $wpdb->prefix . 'chatbot_queue';
$queue_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $queue_table));

if (!$queue_exists) {
    echo "<p class='error'>❌ Queue Tabelle fehlt!</p>";
    echo "<p>Erstelle Tabelle...</p>";
    
    $sql = "CREATE TABLE `{$queue_table}` (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        job_type varchar(50) NOT NULL,
        payload longtext NOT NULL,
        status varchar(20) DEFAULT 'pending',
        attempts int(11) DEFAULT 0,
        last_error text,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY status (status),
        KEY job_type (job_type)
    ) {$charset_collate};";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
    
    echo "<p class='success'>✅ Queue Tabelle erstellt!</p>";
} else {
    echo "<p class='success'>✅ Queue Tabelle existiert</p>";
    
    $pending = $wpdb->get_var("SELECT COUNT(*) FROM `{$queue_table}` WHERE status = 'pending'");
    $failed = $wpdb->get_var("SELECT COUNT(*) FROM `{$queue_table}` WHERE status = 'failed'");
    
    echo "<p>Wartende Jobs: <strong>{$pending}</strong></p>";
    echo "<p>Fehlgeschlagene Jobs: <strong>{$failed}</strong></p>";
}

echo "<hr>";
echo "<h2>🎯 Nächste Schritte</h2>";
echo "<ol>";
echo "<li><strong>Löschen Sie die vorhandenen Dokumente</strong> im Admin (da sie nicht verarbeitet wurden)</li>";
echo "<li><strong>Laden Sie die Dokumente erneut hoch</strong> (jetzt sollte es funktionieren)</li>";
echo "<li><strong>Verarbeiten Sie die Queue:</strong> <a href='force-process-now.php' style='background:#4CAF50;color:white;padding:5px 10px;text-decoration:none;border-radius:3px;'>▶️ Queue verarbeiten</a></li>";
echo "<li><strong>Testen Sie erneut:</strong> <a href='test-rag-working.php'>Test-Seite öffnen</a></li>";
echo "</ol>";

echo "<p><small>Fertig: " . date('Y-m-d H:i:s') . "</small></p>";
