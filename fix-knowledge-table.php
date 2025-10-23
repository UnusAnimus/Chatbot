<?php
/**
 * Fix chatbot_knowledge table structure
 */

// Load WordPress
require_once(__DIR__ . '/../../../wp-load.php');

header('Content-Type: text/html; charset=utf-8');

echo "<h1>🔧 Chatbot Knowledge Tabelle Reparatur</h1>";
echo "<style>
    body { font-family: Arial, sans-serif; margin: 20px; }
    .success { color: green; font-weight: bold; }
    .error { color: red; font-weight: bold; }
    .warning { color: orange; font-weight: bold; }
    pre { background: #f4f4f4; padding: 10px; border-radius: 4px; overflow-x: auto; }
</style>";

global $wpdb;

$table_name = $wpdb->prefix . 'chatbot_knowledge';
$charset_collate = $wpdb->get_charset_collate();

// Check current structure
echo "<h2>📊 Aktuelle Tabellen-Struktur</h2>";
$exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name));

if ($exists) {
    echo "<p class='success'>✅ Tabelle existiert: {$table_name}</p>";
    
    $columns = $wpdb->get_results("DESCRIBE `{$table_name}`");
    echo "<h3>Aktuelle Spalten:</h3>";
    echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
    echo "<tr><th>Spalte</th><th>Typ</th><th>Null</th><th>Key</th><th>Default</th></tr>";
    foreach ($columns as $col) {
        echo "<tr>";
        echo "<td>{$col->Field}</td>";
        echo "<td>{$col->Type}</td>";
        echo "<td>{$col->Null}</td>";
        echo "<td>{$col->Key}</td>";
        echo "<td>{$col->Default}</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    // Check if we need to recreate the table
    $has_title = false;
    $has_content = false;
    foreach ($columns as $col) {
        if ($col->Field === 'title') $has_title = true;
        if ($col->Field === 'content') $has_content = true;
    }
    
    if (!$has_title || !$has_content) {
        echo "<h2>⚠️ Tabelle hat falsche Struktur!</h2>";
        echo "<p class='warning'>Die Tabelle muss neu erstellt werden.</p>";
        
        // Backup old data
        $old_data = $wpdb->get_results("SELECT * FROM `{$table_name}`");
        $backup_count = count($old_data);
        
        echo "<p>Alte Daten gefunden: <strong>{$backup_count}</strong> Zeilen</p>";
        
        // Drop old table
        echo "<p>Lösche alte Tabelle...</p>";
        $wpdb->query("DROP TABLE IF EXISTS `{$table_name}`");
        
        // Create new table with correct structure
        echo "<p>Erstelle neue Tabelle mit korrekter Struktur...</p>";
        
        $sql = "CREATE TABLE `{$table_name}` (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            title varchar(255) NOT NULL,
            content longtext NOT NULL,
            bot_type varchar(50) DEFAULT 'faq',
            visibility varchar(50) DEFAULT 'visible',
            uploaded_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY bot_type (bot_type),
            KEY visibility (visibility),
            KEY uploaded_at (uploaded_at)
        ) {$charset_collate};";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
        
        // Verify creation
        $new_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name));
        
        if ($new_exists) {
            echo "<p class='success'>✅ Neue Tabelle erfolgreich erstellt!</p>";
            
            // Show new structure
            $new_columns = $wpdb->get_results("DESCRIBE `{$table_name}`");
            echo "<h3>Neue Spalten:</h3>";
            echo "<ul>";
            foreach ($new_columns as $col) {
                echo "<li><strong>{$col->Field}</strong> ({$col->Type})</li>";
            }
            echo "</ul>";
        } else {
            echo "<p class='error'>❌ Fehler beim Erstellen der neuen Tabelle!</p>";
        }
    } else {
        echo "<p class='success'>✅ Tabellen-Struktur ist korrekt!</p>";
    }
    
} else {
    echo "<p class='error'>❌ Tabelle existiert nicht!</p>";
    echo "<p>Erstelle neue Tabelle...</p>";
    
    $sql = "CREATE TABLE `{$table_name}` (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        title varchar(255) NOT NULL,
        content longtext NOT NULL,
        bot_type varchar(50) DEFAULT 'faq',
        visibility varchar(50) DEFAULT 'visible',
        uploaded_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY bot_type (bot_type),
        KEY visibility (visibility),
        KEY uploaded_at (uploaded_at)
    ) {$charset_collate};";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
    
    echo "<p class='success'>✅ Tabelle erstellt!</p>";
}

// Also check/create rag_chunks table
echo "<hr>";
echo "<h2>🧩 RAG Chunks Tabelle prüfen</h2>";

$chunks_table = $wpdb->prefix . 'rag_chunks';
$chunks_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $chunks_table));

if (!$chunks_exists) {
    echo "<p class='error'>❌ RAG Chunks Tabelle fehlt!</p>";
    echo "<p>Erstelle Tabelle...</p>";
    
    $sql = "CREATE TABLE `{$chunks_table}` (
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
    
    $chunks_created = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $chunks_table));
    if ($chunks_created) {
        echo "<p class='success'>✅ RAG Chunks Tabelle erstellt!</p>";
    }
} else {
    echo "<p class='success'>✅ RAG Chunks Tabelle existiert bereits</p>";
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
    echo "<p class='success'>✅ Queue Tabelle existiert bereits</p>";
}

echo "<hr>";
echo "<h2>🎯 Zusammenfassung</h2>";

// Count documents
$doc_count = $wpdb->get_var("SELECT COUNT(*) FROM `{$table_name}`");
$chunk_count = $wpdb->get_var("SELECT COUNT(*) FROM `{$chunks_table}`");
$queue_count = $wpdb->get_var("SELECT COUNT(*) FROM `{$queue_table}`");

echo "<p>Dokumente: <strong>{$doc_count}</strong></p>";
echo "<p>Chunks: <strong>{$chunk_count}</strong></p>";
echo "<p>Queue Jobs: <strong>{$queue_count}</strong></p>";

echo "<h3>✅ Nächste Schritte:</h3>";
echo "<ol>";
echo "<li><strong>Testen Sie den Upload erneut:</strong> <a href='test-direct-upload.php'>Direct Upload Test</a></li>";
echo "<li><strong>Oder verwenden Sie den Admin:</strong> <a href='" . admin_url('admin.php?page=dual-chatbot-settings') . "'>Zur Wissensdatenbank</a></li>";
echo "</ol>";

echo "<p><small>Fertig: " . date('Y-m-d H:i:s') . "</small></p>";
