<?php
/**
 * Suche nach PDF-Dateien in WordPress-Uploads
 */

require_once __DIR__ . '/../../../wp-load.php';

echo "<h1>🔍 Suche nach PDF-Dateien</h1>";
echo "<pre>";

$upload_dir = wp_upload_dir();
$base_dir = $upload_dir['basedir'];

echo "WordPress Upload-Verzeichnis: {$base_dir}\n\n";

// Funktion zum rekursiven Durchsuchen
function find_pdfs($dir, $depth = 0) {
    if ($depth > 5) return []; // Max 5 Ebenen
    
    $pdfs = [];
    
    if (!is_dir($dir)) {
        return $pdfs;
    }
    
    $items = @scandir($dir);
    if (!$items) return $pdfs;
    
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        
        $path = $dir . '/' . $item;
        
        if (is_file($path) && strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf') {
            $pdfs[] = $path;
        } elseif (is_dir($path)) {
            $pdfs = array_merge($pdfs, find_pdfs($path, $depth + 1));
        }
    }
    
    return $pdfs;
}

echo "Durchsuche Upload-Verzeichnis...\n\n";

$pdfs = find_pdfs($base_dir);

if (empty($pdfs)) {
    echo "❌ Keine PDF-Dateien gefunden!\n\n";
    echo "📁 Mögliche Verzeichnisse:\n";
    
    $possible_dirs = [
        $base_dir,
        $base_dir . '/dual-chatbot',
        $base_dir . '/dual-chatbot/advisor',
        $base_dir . '/chatbot',
        $base_dir . '/pdfs'
    ];
    
    foreach ($possible_dirs as $dir) {
        if (is_dir($dir)) {
            echo "✅ {$dir}\n";
            $files = @scandir($dir);
            if ($files) {
                foreach ($files as $file) {
                    if ($file !== '.' && $file !== '..') {
                        echo "   - {$file}\n";
                    }
                }
            }
        } else {
            echo "❌ {$dir} (existiert nicht)\n";
        }
    }
    
} else {
    echo "✅ " . count($pdfs) . " PDF-Datei(en) gefunden:\n\n";
    
    foreach ($pdfs as $pdf) {
        $filename = basename($pdf);
        $size = filesize($pdf);
        $size_kb = round($size / 1024, 2);
        
        echo "📄 {$filename}\n";
        echo "   Pfad: {$pdf}\n";
        echo "   Größe: {$size_kb} KB\n";
        
        // Prüfe ob wir den Text extrahieren können
        if (file_exists(__DIR__ . '/vendor/autoload.php')) {
            require_once __DIR__ . '/vendor/autoload.php';
            
            try {
                $parser = new \Smalot\PdfParser\Parser();
                $pdf_obj = $parser->parseFile($pdf);
                $text = $pdf_obj->getText();
                $text = preg_replace('/\s+/', ' ', $text);
                $text = trim($text);
                
                if (!empty($text)) {
                    echo "   ✅ Text extrahierbar: " . strlen($text) . " Zeichen\n";
                    echo "   📝 Vorschau: " . substr($text, 0, 100) . "...\n";
                } else {
                    echo "   ❌ Kein Text extrahiert!\n";
                }
            } catch (Exception $e) {
                echo "   ❌ Fehler: " . $e->getMessage() . "\n";
            }
        }
        
        echo "\n";
    }
    
    // SQL-Statement zum Kopieren generieren
    if (count($pdfs) > 0) {
        echo str_repeat('=', 80) . "\n";
        echo "📋 PHP-Array für Upload-Skript:\n\n";
        echo "\$pdf_files = [\n";
        foreach ($pdfs as $pdf) {
            echo "    '{$pdf}',\n";
        }
        echo "];\n\n";
    }
}

echo "</pre>";
