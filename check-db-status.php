<?php
/**
 * Direct database check and status fix.
 * 
 * Usage: Open in browser: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/check-db-status.php
 */

// Load WordPress
require_once dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) . '/wp-load.php';

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( 'Keine Berechtigung' );
}

global $wpdb;

echo "<h1>🔍 Direkte Datenbank-Prüfung</h1>";
echo "<hr>";

$docs_table = $wpdb->prefix . 'dcb_docs';
$chunks_table = $wpdb->prefix . 'dcb_chunks';
$embeddings_table = $wpdb->prefix . 'dcb_embeddings';
$queue_table = $wpdb->prefix . 'dcb_queue';

// Get ALL documents
echo "<h2>📄 Alle Dokumente in der Datenbank</h2>";
$all_docs = $wpdb->get_results( "SELECT * FROM {$docs_table} ORDER BY created_at DESC" );

if ( empty( $all_docs ) ) {
	echo "<p style='color: red;'><strong>❌ KEINE DOKUMENTE GEFUNDEN!</strong></p>";
	echo "<p>Die Tabelle ist leer. Bitte lade ein Dokument hoch.</p>";
} else {
	echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%; margin-bottom: 20px;'>";
	echo "<tr style='background: #f0f0f0;'>";
	echo "<th>ID</th><th>Titel/Datei</th><th>Bot</th><th>Status</th><th>MIME</th><th>Hash</th><th>Chunks</th><th>Embeddings</th><th>Hochgeladen</th>";
	echo "</tr>";
	
	foreach ( $all_docs as $doc ) {
		// Count chunks for this document
		$chunk_count = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$chunks_table} WHERE doc_id = %d",
			$doc->id
		) );
		
		// Count embeddings (via chunks)
		$embedding_count = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$embeddings_table} e 
			INNER JOIN {$chunks_table} c ON e.chunk_id = c.id 
			WHERE c.doc_id = %d",
			$doc->id
		) );
		
		$status_color = 'orange';
		if ( $doc->status === 'processed' ) {
			$status_color = 'green';
		} elseif ( $doc->status === 'failed' ) {
			$status_color = 'red';
		}
		
		echo "<tr>";
		echo "<td><strong>{$doc->id}</strong></td>";
		echo "<td>" . esc_html( $doc->title ) . "</td>";
		echo "<td>{$doc->bot}</td>";
		echo "<td><strong style='color: {$status_color};'>{$doc->status}</strong></td>";
		echo "<td><small>{$doc->mime}</small></td>";
		echo "<td><small>" . substr( $doc->hash, 0, 12 ) . "...</small></td>";
		echo "<td><strong>{$chunk_count}</strong></td>";
		echo "<td><strong>{$embedding_count}</strong></td>";
		echo "<td>" . human_time_diff( strtotime( $doc->created_at ), time() ) . " ago</td>";
		echo "</tr>";
	}
	echo "</table>";
	
	// Find documents that SHOULD be processed (have chunks) but status is wrong
	echo "<h2>🔧 Status-Korrektur</h2>";
	
	$docs_to_fix = array();
	foreach ( $all_docs as $doc ) {
		$chunk_count = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$chunks_table} WHERE doc_id = %d",
			$doc->id
		) );
		
		// If document has chunks but status is not 'processed', it needs fixing
		if ( $chunk_count > 0 && $doc->status !== 'processed' ) {
			$docs_to_fix[] = array(
				'doc' => $doc,
				'chunks' => $chunk_count,
			);
		}
	}
	
	if ( ! empty( $docs_to_fix ) ) {
		echo "<div style='background: #fff3cd; border: 1px solid #ffc107; padding: 20px; border-radius: 4px; margin-bottom: 20px;'>";
		echo "<h3>⚠️ " . count( $docs_to_fix ) . " Dokument(e) mit falschem Status gefunden!</h3>";
		echo "<p>Diese Dokumente haben Chunks, aber der Status ist noch '{$docs_to_fix[0]['doc']->status}':</p>";
		
		echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%; background: white;'>";
		echo "<tr style='background: #f0f0f0;'><th>Doc ID</th><th>Titel</th><th>Aktueller Status</th><th>Chunks</th></tr>";
		foreach ( $docs_to_fix as $item ) {
			echo "<tr>";
			echo "<td><strong>{$item['doc']->id}</strong></td>";
			echo "<td>" . esc_html( $item['doc']->title ) . "</td>";
			echo "<td><span style='color: orange;'>{$item['doc']->status}</span></td>";
			echo "<td><strong>{$item['chunks']}</strong></td>";
			echo "</tr>";
		}
		echo "</table>";
		echo "</div>";
		
		if ( ! isset( $_POST['fix_status'] ) ) {
			echo "<form method='post'>";
			echo "<button type='submit' name='fix_status' style='padding: 15px 30px; font-size: 16px; background: #dc3545; color: white; border: none; border-radius: 4px; cursor: pointer;'>";
			echo "🔧 Status auf 'processed' korrigieren";
			echo "</button>";
			echo "</form>";
		} else {
			echo "<div style='background: #d1ecf1; border: 1px solid #bee5eb; padding: 20px; border-radius: 4px; margin: 20px 0;'>";
			echo "<h3>🔨 Korrigiere Status...</h3>";
			
			foreach ( $docs_to_fix as $item ) {
				$result = $wpdb->update(
					$docs_table,
					array( 
						'status' => 'processed',
						'updated_at' => current_time( 'mysql', true ),
					),
					array( 'id' => $item['doc']->id ),
					array( '%s', '%s' ),
					array( '%d' )
				);
				
				if ( $result !== false ) {
					echo "<p>✅ Doc #{$item['doc']->id} (<em>" . esc_html( $item['doc']->title ) . "</em>): Status auf 'processed' gesetzt</p>";
				} else {
					echo "<p style='color: red;'>❌ Doc #{$item['doc']->id}: Fehler - " . $wpdb->last_error . "</p>";
				}
			}
			
			echo "<hr>";
			echo "<h3>✅ Fertig!</h3>";
			echo "<p><a href='admin.php?page=dual-chatbot-settings&tab=knowledge' style='padding: 10px 20px; background: #0073aa; color: white; text-decoration: none; border-radius: 4px; display: inline-block;'>→ Zurück zu Wissensverwaltung (Status prüfen)</a></p>";
			echo "</div>";
		}
		
	} elseif ( ! empty( $all_docs ) ) {
		// Check if there are queued docs without chunks
		$queued_without_chunks = array();
		foreach ( $all_docs as $doc ) {
			if ( $doc->status === 'queued' ) {
				$chunk_count = $wpdb->get_var( $wpdb->prepare(
					"SELECT COUNT(*) FROM {$chunks_table} WHERE doc_id = %d",
					$doc->id
				) );
				if ( $chunk_count === 0 ) {
					$queued_without_chunks[] = $doc;
				}
			}
		}
		
		if ( ! empty( $queued_without_chunks ) ) {
			echo "<div style='background: #fff3cd; border: 1px solid #ffc107; padding: 20px; border-radius: 4px; margin-bottom: 20px;'>";
			echo "<h3>⚠️ " . count( $queued_without_chunks ) . " Dokument(e) in Warteschlange (ohne Chunks)</h3>";
			echo "<p>Diese Dokumente wurden noch nicht verarbeitet:</p>";
			
			echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%; background: white;'>";
			echo "<tr style='background: #f0f0f0;'><th>Doc ID</th><th>Titel</th><th>Hochgeladen</th></tr>";
			foreach ( $queued_without_chunks as $doc ) {
				echo "<tr>";
				echo "<td><strong>{$doc->id}</strong></td>";
				echo "<td>" . esc_html( $doc->title ) . "</td>";
				echo "<td>" . human_time_diff( strtotime( $doc->created_at ), time() ) . " ago</td>";
				echo "</tr>";
			}
			echo "</table>";
			
			echo "<p><strong>Lösung:</strong> Queue-Jobs müssen erstellt werden!</p>";
			echo "<p><a href='quick-fix-queue.php' style='padding: 10px 20px; background: #0073aa; color: white; text-decoration: none; border-radius: 4px; display: inline-block;'>→ Queue-Fix Tool öffnen</a></p>";
			echo "</div>";
		} else {
			echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; padding: 20px; border-radius: 4px;'>";
			echo "<h3>✅ Alle Dokumente OK</h3>";
			echo "<p>Alle Dokumente haben den korrekten Status.</p>";
			echo "</div>";
		}
	}
}

