<?php
/**
 * Kompletter Neu-Upload aller PDFs mit Chunking und Embeddings
 */

// WordPress laden
require_once __DIR__ . '/../../../wp-load.php';

set_time_limit(600);
ini_set('memory_limit', '512M');

global $wpdb;

// OpenAI API Key
$api_key = get_option('dual_chatbot_openai_api_key');
if (!$api_key) {
    die("❌ Kein OpenAI API Key konfiguriert!");
}

echo "<h1>🚀 Kompletter Neu-Upload der PDFs</h1>";
echo "<pre>";

// PDF-Verzeichnis (im Plugin-Verzeichnis)
$pdf_dir = __DIR__ . '/advisor/';

echo "Suche PDFs in: {$pdf_dir}\n";

// Alle PDF-Dateien im Verzeichnis finden
$pdf_files = [];
if (is_dir($pdf_dir)) {
    $files = scandir($pdf_dir);
    foreach ($files as $file) {
        if (pathinfo($file, PATHINFO_EXTENSION) === 'pdf') {
            $pdf_files[] = $file;
        }
    }
}

if (empty($pdf_files)) {
    die("❌ Keine PDF-Dateien gefunden in: {$pdf_dir}\n");
}

echo "✅ " . count($pdf_files) . " PDF-Datei(en) gefunden: " . implode(', ', $pdf_files) . "\n\n";

$total_docs = 0;
$total_chunks = 0;
$total_embeddings = 0;

foreach ($pdf_files as $filename) {
    $filepath = $pdf_dir . $filename;
    
    if (!file_exists($filepath)) {
        echo "⚠️  Datei nicht gefunden: {$filename}\n";
        continue;
    }
    
    echo "\n" . str_repeat('=', 80) . "\n";
    echo "📄 Verarbeite: {$filename}\n";
    echo str_repeat('=', 80) . "\n";
    
    // 1. PDF-Text extrahieren
    echo "1️⃣  Extrahiere Text aus PDF...\n";
    
    require_once __DIR__ . '/vendor/autoload.php';
    
    try {
        $parser = new \Smalot\PdfParser\Parser();
        $pdf = $parser->parseFile($filepath);
        $text = $pdf->getText();
        
        // Text bereinigen
        $text = preg_replace('/\s+/', ' ', $text);
        $text = trim($text);
        
        if (empty($text)) {
            echo "❌ Kein Text extrahiert!\n";
            continue;
        }
        
        echo "✅ Text extrahiert: " . strlen($text) . " Zeichen\n";
        echo "📝 Vorschau (erste 200 Zeichen): " . substr($text, 0, 200) . "...\n";
        
    } catch (Exception $e) {
        echo "❌ Fehler beim Extrahieren: " . $e->getMessage() . "\n";
        continue;
    }
    
    // 2. Dokument in Datenbank speichern
    echo "\n2️⃣  Speichere Dokument in Datenbank...\n";
    
    $title = str_replace(['.pdf', '-'], [' ', ' '], pathinfo($filename, PATHINFO_FILENAME));
    
    $wpdb->insert(
        $wpdb->prefix . 'chatbot_knowledge',
        [
            'bot_type' => 'advisor',
            'title' => $title,
            'filename' => $filename,
            'content' => $text,  // 'content' statt 'extracted_text'
            'visibility' => 'private',
            'uploaded_at' => current_time('mysql'),
            'file_size' => filesize($filepath),
            'created_at' => current_time('mysql')
        ],
        ['%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s']
    );
    
    $doc_id = $wpdb->insert_id;
    
    if (!$doc_id) {
        echo "❌ Fehler beim Speichern des Dokuments: " . $wpdb->last_error . "\n";
        continue;
    }
    
    echo "✅ Dokument gespeichert mit ID: {$doc_id}\n";
    $total_docs++;
    
    // 3. Text in Chunks aufteilen
    echo "\n3️⃣  Teile Text in Chunks auf...\n";
    
    $chunk_size = 1000;
    $overlap = 200;
    $chunks = [];
    
    $text_length = mb_strlen($text);
    $position = 0;
    
    while ($position < $text_length) {
        $chunk = mb_substr($text, $position, $chunk_size);
        
        if (!empty($chunk)) {
            $chunks[] = $chunk;
        }
        
        $position += ($chunk_size - $overlap);
    }
    
    echo "✅ Text aufgeteilt in " . count($chunks) . " Chunks\n";
    
    // 4. Chunks in Datenbank speichern
    echo "\n4️⃣  Speichere Chunks in Datenbank...\n";
    
    $chunk_ids = [];
    foreach ($chunks as $index => $chunk_text) {
        $wpdb->insert(
            $wpdb->prefix . 'rag_chunks',
            [
                'doc_id' => $doc_id,
                'bot_type' => 'advisor',
                'chunk_index' => $index,
                'chunk_text' => $chunk_text,
                'created_at' => current_time('mysql')
            ],
            ['%d', '%s', '%d', '%s', '%s']
        );
        
        $chunk_ids[] = $wpdb->insert_id;
    }
    
    echo "✅ " . count($chunk_ids) . " Chunks gespeichert\n";
    $total_chunks += count($chunk_ids);
    
    // 5. Embeddings erstellen
    echo "\n5️⃣  Erstelle Embeddings via OpenAI API...\n";
    
    $batch_size = 20;
    $batches = array_chunk($chunks, $batch_size);
    $embeddings_created = 0;
    
    foreach ($batches as $batch_num => $batch) {
        echo "   Batch " . ($batch_num + 1) . "/" . count($batches) . " (" . count($batch) . " Chunks)... ";
        
        $response = wp_remote_post('https://api.openai.com/v1/embeddings', [
            'timeout' => 60,
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type' => 'application/json',
            ],
            'body' => json_encode([
                'input' => $batch,
                'model' => 'text-embedding-3-small'
            ])
        ]);
        
        if (is_wp_error($response)) {
            echo "❌ Fehler: " . $response->get_error_message() . "\n";
            continue;
        }
        
        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        if (!isset($body['data'])) {
            echo "❌ Fehler: " . ($body['error']['message'] ?? 'Unbekannter Fehler') . "\n";
            continue;
        }
        
        // Embeddings in DB speichern
        foreach ($body['data'] as $item) {
            $index = $item['index'];
            $embedding = $item['embedding'];
            $chunk_id = $chunk_ids[$batch_num * $batch_size + $index];
            
            $wpdb->update(
                $wpdb->prefix . 'rag_chunks',
                ['embedding' => json_encode($embedding)],
                ['id' => $chunk_id],
                ['%s'],
                ['%d']
            );
            
            $embeddings_created++;
        }
        
        echo "✅ {$embeddings_created} Embeddings erstellt\n";
        
        usleep(100000); // 0.1s Pause
    }
    
    $total_embeddings += $embeddings_created;
    
    echo "\n✅ Dokument '{$title}' vollständig verarbeitet!\n";
}

echo "\n" . str_repeat('=', 80) . "\n";
echo "🎉 FERTIG!\n";
echo str_repeat('=', 80) . "\n";
echo "📊 Zusammenfassung:\n";
echo "   - Dokumente: {$total_docs}\n";
echo "   - Chunks: {$total_chunks}\n";
echo "   - Embeddings: {$total_embeddings}\n";
echo "\n";

if ($total_embeddings > 0) {
    echo "✅ RAG-System ist bereit!\n";
    echo "\n🔍 Nächster Schritt:\n";
    echo "   Öffnen Sie: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/test-rag-search.php\n";
} else {
    echo "❌ Fehler: Keine Embeddings erstellt!\n";
}

echo "</pre>";
