<?php
/**
 * Upload PDFs with proper text extraction
 */

// Load WordPress
require_once(__DIR__ . '/../../../wp-load.php');

if (!current_user_can('manage_options')) {
    wp_die('Keine Berechtigung');
}

// Load Composer autoloader for PDF library
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

header('Content-Type: text/html; charset=utf-8');

echo "<h1>📤 PDFs hochladen (mit Text-Extraktion)</h1>";
echo "<style>
    body { font-family: Arial, sans-serif; margin: 20px; background: #f5f5f5; }
    .container { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); max-width: 800px; margin: 0 auto; }
    .success { color: green; font-weight: bold; }
    .error { color: red; font-weight: bold; }
    .info { background: #d1ecf1; border: 1px solid #bee5eb; padding: 15px; border-radius: 4px; margin: 10px 0; }
    form { margin: 20px 0; }
    input[type=file] { padding: 10px; border: 2px dashed #ccc; border-radius: 4px; width: 100%; margin: 10px 0; }
    button { padding: 15px 30px; background: #28a745; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 16px; }
    button:hover { background: #218838; }
</style>";

echo "<div class='container'>";

global $wpdb;

$docs_table = $wpdb->prefix . 'chatbot_knowledge';

// Function to extract text from PDF
function extract_pdf_text($file_path) {
    $text = '';
    
    // Try using Smalot\PdfParser if available
    if (class_exists('Smalot\PdfParser\Parser')) {
        try {
            $parser = new \Smalot\PdfParser\Parser();
            $pdf = $parser->parseFile($file_path);
            $text = $pdf->getText();
            
            if (!empty($text)) {
                return trim($text);
            }
        } catch (Exception $e) {
            // Fallback to other methods
        }
    }
    
    // Fallback: Try pdftotext command line tool
    if (function_exists('shell_exec')) {
        $output = shell_exec('pdftotext -layout ' . escapeshellarg($file_path) . ' -');
        if (!empty($output)) {
            return trim($output);
        }
    }
    
    // Last resort: Return file size info
    $size_kb = round(filesize($file_path) / 1024, 2);
    return "PDF-Datei ({$size_kb} KB) - Text konnte nicht extrahiert werden. Bitte verwenden Sie ein PDF mit kopierbarem Text.";
}

// Handle upload
if (!empty($_FILES['pdfs'])) {
    echo "<h2>📥 Verarbeite Upload...</h2>";
    
    $files = $_FILES['pdfs'];
    $bot_type = sanitize_text_field($_POST['bot_type'] ?? 'advisor');
    $visibility = sanitize_text_field($_POST['visibility'] ?? 'members');
    
    $uploaded_count = 0;
    $errors = array();
    
    // Handle multiple files
    $file_count = is_array($files['name']) ? count($files['name']) : 1;
    
    for ($i = 0; $i < $file_count; $i++) {
        $file = array(
            'name' => is_array($files['name']) ? $files['name'][$i] : $files['name'],
            'type' => is_array($files['type']) ? $files['type'][$i] : $files['type'],
            'tmp_name' => is_array($files['tmp_name']) ? $files['tmp_name'][$i] : $files['tmp_name'],
            'error' => is_array($files['error']) ? $files['error'][$i] : $files['error'],
            'size' => is_array($files['size']) ? $files['size'][$i] : $files['size'],
        );
        
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = $file['name'] . ": Upload-Fehler";
            continue;
        }
        
        // Check file type
        $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($file_ext !== 'pdf') {
            $errors[] = $file['name'] . ": Nur PDF-Dateien erlaubt";
            continue;
        }
        
        echo "<div class='info'>";
        echo "<h3>📄 {$file['name']}</h3>";
        echo "<p>Größe: " . round($file['size'] / 1024, 2) . " KB</p>";
        
        // Extract text from PDF
        echo "<p>Extrahiere Text...</p>";
        $text = extract_pdf_text($file['tmp_name']);
        
        if (empty($text) || strlen($text) < 50) {
            echo "<p class='error'>❌ Fehler: Kein Text extrahiert (Länge: " . strlen($text) . " chars)</p>";
            echo "<p>Mögliche Ursachen: Gescanntes PDF ohne OCR, geschütztes PDF, oder Bild-PDF</p>";
            $errors[] = $file['name'] . ": Text-Extraktion fehlgeschlagen";
            echo "</div>";
            continue;
        }
        
        echo "<p class='success'>✅ Text extrahiert: " . number_format(strlen($text)) . " Zeichen</p>";
        echo "<p><strong>Vorschau:</strong> " . esc_html(substr($text, 0, 200)) . "...</p>";
        
        // Insert into database
        $result = $wpdb->insert(
            $docs_table,
            array(
                'title' => sanitize_file_name($file['name']),
                'content' => $text,
                'bot_type' => $bot_type,
                'visibility' => $visibility,
                'uploaded_at' => current_time('mysql'),
            ),
            array('%s', '%s', '%s', '%s', '%s')
        );
        
        if ($result === false) {
            echo "<p class='error'>❌ DB Insert fehlgeschlagen: " . $wpdb->last_error . "</p>";
            $errors[] = $file['name'] . ": Datenbank-Fehler";
        } else {
            $doc_id = $wpdb->insert_id;
            echo "<p class='success'>✅ Gespeichert mit ID: {$doc_id}</p>";
            $uploaded_count++;
        }
        
        echo "</div>";
    }
    
    echo "<hr>";
    echo "<h3>📊 Zusammenfassung</h3>";
    echo "<p><strong>Erfolgreich hochgeladen:</strong> {$uploaded_count}</p>";
    
    if (!empty($errors)) {
        echo "<p class='error'><strong>Fehler:</strong></p>";
        echo "<ul>";
        foreach ($errors as $error) {
            echo "<li class='error'>{$error}</li>";
        }
        echo "</ul>";
    }
    
    if ($uploaded_count > 0) {
        echo "<div class='info'>";
        echo "<h3>🎯 Nächste Schritte:</h3>";
        echo "<ol>";
        echo "<li>✅ Dokumente wurden hochgeladen mit extrahiertem Text</li>";
        echo "<li>➡️ Jetzt in Chunks aufteilen: <a href='simple-chunk.php'>→ Chunks erstellen</a></li>";
        echo "</ol>";
        echo "</div>";
    }
    
} else {
    // Show upload form
    echo "<div class='info'>";
    echo "<h3>ℹ️ Wichtig:</h3>";
    echo "<ul>";
    echo "<li>Nur <strong>PDF-Dateien mit kopierbarem Text</strong></li>";
    echo "<li>Keine gescannten Bilder ohne OCR</li>";
    echo "<li>Maximale Dateigröße: 10 MB</li>";
    echo "</ul>";
    echo "</div>";
    
    echo "<form method='POST' enctype='multipart/form-data'>";
    echo "<h3>📁 Dateien auswählen</h3>";
    echo "<input type='file' name='pdfs[]' multiple accept='.pdf' required>";
    
    echo "<h3>⚙️ Einstellungen</h3>";
    echo "<p><label><strong>Bot-Typ:</strong><br>";
    echo "<select name='bot_type' style='padding: 8px; width: 100%;'>";
    echo "<option value='advisor' selected>Advisor (Mitglieder-Bot)</option>";
    echo "<option value='faq'>FAQ (Öffentlicher Bot)</option>";
    echo "</select>";
    echo "</label></p>";
    
    echo "<p><label><strong>Sichtbarkeit:</strong><br>";
    echo "<select name='visibility' style='padding: 8px; width: 100%;'>";
    echo "<option value='members' selected>Nur Mitglieder</option>";
    echo "<option value='public'>Öffentlich</option>";
    echo "</select>";
    echo "</label></p>";
    
    echo "<button type='submit'>📤 Hochladen & Text extrahieren</button>";
    echo "</form>";
    
    // Show existing documents
    $doc_count = $wpdb->get_var("SELECT COUNT(*) FROM {$docs_table}");
    if ($doc_count > 0) {
        echo "<hr>";
        echo "<h3>📚 Vorhandene Dokumente: {$doc_count}</h3>";
        echo "<p><a href='" . admin_url('admin.php?page=dual-chatbot-settings') . "'>→ Zur Wissensdatenbank</a></p>";
    }
}

echo "</div>";
echo "<p><small>Script: " . date('Y-m-d H:i:s') . "</small></p>";
