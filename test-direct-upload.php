<?php
/**
 * Direct Upload Test
 */

// Load WordPress
require_once(__DIR__ . '/../../../wp-load.php');

header('Content-Type: text/html; charset=utf-8');

echo "<h1>🧪 Upload Direct Test</h1>";
echo "<style>
    body { font-family: Arial, sans-serif; margin: 20px; }
    .success { color: green; font-weight: bold; }
    .error { color: red; font-weight: bold; }
    pre { background: #f4f4f4; padding: 10px; border-radius: 4px; overflow-x: auto; max-height: 400px; overflow-y: auto; }
</style>";

// Check if we have a file upload
if (!empty($_FILES)) {
    echo "<h2>📤 Upload Received</h2>";
    echo "<pre>" . print_r($_FILES, true) . "</pre>";
    
    echo "<h2>📋 POST Data</h2>";
    echo "<pre>" . print_r($_POST, true) . "</pre>";
    
    // Try to process the upload
    global $wpdb;
    
    $bot = sanitize_text_field($_POST['bot'] ?? 'advisor');
    $visibility = sanitize_text_field($_POST['visibility'] ?? 'members');
    
    echo "<h2>⚙️ Processing Upload...</h2>";
    echo "<p>Bot: <strong>{$bot}</strong></p>";
    echo "<p>Visibility: <strong>{$visibility}</strong></p>";
    
    // Get the file
    if (!empty($_FILES['file'])) {
        $files = $_FILES['file'];
        
        // Check if it's an array of files
        if (is_array($files['name'])) {
            $file_count = count($files['name']);
            echo "<p>Anzahl Dateien: <strong>{$file_count}</strong></p>";
            
            for ($i = 0; $i < $file_count; $i++) {
                $file = array(
                    'name' => $files['name'][$i],
                    'type' => $files['type'][$i],
                    'tmp_name' => $files['tmp_name'][$i],
                    'error' => $files['error'][$i],
                    'size' => $files['size'][$i],
                );
                
                echo "<h3>Datei " . ($i + 1) . ": {$file['name']}</h3>";
                
                if ($file['error'] !== UPLOAD_ERR_OK) {
                    echo "<p class='error'>❌ Upload-Fehler Code: {$file['error']}</p>";
                    continue;
                }
                
                // Read file content
                $content = '';
                $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                
                if ($file_ext === 'pdf') {
                    $content = '[PDF - ' . round($file['size'] / 1024, 2) . ' KB]';
                } else {
                    $content = file_get_contents($file['tmp_name']);
                }
                
                echo "<p>Dateigröße: <strong>" . round($file['size'] / 1024, 2) . " KB</strong></p>";
                echo "<p>Content Length: <strong>" . strlen($content) . " chars</strong></p>";
                
                // Insert into database
                $result = $wpdb->insert(
                    $wpdb->prefix . 'chatbot_knowledge',
                    array(
                        'title' => $file['name'],
                        'content' => $content,
                        'bot_type' => $bot,
                        'visibility' => $visibility,
                        'uploaded_at' => current_time('mysql'),
                    ),
                    array('%s', '%s', '%s', '%s', '%s')
                );
                
                if ($result === false) {
                    echo "<p class='error'>❌ DB Insert fehlgeschlagen!</p>";
                    echo "<p>Fehler: " . $wpdb->last_error . "</p>";
                } else {
                    $doc_id = $wpdb->insert_id;
                    echo "<p class='success'>✅ Erfolgreich gespeichert! Doc ID: {$doc_id}</p>";
                    
                    // Add to queue
                    $queue_result = $wpdb->insert(
                        $wpdb->prefix . 'chatbot_queue',
                        array(
                            'job_type' => 'chunk_document',
                            'payload' => wp_json_encode(array('document_id' => $doc_id)),
                            'status' => 'pending',
                            'created_at' => current_time('mysql'),
                        ),
                        array('%s', '%s', '%s', '%s')
                    );
                    
                    if ($queue_result === false) {
                        echo "<p class='error'>⚠️ Queue Insert fehlgeschlagen!</p>";
                        echo "<p>Fehler: " . $wpdb->last_error . "</p>";
                    } else {
                        echo "<p class='success'>✅ In Queue eingereiht!</p>";
                    }
                }
            }
        } else {
            echo "<p class='error'>❌ Einzelne Datei - nicht unterstützt in diesem Test</p>";
        }
    }
    
    echo "<hr>";
    echo "<h2>📊 Aktuelle Dokumente in DB</h2>";
    $docs = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}chatbot_knowledge ORDER BY uploaded_at DESC LIMIT 5");
    if (empty($docs)) {
        echo "<p class='error'>Keine Dokumente gefunden</p>";
    } else {
        echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
        echo "<tr><th>ID</th><th>Titel</th><th>Bot-Typ</th><th>Content Length</th><th>Hochgeladen</th></tr>";
        foreach ($docs as $doc) {
            echo "<tr>";
            echo "<td>{$doc->id}</td>";
            echo "<td>{$doc->title}</td>";
            echo "<td>{$doc->bot_type}</td>";
            echo "<td>" . strlen($doc->content) . " chars</td>";
            echo "<td>{$doc->uploaded_at}</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    
} else {
    // Show upload form
    echo "<h2>📤 Upload Test Formular</h2>";
    echo "<form method='POST' enctype='multipart/form-data'>";
    echo "<p><label>Dateien (PDF, TXT): <input type='file' name='file[]' multiple accept='.pdf,.txt'></label></p>";
    echo "<p><label>Bot-Typ: <select name='bot'><option value='faq'>FAQ</option><option value='advisor' selected>Advisor</option></select></label></p>";
    echo "<p><label>Sichtbarkeit: <select name='visibility'><option value='public'>Öffentlich</option><option value='members' selected>Nur Mitglieder</option></select></label></p>";
    echo "<p><button type='submit'>Upload Testen</button></p>";
    echo "</form>";
    
    echo "<hr>";
    echo "<h2>📊 Aktuelle Dokumente in DB</h2>";
    global $wpdb;
    $docs = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}chatbot_knowledge ORDER BY uploaded_at DESC LIMIT 5");
    if (empty($docs)) {
        echo "<p>Keine Dokumente vorhanden</p>";
    } else {
        echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
        echo "<tr><th>ID</th><th>Titel</th><th>Bot-Typ</th><th>Content Length</th><th>Hochgeladen</th></tr>";
        foreach ($docs as $doc) {
            echo "<tr>";
            echo "<td>{$doc->id}</td>";
            echo "<td>{$doc->title}</td>";
            echo "<td>{$doc->bot_type}</td>";
            echo "<td>" . strlen($doc->content) . " chars</td>";
            echo "<td>{$doc->uploaded_at}</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
}

echo "<p><small>Test: " . date('Y-m-d H:i:s') . "</small></p>";
