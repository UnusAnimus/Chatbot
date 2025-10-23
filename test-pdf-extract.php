<?php
/**
 * Test PDF extraction with debug output.
 * 
 * Usage: Open in browser: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/test-pdf-extract.php
 */

// Load WordPress
require_once dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) . '/wp-load.php';

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( 'Keine Berechtigung' );
}

echo "<h1>🔍 PDF-Extraktor Test</h1>";
echo "<hr>";

// Load SimplePDFExtractor
require_once plugin_dir_path( __FILE__ ) . 'includes/core/Extract/ExtractorInterface.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/core/Extract/SimplePDFExtractor.php';

$extractor = new \DualChatbot\Extract\SimplePDFExtractor();

echo "<h2>1️⃣ System-Checks</h2>";

// Check for pdftotext
echo "<h3>pdftotext (command-line tool)</h3>";
if ( function_exists( 'shell_exec' ) ) {
	$os = strtoupper( substr( PHP_OS, 0, 3 ) );
	
	if ( 'WIN' === $os ) {
		$result = shell_exec( "where pdftotext 2>nul" );
	} else {
		$result = shell_exec( "which pdftotext 2>/dev/null" );
	}
	
	if ( ! empty( $result ) ) {
		echo "<p>✅ <strong>pdftotext ist installiert!</strong></p>";
		echo "<pre style='background: #f5f5f5; padding: 10px;'>" . esc_html( $result ) . "</pre>";
	} else {
		echo "<p>❌ pdftotext ist NICHT installiert</p>";
		echo "<p><strong>Installation (Windows):</strong></p>";
		echo "<ol>";
		echo "<li>Download <a href='https://www.xpdfreader.com/download.html' target='_blank'>Xpdf tools für Windows</a></li>";
		echo "<li>Entpacke und füge den <code>bin64</code> Ordner zu deinem PATH hinzu</li>";
		echo "<li>Oder: Nutze Chocolatey: <code>choco install xpdf-utils</code></li>";
		echo "</ol>";
	}
} else {
	echo "<p>⚠️ shell_exec() ist deaktiviert</p>";
}

echo "<hr>";

// Check for Smalot PDF Parser
echo "<h3>Smalot PDF Parser (PHP Library)</h3>";
if ( class_exists( '\Smalot\PdfParser\Parser' ) ) {
	echo "<p>✅ Smalot PDF Parser ist installiert</p>";
} else {
	echo "<p>❌ Smalot PDF Parser ist NICHT installiert</p>";
	echo "<p><strong>Installation:</strong> <code>composer require smalot/pdfparser</code></p>";
}

echo "<hr>";

// Test with actual PDF
echo "<h2>2️⃣ PDF-Test mit echten Dokumenten</h2>";

global $wpdb;
$docs_table = $wpdb->prefix . 'dcb_docs';

