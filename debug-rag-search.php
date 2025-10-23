<?php
/**
 * Debug RAG search - test if embeddings work correctly.
 * 
 * Usage: Open in browser: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/debug-rag-search.php
 */

// Load WordPress
require_once dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) . '/wp-load.php';

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( 'Keine Berechtigung' );
}

echo "<h1>🔍 RAG-Suche Debuggen</h1>";
echo "<hr>";

global $wpdb;

$chunks_table = $wpdb->prefix . 'dcb_chunks';
$embeddings_table = $wpdb->prefix . 'dcb_embeddings';
$docs_table = $wpdb->prefix . 'dcb_docs';

// Check chunks
echo "<h2>1️⃣ Chunks in Datenbank</h2>";
$chunks = $wpdb->get_results( "
	SELECT c.*, d.title, d.bot
	FROM {$chunks_table} c
	LEFT JOIN {$docs_table} d ON c.doc_id = d.id
	ORDER BY c.doc_id, c.seq
" );

if ( empty( $chunks ) ) {
	echo "<p style='color: red;'>❌ <strong>KEINE CHUNKS GEFUNDEN!</strong></p>";
} else {
	echo "<p>✅ <strong>" . count( $chunks ) . " Chunks gefunden</strong></p>";
	
	echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%; margin-bottom: 20px;'>";
	echo "<tr style='background: #f0f0f0;'>";
	echo "<th>Chunk ID</th><th>Doc</th><th>Bot</th><th>Seq</th><th>Text (erste 100 Zeichen)</th><th>Tokens</th><th>Visibility</th>";
	echo "</tr>";
	
	foreach ( $chunks as $chunk ) {
		$preview = substr( $chunk->text, 0, 100 ) . '...';
		echo "<tr>";
		echo "<td>{$chunk->id}</td>";
		echo "<td>" . esc_html( $chunk->title ) . "</td>";
		echo "<td><strong>{$chunk->bot}</strong></td>";
		echo "<td>{$chunk->seq}</td>";
		echo "<td><small>" . esc_html( $preview ) . "</small></td>";
		echo "<td>{$chunk->token_count}</td>";
		echo "<td>{$chunk->visibility}</td>";
		echo "</tr>";
	}
	echo "</table>";
}

echo "<hr>";

// Check embeddings
echo "<h2>2️⃣ Embeddings in Datenbank</h2>";
$embeddings = $wpdb->get_results( "
	SELECT e.*, c.doc_id, d.title
	FROM {$embeddings_table} e
	LEFT JOIN {$chunks_table} c ON e.chunk_id = c.id
	LEFT JOIN {$docs_table} d ON c.doc_id = d.id
	ORDER BY e.chunk_id
" );

if ( empty( $embeddings ) ) {
	echo "<p style='color: red;'>❌ <strong>KEINE EMBEDDINGS GEFUNDEN!</strong></p>";
	echo "<p>Das ist das Problem! Ohne Embeddings kann die RAG-Suche nicht funktionieren.</p>";
} else {
	echo "<p>✅ <strong>" . count( $embeddings ) . " Embeddings gefunden</strong></p>";
	
	echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%;'>";
	echo "<tr style='background: #f0f0f0;'>";
	echo "<th>Chunk ID</th><th>Dokument</th><th>Provider</th><th>Dimensions</th><th>Vector Size</th>";
	echo "</tr>";
	
	foreach ( $embeddings as $emb ) {
		$vector_size = strlen( $emb->vector_blob );
		echo "<tr>";
		echo "<td>{$emb->chunk_id}</td>";
		echo "<td>" . esc_html( $emb->title ) . "</td>";
		echo "<td>{$emb->provider}</td>";
		echo "<td>{$emb->dims}</td>";
		echo "<td>" . number_format( $vector_size ) . " bytes</td>";
		echo "</tr>";
	}
	echo "</table>";
}

echo "<hr>";

// Test RAG search with a test query
echo "<h2>3️⃣ Test RAG-Suche</h2>";

$test_queries = array(
	'Vereinszweck' => 'Was ist der Zweck des Vereins?',
	'Statuten' => 'Welche Statuten gibt es?',
	'Alexander Kraetschmer' => 'Gibt es Statuten von Alexander Kraetschmer?',
);

foreach ( $test_queries as $label => $query ) {
	echo "<h3>Test: \"{$query}\"</h3>";
	
	// Load required files
	require_once plugin_dir_path( __FILE__ ) . 'includes/core/Embeddings/ProviderInterface.php';
	require_once plugin_dir_path( __FILE__ ) . 'includes/core/Embeddings/OpenAIEmbeddingsProvider.php';
	
	// Get OpenAI API key
	$api_key = get_option( 'dual_chatbot_openai_api_key', '' );
	
	if ( empty( $api_key ) ) {
		echo "<p style='color: red;'>❌ Kein OpenAI API Key gefunden!</p>";
		break;
	}
	
	echo "<p>✅ API Key vorhanden: " . substr( $api_key, 0, 8 ) . "...</p>";
	
	try {
		// Create embedding for query
		$provider = new \DualChatbot\Embeddings\OpenAIEmbeddingsProvider( $api_key );
		$query_embeddings = $provider->embed( array( $query ) );
		
		if ( empty( $query_embeddings ) ) {
			echo "<p style='color: red;'>❌ Konnte kein Embedding für Query erstellen</p>";
			continue;
		}
		
		echo "<p>✅ Query Embedding erstellt (Dimension: " . count( $query_embeddings[0] ) . ")</p>";
		
		// Search for similar chunks using cosine similarity
		$query_vector = $query_embeddings[0];
		
		// Get all embeddings and calculate similarity
		$results = array();
		foreach ( $embeddings as $emb ) {
			// Decode vector from blob
			$stored_vector = json_decode( $emb->vector_blob, true );
			
			if ( ! is_array( $stored_vector ) || count( $stored_vector ) !== count( $query_vector ) ) {
				continue;
			}
			
			// Calculate cosine similarity
			$dot_product = 0;
			$query_magnitude = 0;
			$stored_magnitude = 0;
			
			for ( $i = 0; $i < count( $query_vector ); $i++ ) {
				$dot_product += $query_vector[ $i ] * $stored_vector[ $i ];
				$query_magnitude += $query_vector[ $i ] * $query_vector[ $i ];
				$stored_magnitude += $stored_vector[ $i ] * $stored_vector[ $i ];
			}
			
			$query_magnitude = sqrt( $query_magnitude );
			$stored_magnitude = sqrt( $stored_magnitude );
			
			if ( $query_magnitude > 0 && $stored_magnitude > 0 ) {
				$similarity = $dot_product / ( $query_magnitude * $stored_magnitude );
				
				$results[] = array(
					'chunk_id' => $emb->chunk_id,
					'doc_title' => $emb->title,
					'similarity' => $similarity,
				);
			}
		}
		
		// Sort by similarity (descending)
		usort( $results, function( $a, $b ) {
			return $b['similarity'] <=> $a['similarity'];
		} );
		
		// Show top 5 results
		$top_results = array_slice( $results, 0, 5 );
		
		if ( empty( $top_results ) ) {
			echo "<p style='color: red;'>❌ Keine ähnlichen Chunks gefunden</p>";
		} else {
			echo "<p>✅ Top 5 ähnlichste Chunks:</p>";
			echo "<table border='1' cellpadding='8' style='border-collapse: collapse; width: 100%; margin-bottom: 20px;'>";
			echo "<tr style='background: #f0f0f0;'><th>Rang</th><th>Chunk ID</th><th>Dokument</th><th>Similarity Score</th></tr>";
			
			foreach ( $top_results as $idx => $result ) {
				$color = $result['similarity'] > 0.7 ? 'green' : ( $result['similarity'] > 0.5 ? 'orange' : 'red' );
				echo "<tr>";
				echo "<td>" . ( $idx + 1 ) . "</td>";
				echo "<td>{$result['chunk_id']}</td>";
				echo "<td>" . esc_html( $result['doc_title'] ) . "</td>";
				echo "<td><strong style='color: {$color};'>" . number_format( $result['similarity'], 4 ) . "</strong></td>";
				echo "</tr>";
			}
			echo "</table>";
			
			// Show text of top result
			if ( $top_results[0]['similarity'] > 0.5 ) {
				$top_chunk = $wpdb->get_row( $wpdb->prepare(
					"SELECT text FROM {$chunks_table} WHERE id = %d",
					$top_results[0]['chunk_id']
				) );
				
				if ( $top_chunk ) {
					echo "<h4>Text des besten Treffers:</h4>";
					echo "<pre style='background: #f5f5f5; padding: 15px; border: 1px solid #ddd; max-height: 300px; overflow-y: auto; white-space: pre-wrap;'>";
					echo esc_html( $top_chunk->text );
					echo "</pre>";
				}
			}
		}
		
	} catch ( Exception $e ) {
		echo "<p style='color: red;'>❌ Fehler: " . esc_html( $e->getMessage() ) . "</p>";
	}
	
	echo "<hr>";
}

echo "<h2>💡 Zusammenfassung</h2>";

if ( empty( $chunks ) ) {
	echo "<p style='color: red;'><strong>Problem:</strong> Keine Chunks in Datenbank!</p>";
} elseif ( empty( $embeddings ) ) {
	echo "<p style='color: red;'><strong>Problem:</strong> Chunks existieren, aber keine Embeddings! Queue muss neu verarbeitet werden.</p>";
} else {
	echo "<p style='color: green;'><strong>Status:</strong> Chunks und Embeddings vorhanden. RAG-System sollte funktionieren.</p>";
	echo "<p><strong>Mögliche Ursachen für fehlende Antworten:</strong></p>";
	echo "<ul>";
	echo "<li>Bot-Parameter nicht korrekt (faq vs. members)</li>";
	echo "<li>Visibility-Filter blockiert Zugriff</li>";
	echo "<li>System-Prompt verhindert korrekte Antworten</li>";
	echo "<li>Similarity-Threshold zu hoch (keine Treffer über Schwellenwert)</li>";
	echo "</ul>";
}

echo "<hr>";
echo "<p><a href='admin.php?page=dual-chatbot-settings&tab=knowledge'>← Zurück zu Wissensverwaltung</a></p>";
echo "<p><em>Letzter Check: " . date( 'Y-m-d H:i:s' ) . "</em></p>";
