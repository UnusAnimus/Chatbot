<?php
/**
 * Force recreation of RAG database tables.
 * 
 * Usage: Open in browser: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/fix-rag-tables.php
 */

// Load WordPress
require_once dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) . '/wp-load.php';

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( 'Keine Berechtigung' );
}

echo "<h1>🔧 RAG Tabellen reparieren</h1>";
echo "<hr>";

// Load the RAG database schema
require_once plugin_dir_path( __FILE__ ) . 'includes/rag-db.php';

global $wpdb;

// Check which tables exist
$tables_to_check = array(
	'dcb_docs' => $wpdb->prefix . 'dcb_docs',
	'dcb_chunks' => $wpdb->prefix . 'dcb_chunks',
	'dcb_embeddings' => $wpdb->prefix . 'dcb_embeddings',
	'dcb_queue' => $wpdb->prefix . 'dcb_queue',
);

echo "<h2>📋 Tabellen-Status (vorher)</h2>";
echo "<table border='1' cellpadding='8' style='border-collapse: collapse;'>";
echo "<tr><th>Tabelle</th><th>Status</th><th>Zeilen</th></tr>";

foreach ( $tables_to_check as $short_name => $full_name ) {
	$exists = $wpdb->get_var( "SHOW TABLES LIKE '{$full_name}'" );
	if ( $exists ) {
		$count = $wpdb->get_var( "SELECT COUNT(*) FROM {$full_name}" );
		echo "<tr><td><strong>{$short_name}</strong></td><td style='color: green;'>✅ Existiert</td><td>{$count}</td></tr>";
	} else {
		echo "<tr><td><strong>{$short_name}</strong></td><td style='color: red;'>❌ Fehlt</td><td>-</td></tr>";
	}
}
echo "</table>";

echo "<hr>";
echo "<h2>🔨 Tabellen neu erstellen...</h2>";

// Run the table creation function
dcb_create_rag_tables();

echo "<p>✅ <strong>dcb_create_rag_tables()</strong> ausgeführt</p>";

echo "<hr>";
echo "<h2>📋 Tabellen-Status (nachher)</h2>";
echo "<table border='1' cellpadding='8' style='border-collapse: collapse;'>";
echo "<tr><th>Tabelle</th><th>Status</th><th>Zeilen</th></tr>";

foreach ( $tables_to_check as $short_name => $full_name ) {
	// Clear cache
	$wpdb->flush();
	$exists = $wpdb->get_var( "SHOW TABLES LIKE '{$full_name}'" );
	if ( $exists ) {
		$count = $wpdb->get_var( "SELECT COUNT(*) FROM {$full_name}" );
		echo "<tr><td><strong>{$short_name}</strong></td><td style='color: green;'>✅ Existiert</td><td>{$count}</td></tr>";
	} else {
		echo "<tr><td><strong>{$short_name}</strong></td><td style='color: red;'>❌ Fehlt noch</td><td>-</td></tr>";
	}
}
echo "</table>";

echo "<hr>";

// Check if there are queued documents without queue jobs
$docs_table = $wpdb->prefix . 'dcb_docs';
$queue_table = $wpdb->prefix . 'dcb_queue';

$orphaned_docs = $wpdb->get_results( "
	SELECT d.id, d.title, d.filename, d.created_at
	FROM {$docs_table} d
	LEFT JOIN {$queue_table} q ON JSON_EXTRACT(q.payload_json, '$.doc_id') = d.id
	WHERE d.status = 'queued' AND q.id IS NULL
	ORDER BY d.created_at DESC
" );

if ( ! empty( $orphaned_docs ) ) {
	echo "<h2>🔍 Dokumente ohne Queue-Job gefunden</h2>";
	echo "<p><strong>" . count( $orphaned_docs ) . " Dokumente</strong> sind auf 'queued' Status aber haben keinen Queue-Job:</p>";
	
	echo "<table border='1' cellpadding='8' style='border-collapse: collapse; width: 100%;'>";
	echo "<tr><th>Doc ID</th><th>Dateiname</th><th>Hochgeladen</th><th>Aktion</th></tr>";
	
	foreach ( $orphaned_docs as $doc ) {
		echo "<tr>";
		echo "<td>{$doc->id}</td>";
		echo "<td>" . esc_html( $doc->title ?: $doc->filename ) . "</td>";
		echo "<td>" . $doc->created_at . "</td>";
		echo "<td>";
		
		if ( isset( $_POST['fix_doc_' . $doc->id] ) ) {
			// Create queue job for this document
			$wpdb->insert(
				$queue_table,
				array(
					'job_type'     => 'process_upload',
					'payload_json' => wp_json_encode( array( 'doc_id' => $doc->id ) ),
					'status'       => 'pending',
					'scheduled_at' => current_time( 'mysql', true ),
					'updated_at'   => current_time( 'mysql', true ),
				),
				array( '%s', '%s', '%s', '%s', '%s' )
			);
			
			echo "<strong style='color: green;'>✅ Queue-Job erstellt!</strong>";
		} else {
			echo "<form method='post' style='display: inline;'>";
			echo "<button type='submit' name='fix_doc_{$doc->id}' style='padding: 4px 8px; cursor: pointer;'>🔧 Reparieren</button>";
			echo "</form>";
		}
		
		echo "</td>";
		echo "</tr>";
	}
	echo "</table>";
	
	echo "<p><em>💡 Tipp: Klicke auf 'Reparieren' um Queue-Jobs für diese Dokumente zu erstellen.</em></p>";
} else {
	echo "<h2>✅ Alle Dokumente OK</h2>";
	echo "<p>Keine Dokumente ohne Queue-Job gefunden.</p>";
}

echo "<hr>";
echo "<p><a href='admin.php?page=dual-chatbot-settings&tab=knowledge' style='padding: 10px 20px; background: #0073aa; color: white; text-decoration: none; border-radius: 4px; display: inline-block;'>← Zurück zu Wissensverwaltung</a></p>";
echo "<p><em>Letzter Check: " . date( 'Y-m-d H:i:s' ) . "</em></p>";