$pdf_docs = $wpdb->get_results( "
	SELECT * FROM {$docs_table}
	WHERE mime = 'application/pdf' 
	AND status = 'queued'
	ORDER BY created_at DESC
	LIMIT 2
" );

if ( empty( $pdf_docs ) ) {
	echo "<p>ℹ️ Keine PDF-Dokumente zum Testen gefunden</p>";
} else {
	foreach ( $pdf_docs as $doc ) {
		echo "<div style='background: #f9f9f9; border: 2px solid #ddd; padding: 20px; margin-bottom: 20px; border-radius: 4px;'>";
		echo "<h3>📄 " . esc_html( $doc->title ) . "</h3>";
		echo "<p><strong>Datei:</strong> " . esc_html( $doc->source_path ) . "</p>";
		
		if ( ! file_exists( $doc->source_path ) ) {
			echo "<p style='color: red;'>❌ Datei existiert nicht!</p>";
			echo "</div>";
			continue;
		}
		
		$file_size = filesize( $doc->source_path );
		echo "<p><strong>Dateigröße:</strong> " . number_format( $file_size / 1024, 2 ) . " KB</p>";
		
		echo "<h4>🔬 Extraktion testen...</h4>";
		
		try {
			$start_time = microtime( true );
			$extracted = $extractor->extract( $doc->source_path );
			$duration = microtime( true ) - $start_time;
			
			if ( empty( $extracted ) ) {
				echo "<p style='color: red;'>❌ <strong>Keine Daten extrahiert!</strong></p>";
			} else {
				$text = $extracted[0]['text'] ?? '';
				$text_length = strlen( $text );
				$word_count = str_word_count( $text );
				
				echo "<p>✅ <strong>Extraktion erfolgreich!</strong></p>";
				echo "<p><strong>Dauer:</strong> " . number_format( $duration, 3 ) . " Sekunden</p>";
				echo "<p><strong>Text-Länge:</strong> " . number_format( $text_length ) . " Zeichen</p>";
				echo "<p><strong>Wörter:</strong> " . number_format( $word_count ) . "</p>";
				
				if ( $text_length > 0 ) {
					$preview = substr( $text, 0, 500 );
					echo "<h4>Vorschau (erste 500 Zeichen):</h4>";
					echo "<pre style='background: white; padding: 15px; border: 1px solid #ddd; max-height: 200px; overflow-y: auto; white-space: pre-wrap;'>";
					echo esc_html( $preview );
					if ( $text_length > 500 ) {
						echo "\n\n... (noch " . number_format( $text_length - 500 ) . " Zeichen)";
					}
					echo "</pre>";
				} else {
					echo "<p style='color: orange;'>⚠️ Text wurde extrahiert, ist aber leer!</p>";
				}
			}
			
		} catch ( Exception $e ) {
			echo "<p style='color: red;'>❌ <strong>Fehler:</strong> " . esc_html( $e->getMessage() ) . "</p>";
			echo "<details><summary>Stack Trace</summary>";
			echo "<pre style='background: #fff; padding: 10px; border: 1px solid #ddd; font-size: 11px;'>";
			echo esc_html( $e->getTraceAsString() );
			echo "</pre></details>";
		}
		
		echo "</div>";
	}
}

echo "<hr>";

// Recommendation
echo "<h2>💡 Empfehlung</h2>";
echo "<div style='background: #d1ecf1; border: 1px solid #bee5eb; padding: 20px; border-radius: 4px;'>";

if ( function_exists( 'shell_exec' ) ) {
	$os = strtoupper( substr( PHP_OS, 0, 3 ) );
	$has_pdftotext = ! empty( shell_exec( 'WIN' === $os ? "where pdftotext 2>nul" : "which pdftotext 2>/dev/null" ) );
	
	if ( $has_pdftotext ) {
		echo "<p>✅ <strong>Perfekt!</strong> Dein System hat pdftotext installiert - das ist die beste Methode.</p>";
	} else {
		echo "<p><strong>Für beste Ergebnisse: Installiere pdftotext</strong></p>";
		echo "<p><strong>Windows:</strong></p>";
		echo "<ol>";
		echo "<li>Download: <a href='https://www.xpdfreader.com/download.html' target='_blank'>https://www.xpdfreader.com/download.html</a></li>";
		echo "<li>Entpacke die ZIP-Datei</li>";
		echo "<li>Füge den <code>bin64</code> Ordner zu deinem System PATH hinzu</li>";
		echo "<li>Starte XAMPP neu</li>";
		echo "</ol>";
		
		echo "<p><strong>Alternative:</strong> Installiere Smalot PDF Parser via Composer:</p>";
		echo "<pre style='background: #2d2d2d; color: #f8f8f2; padding: 10px; border-radius: 4px;'>cd " . esc_html( plugin_dir_path( __FILE__ ) ) . "\ncomposer require smalot/pdfparser</pre>";
	}
} else {
	echo "<p>⚠️ shell_exec() ist deaktiviert. Nutze Smalot PDF Parser:</p>";
	echo "<pre style='background: #2d2d2d; color: #f8f8f2; padding: 10px; border-radius: 4px;'>composer require smalot/pdfparser</pre>";
}

echo "</div>";

echo "<hr>";
echo "<p><a href='admin.php?page=dual-chatbot-settings&tab=knowledge'>← Zurück zu Wissensverwaltung</a></p>";
echo "<p><em>Letzter Check: " . date( 'Y-m-d H:i:s' ) . "</em></p>";