echo "<hr>";

// Show queue jobs
echo "<h2>📋 Queue-Jobs</h2>";
$queue_jobs = $wpdb->get_results( "SELECT * FROM {$queue_table} ORDER BY scheduled_at DESC LIMIT 20" );

if ( empty( $queue_jobs ) ) {
	echo "<p>Keine Queue-Jobs in der Datenbank.</p>";
} else {
	echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%;'>";
	echo "<tr style='background: #f0f0f0;'><th>Job ID</th><th>Typ</th><th>Doc ID</th><th>Status</th><th>Versuche</th><th>Fehler</th><th>Geplant</th></tr>";
	
	foreach ( $queue_jobs as $job ) {
		$payload = json_decode( $job->payload_json, true );
		$doc_id = isset( $payload['doc_id'] ) ? $payload['doc_id'] : '?';
		
		$status_color = 'gray';
		if ( $job->status === 'pending' ) $status_color = 'orange';
		if ( $job->status === 'running' ) $status_color = 'blue';
		if ( $job->status === 'done' ) $status_color = 'green';
		if ( $job->status === 'failed' ) $status_color = 'red';
		
		echo "<tr>";
		echo "<td>{$job->id}</td>";
		echo "<td>{$job->job_type}</td>";
		echo "<td><strong>#{$doc_id}</strong></td>";
		echo "<td><strong style='color: {$status_color};'>{$job->status}</strong></td>";
		echo "<td>{$job->attempts}</td>";
		echo "<td><small>" . ( $job->last_error ? substr( esc_html( $job->last_error ), 0, 50 ) . '...' : '-' ) . "</small></td>";
		echo "<td>" . human_time_diff( strtotime( $job->scheduled_at ), time() ) . " ago</td>";
		echo "</tr>";
	}
	echo "</table>";
}

echo "<hr>";
echo "<p><a href='admin.php?page=dual-chatbot-settings&tab=knowledge' style='padding: 10px 20px; background: #0073aa; color: white; text-decoration: none; border-radius: 4px; display: inline-block;'>← Zurück zu Wissensverwaltung</a></p>";
echo "<p><em>Letzter Check: " . date( 'Y-m-d H:i:s' ) . "</em></p>";
