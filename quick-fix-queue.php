<?php
/**
 * Clear old queue and create new one with smaller batches (10 chunks each)
 */

require_once(__DIR__ . '/../../../wp-load.php');

if (!current_user_can('manage_options')) {
    die('Access denied');
}

global $wpdb;
$chunks_table = $wpdb->prefix . 'rag_chunks';
$queue_table = $wpdb->prefix . 'dcb_queue';

echo "<h1>Re-Queue with Smaller Batches</h1>\n";

// Step 1: Delete all existing regenerate_embeddings jobs
$deleted = $wpdb->query("DELETE FROM {$queue_table} WHERE job_type='regenerate_embeddings'");
echo "<p>✅ Deleted {$deleted} old queue jobs</p>\n";

// Step 2: Get all chunks
$chunks = $wpdb->get_results($wpdb->prepare(
    "SELECT id FROM {$chunks_table} WHERE bot_type = %s ORDER BY id",
    'members'
), ARRAY_A);

echo "<p>Found " . count($chunks) . " chunks to re-embed</p>\n";

// Step 3: Create NEW batches with only 10 chunks each (faster processing)
$batch_size = 10;
$batches = array_chunk($chunks, $batch_size);

echo "<p><strong>Creating " . count($batches) . " queue jobs (batch size: {$batch_size} - MUCH FASTER!)</strong></p>\n";
echo "<pre>\n";

$queued = 0;
foreach ($batches as $batch_num => $batch) {
    $chunk_ids = array_column($batch, 'id');
    
    $result = $wpdb->insert(
        $queue_table,
        [
            'job_type' => 'regenerate_embeddings',
            'payload_json' => json_encode(['chunk_ids' => $chunk_ids]),
            'status' => 'pending',
            'created_at' => current_time('mysql'),
        ],
        ['%s', '%s', '%s', '%s']
    );
    
    if ($result) {
        echo "Batch " . ($batch_num + 1) . ": Queued " . count($chunk_ids) . " chunks (IDs: " . min($chunk_ids) . "-" . max($chunk_ids) . ")\n";
        $queued++;
    } else {
        echo "Batch " . ($batch_num + 1) . ": FAILED\n";
    }
}

echo "</pre>\n";
echo "<h2>✅ Created {$queued} NEW queue jobs</h2>\n";
echo "<p><strong>Each job processes only 10 chunks = ~10-15 seconds per job</strong></p>\n";
echo "<p><a href='admin.php?page=process-queue-now' class='button button-primary button-hero'>→ Start Processing</a></p>\n";

/**
 * Quick fix for queued documents - creates missing queue jobs.
 * 
 * Usage: Open in browser: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/quick-fix-queue.php
 */

// Load WordPress
require_once dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) . '/wp-load.php';

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( 'Keine Berechtigung' );
}

global $wpdb;

echo "<h1>⚡ Quick Fix: Queue-Jobs erstellen</h1>";
echo "<hr>";

$docs_table = $wpdb->prefix . 'dcb_docs';
$queue_table = $wpdb->prefix . 'dcb_queue';

