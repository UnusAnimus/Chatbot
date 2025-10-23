<?php
/**
 * Fix existing chunks: Update visibility to match their document's bot type
 * 
 * This fixes the issue where documents uploaded to 'members' bot have visibility='public'
 * which prevents them from being found by the advisor bot.
 * 
 * Usage: Load in browser once, then delete this file
 */

// Load WordPress
require_once dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) . '/wp-load.php';

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( 'Keine Berechtigung' );
}

echo "<h1>🔧 Fix Chunk Visibility</h1>";
echo "<hr>";

global $wpdb;

$chunks_table = $wpdb->prefix . 'dcb_chunks';
$docs_table = $wpdb->prefix . 'dcb_docs';

// Get current state
echo "<h2>Aktueller Status</h2>";

$mismatches = $wpdb->get_results( "
	SELECT 
		d.id as doc_id,
		d.title,
		d.bot,
		COUNT(c.id) as chunk_count,
		c.visibility as chunk_visibility
	FROM {$docs_table} d
	LEFT JOIN {$chunks_table} c ON d.id = c.doc_id
	WHERE d.bot = 'members' AND c.visibility = 'public'
	GROUP BY d.id, c.visibility
" );

if ( empty( $mismatches ) ) {
	echo "<p style='color: green;'>✅ Keine Probleme gefunden! Alle Chunks haben die korrekte Visibility.</p>";
	echo "<hr>";
	echo "<p><a href='admin.php?page=dual-chatbot-settings&tab=knowledge'>← Zurück zur Wissensverwaltung</a></p>";
	exit;
}

echo "<p style='color: orange;'>⚠️ Gefunden: " . count( $mismatches ) . " Dokumente mit falscher Chunk-Visibility</p>";

echo "<table border='1' cellpadding='10' style='border-collapse: collapse; margin-bottom: 20px;'>";
echo "<tr style='background: #f0f0f0;'>";
echo "<th>Doc ID</th><th>Titel</th><th>Bot</th><th>Chunks</th><th>Chunk Visibility</th>";
echo "</tr>";

foreach ( $mismatches as $row ) {
	echo "<tr>";
	echo "<td>{$row->doc_id}</td>";
	echo "<td>" . esc_html( $row->title ) . "</td>";
	echo "<td><strong>{$row->bot}</strong></td>";
	echo "<td>{$row->chunk_count}</td>";
	echo "<td style='color: red;'>{$row->chunk_visibility} ❌ (sollte: members)</td>";
	echo "</tr>";
}
echo "</table>";

// Fix it
if ( isset( $_GET['fix'] ) && $_GET['fix'] === 'yes' ) {
	echo "<h2>🔧 Repariere Visibility...</h2>";
	
	// Update all chunks where document bot='members' but chunk visibility='public'
	$updated = $wpdb->query( "
		UPDATE {$chunks_table} c
		INNER JOIN {$docs_table} d ON c.doc_id = d.id
		SET c.visibility = 'members'
		WHERE d.bot = 'members' AND c.visibility = 'public'
	" );
	
	if ( $updated === false ) {
		echo "<p style='color: red;'>❌ Fehler beim Update: " . $wpdb->last_error . "</p>";
	} else {
		echo "<p style='color: green;'>✅ <strong>{$updated} Chunks</strong> aktualisiert!</p>";
		echo "<p>Die Chunks sind jetzt korrekt mit <code>visibility='members'</code> markiert.</p>";
		
		// Also update documents visibility for consistency
		$updated_docs = $wpdb->query( "
			UPDATE {$docs_table}
			SET visibility = 'members'
			WHERE bot = 'members' AND visibility = 'public'
		" );
		
		if ( $updated_docs ) {
			echo "<p style='color: green;'>✅ <strong>{$updated_docs} Dokumente</strong> ebenfalls aktualisiert.</p>";
		}
		
		echo "<hr>";
		echo "<h2>🎉 Fertig!</h2>";
		echo "<p><strong>Nächster Schritt:</strong> Testen Sie den Chatbot erneut!</p>";
		echo "<p>Die hochgeladenen Statuten sollten jetzt im Berater-Chat verfügbar sein.</p>";
	}
} else {
	echo "<hr>";
	echo "<h2>⚠️ Bereit zum Reparieren?</h2>";
	echo "<p>Dies wird die <code>visibility</code> aller betroffenen Chunks von <code>'public'</code> auf <code>'members'</code> ändern.</p>";
	echo "<p><strong>Aktion:</strong> UPDATE dcb_chunks SET visibility='members' WHERE bot='members'</p>";
	echo "<p><a href='?fix=yes' style='display: inline-block; background: #2271b1; color: white; padding: 10px 20px; text-decoration: none; border-radius: 3px;'>✅ Ja, jetzt reparieren</a></p>";
	echo "<p><a href='admin.php?page=dual-chatbot-settings&tab=knowledge'>← Abbrechen</a></p>";
}

echo "<hr>";
echo "<p><em>Hinweis: Nach dem Fix können Sie diese Datei löschen.</em></p>";
echo "<p><em>Zeitstempel: " . date( 'Y-m-d H:i:s' ) . "</em></p>";
