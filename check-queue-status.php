<?php
/**
 * Quick script to check queue status and cron schedule.
 * 
 * Usage: Open in browser: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/check-queue-status.php
 */

// Load WordPress
require_once dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) . '/wp-load.php';

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( 'Keine Berechtigung' );
}

global $wpdb;

echo "<h1>🔍 Queue Status Check</h1>";
echo "<hr>";

// Check if cron is scheduled
$next_run = wp_next_scheduled( 'dcb_process_queue' );
echo "<h2>⏰ Cron Schedule</h2>";
if ( $next_run ) {
	echo "✅ Cron ist geplant für: <strong>" . date( 'Y-m-d H:i:s', $next_run ) . "</strong><br>";
	echo "⏱️ In: <strong>" . human_time_diff( time(), $next_run ) . "</strong><br>";
} else {
	echo "❌ <strong>Kein Cron geplant!</strong> Bitte Plugin neu aktivieren.<br>";
}

// Check custom schedule
$schedules = wp_get_schedules();
if ( isset( $schedules['dcb_5min'] ) ) {
	echo "✅ Custom Schedule 'dcb_5min' ist registriert (alle " . ( $schedules['dcb_5min']['interval'] / 60 ) . " Minuten)<br>";
} else {
	echo "❌ <strong>Custom Schedule 'dcb_5min' fehlt!</strong><br>";
}

echo "<hr>";

// Check pending queue jobs
echo "<h2>📋 Warteschlange</h2>";
$queue_table = $wpdb->prefix . 'dcb_queue';
$pending     = $wpdb->get_results( "SELECT * FROM {$queue_table} WHERE status = 'pending' ORDER BY created_at ASC" );

if ( ! empty( $pending ) ) {
	echo "<p><strong>" . count( $pending ) . " Jobs in Warteschlange:</strong></p>";
	echo "<table border='1' cellpadding='8' style='border-collapse: collapse; width: 100%;'>";
	echo "<tr><th>ID</th><th>Doc ID</th><th>Erstellt</th><th>Versuche</th><th>Letzter Fehler</th></tr>";
	foreach ( $pending as $job ) {
		echo "<tr>";
		echo "<td>{$job->id}</td>";
		echo "<td>{$job->doc_id}</td>";
		echo "<td>" . human_time_diff( strtotime( $job->created_at ), time() ) . " ago</td>";
		echo "<td>{$job->attempts}</td>";
		echo "<td>" . ( $job->last_error ? substr( $job->last_error, 0, 100 ) : '-' ) . "</td>";
		echo "</tr>";
	}
	echo "</table>";
} else {
	echo "✅ <strong>Warteschlange ist leer</strong><br>";
}

echo "<hr>";

// Check documents with 'queued' status
echo "<h2>📄 Dokumente mit Status 'queued'</h2>";
$docs_table = $wpdb->prefix . 'dcb_docs';
$queued     = $wpdb->get_results( "SELECT id, title, filename, status, created_at FROM {$docs_table} WHERE status = 'queued' OR status = 'processing' ORDER BY created_at DESC" );

if ( ! empty( $queued ) ) {
	echo "<p><strong>" . count( $queued ) . " Dokumente warten:</strong></p>";
	echo "<table border='1' cellpadding='8' style='border-collapse: collapse; width: 100%;'>";
	echo "<tr><th>ID</th><th>Dateiname</th><th>Status</th><th>Hochgeladen</th></tr>";
	foreach ( $queued as $doc ) {
		echo "<tr>";
		echo "<td>{$doc->id}</td>";
		echo "<td>" . esc_html( $doc->title ?: $doc->filename ) . "</td>";
		echo "<td><strong>{$doc->status}</strong></td>";
		echo "<td>" . human_time_diff( strtotime( $doc->created_at ), time() ) . " ago</td>";
		echo "</tr>";
	}
	echo "</table>";
} else {
	echo "✅ <strong>Keine Dokumente in Warteschlange</strong><br>";
}

echo "<hr>";

// Manual trigger button
echo "<h2>🔧 Manuelle Aktionen</h2>";
echo "<form method='post'>";
echo "<button type='submit' name='trigger_queue' style='padding: 10px 20px; font-size: 14px; cursor: pointer;'>▶️ Queue jetzt verarbeiten</button>";
echo " ";
echo "<button type='submit' name='reschedule_cron' style='padding: 10px 20px; font-size: 14px; cursor: pointer;'>🔄 Cron neu planen</button>";
echo "</form>";

if ( isset( $_POST['trigger_queue'] ) ) {
	echo "<div style='background: #d1ecf1; border: 1px solid #bee5eb; padding: 10px; margin-top: 10px;'>";
	echo "⚙️ Starte Queue-Verarbeitung...<br><br>";
	
	do_action( 'dcb_process_queue' );
	
	echo "✅ <strong>Fertig!</strong> Seite neu laden um Ergebnisse zu sehen.";
	echo "</div>";
}

if ( isset( $_POST['reschedule_cron'] ) ) {
	wp_clear_scheduled_hook( 'dcb_process_queue' );
	wp_schedule_event( time(), 'dcb_5min', 'dcb_process_queue' );
	echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; padding: 10px; margin-top: 10px;'>";
	echo "✅ <strong>Cron wurde neu geplant!</strong> Seite neu laden.";
	echo "</div>";
}

echo "<hr>";
echo "<p><em>Letzter Check: " . date( 'Y-m-d H:i:s' ) . "</em></p>";
