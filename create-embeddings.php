<?php
/**
 * Create OpenAI Embeddings for chunks
 */

// Increase limits
ini_set('max_execution_time', '600'); // 10 minutes
set_time_limit(600);

// Load WordPress
require_once(__DIR__ . '/../../../wp-load.php');

if (!current_user_can('manage_options')) {
    wp_die('Keine Berechtigung');
}

// Load OpenAI client
require_once(__DIR__ . '/includes/class-dcb-config.php');

header('Content-Type: text/html; charset=utf-8');

echo "<h1>🤖 OpenAI Embeddings erstellen</h1>";
echo "<style>
    body { font-family: Arial, sans-serif; margin: 20px; background: #f5f5f5; }
    .container { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); max-width: 1000px; margin: 0 auto; }
    .success { color: green; font-weight: bold; }
    .error { color: red; font-weight: bold; }
    .info { background: #d1ecf1; border: 1px solid #bee5eb; padding: 15px; border-radius: 4px; margin: 10px 0; }
    .warning { background: #fff3cd; border: 1px solid #ffc107; padding: 15px; border-radius: 4px; margin: 10px 0; }
    .progress { background: #e9ecef; height: 30px; border-radius: 4px; overflow: hidden; margin: 10px 0; }
    .progress-bar { background: #28a745; height: 100%; line-height: 30px; color: white; text-align: center; transition: width 0.3s; }
    table { width: 100%; border-collapse: collapse; margin: 20px 0; }
    th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
    th { background: #f0f0f0; }
</style>";

echo "<div class='container'>";

global $wpdb;

$chunks_table = $wpdb->prefix . 'rag_chunks';

// Get OpenAI API Key
$api_key = get_option('dual_chatbot_openai_api_key', '');

if (empty($api_key)) {
    echo "<div class='error'>";
    echo "<h2>❌ OpenAI API Key fehlt!</h2>";
    echo "<p>Bitte konfigurieren Sie den API Key unter:</p>";
    echo "<p><a href='" . admin_url('admin.php?page=dual-chatbot-settings') . "'>Chatbot → Einstellungen → API & Integration</a></p>";
    echo "</div>";
    echo "</div>";
    exit;
}

// Count chunks
$total_chunks = $wpdb->get_var("SELECT COUNT(*) FROM {$chunks_table}");
$chunks_without_embedding = $wpdb->get_var("SELECT COUNT(*) FROM {$chunks_table} WHERE embedding IS NULL OR embedding = ''");

echo "<h2>📊 Status</h2>";
echo "<table>";
echo "<tr><th>Gesamt Chunks</th><td><strong>{$total_chunks}</strong></td></tr>";
echo "<tr><th>Mit Embeddings</th><td>" . ($total_chunks - $chunks_without_embedding) . "</td></tr>";
echo "<tr><th>Ohne Embeddings</th><td><strong style='color: orange;'>{$chunks_without_embedding}</strong></td></tr>";
echo "</table>";

if ($chunks_without_embedding === 0) {
    echo "<div class='info'>";
    echo "<h3>✅ Alle Chunks haben bereits Embeddings!</h3>";
    echo "<p><a href='" . admin_url('admin.php?page=dual-chatbot-settings') . "'>→ Zur Wissensdatenbank</a></p>";
    echo "</div>";
    echo "</div>";
    exit;
}

// If process button not clicked, show info
if (!isset($_POST['process'])) {
    echo "<div class='warning'>";
    echo "<h3>⚠️ Wichtig:</h3>";
    echo "<ul>";
    echo "<li>Dies wird <strong>{$chunks_without_embedding} API-Aufrufe</strong> an OpenAI machen</li>";
    echo "<li>Kosten: ca. <strong>\$" . number_format($chunks_without_embedding * 0.00002, 4) . "</strong> (bei text-embedding-3-small)</li>";
    echo "<li>Dauer: ca. <strong>" . ceil($chunks_without_embedding / 10) . " Sekunden</strong></li>";
    echo "</ul>";
    echo "</div>";
    
    echo "<form method='POST'>";
    echo "<button type='submit' name='process' style='padding: 15px 30px; background: #28a745; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 16px;'>";
    echo "🚀 Embeddings erstellen ({$chunks_without_embedding} Chunks)";
    echo "</button>";
    echo "</form>";
    
    echo "</div>";
    exit;
}

// Process embeddings
echo "<h2>⚙️ Verarbeite Embeddings...</h2>";

// Get chunks without embeddings (process in batches)
$batch_size = 10;
$processed = 0;
$errors = 0;

echo "<div id='progress-container'>";
echo "<div class='progress'><div class='progress-bar' id='progress-bar' style='width: 0%;'>0%</div></div>";
echo "<p id='status'>Starte...</p>";
echo "</div>";

echo "<script>
function updateProgress(current, total, status) {
    var percent = Math.round((current / total) * 100);
    document.getElementById('progress-bar').style.width = percent + '%';
    document.getElementById('progress-bar').textContent = percent + '%';
    document.getElementById('status').textContent = status;
}
</script>";

// Flush output buffer to show progress
ob_flush();
flush();

$offset = 0;

while ($offset < $chunks_without_embedding) {
    $chunks = $wpdb->get_results($wpdb->prepare(
        "SELECT id, chunk_text FROM {$chunks_table} 
        WHERE embedding IS NULL OR embedding = ''
        LIMIT %d OFFSET %d",
        $batch_size,
        $offset
    ));
    
    if (empty($chunks)) {
        break;
    }
    
    foreach ($chunks as $chunk) {
        // Create embedding
        $embedding_result = create_openai_embedding($chunk->chunk_text, $api_key);
        
        if ($embedding_result && isset($embedding_result['embedding'])) {
            // Store embedding as JSON
            $embedding_json = json_encode($embedding_result['embedding']);
            
            $result = $wpdb->update(
                $chunks_table,
                array('embedding' => $embedding_json),
                array('id' => $chunk->id),
                array('%s'),
                array('%d')
            );
            
            if ($result !== false) {
                $processed++;
            } else {
                $errors++;
            }
        } else {
            $errors++;
        }
        
        // Update progress
        echo "<script>updateProgress({$processed}, {$chunks_without_embedding}, 'Verarbeitet: {$processed}/{$chunks_without_embedding}');</script>";
        ob_flush();
        flush();
        
        // Small delay to avoid rate limits (0.05 seconds instead of 0.1)
        usleep(50000);
    }
    
    $offset += $batch_size;
}

echo "<hr>";
echo "<h2>✅ Fertig!</h2>";
echo "<table>";
echo "<tr><th>Erfolgreich verarbeitet</th><td class='success'>{$processed}</td></tr>";
echo "<tr><th>Fehler</th><td" . ($errors > 0 ? " class='error'" : "") . ">{$errors}</td></tr>";
echo "</table>";

echo "<p><a href='" . admin_url('admin.php?page=dual-chatbot-settings') . "' style='display: inline-block; padding: 15px 30px; background: #0073aa; color: white; text-decoration: none; border-radius: 4px; margin: 10px 5px;'>→ Zur Wissensdatenbank</a></p>";

echo "<div class='info'>";
echo "<h3>🎯 Nächste Schritte:</h3>";
echo "<ol>";
echo "<li>✅ Dokumente hochgeladen</li>";
echo "<li>✅ In Chunks aufgeteilt</li>";
echo "<li>✅ Embeddings erstellt</li>";
echo "<li>🤖 <strong>Jetzt können Sie den Chatbot testen!</strong></li>";
echo "</ol>";
echo "<p>Öffnen Sie Ihre Website und testen Sie den Advisor-Bot mit einer Frage zu den Statuten!</p>";
echo "</div>";

echo "</div>";

/**
 * Helper function to create OpenAI embedding
 */
function create_openai_embedding($text, $api_key) {
    $url = 'https://api.openai.com/v1/embeddings';
    
    $data = array(
        'model' => 'text-embedding-3-small',
        'input' => substr($text, 0, 8000), // Limit to 8000 chars
    );
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'Content-Type: application/json',
        'Authorization: Bearer ' . $api_key,
    ));
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code === 200) {
        $result = json_decode($response, true);
        if (isset($result['data'][0]['embedding'])) {
            return array('embedding' => $result['data'][0]['embedding']);
        }
    }
    
    return false;
}
