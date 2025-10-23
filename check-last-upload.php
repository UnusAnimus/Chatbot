<!DOCTYPE html>
<html>
<head>
	<meta charset="UTF-8">
	<title>Check Last Upload</title>
	<style>
		body {
			font-family: Arial, sans-serif;
			max-width: 1000px;
			margin: 50px auto;
			padding: 20px;
		}
		.success { color: green; font-weight: bold; }
		.error { color: red; font-weight: bold; }
		.warning { color: orange; font-weight: bold; }
		.info { color: blue; }
		pre { background: #f5f5f5; padding: 15px; border-radius: 5px; overflow-x: auto; }
		table { width: 100%; border-collapse: collapse; margin: 20px 0; }
		th, td { border: 1px solid #ddd; padding: 10px; text-align: left; }
		th { background: #f0f0f0; }
		h1 { color: #333; }
		h2 { color: #666; margin-top: 30px; }
		.box { border: 1px solid #ddd; padding: 15px; margin: 15px 0; border-radius: 5px; }
	</style>
</head>
<body>
	<h1>🔍 Diagnose: Letzter Upload</h1>
	
	<?php
	// Load WordPress
	require_once __DIR__ . '/../../../wp-load.php';
	
	global $wpdb;
	
	echo "<h2>1. Letzte Dokumente in wp_chatbot_knowledge</h2>";
	
	$docs = $wpdb->get_results( "
		SELECT k.*, 
			(SELECT COUNT(*) FROM {$wpdb->prefix}rag_chunks WHERE document_id = k.id) as chunks_count
		FROM {$wpdb->prefix}chatbot_knowledge k
		ORDER BY k.uploaded_at DESC
		LIMIT 5
	" );
	
	if ( empty( $docs ) ) {
		echo "<p class='error'>❌ Keine Dokumente gefunden!</p>";
		echo "<p>Die Upload-Funktion speichert keine Dokumente in die Datenbank.</p>";
	} else {
		echo "<table>";
		echo "<tr><th>ID</th><th>Titel</th><th>Bot Type</th><th>Visibility</th><th>Chunks</th><th>Content (Vorschau)</th><th>Hochgeladen</th></tr>";
		
		foreach ( $docs as $doc ) {
			$chunks_class = $doc->chunks_count > 0 ? 'success' : 'error';
			$content_preview = mb_substr( $doc->content, 0, 100 );
			$content_len = strlen( $doc->content );
			
			echo "<tr>";
			echo "<td>{$doc->id}</td>";
			echo "<td><strong>{$doc->title}</strong></td>";
			echo "<td>{$doc->bot_type}</td>";
			echo "<td>{$doc->visibility}</td>";
			echo "<td class='{$chunks_class}'>{$doc->chunks_count}</td>";
			echo "<td>{$content_len} Zeichen<br><small>" . htmlspecialchars( $content_preview ) . "...</small></td>";
			echo "<td>{$doc->uploaded_at}</td>";
			echo "</tr>";
		}
		
		echo "</table>";
	}
	
	echo "<h2>2. Queue Jobs für diese Dokumente</h2>";
	
	if ( ! empty( $docs ) ) {
		$doc_ids = array_map( fn($d) => $d->id, $docs );
		$placeholders = implode( ',', array_fill( 0, count( $doc_ids ), '%d' ) );
		
		$jobs = $wpdb->get_results( $wpdb->prepare( "
			SELECT q.*, 
				JSON_EXTRACT(q.payload_json, '$.document_id') as document_id,
				JSON_EXTRACT(q.payload_json, '$.filename') as filename
			FROM {$wpdb->prefix}dcb_queue q
			WHERE q.job_type = 'create_chunks'
			AND JSON_EXTRACT(q.payload_json, '$.document_id') IN ({$placeholders})
			ORDER BY q.created_at DESC
		", ...$doc_ids ) );
		
		if ( empty( $jobs ) ) {
			echo "<p class='warning'>⚠️ Keine Queue-Jobs für diese Dokumente!</p>";
			echo "<p>Das bedeutet: Die Jobs wurden entweder bereits verarbeitet und gelöscht, oder sie wurden nie erstellt.</p>";
		} else {
			echo "<table>";
			echo "<tr><th>Job ID</th><th>Doc ID</th><th>Filename</th><th>Status</th><th>Attempts</th><th>Error</th><th>Created</th></tr>";
			
			foreach ( $jobs as $job ) {
				$status_class = '';
				if ( $job->status === 'done' ) $status_class = 'success';
				if ( $job->status === 'failed' ) $status_class = 'error';
				if ( $job->status === 'running' ) $status_class = 'info';
				if ( $job->status === 'pending' ) $status_class = 'warning';
				
				echo "<tr>";
				echo "<td>{$job->id}</td>";
				echo "<td>{$job->document_id}</td>";
				echo "<td>{$job->filename}</td>";
				echo "<td class='{$status_class}'><strong>{$job->status}</strong></td>";
				echo "<td>{$job->attempts}</td>";
				echo "<td>" . htmlspecialchars( $job->last_error ?? '-' ) . "</td>";
				echo "<td>{$job->created_at}</td>";
				echo "</tr>";
			}
			
			echo "</table>";
		}
	}
	
	echo "<h2>3. Aktuelle Queue (alle Jobs)</h2>";
	
	$all_jobs = $wpdb->get_results( "
		SELECT * FROM {$wpdb->prefix}dcb_queue
		ORDER BY created_at DESC
		LIMIT 10
	" );
	
	if ( empty( $all_jobs ) ) {
		echo "<p class='error'>❌ Queue-Tabelle ist komplett leer!</p>";
	} else {
		echo "<table>";
		echo "<tr><th>ID</th><th>Job Type</th><th>Status</th><th>Attempts</th><th>Payload</th><th>Error</th><th>Created</th></tr>";
		
		foreach ( $all_jobs as $job ) {
			$payload = json_decode( $job->payload_json, true );
			$payload_str = json_encode( $payload, JSON_PRETTY_PRINT );
			
			$status_class = '';
			if ( $job->status === 'done' ) $status_class = 'success';
			if ( $job->status === 'failed' ) $status_class = 'error';
			if ( $job->status === 'running' ) $status_class = 'info';
			if ( $job->status === 'pending' ) $status_class = 'warning';
			
			echo "<tr>";
			echo "<td>{$job->id}</td>";
			echo "<td>{$job->job_type}</td>";
			echo "<td class='{$status_class}'><strong>{$job->status}</strong></td>";
			echo "<td>{$job->attempts}</td>";
			echo "<td><pre style='max-width: 300px; font-size: 11px;'>" . htmlspecialchars( $payload_str ) . "</pre></td>";
			echo "<td>" . htmlspecialchars( $job->last_error ?? '-' ) . "</td>";
			echo "<td>{$job->created_at}</td>";
			echo "</tr>";
		}
		
		echo "</table>";
	}
	
	echo "<h2>4. Debug-Logs (letzte 20 Zeilen)</h2>";
	
	$log_file = WP_CONTENT_DIR . '/debug.log';
	if ( file_exists( $log_file ) ) {
		$lines = file( $log_file );
		$last_lines = array_slice( $lines, -20 );
		
		echo "<pre>";
		foreach ( $last_lines as $line ) {
			if ( strpos( $line, 'UPLOAD' ) !== false || strpos( $line, 'QUEUE' ) !== false ) {
				echo "<strong style='color: blue;'>" . htmlspecialchars( $line ) . "</strong>";
			} else {
				echo htmlspecialchars( $line );
			}
		}
		echo "</pre>";
	} else {
		echo "<p class='warning'>⚠️ debug.log nicht gefunden</p>";
		echo "<p>Aktivieren Sie WP_DEBUG in wp-config.php:</p>";
		echo "<pre>define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);</pre>";
	}
	
	echo "<h2>5. Manuell Queue verarbeiten</h2>";
	
	if ( isset( $_GET['process'] ) && $_GET['process'] === '1' ) {
		echo "<div class='box'>";
		echo "<p class='info'>Verarbeite Queue...</p>";
		
		try {
			$processed = DCB_Queue_Worker::process_queue( 10 );
			echo "<p class='success'>✅ {$processed} Job(s) verarbeitet</p>";
			
			// Reload page to show updated data
			echo "<script>setTimeout(() => window.location.href = window.location.pathname, 2000);</script>";
			echo "<p><em>Seite wird in 2 Sekunden neu geladen...</em></p>";
		} catch ( Exception $e ) {
			echo "<p class='error'>❌ Fehler: " . htmlspecialchars( $e->getMessage() ) . "</p>";
			echo "<pre>" . htmlspecialchars( $e->getTraceAsString() ) . "</pre>";
		}
		
		echo "</div>";
	} else {
		echo "<p><a href='?process=1' style='display: inline-block; padding: 10px 20px; background: #0073aa; color: white; text-decoration: none; border-radius: 5px;'>🔄 Queue jetzt verarbeiten</a></p>";
	}
	
	echo "<h2>6. Zusammenfassung & Diagnose</h2>";
	
	echo "<div class='box'>";
	
	if ( empty( $docs ) ) {
		echo "<p class='error'><strong>❌ PROBLEM: Keine Dokumente in Datenbank!</strong></p>";
		echo "<p>Das Upload speichert keine Dokumente. Mögliche Ursachen:</p>";
		echo "<ul>";
		echo "<li>PHP-Fehler während Upload (check error_log)</li>";
		echo "<li>Datenbank-Fehler</li>";
		echo "<li>Berechtigungsproblem</li>";
		echo "</ul>";
	} elseif ( $docs[0]->chunks_count === 0 ) {
		echo "<p class='warning'><strong>⚠️ PROBLEM: Dokument gespeichert, aber keine Chunks!</strong></p>";
		echo "<p>Dokument ID {$docs[0]->id} wurde gespeichert, aber Chunks fehlen.</p>";
		
		if ( empty( $jobs ) ) {
			echo "<p class='error'>❌ Kein Queue-Job für dieses Dokument!</p>";
			echo "<p><strong>Lösung:</strong> Queue-Job wurde nicht erstellt. Prüfen Sie:</p>";
			echo "<ul>";
			echo "<li>PHP-Fehler im debug.log</li>";
			echo "<li>Gibt es die Methode trigger_background_processing()?</li>";
			echo "<li>Wird $wpdb->insert() erfolgreich ausgeführt?</li>";
			echo "</ul>";
		} elseif ( $jobs[0]->status === 'pending' ) {
			echo "<p class='warning'>⚠️ Job existiert, aber status='pending'</p>";
			echo "<p><strong>Lösung:</strong> Queue wurde noch nicht verarbeitet.</p>";
			echo "<p><a href='?process=1'>→ Klicken Sie hier um Queue manuell zu verarbeiten</a></p>";
		} elseif ( $jobs[0]->status === 'failed' ) {
			echo "<p class='error'>❌ Job ist fehlgeschlagen!</p>";
			echo "<p><strong>Fehler:</strong> " . htmlspecialchars( $jobs[0]->last_error ) . "</p>";
		} elseif ( $jobs[0]->status === 'done' ) {
			echo "<p class='error'>❌ Job als 'done' markiert, aber Chunks fehlen!</p>";
			echo "<p>Der Job wurde verarbeitet, aber Chunks wurden nicht in DB gespeichert.</p>";
		}
	} else {
		echo "<p class='success'><strong>✅ ALLES OK!</strong></p>";
		echo "<p>Dokument ID {$docs[0]->id} hat {$docs[0]->chunks_count} Chunks.</p>";
	}
	
	echo "</div>";
	
	?>
</body>
</html>
