<?php
/**
 * Force process queued documents - create new queue jobs and process immediately.
 * 
 * Usage: Open in browser: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/force-process-now.php
 */

// Load WordPress
require_once dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) . '/wp-load.php';

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( 'Keine Berechtigung' );
}

global $wpdb;

echo "<h1>⚡ Dokumente sofort verarbeiten</h1>";
echo "<hr>";

$docs_table = $wpdb->prefix . 'chatbot_knowledge';
$queue_table = $wpdb->prefix . 'chatbot_queue';

// Find ALL documents (no status column in new schema)
$queued_docs = $wpdb->get_results( "
	SELECT *
	FROM {$docs_table}
	ORDER BY uploaded_at DESC
" );

if ( empty( $queued_docs ) ) {
	echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; padding: 20px; border-radius: 4px;'>";
	echo "<h2>✅ Keine Dokumente in Warteschlange</h2>";
	echo "<p>Alle Dokumente sind bereits verarbeitet!</p>";
	echo "</div>";
	echo "<p><a href='admin.php?page=dual-chatbot-settings&tab=knowledge'>← Zurück zu Wissensverwaltung</a></p>";
	exit;
}

echo "<div style='background: #fff3cd; border: 1px solid #ffc107; padding: 20px; border-radius: 4px; margin-bottom: 20px;'>";
echo "<h2>📄 " . count( $queued_docs ) . " Dokument(e) gefunden</h2>";
echo "</div>";

echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%; margin-bottom: 20px;'>";
echo "<tr style='background: #f0f0f0;'>";
echo "<th>Doc ID</th><th>Titel</th><th>Bot-Typ</th><th>Sichtbarkeit</th><th>Hochgeladen</th>";
echo "</tr>";

foreach ( $queued_docs as $doc ) {
	echo "<tr>";
	echo "<td><strong>#{$doc->id}</strong></td>";
	echo "<td>" . esc_html( $doc->title ) . "</td>";
	echo "<td>{$doc->bot_type}</td>";
	echo "<td>{$doc->visibility}</td>";
	echo "<td>" . human_time_diff( strtotime( $doc->uploaded_at ), time() ) . " ago</td>";
	echo "</tr>";
}
echo "</table>";

if ( ! isset( $_POST['process_now'] ) ) {
	echo "<form method='post'>";
	echo "<button type='submit' name='process_now' style='padding: 20px 40px; font-size: 18px; background: #28a745; color: white; border: none; border-radius: 4px; cursor: pointer;'>";
	echo "🚀 JETZT VERARBEITEN (" . count( $queued_docs ) . " Dokument" . ( count( $queued_docs ) > 1 ? 'e' : '' ) . ")";
	echo "</button>";
	echo "</form>";
	
	echo "<p style='margin-top: 20px;'><strong>Was passiert:</strong></p>";
	echo "<ol>";
	echo "<li>Queue-Jobs werden für alle Dokumente erstellt</li>";
	echo "<li>Queue-Worker wird sofort gestartet</li>";
	echo "<li>PDFs werden mit SimplePDFExtractor verarbeitet</li>";
	echo "<li>Chunks werden erstellt und in Datenbank gespeichert</li>";
	echo "<li>OpenAI Embeddings werden generiert</li>";
	echo "<li>Dokument-Status wird auf 'processed' gesetzt</li>";
	echo "</ol>";
	
} else {
	echo "<div style='background: #d1ecf1; border: 1px solid #bee5eb; padding: 20px; border-radius: 4px; margin-bottom: 20px;'>";
	echo "<h2>⚙️ Verarbeite Dokumente...</h2>";
	
	// Step 1: Create queue jobs
	echo "<h3>1️⃣ Queue-Jobs erstellen</h3>";
	$created_jobs = 0;
	
	foreach ( $queued_docs as $doc ) {
		// Delete any existing jobs for this document
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$queue_table} WHERE payload LIKE %s",
			'%"document_id":' . $doc->id . '%'
		) );
		
		// Create fresh queue job
		$result = $wpdb->insert(
			$queue_table,
			array(
				'job_type'   => 'chunk_document',
				'payload'    => wp_json_encode( array( 'document_id' => $doc->id ) ),
				'status'     => 'pending',
				'attempts'   => 0,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%d', '%s' )
		);
		
		if ( $result ) {
			$job_id = $wpdb->insert_id;
			echo "<p>✅ Job #{$job_id} erstellt für <strong>" . esc_html( $doc->title ) . "</strong></p>";
			$created_jobs++;
		} else {
			echo "<p style='color: red;'>❌ Fehler für Doc #{$doc->id}: " . $wpdb->last_error . "</p>";
		}
	}
	
	echo "<p><strong>→ {$created_jobs} Queue-Job(s) erstellt</strong></p>";
	echo "<hr>";
	
	// Step 2: Process queue
	echo "<h3>2️⃣ Queue verarbeiten</h3>";
	echo "<p>Starte Queue-Worker...</p>";
	echo "<pre style='background: #f5f5f5; padding: 15px; border-radius: 4px; max-height: 400px; overflow-y: auto;'>";
	
	// Load required files
	require_once plugin_dir_path( __FILE__ ) . 'includes/queue-worker.php';
	
	// Capture output
	ob_start();
	
	try {
		// Process queue
		DCB_Queue_Worker::process_queue( 10 );
		$output = ob_get_clean();
		
		if ( empty( $output ) ) {
			echo "Queue-Worker ausgeführt (kein Debug-Output)\n";
		} else {
			echo esc_html( $output );
		}
		
		echo "\n✅ Queue-Verarbeitung abgeschlossen";
		
	} catch ( Exception $e ) {
		$output = ob_get_clean();
		echo esc_html( $output );
		echo "\n❌ Fehler: " . esc_html( $e->getMessage() );
	}
	
	echo "</pre>";
	echo "<hr>";
	
	// Step 3: Check results
	echo "<h3>3️⃣ Ergebnisse prüfen</h3>";
	
	$chunks_table = $wpdb->prefix . 'rag_chunks';
	
	echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%; background: white;'>";
	echo "<tr style='background: #f0f0f0;'>";
	echo "<th>Doc ID</th><th>Titel</th><th>Chunks</th><th>Mit Embeddings</th>";
	echo "</tr>";
	
	foreach ( $queued_docs as $doc ) {
		$chunk_count = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$chunks_table} WHERE document_id = %d",
			$doc->id
		) );
		
		$embedding_count = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$chunks_table} 
			WHERE document_id = %d AND embedding IS NOT NULL AND embedding != ''",
			$doc->id
		) );
		
		$status_icon = '✅';
		$status_color = 'green';
		if ( $chunk_count === 0 ) {
			$status_icon = '⏳';
			$status_color = 'orange';
		}
		
		echo "<tr>";
		echo "<td><strong>#{$doc->id}</strong></td>";
		echo "<td>" . esc_html( $doc->title ) . "</td>";
		echo "<td>{$status_icon} <strong style='color: {$status_color};'>{$chunk_count}</strong></td>";
		echo "<td><strong>{$embedding_count}</strong></td>";
		echo "</tr>";
	}
	echo "</table>";
	
	echo "</div>";
	
	// Check for failed jobs
	$failed_jobs = $wpdb->get_results( "
		SELECT * FROM {$queue_table} 
		WHERE status = 'failed' 
		ORDER BY updated_at DESC 
		LIMIT 5
	" );
	
	if ( ! empty( $failed_jobs ) ) {
		echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; padding: 20px; border-radius: 4px; margin-top: 20px;'>";
		echo "<h3>❌ Fehler bei der Verarbeitung</h3>";
		
		foreach ( $failed_jobs as $job ) {
			$payload = json_decode( $job->payload, true );
			$doc_id = isset( $payload['document_id'] ) ? $payload['document_id'] : '?';
			
			echo "<p><strong>Job #{$job->id} (Doc #{$doc_id}):</strong><br>";
			echo "<span style='color: red;'>" . esc_html( $job->last_error ) . "</span></p>";
		}
		
		echo "</div>";
	}
	
	echo "<hr>";
	echo "<p><a href='admin.php?page=dual-chatbot-settings&tab=knowledge' style='padding: 15px 30px; background: #0073aa; color: white; text-decoration: none; border-radius: 4px; display: inline-block; font-size: 16px;'>→ Zurück zu Wissensverwaltung</a></p>";
}

echo "<hr>";
echo "<p><em>Letzter Check: " . date( 'Y-m-d H:i:s' ) . "</em></p>";
