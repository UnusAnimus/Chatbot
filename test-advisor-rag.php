<?php
/**
 * Test Advisor RAG Integration
 * 
 * Usage: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/test-advisor-rag.php
 */

// Load WordPress
require_once dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) . '/wp-load.php';

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( 'Keine Berechtigung' );
}

echo "<h1>🧪 Test Advisor RAG Integration</h1>";
echo "<hr>";

// Load REST API class
require_once plugin_dir_path( __FILE__ ) . 'includes/rest-api.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/core/Embeddings/ProviderInterface.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/core/Embeddings/OpenAIEmbeddingsProvider.php';

$test_message = "Kennst du die Statuten von Alina-Tutzer?";

echo "<h2>Test-Nachricht</h2>";
echo "<p><strong>" . esc_html( $test_message ) . "</strong></p>";
echo "<hr>";

// Get API key
$api_key = get_option( 'dual_chatbot_openai_api_key', '' );

if ( empty( $api_key ) ) {
	echo "<p style='color: red;'>❌ Kein OpenAI API Key gefunden!</p>";
	exit;
}

echo "<p>✅ API Key gefunden: " . substr( $api_key, 0, 8 ) . "...</p>";

try {
	// Create embedding
	$provider = new \DualChatbot\Embeddings\OpenAIEmbeddingsProvider( $api_key );
	$embeddings = $provider->embed( array( $test_message ) );
	$query_embedding = $embeddings[0];
	
	echo "<p>✅ Embedding erstellt (Dimension: " . count( $query_embedding ) . ")</p>";
	echo "<hr>";
	
	// Test get_similar_chunks
	echo "<h2>Test 1: get_similar_chunks mit context='advisor'</h2>";
	
	global $wpdb;
	$chunks_table = $wpdb->prefix . 'dcb_chunks';
	$embeddings_table = $wpdb->prefix . 'dcb_embeddings';
	$docs_table = $wpdb->prefix . 'dcb_docs';
	
	// Check what bot types exist
	$bot_types = $wpdb->get_col( "SELECT DISTINCT bot FROM {$docs_table}" );
	echo "<p><strong>Vorhandene Bot-Typen:</strong> " . implode( ', ', $bot_types ) . "</p>";
	
	// Check members docs
	$members_docs = $wpdb->get_results( "
		SELECT id, title, bot, status, visibility
		FROM {$docs_table}
		WHERE bot = 'members'
	" );
	
	echo "<p><strong>Members-Dokumente:</strong></p>";
	echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
	echo "<tr><th>ID</th><th>Titel</th><th>Bot</th><th>Status</th><th>Visibility</th></tr>";
	foreach ( $members_docs as $doc ) {
		echo "<tr>";
		echo "<td>{$doc->id}</td>";
		echo "<td>" . esc_html( $doc->title ) . "</td>";
		echo "<td><strong>{$doc->bot}</strong></td>";
		echo "<td>{$doc->status}</td>";
		echo "<td>{$doc->visibility}</td>";
		echo "</tr>";
	}
	echo "</table>";
	echo "<hr>";
	
	// Now test the actual query
	echo "<h2>Test 2: SQL-Query mit bot='members'</h2>";
	
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT c.id, c.text as chunk_text, e.vector_blob as embedding, d.title, d.bot
		 FROM {$chunks_table} c
		 INNER JOIN {$embeddings_table} e ON c.id = e.chunk_id
		 INNER JOIN {$docs_table} d ON c.doc_id = d.id
		 WHERE d.bot = %s AND d.status = 'processed'",
		'members'
	), ARRAY_A );
	
	echo "<p><strong>Gefundene Chunks:</strong> " . count( $rows ) . "</p>";
	
	if ( empty( $rows ) ) {
		echo "<p style='color: red;'>❌ KEINE CHUNKS GEFUNDEN mit bot='members'!</p>";
		
		// Try without bot filter
		echo "<h3>Alternative: Alle Chunks (ohne Bot-Filter)</h3>";
		$all_rows = $wpdb->get_results( "
			SELECT c.id, d.title, d.bot, d.status
			FROM {$chunks_table} c
			INNER JOIN {$embeddings_table} e ON c.id = e.chunk_id
			INNER JOIN {$docs_table} d ON c.doc_id = d.id
			LIMIT 10
		", ARRAY_A );
		
		echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
		echo "<tr><th>Chunk ID</th><th>Dokument</th><th>Bot</th><th>Status</th></tr>";
		foreach ( $all_rows as $row ) {
			echo "<tr>";
			echo "<td>{$row['id']}</td>";
			echo "<td>" . esc_html( $row['title'] ) . "</td>";
			echo "<td><strong>{$row['bot']}</strong></td>";
			echo "<td>{$row['status']}</td>";
			echo "</tr>";
		}
		echo "</table>";
	} else {
		echo "<p style='color: green;'>✅ Chunks gefunden! Berechne Similarity...</p>";
		
		// Calculate similarities using unpack like the real code
		$scores = array();
		$debug_info = array();
		foreach ( $rows as $row ) {
			// Use unpack('f*') to deserialize binary float data
			$unpacked = unpack( 'f*', $row['embedding'] );
			$stored_vector = $unpacked ? array_values( $unpacked ) : array();
			
			$debug_info[] = array(
				'chunk_id' => $row['id'],
				'embedding_length' => strlen( $row['embedding'] ),
				'is_array' => is_array( $stored_vector ) && count( $stored_vector ) > 0,
				'vector_dims' => is_array( $stored_vector ) ? count( $stored_vector ) : 'N/A',
				'first_bytes' => substr( $row['embedding'], 0, 100 ),
			);
			
			if ( empty( $stored_vector ) || ! is_array( $stored_vector ) ) {
				continue;
			}
			
			// Cosine similarity
			$dot = 0.0;
			$norm1 = 0.0;
			$norm2 = 0.0;
			$len = min( count( $query_embedding ), count( $stored_vector ) );
			
			for ( $i = 0; $i < $len; $i++ ) {
				$dot += $query_embedding[$i] * $stored_vector[$i];
				$norm1 += $query_embedding[$i] * $query_embedding[$i];
				$norm2 += $stored_vector[$i] * $stored_vector[$i];
			}
			
			if ( $norm1 > 0 && $norm2 > 0 ) {
				$similarity = $dot / ( sqrt( $norm1 ) * sqrt( $norm2 ) );
				$scores[] = array(
					'chunk_id' => $row['id'],
					'doc_title' => $row['title'],
					'similarity' => $similarity,
					'text_preview' => substr( $row['chunk_text'], 0, 150 ) . '...',
				);
			}
		}
		
		// Debug: Show embedding info
		echo "<h3>🐛 Debug: Embedding-Informationen</h3>";
		echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
		echo "<tr><th>Chunk ID</th><th>Embedding Länge</th><th>Is Array?</th><th>Vector Dims</th><th>Erste Bytes</th></tr>";
		foreach ( array_slice( $debug_info, 0, 5 ) as $info ) {
			echo "<tr>";
			echo "<td>{$info['chunk_id']}</td>";
			echo "<td>" . number_format( $info['embedding_length'] ) . "</td>";
			echo "<td>" . ( $info['is_array'] ? '✅ Ja' : '❌ Nein' ) . "</td>";
			echo "<td>{$info['vector_dims']}</td>";
			echo "<td><small>" . esc_html( $info['first_bytes'] ) . "</small></td>";
			echo "</tr>";
		}
		echo "</table>";
		
		echo "<p><strong>Gefundene Scores:</strong> " . count( $scores ) . "</p>";
		
		// Sort by similarity
		usort( $scores, function( $a, $b ) {
			return $b['similarity'] <=> $a['similarity'];
		} );
		
		// Show top 5
		echo "<h3>Top 5 ähnlichste Chunks:</h3>";
		echo "<table border='1' cellpadding='8' style='border-collapse: collapse; width: 100%;'>";
		echo "<tr><th>Rang</th><th>Chunk ID</th><th>Dokument</th><th>Similarity</th><th>Text-Vorschau</th></tr>";
		
		foreach ( array_slice( $scores, 0, 5 ) as $idx => $result ) {
			$color = $result['similarity'] > 0.7 ? 'green' : ( $result['similarity'] > 0.5 ? 'orange' : 'red' );
			echo "<tr>";
			echo "<td>" . ( $idx + 1 ) . "</td>";
			echo "<td>{$result['chunk_id']}</td>";
			echo "<td>" . esc_html( $result['doc_title'] ) . "</td>";
			echo "<td><strong style='color: {$color};'>" . number_format( $result['similarity'], 4 ) . "</strong></td>";
			echo "<td><small>" . esc_html( $result['text_preview'] ) . "</small></td>";
			echo "</tr>";
		}
		echo "</table>";
	}
	
} catch ( Exception $e ) {
	echo "<p style='color: red;'>❌ Fehler: " . esc_html( $e->getMessage() ) . "</p>";
	echo "<pre>" . esc_html( $e->getTraceAsString() ) . "</pre>";
}

echo "<hr>";
echo "<h2>💡 Zusammenfassung</h2>";
echo "<p>Wenn keine Chunks mit bot='members' gefunden werden, liegt das Problem bei:</p>";
echo "<ul>";
echo "<li>Dokumente haben falschen bot-Wert</li>";
echo "<li>Dokumente haben status != 'processed'</li>";
echo "<li>Keine Embeddings für die Chunks erstellt</li>";
echo "</ul>";

echo "<p><a href='debug-rag-search.php'>← Zurück zu RAG Debug</a></p>";
