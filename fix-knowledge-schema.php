<?php
/**
 * Fix chatbot_knowledge Tabelle - Korrektes Schema
 */

require_once __DIR__ . '/../../../wp-load.php';

global $wpdb;

$table_name = $wpdb->prefix . 'chatbot_knowledge';

echo "<h1>🔧 Fix chatbot_knowledge Tabelle</h1>";
echo "<pre>";

// 1. Aktuelle Struktur prüfen
echo "1️⃣  Prüfe aktuelle Tabellenstruktur...\n";
$columns = $wpdb->get_results("SHOW COLUMNS FROM {$table_name}");

echo "Aktuelle Spalten:\n";
foreach ($columns as $col) {
    echo "  - {$col->Field} ({$col->Type})\n";
}

// 2. Fehlende Spalten hinzufügen
echo "\n2️⃣  Füge fehlende Spalten hinzu...\n";

$column_exists = false;
foreach ($columns as $col) {
    if ($col->Field === 'filename') {
        $column_exists = true;
        break;
    }
}

if (!$column_exists) {
    echo "Füge 'filename' Spalte hinzu...\n";
    $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN filename VARCHAR(255) NULL AFTER title");
    echo "✅ Spalte 'filename' hinzugefügt\n";
} else {
    echo "✅ Spalte 'filename' existiert bereits\n";
}

// 3. Weitere benötigte Spalten prüfen
$required_columns = [
    'file_size' => 'INT NULL',
    'created_at' => 'DATETIME NULL'
];

foreach ($required_columns as $col_name => $col_def) {
    $exists = false;
    foreach ($columns as $col) {
        if ($col->Field === $col_name) {
            $exists = true;
            break;
        }
    }
    
    if (!$exists) {
        echo "Füge '{$col_name}' Spalte hinzu...\n";
        $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN {$col_name} {$col_def}");
        echo "✅ Spalte '{$col_name}' hinzugefügt\n";
    } else {
        echo "✅ Spalte '{$col_name}' existiert bereits\n";
    }
}

// 4. Neue Struktur anzeigen
echo "\n3️⃣  Neue Tabellenstruktur:\n";
$columns = $wpdb->get_results("SHOW COLUMNS FROM {$table_name}");

foreach ($columns as $col) {
    echo "  ✅ {$col->Field} ({$col->Type})\n";
}

echo "\n🎉 FERTIG! Tabelle aktualisiert.\n";
echo "\n🔄 Nächster Schritt: Führen Sie complete-reupload.php erneut aus!\n";
echo "   http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/complete-reupload.php\n";

echo "</pre>";
