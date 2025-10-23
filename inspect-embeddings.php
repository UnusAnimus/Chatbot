<?php
/**
 * Direct database inspection of embeddings
 */

require_once dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) . '/wp-load.php';

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( 'Keine Berechtigung' );
}

echo "<h1>🔍 Direkter Datenbank-Check: Embeddings</h1>";
echo "<hr>";

global $wpdb;
$embeddings_table = $wpdb->prefix . 'dcb_embeddings';

// Get one embedding
$sample = $wpdb->get_row( "SELECT * FROM {$embeddings_table} LIMIT 1", ARRAY_A );

if ( ! $sample ) {
	echo "<p style='color: red;'>Keine Embeddings gefunden!</p>";
	exit;
}

echo "<h2>Sample Embedding (Chunk ID: {$sample['chunk_id']})</h2>";
echo "<table border='1' cellpadding='10' style='border-collapse: collapse;'>";
echo "<tr><th>Feld</th><th>Wert</th></tr>";

foreach ( $sample as $key => $value ) {
	if ( $key === 'vector_blob' ) {
		echo "<tr><td><strong>{$key}</strong></td><td>";
		echo "<strong>Länge:</strong> " . strlen( $value ) . " bytes<br>";
		echo "<strong>Erste 100 Bytes (hex):</strong><br><code>" . bin2hex( substr( $value, 0, 100 ) ) . "</code><br>";
		echo "<strong>Erste 100 Bytes (raw):</strong><br><code>" . esc_html( substr( $value, 0, 100 ) ) . "</code><br>";
		
		// Test verschiedene Deserialisierungs-Methoden
		echo "<br><strong>Tests:</strong><br>";
		
		// Test 1: json_decode
		$test1 = json_decode( $value, true );
		echo "1. json_decode: " . ( is_array( $test1 ) ? "<span style='color:green'>✅ Erfolg (" . count( $test1 ) . " Elemente)</span>" : "<span style='color:red'>❌ Fehlgeschlagen</span>" ) . "<br>";
		
		// Test 2: unserialize
		$test2 = @unserialize( $value );
		echo "2. unserialize: " . ( is_array( $test2 ) ? "<span style='color:green'>✅ Erfolg (" . count( $test2 ) . " Elemente)</span>" : "<span style='color:red'>❌ Fehlgeschlagen</span>" ) . "<br>";
		
		// Test 3: unpack('f*')
		$test3 = @unpack( 'f*', $value );
		echo "3. unpack('f*'): " . ( is_array( $test3 ) && count( $test3 ) > 0 ? "<span style='color:green'>✅ Erfolg (" . count( $test3 ) . " Elemente)</span>" : "<span style='color:red'>❌ Fehlgeschlagen</span>" ) . "<br>";
		
		// Test 4: Check if it starts with JSON
		if ( substr( $value, 0, 1 ) === '[' ) {
			echo "4. Starts with '[': <span style='color:green'>✅ Scheint JSON Array zu sein</span><br>";
		} elseif ( substr( $value, 0, 2 ) === 'a:' ) {
			echo "4. Starts with 'a:': <span style='color:green'>✅ Scheint serialized PHP zu sein</span><br>";
		} else {
			$first_byte = ord( substr( $value, 0, 1 ) );
			echo "4. First byte: 0x" . dechex( $first_byte ) . " (decimal: {$first_byte})<br>";
		}
		
		// If json_decode worked, show first 5 values
		if ( is_array( $test1 ) && count( $test1 ) > 0 ) {
			echo "<br><strong>Erste 5 Werte (JSON):</strong><br>";
			echo "<code>" . implode( ', ', array_slice( $test1, 0, 5 ) ) . "</code>";
		}
		
		// If unpack worked, show first 5 values
		if ( is_array( $test3 ) && count( $test3 ) > 0 ) {
			echo "<br><strong>Erste 5 Werte (unpack):</strong><br>";
			echo "<code>" . implode( ', ', array_slice( $test3, 0, 5 ) ) . "</code>";
		}
		
		echo "</td></tr>";
	} else {
		echo "<tr><td><strong>{$key}</strong></td><td>" . esc_html( $value ) . "</td></tr>";
	}
}

echo "</table>";

echo "<hr>";
echo "<h2>💡 Empfehlung</h2>";
echo "<p>Basierend auf den Tests oben wird die korrekte Deserialisierungs-Methode angezeigt.</p>";
echo "<p><a href='test-advisor-rag.php'>← Zurück zum RAG-Test</a></p>";
