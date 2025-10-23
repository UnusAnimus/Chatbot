<?php
/**
 * Simple Chunking Script - Process documents directly without queue worker
 */

// Increase memory limit and set time limit
ini_set('memory_limit', '512M');
set_time_limit(120);

// Load WordPress
require_once(__DIR__ . '/../../../wp-load.php');

if (!current_user_can('manage_options')) {
    wp_die('Keine Berechtigung');
}

header('Content-Type: text/html; charset=utf-8');

echo "<h1>✂️ Dokumente in Chunks aufteilen</h1>";
echo "<style>
    body { font-family: Arial, sans-serif; margin: 20px; background: #f5f5f5; }
    .container { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
    .success { color: green; font-weight: bold; }
    .error { color: red; font-weight: bold; }
    .info { background: #d1ecf1; border: 1px solid #bee5eb; padding: 15px; border-radius: 4px; margin: 10px 0; }
    pre { background: #f4f4f4; padding: 10px; border-radius: 4px; overflow-x: auto; max-height: 300px; overflow-y: auto; }
</style>";

echo "<div class='container'>";

global $wpdb;

$docs_table = $wpdb->prefix . 'chatbot_knowledge';
$chunks_table = $wpdb->prefix . 'rag_chunks';

// Get document ID from URL parameter
$doc_id = isset($_GET['doc_id']) ? absint($_GET['doc_id']) : 0;

if ($doc_id > 0) {
    // Process single document
    $docs = $wpdb->get_results($wpdb->prepare(
        "SELECT id, title, bot_type, uploaded_at FROM {$docs_table} WHERE id = %d",
        $doc_id
    ));
} else {
    // Get all document IDs only (not full content)
    $docs = $wpdb->get_results("SELECT id, title, bot_type, uploaded_at FROM {$docs_table} ORDER BY uploaded_at DESC");
}

if (empty($docs)) {
    echo "<p class='error'>❌ Keine Dokumente gefunden!</p>";
    echo "</div>";
    exit;
}

// If no specific doc_id, show list with links
if ($doc_id === 0) {
    echo "<h2>📚 Dokumente: " . count($docs) . "</h2>";
    echo "<p>Klicken Sie auf ein Dokument, um es in Chunks aufzuteilen:</p>";
    echo "<table border='1' cellpadding='10' style='width: 100%; border-collapse: collapse;'>";
    echo "<tr style='background: #f0f0f0;'><th>Doc ID</th><th>Titel</th><th>Chunks</th><th>Aktion</th></tr>";
    
    foreach ($docs as $doc) {
        $existing_chunks = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$chunks_table} WHERE document_id = %d",
            $doc->id
        ));
        
        echo "<tr>";
        echo "<td><strong>#{$doc->id}</strong></td>";
        echo "<td>" . esc_html($doc->title) . "</td>";
        echo "<td>" . ($existing_chunks > 0 ? "✅ {$existing_chunks}" : "❌ 0") . "</td>";
        
        if ($existing_chunks > 0) {
            echo "<td><span style='color: gray;'>Bereits verarbeitet</span></td>";
        } else {
            echo "<td><a href='?doc_id={$doc->id}' style='padding: 8px 16px; background: #28a745; color: white; text-decoration: none; border-radius: 4px;'>▶️ Jetzt verarbeiten</a></td>";
        }
        echo "</tr>";
    }
    
    echo "</table>";
    echo "</div>";
    exit;
}

echo "<h2>📄 Verarbeite Dokument #{$doc_id}</h2>";

// Function to split text into chunks
function split_into_chunks($text, $chunk_size = 1000, $overlap = 200) {
    $chunks = array();
    $text = trim($text);
    
    if (empty($text) || strlen($text) < 10) {
        return $chunks;
    }
    
    $length = strlen($text);
    $start = 0;
    $index = 0;
    $max_chunks = 100; // Safety limit to prevent infinite loops
    
    while ($start < $length && $index < $max_chunks) {
        $end = min($start + $chunk_size, $length);
        
        // Try to end at sentence boundary
        if ($end < $length) {
            $last_period = strrpos(substr($text, $start, $chunk_size), '.');
            $last_newline = strrpos(substr($text, $start, $chunk_size), "\n");
            
            $boundary = max($last_period, $last_newline);
            if ($boundary !== false && $boundary > $chunk_size * 0.5) {
                $end = $start + $boundary + 1;
            }
        }
        
        $chunk_text = trim(substr($text, $start, $end - $start));
        
        if (!empty($chunk_text) && strlen($chunk_text) > 10) {
            $chunks[] = array(
                'text' => $chunk_text,
                'index' => $index++
            );
        }
        
        $start = $end - $overlap;
        if ($start >= $length) break;
        
        // Safety check: if we're not making progress, break
        if ($end - $start <= 0) {
            $start = $end;
        }
        
        // Free memory periodically
        if ($index % 10 === 0) {
            gc_collect_cycles();
        }
    }
    
    return $chunks;
}

echo "<table border='1' cellpadding='10' style='width: 100%; border-collapse: collapse; margin: 20px 0;'>";
echo "<tr style='background: #f0f0f0;'><th>Doc ID</th><th>Titel</th><th>Content Length</th><th>Aktion</th><th>Ergebnis</th></tr>";

$total_chunks = 0;

foreach ($docs as $doc) {
    // Load full content only for this specific document
    $full_doc = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$docs_table} WHERE id = %d",
        $doc->id
    ));
    
    echo "<tr>";
    echo "<td><strong>#{$full_doc->id}</strong></td>";
    echo "<td>" . esc_html($full_doc->title) . "</td>";
    echo "<td>" . number_format(strlen($full_doc->content)) . " chars</td>";
    
    // Check if already has chunks
    $existing_chunks = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$chunks_table} WHERE document_id = %d",
        $full_doc->id
    ));
    
    if ($existing_chunks > 0) {
        echo "<td>⏭️ Übersprungen</td>";
        echo "<td class='info'>Bereits {$existing_chunks} Chunks vorhanden</td>";
    } else {
        echo "<p>Größe: " . number_format(strlen($full_doc->content)) . " chars</p>";
        
        // Limit content size for processing
        $content = $full_doc->content;
        if (strlen($content) > 50000) {
            echo "<p class='warning'>⚠️ Content sehr groß (" . number_format(strlen($content)) . " chars), wird gekürzt auf 50.000 Zeichen</p>";
            $content = substr($content, 0, 50000);
        }
        
        // Split into chunks
        echo "<p>Teile in Chunks auf...</p>";
        $chunks = split_into_chunks($content, 1000, 200);
        
        echo "<p>Chunks erstellt: " . count($chunks) . "</p>";
        
        if (empty($chunks)) {
            echo "<td>❌ Fehler</td>";
            echo "<td class='error'>Kein Text zum Aufteilen (Content zu kurz)</td>";
        } else {
            // Insert chunks into database
            $inserted = 0;
            $errors = array();
            
            foreach ($chunks as $chunk) {
                $result = $wpdb->insert(
                    $chunks_table,
                    array(
                        'document_id' => $full_doc->id,
                        'chunk_text' => $chunk['text'],
                        'chunk_index' => $chunk['index'],
                        'bot_type' => $full_doc->bot_type,
                        'created_at' => current_time('mysql'),
                    ),
                    array('%d', '%s', '%d', '%s', '%s')
                );
                
                if ($result) {
                    $inserted++;
                } else {
                    $errors[] = $wpdb->last_error;
                }
            }
            
            if ($inserted > 0) {
                echo "<td class='success'>✅ Erfolgreich</td>";
                echo "<td class='success'>{$inserted} Chunks erstellt</td>";
                $total_chunks += $inserted;
            } else {
                echo "<td class='error'>❌ Fehler</td>";
                echo "<td class='error'>DB Error: " . implode(', ', array_unique($errors)) . "</td>";
            }
        }
    }
    
    // Free memory
    unset($full_doc);
    unset($chunks);
    
    echo "</tr>";
}

echo "</table>";

echo "<div class='info'>";
echo "<h3>📊 Zusammenfassung</h3>";
echo "<p><strong>Neu erstellte Chunks:</strong> {$total_chunks}</p>";

$total_chunks_db = $wpdb->get_var("SELECT COUNT(*) FROM {$chunks_table}");
echo "<p><strong>Chunks gesamt in DB:</strong> {$total_chunks_db}</p>";

echo "</div>";

echo "<p><a href='simple-chunk.php' style='padding: 15px 30px; background: #007bff; color: white; text-decoration: none; border-radius: 4px; display: inline-block; margin: 10px 5px;'>← Zurück zur Liste</a></p>";
echo "<p><a href='" . admin_url('admin.php?page=dual-chatbot-settings') . "' style='padding: 15px 30px; background: #0073aa; color: white; text-decoration: none; border-radius: 4px; display: inline-block; margin: 10px 5px;'>→ Zur Wissensdatenbank</a></p>";

echo "</div>";
