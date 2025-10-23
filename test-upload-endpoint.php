<?php
/**
 * Test Upload Endpoint
 */

// Load WordPress
require_once(__DIR__ . '/../../../wp-load.php');

header('Content-Type: text/html; charset=utf-8');

echo "<h1>🧪 Upload Endpoint Test</h1>";
echo "<style>
    body { font-family: Arial, sans-serif; margin: 20px; }
    .success { color: green; font-weight: bold; }
    .error { color: red; font-weight: bold; }
    pre { background: #f4f4f4; padding: 10px; border-radius: 4px; overflow-x: auto; }
</style>";

global $wpdb;

// Check if tables exist
echo "<h2>📊 Schritt 1: Tabellen prüfen</h2>";

$tables = array(
    'chatbot_knowledge' => $wpdb->prefix . 'chatbot_knowledge',
    'rag_chunks' => $wpdb->prefix . 'rag_chunks',
    'chatbot_queue' => $wpdb->prefix . 'chatbot_queue',
);

$all_exist = true;
foreach ($tables as $name => $table) {
    $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table));
    if ($exists) {
        echo "<p class='success'>✅ {$name}: {$table}</p>";
    } else {
        echo "<p class='error'>❌ {$name}: {$table} FEHLT!</p>";
        $all_exist = false;
    }
}

if (!$all_exist) {
    echo "<p class='error'>⚠️ <strong>Tabellen fehlen! Bitte führen Sie zuerst aus:</strong></p>";
    echo "<p><a href='fix-rag-chunks-table.php'>fix-rag-chunks-table.php</a></p>";
    exit;
}

// Check REST API endpoint
echo "<h2>🔌 Schritt 2: REST API Endpoint prüfen</h2>";

$rest_url = rest_url('dual-chatbot/v1/upload');
echo "<p>Endpoint URL: <code>{$rest_url}</code></p>";

// Check if class exists
if (class_exists('DCB_RAG_Rest_API')) {
    echo "<p class='success'>✅ DCB_RAG_Rest_API Klasse existiert</p>";
    
    // Check if routes are registered
    $routes = rest_get_server()->get_routes();
    if (isset($routes['dual-chatbot/v1'])) {
        echo "<p class='success'>✅ Namespace 'dual-chatbot/v1' registriert</p>";
        
        if (isset($routes['dual-chatbot/v1/upload'])) {
            echo "<p class='success'>✅ Route '/upload' registriert</p>";
        } else {
            echo "<p class='error'>❌ Route '/upload' NICHT registriert!</p>";
        }
    } else {
        echo "<p class='error'>❌ Namespace 'dual-chatbot/v1' NICHT registriert!</p>";
    }
} else {
    echo "<p class='error'>❌ DCB_RAG_Rest_API Klasse existiert NICHT!</p>";
}

// Check if we can access the current user
echo "<h2>👤 Schritt 3: Berechtigungen prüfen</h2>";

if (is_user_logged_in()) {
    $user = wp_get_current_user();
    echo "<p class='success'>✅ Eingeloggt als: {$user->user_login}</p>";
    
    if (current_user_can('manage_options')) {
        echo "<p class='success'>✅ Hat 'manage_options' Berechtigung</p>";
    } else {
        echo "<p class='error'>❌ KEINE 'manage_options' Berechtigung!</p>";
    }
} else {
    echo "<p class='error'>❌ NICHT eingeloggt!</p>";
}

// Check if we have documents in the database
echo "<h2>📚 Schritt 4: Dokumente in Datenbank</h2>";

$doc_count = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}chatbot_knowledge");
$queue_count = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}chatbot_queue");

echo "<p>Dokumente: <strong>{$doc_count}</strong></p>";
echo "<p>Queue Jobs: <strong>{$queue_count}</strong></p>";

if ($doc_count > 0) {
    $docs = $wpdb->get_results("SELECT id, title, bot_type, visibility, uploaded_at FROM {$wpdb->prefix}chatbot_knowledge LIMIT 5");
    echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
    echo "<tr><th>ID</th><th>Titel</th><th>Bot-Typ</th><th>Sichtbarkeit</th><th>Hochgeladen</th></tr>";
    foreach ($docs as $doc) {
        echo "<tr>";
        echo "<td>{$doc->id}</td>";
        echo "<td>{$doc->title}</td>";
        echo "<td>{$doc->bot_type}</td>";
        echo "<td>{$doc->visibility}</td>";
        echo "<td>{$doc->uploaded_at}</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// Test upload permissions
echo "<h2>🔐 Schritt 5: Upload-Test (Simulation)</h2>";

// Simulate a REST request
$request = new WP_REST_Request('POST', '/dual-chatbot/v1/upload');
$request->set_param('bot', 'advisor');
$request->set_param('visibility', 'members');

// Check permission
if (class_exists('DCB_RAG_Rest_API')) {
    $api = DCB_RAG_Rest_API::get_instance();
    $can_upload = $api->check_upload_permission($request);
    
    if ($can_upload === true) {
        echo "<p class='success'>✅ Berechtigung zum Upload: JA</p>";
    } else {
        echo "<p class='error'>❌ Berechtigung zum Upload: NEIN</p>";
        if (is_wp_error($can_upload)) {
            echo "<p>Fehler: " . $can_upload->get_error_message() . "</p>";
        }
    }
} else {
    echo "<p class='error'>❌ Kann Berechtigung nicht prüfen - Klasse fehlt</p>";
}

echo "<hr>";
echo "<h2>🎯 Zusammenfassung</h2>";

if ($all_exist && class_exists('DCB_RAG_Rest_API') && is_user_logged_in() && current_user_can('manage_options')) {
    echo "<p class='success'><strong>✅ System ist bereit für Uploads!</strong></p>";
    echo "<p>Sie können jetzt versuchen, Dokumente hochzuladen.</p>";
    echo "<p><a href='" . admin_url('admin.php?page=dual-chatbot-settings') . "'>→ Zur Wissensdatenbank</a></p>";
} else {
    echo "<p class='error'><strong>❌ Es gibt noch Probleme:</strong></p>";
    echo "<ul>";
    if (!$all_exist) echo "<li>Tabellen fehlen</li>";
    if (!class_exists('DCB_RAG_Rest_API')) echo "<li>API-Klasse fehlt</li>";
    if (!is_user_logged_in()) echo "<li>Nicht eingeloggt</li>";
    if (!current_user_can('manage_options')) echo "<li>Keine Berechtigung</li>";
    echo "</ul>";
}

echo "<p><small>Test durchgeführt: " . date('Y-m-d H:i:s') . "</small></p>";
