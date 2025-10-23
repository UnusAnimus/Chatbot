<?php
/**
 * Clear PHP OPcache and restart queue processing.
 * 
 * Usage: Open in browser: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/clear-cache-and-retry.php
 */

// Load WordPress
require_once dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) . '/wp-load.php';

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( 'Keine Berechtigung' );
}

echo "<h1>🔄 Cache leeren & neu versuchen</h1>";
echo "<hr>";

// Step 1: Clear OPcache
echo "<h2>1️⃣ PHP Cache leeren</h2>";

if ( function_exists( 'opcache_reset' ) ) {
	if ( opcache_reset() ) {
		echo "<p>✅ <strong>OPcache wurde geleert</strong></p>";
	} else {
		echo "<p>⚠️ OPcache konnte nicht geleert werden (möglicherweise deaktiviert)</p>";
	}
} else {
	echo "<p>ℹ️ OPcache ist nicht aktiviert</p>";
}

// Clear WordPress object cache
wp_cache_flush();
echo "<p>✅ WordPress Object Cache geleert</p>";

echo "<hr>";

// Step 2: Verify SimplePDFExtractor is loaded
echo "<h2>2️⃣ SimplePDFExtractor prüfen</h2>";

$pdf_extractor_file = plugin_dir_path( __FILE__ ) . 'includes/core/Extract/SimplePDFExtractor.php';

if ( file_exists( $pdf_extractor_file ) ) {
	echo "<p>✅ SimplePDFExtractor.php existiert</p>";
	
	// Force reload
	require_once $pdf_extractor_file;
	
	if ( class_exists( '\DualChatbot\Extract\SimplePDFExtractor' ) ) {
		echo "<p>✅ SimplePDFExtractor Klasse geladen</p>";
		
		// Test instantiation
		try {
			$extractor = new \DualChatbot\Extract\SimplePDFExtractor();
			echo "<p>✅ SimplePDFExtractor kann instanziiert werden</p>";
			
			// Test PDF support
			if ( $extractor->supports( 'application/pdf' ) ) {
				echo "<p>✅ <strong>SimplePDFExtractor unterstützt application/pdf!</strong></p>";
			} else {
				echo "<p>❌ SimplePDFExtractor unterstützt KEIN application/pdf</p>";
			}
		} catch ( Exception $e ) {
			echo "<p style='color: red;'>❌ Fehler beim Instanziieren: " . esc_html( $e->getMessage() ) . "</p>";
		}
	} else {
		echo "<p style='color: red;'>❌ SimplePDFExtractor Klasse NICHT gefunden</p>";
	}
} else {
	echo "<p style='color: red;'>❌ SimplePDFExtractor.php existiert NICHT!</p>";
}

echo "<hr>";

// Step 3: Reset failed queue jobs
echo "<h2>3️⃣ Fehlgeschlagene Jobs zurücksetzen</h2>";

global $wpdb;
$queue_table = $wpdb->prefix . 'dcb_queue';

$failed_jobs = $wpdb->get_results( "SELECT * FROM {$queue_table} WHERE status = 'failed'" );

if ( empty( $failed_jobs ) ) {
	echo "<p>ℹ️ Keine fehlgeschlagenen Jobs gefunden</p>";
} else {
	echo "<p>Setze " . count( $failed_jobs ) . " Job(s) zurück...</p>";
	
	foreach ( $failed_jobs as $job ) {
		$wpdb->update(
			$queue_table,
			array(
				'status' => 'pending',
				'attempts' => 0,
				'last_error' => null,
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $job->id ),
			array( '%s', '%d', '%s', '%s' ),
			array( '%d' )
		);
	}
	
	echo "<p>✅ Alle Jobs zurückgesetzt auf 'pending'</p>";
}

echo "<hr>";