// Find ALL queued documents
$queued_docs = $wpdb->get_results( "
	SELECT id, title, filename, bot, status, created_at
	FROM {$docs_table}
	WHERE status = 'queued'
	ORDER BY created_at DESC
" );

if ( empty( $queued_docs ) ) {
	echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; padding: 20px; border-radius: 4px;'>";
	echo "<h2>✅ Keine Dokumente in Warteschlange</h2>";
	echo "<p>Alle Dokumente sind bereits verarbeitet!</p>";
	echo "</div>";
} else {
	echo "<div style='background: #fff3cd; border: 1px solid #ffc107; padding: 20px; border-radius: 4px; margin-bottom: 20px;'>";
	echo "<h2>⚠️ " . count( $queued_docs ) . " Dokument(e) gefunden</h2>";
	echo "<p>Diese Dokumente haben Status 'queued':</p>";
	echo "</div>";
	
	echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%; margin-bottom: 20px;'>";
	echo "<tr style='background: #f0f0f0;'><th>ID</th><th>Dateiname</th><th>Bot</th><th>Status</th><th>Erstellt</th></tr>";
	
	foreach ( $queued_docs as $doc ) {
		echo "<tr>";
		echo "<td><strong>{$doc->id}</strong></td>";
		echo "<td>" . esc_html( $doc->title ?: $doc->filename ) . "</td>";
		echo "<td>{$doc->bot}</td>";
		echo "<td><span style='color: orange;'>{$doc->status}</span></td>";
		echo "<td>" . human_time_diff( strtotime( $doc->created_at ), time() ) . " ago</td>";
		echo "</tr>";
	}
	echo "</table>";
	
	// Auto-fix button
	if ( ! isset( $_POST['auto_fix_all'] ) ) {
		echo "<form method='post'>";
		echo "<button type='submit' name='auto_fix_all' style='padding: 15px 30px; font-size: 16px; background: #0073aa; color: white; border: none; border-radius: 4px; cursor: pointer;'>";
		echo "🔧 Alle " . count( $queued_docs ) . " Dokumente reparieren (Queue-Jobs erstellen)";
		echo "</button>";
		echo "</form>";
	} else {
		echo "<div style='background: #d1ecf1; border: 1px solid #bee5eb; padding: 20px; border-radius: 4px; margin-bottom: 20px;'>";
		echo "<h3>🔨 Repariere Dokumente...</h3>";
		
		$fixed_count = 0;
		$error_count = 0;
		
		foreach ( $queued_docs as $doc ) {
			// Check if queue job already exists
			$existing_job = $wpdb->get_var( 
				$wpdb->prepare(
					"SELECT id FROM {$queue_table} WHERE payload_json LIKE %s",
					'%"doc_id":' . $doc->id . '%'
				)
			);
			
			if ( $existing_job ) {
				echo "<p>⏭️ Doc #{$doc->id}: Queue-Job existiert bereits (Job #{$existing_job})</p>";
				continue;
			}
			
			// Create queue job
			$result = $wpdb->insert(
				$queue_table,
				array(
					'job_type'     => 'process_upload',
					'payload_json' => wp_json_encode( array( 'doc_id' => $doc->id ) ),
					'status'       => 'pending',
					'attempts'     => 0,
					'scheduled_at' => current_time( 'mysql', true ),
					'updated_at'   => current_time( 'mysql', true ),
				),
				array( '%s', '%s', '%s', '%d', '%s', '%s' )
			);
			
			if ( $result ) {
				$job_id = $wpdb->insert_id;
				echo "<p>✅ Doc #{$doc->id} (<em>" . esc_html( $doc->title ?: $doc->filename ) . "</em>): Queue-Job #{$job_id} erstellt</p>";
				$fixed_count++;
			} else {
				echo "<p style='color: red;'>❌ Doc #{$doc->id}: Fehler beim Erstellen des Queue-Jobs: " . $wpdb->last_error . "</p>";
				$error_count++;
			}
		}
		
		echo "<hr>";
		echo "<h3>📊 Zusammenfassung</h3>";
		echo "<p><strong style='color: green;'>✅ Repariert: {$fixed_count}</strong></p>";
		if ( $error_count > 0 ) {
			echo "<p><strong style='color: red;'>❌ Fehler: {$error_count}</strong></p>";
		}
		
		echo "<hr>";
		echo "<h3>⚙️ Queue jetzt verarbeiten?</h3>";
		echo "<form method='post'>";
		echo "<button type='submit' name='trigger_queue' style='padding: 15px 30px; font-size: 16px; background: #46b450; color: white; border: none; border-radius: 4px; cursor: pointer;'>";
		echo "▶️ Queue jetzt starten";
		echo "</button>";
		echo "</form>";
		echo "</div>";
	}
	
	if ( isset( $_POST['trigger_queue'] ) ) {
		echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; padding: 20px; border-radius: 4px; margin-top: 20px;'>";
		echo "<h3>🚀 Queue wird verarbeitet...</h3>";
		
		// Load queue worker
		require_once plugin_dir_path( __FILE__ ) . 'includes/queue-worker.php';
		
		// Trigger queue processing
		do_action( 'dcb_process_queue' );
		
		echo "<p>✅ <strong>Verarbeitung abgeschlossen!</strong></p>";
		echo "<p>Gehe zurück zur <a href='admin.php?page=dual-chatbot-settings&tab=knowledge'>Wissensverwaltung</a> und prüfe den Status.</p>";
		echo "</div>";
	}
}

echo "<hr>";

// Check queue status
echo "<h2>📋 Aktuelle Warteschlange</h2>";
$pending_jobs = $wpdb->get_results( "
	SELECT id, job_type, payload_json, status, attempts, scheduled_at
	FROM {$queue_table}
	WHERE status = 'pending'
	ORDER BY scheduled_at ASC
	LIMIT 10
" );

if ( empty( $pending_jobs ) ) {
	echo "<p>✅ <strong>Warteschlange ist leer</strong></p>";
} else {
	echo "<p>" . count( $pending_jobs ) . " Job(s) in Warteschlange:</p>";
	echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%;'>";
	echo "<tr style='background: #f0f0f0;'><th>Job ID</th><th>Typ</th><th>Doc ID</th><th>Status</th><th>Versuche</th><th>Geplant</th></tr>";
	
	foreach ( $pending_jobs as $job ) {
		$payload = json_decode( $job->payload_json, true );
		$doc_id = isset( $payload['doc_id'] ) ? $payload['doc_id'] : '?';
		
		echo "<tr>";
		echo "<td>{$job->id}</td>";
		echo "<td>{$job->job_type}</td>";
		echo "<td><strong>#{$doc_id}</strong></td>";
		echo "<td>{$job->status}</td>";
		echo "<td>{$job->attempts}</td>";
		echo "<td>" . human_time_diff( strtotime( $job->scheduled_at ), time() ) . " ago</td>";
		echo "</tr>";
	}
	echo "</table>";
}

echo "<hr>";
echo "<p><a href='admin.php?page=dual-chatbot-settings&tab=knowledge' style='padding: 10px 20px; background: #0073aa; color: white; text-decoration: none; border-radius: 4px; display: inline-block;'>← Zurück zu Wissensverwaltung</a></p>";
echo "<p><em>Letzter Check: " . date( 'Y-m-d H:i:s' ) . "</em></p>";
