<?php
/**
 * Reset failed queue job and retry processing.
 * 
 * Usage: Open in browser: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/retry-failed-job.php
 */

// Load WordPress
require_once dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) . '/wp-load.php';

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( 'Keine Berechtigung' );
}

global $wpdb;

echo "<h1>🔄 Queue-Job neu starten</h1>";
echo "<hr>";

$queue_table = $wpdb->prefix . 'dcb_queue';
$docs_table = $wpdb->prefix . 'dcb_docs';

// Find failed jobs
$failed_jobs = $wpdb->get_results( "
	SELECT q.*, d.title, d.filename
	FROM {$queue_table} q
	LEFT JOIN {$docs_table} d ON JSON_EXTRACT(q.payload_json, '$.doc_id') = d.id
	WHERE q.status = 'failed'
	ORDER BY q.updated_at DESC
	LIMIT 10
" );

if ( empty( $failed_jobs ) ) {
	echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; padding: 20px; border-radius: 4px;'>";
	echo "<h2>✅ Keine fehlgeschlagenen Jobs</h2>";
	echo "<p>Alle Queue-Jobs sind erfolgreich!</p>";
	echo "</div>";
} else {
	echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; padding: 20px; border-radius: 4px; margin-bottom: 20px;'>";
	echo "<h2>❌ " . count( $failed_jobs ) . " fehlgeschlagene(r) Job(s)</h2>";
	echo "</div>";
	
	echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%; margin-bottom: 20px;'>";
	echo "<tr style='background: #f0f0f0;'>";
	echo "<th>Job ID</th><th>Dokument</th><th>Typ</th><th>Versuche</th><th>Letzter Fehler</th><th>Aktualisiert</th>";
	echo "</tr>";
	
	foreach ( $failed_jobs as $job ) {
		$payload = json_decode( $job->payload_json, true );
		$doc_id = isset( $payload['doc_id'] ) ? $payload['doc_id'] : '?';
		
		echo "<tr>";
		echo "<td><strong>{$job->id}</strong></td>";
		echo "<td>" . esc_html( $job->title ?: $job->filename ?: "Doc #{$doc_id}" ) . "</td>";
		echo "<td>{$job->job_type}</td>";
		echo "<td>{$job->attempts}</td>";
		echo "<td><small style='color: red;'>" . esc_html( $job->last_error ?: '-' ) . "</small></td>";
		echo "<td>" . human_time_diff( strtotime( $job->updated_at ), time() ) . " ago</td>";
		echo "</tr>";
	}
	echo "</table>";
	
	if ( ! isset( $_POST['reset_jobs'] ) ) {
		echo "<form method='post'>";
		echo "<button type='submit' name='reset_jobs' style='padding: 15px 30px; font-size: 16px; background: #dc3545; color: white; border: none; border-radius: 4px; cursor: pointer; margin-right: 10px;'>";
		echo "🔄 Alle Jobs zurücksetzen";
		echo "</button>";
		echo "</form>";
		
		echo "<p><strong>⚠️ Hinweis:</strong> Dies setzt alle fehlgeschlagenen Jobs auf 'pending' zurück und setzt die Versuche auf 0.</p>";
	} else {
		echo "<div style='background: #d1ecf1; border: 1px solid #bee5eb; padding: 20px; border-radius: 4px; margin: 20px 0;'>";
		echo "<h3>🔨 Setze Jobs zurück...</h3>";
		
		$reset_count = 0;
		foreach ( $failed_jobs as $job ) {
			$result = $wpdb->update(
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
			
			if ( $result !== false ) {
				echo "<p>✅ Job #{$job->id}: Zurückgesetzt auf 'pending'</p>";
				$reset_count++;
			} else {
				echo "<p style='color: red;'>❌ Job #{$job->id}: Fehler - " . $wpdb->last_error . "</p>";
			}
		}
		
		echo "<hr>";
		echo "<h3>📊 Zusammenfassung</h3>";
		echo "<p><strong style='color: green;'>✅ {$reset_count} Job(s) zurückgesetzt</strong></p>";
		
		if ( $reset_count > 0 ) {
			echo "<hr>";
			echo "<h3>⚙️ Queue jetzt verarbeiten</h3>";
			echo "<form method='post'>";
			echo "<button type='submit' name='trigger_queue' style='padding: 15px 30px; font-size: 16px; background: #28a745; color: white; border: none; border-radius: 4px; cursor: pointer;'>";
			echo "▶️ Queue jetzt starten";
			echo "</button>";
			echo "</form>";
		}
		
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
		echo "<p><a href='check-db-status.php' style='padding: 10px 20px; background: #0073aa; color: white; text-decoration: none; border-radius: 4px; display: inline-block;'>→ Status prüfen</a></p>";
		echo "</div>";
	}
}

echo "<hr>";
echo "<h2>💡 Wichtiger Hinweis</h2>";
echo "<div style='background: #d1ecf1; border: 1px solid #bee5eb; padding: 20px; border-radius: 4px;'>";
echo "<p><strong>PDF-Extraktor wurde installiert!</strong></p>";
echo "<p>Der SimplePDFExtractor wurde zum System hinzugefügt und kann jetzt application/pdf Dateien verarbeiten.</p>";
echo "<p><strong>Unterstützte Methoden:</strong></p>";
echo "<ol>";
echo "<li><strong>pdftotext</strong> (command-line tool, beste Qualität)</li>";
echo "<li><strong>Smalot PDF Parser</strong> (PHP-Library, falls installiert)</li>";
echo "<li><strong>Fallback</strong> (basic regex extraction, limitiert)</li>";
echo "</ol>";
echo "</div>";

echo "<hr>";
echo "<p><a href='admin.php?page=dual-chatbot-settings&tab=knowledge' style='padding: 10px 20px; background: #0073aa; color: white; text-decoration: none; border-radius: 4px; display: inline-block;'>← Zurück zu Wissensverwaltung</a></p>";
echo "<p><em>Letzter Check: " . date( 'Y-m-d H:i:s' ) . "</em></p>";