// Step 4: Process queue NOW
if ( ! isset( $_POST['process_now'] ) ) {
	echo "<h2>4️⃣ Queue verarbeiten</h2>";
	echo "<form method='post'>";
	echo "<button type='submit' name='process_now' style='padding: 20px 40px; font-size: 18px; background: #28a745; color: white; border: none; border-radius: 4px; cursor: pointer;'>";
	echo "🚀 QUEUE JETZT VERARBEITEN";
	echo "</button>";
	echo "</form>";
} else {
	echo "<h2>4️⃣ Queue wird verarbeitet...</h2>";
	echo "<div style='background: #f5f5f5; padding: 20px; border-radius: 4px; margin: 20px 0;'>";
	
	// Force reload queue-worker.php with cleared cache
	require_once plugin_dir_path( __FILE__ ) . 'includes/queue-worker.php';
	
	echo "<pre style='background: white; padding: 15px; border: 1px solid #ddd; max-height: 400px; overflow-y: auto;'>";
	
	ob_start();
	
	try {
		// Enable error reporting
		$old_error_level = error_reporting( E_ALL );
		ini_set( 'display_errors', '1' );
		
		// Process queue
		DCB_Queue_Worker::process_queue( 10 );
		
		// Restore error reporting
		error_reporting( $old_error_level );
		
		$output = ob_get_clean();
		
		if ( empty( $output ) ) {
			echo "✅ Queue-Worker ausgeführt (kein Output)\n";
		} else {
			echo esc_html( $output );
		}
		
	} catch ( Exception $e ) {
		$output = ob_get_clean();
		echo esc_html( $output );
		echo "\n\n❌ FEHLER: " . esc_html( $e->getMessage() );
		echo "\n\nStack Trace:\n" . esc_html( $e->getTraceAsString() );
	}
	
	echo "</pre>";
	echo "</div>";
	
	// Check results
	echo "<hr>";
	echo "<h2>5️⃣ Ergebnisse</h2>";
	
	$docs_table = $wpdb->prefix . 'dcb_docs';
	$chunks_table = $wpdb->prefix . 'dcb_chunks';
	
	$docs = $wpdb->get_results( "SELECT * FROM {$docs_table} ORDER BY id DESC LIMIT 5" );
	
	echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%;'>";
	echo "<tr style='background: #f0f0f0;'><th>ID</th><th>Titel</th><th>MIME</th><th>Status</th><th>Chunks</th></tr>";
	
	foreach ( $docs as $doc ) {
		$chunk_count = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$chunks_table} WHERE doc_id = %d",
			$doc->id
		) );
		
		$status_color = $doc->status === 'processed' ? 'green' : ( $doc->status === 'failed' ? 'red' : 'orange' );
		
		echo "<tr>";
		echo "<td>#{$doc->id}</td>";
		echo "<td>" . esc_html( $doc->title ) . "</td>";
		echo "<td><small>{$doc->mime}</small></td>";
		echo "<td><strong style='color: {$status_color};'>{$doc->status}</strong></td>";
		echo "<td><strong>{$chunk_count}</strong></td>";
		echo "</tr>";
	}
	echo "</table>";
	
	// Show any remaining failed jobs
	$still_failed = $wpdb->get_results( "
		SELECT * FROM {$queue_table} 
		WHERE status = 'failed' 
		ORDER BY updated_at DESC 
		LIMIT 5
	" );
	
	if ( ! empty( $still_failed ) ) {
		echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; padding: 20px; border-radius: 4px; margin-top: 20px;'>";
		echo "<h3>❌ Noch immer Fehler</h3>";
		
		foreach ( $still_failed as $job ) {
			$payload = json_decode( $job->payload_json, true );
			$doc_id = $payload['doc_id'] ?? '?';
			
			echo "<p><strong>Job #{$job->id} (Doc #{$doc_id}):</strong><br>";
			echo "<span style='color: red;'>" . esc_html( $job->last_error ) . "</span></p>";
		}
		
		echo "</div>";
	}
	
	echo "<hr>";
	echo "<p><a href='admin.php?page=dual-chatbot-settings&tab=knowledge' style='padding: 15px 30px; background: #0073aa; color: white; text-decoration: none; border-radius: 4px; display: inline-block;'>→ Zur Wissensverwaltung</a></p>";
}

echo "<hr>";
echo "<p><strong>💡 Hinweis:</strong> Falls es immer noch Fehler gibt, liegt das Problem möglicherweise an fehlenden System-Tools (pdftotext) oder PHP-Libraries für PDF-Verarbeitung.</p>";
echo "<p><em>Letzter Check: " . date( 'Y-m-d H:i:s' ) . "</em></p>";
