#!/usr/bin/env php
<?php
/**
 * Repariere das Dokument ohne Chunks
 * 
 * Dieses Script findet das letzte hochgeladene Dokument mit 0 Chunks
 * und verarbeitet es erneut.
 */

// Direkter Zugriff via WordPress (nicht CLI)
// Rufe auf via: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/repair-last-upload.php

require_once __DIR__ . '/../../../wp-load.php';

header( 'Content-Type: text/html; charset=utf-8' );
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Upload-Reparatur</title>
    <style>
        body { font-family: system-ui; max-width: 1000px; margin: 20px auto; padding: 20px; }
        pre { background: #f5f5f5; padding: 15px; border-radius: 5px; overflow-x: auto; }
        .success { color: #22c55e; font-weight: bold; }
        .error { color: #ef4444; font-weight: bold; }
        .warning { color: #f59e0b; font-weight: bold; }
        .info { color: #3b82f6; }
        .step { background: #f0f9ff; padding: 15px; margin: 10px 0; border-left: 4px solid #3b82f6; }
    </style>
</head>
<body>
    <h1>🔧 Upload-Reparatur</h1>

<?php

global $wpdb;

// 1. Finde Dokument ohne Chunks
echo "<div class='step'>";
echo "<h3>Step 1: Suche Dokument ohne Chunks</h3>";

$doc = $wpdb->get_row( "
    SELECT k.*, 
           (SELECT COUNT(*) FROM {$wpdb->prefix}rag_chunks c WHERE c.document_id = k.id) as chunk_count
    FROM {$wpdb->prefix}chatbot_knowledge k
    WHERE k.bot_type = 'advisor'
    HAVING chunk_count = 0
    ORDER BY k.id DESC
    LIMIT 1
" );

if ( ! $doc ) {
    echo "<p class='success'>✅ Keine Dokumente ohne Chunks gefunden!</p>";
    echo "<p>Alle Dokumente sind korrekt verarbeitet.</p>";
    echo "</div></body></html>";
    exit;
}

echo "<p class='warning'>⚠️ Gefunden: <strong>{$doc->title}</strong> (ID: {$doc->id})</p>";
echo "<p>Hochgeladen: {$doc->uploaded_at}</p>";
echo "<p>Content-Länge: " . number_format( strlen( $doc->content ) ) . " Zeichen</p>";
echo "</div>";

// 2. Prüfe Content
echo "<div class='step'>";
echo "<h3>Step 2: Content validieren</h3>";

if ( empty( $doc->content ) || trim( $doc->content ) === '' || $doc->content === '[PDF wird verarbeitet...]' ) {
    echo "<p class='warning'>⚠️ Content ist leer oder Placeholder!</p>";
    
    // Versuche PDF neu zu extrahieren
    if ( ! empty( $doc->file_path ) && file_exists( ABSPATH . $doc->file_path ) ) {
        echo "<p class='info'>Versuche PDF neu zu extrahieren...</p>";
        
        $pdf_path = ABSPATH . $doc->file_path;
        $new_content = '';
        
        // Methode 1: Einfache Text-Extraktion
        $pdf_content = file_get_contents( $pdf_path );
        if ( preg_match_all( '/\(([^)]+)\)/', $pdf_content, $matches ) ) {
            foreach ( $matches[1] as $match ) {
                // Decode PDF strings
                $match = preg_replace_callback( '/\\\\(\d{3})/', function( $m ) {
                    return chr( octdec( $m[1] ) );
                }, $match );
                $match = str_replace( array( '\\n', '\\r', '\\t' ), array( "\n", "\r", "\t" ), $match );
                $new_content .= $match . ' ';
            }
        }
        
        if ( strlen( trim( $new_content ) ) > 100 ) {
            echo "<p class='success'>✅ PDF neu extrahiert: " . number_format( strlen( $new_content ) ) . " Zeichen</p>";
            $doc->content = $new_content;
            
            // Update in DB
            $wpdb->update(
                $wpdb->prefix . 'chatbot_knowledge',
                array( 'content' => $new_content ),
                array( 'id' => $doc->id ),
                array( '%s' ),
                array( '%d' )
            );
        } else {
            echo "<p class='error'>❌ Konnte PDF nicht extrahieren!</p>";
            echo "<p>Die PDF ist möglicherweise geschützt, gescannt oder beschädigt.</p>";
            echo "<p><strong>Lösung:</strong> Lade die PDF neu hoch und stelle sicher, dass sie Text-basiert ist (nicht gescannt).</p>";
            echo "</div></body></html>";
            exit;
        }
    } else {
        echo "<p class='error'>❌ PDF-Datei nicht mehr vorhanden!</p>";
        echo "<p>Das Dokument muss neu hochgeladen werden.</p>";
        echo "</div></body></html>";
        exit;
    }
}

echo "<p class='success'>✅ Content vorhanden: " . number_format( strlen( $doc->content ) ) . " Zeichen</p>";
echo "<p>Vorschau (erste 500 Zeichen):</p>";
echo "<pre>" . htmlspecialchars( mb_substr( $doc->content, 0, 500 ) ) . "...</pre>";
echo "</div>";

// 3. Chunking durchführen
echo "<div class='step'>";
echo "<h3>Step 3: Chunks erstellen</h3>";

if ( ! class_exists( 'DCB_Chunking' ) ) {
    require_once __DIR__ . '/includes/chunking.php';
}

try {
    $chunks = DCB_Chunking::chunk_text( $doc->content, 1000, 200 );
    
    echo "<p class='success'>✅ " . count( $chunks ) . " Chunks erstellt</p>";
    
    // Zeige erste 3 Chunks
    echo "<p><strong>Erste 3 Chunks:</strong></p>";
    foreach ( array_slice( $chunks, 0, 3 ) as $i => $chunk ) {
        echo "<div style='background: white; padding: 10px; margin: 5px 0; border: 1px solid #ddd; border-radius: 4px;'>";
        echo "<strong>Chunk " . ( $i + 1 ) . ":</strong><br>";
        echo "<small>" . htmlspecialchars( mb_substr( $chunk['text'], 0, 200 ) ) . "...</small>";
        echo "</div>";
    }
    
} catch ( Exception $e ) {
    echo "<p class='error'>❌ Fehler beim Chunking: " . htmlspecialchars( $e->getMessage() ) . "</p>";
    echo "</div></body></html>";
    exit;
}

echo "</div>";

// 4. Embeddings erstellen
echo "<div class='step'>";
echo "<h3>Step 4: Embeddings erstellen & speichern</h3>";

$api_key = get_option( 'dual_chatbot_openai_api_key', '' );

if ( empty( $api_key ) ) {
    echo "<p class='error'>❌ Kein OpenAI API Key konfiguriert!</p>";
    echo "<p>Gehe zu WP-Admin > Dual Chatbot > Einstellungen > API</p>";
    echo "</div></body></html>";
    exit;
}

echo "<p class='info'>API Key gefunden: " . substr( $api_key, 0, 7 ) . "..." . substr( $api_key, -4 ) . "</p>";
echo "<p>Verarbeite " . count( $chunks ) . " Chunks (kann 1-2 Minuten dauern)...</p>";
echo "<script>console.log('Starting embedding creation...');</script>";

@set_time_limit( 300 );
@ini_set( 'memory_limit', '256M' );

$processed = 0;
$failed = 0;

foreach ( $chunks as $idx => $chunk ) {
    try {
        // Create embedding
        $response = wp_remote_post(
            'https://api.openai.com/v1/embeddings',
            array(
                'headers' => array(
                    'Content-Type'  => 'application/json',
                    'Authorization' => 'Bearer ' . $api_key,
                ),
                'body'    => wp_json_encode( array(
                    'model' => 'text-embedding-3-small',
                    'input' => mb_substr( $chunk['text'], 0, 8000 ),
                ) ),
                'timeout' => 60,
            )
        );
        
        if ( is_wp_error( $response ) ) {
            throw new Exception( $response->get_error_message() );
        }
        
        $status = wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        
        if ( $status !== 200 || empty( $body['data'][0]['embedding'] ) ) {
            $error_msg = isset( $body['error']['message'] ) ? $body['error']['message'] : 'Unknown error';
            throw new Exception( $error_msg );
        }
        
        $embedding = $body['data'][0]['embedding'];
        $embedding_json = wp_json_encode( $embedding );
        
        // Insert into database
        $insert_result = $wpdb->insert(
            $wpdb->prefix . 'rag_chunks',
            array(
                'document_id' => $doc->id,
                'chunk_text'  => $chunk['text'],
                'embedding'   => $embedding_json,
                'bot_type'    => $doc->bot_type,
                'created_at'  => current_time( 'mysql' ),
            ),
            array( '%d', '%s', '%s', '%s', '%s' )
        );
        
        if ( $insert_result ) {
            $processed++;
        } else {
            throw new Exception( 'DB insert failed: ' . $wpdb->last_error );
        }
        
        // Progress update every 10 chunks
        if ( ( $processed + $failed ) % 10 === 0 ) {
            echo "<script>console.log('Progress: " . ( $processed + $failed ) . "/" . count( $chunks ) . "');</script>";
            flush();
        }
        
        // Small delay to avoid rate limiting
        usleep( 50000 ); // 50ms
        
    } catch ( Exception $e ) {
        $failed++;
        echo "<p class='warning'>⚠️ Chunk " . ( $idx + 1 ) . " fehlgeschlagen: " . htmlspecialchars( $e->getMessage() ) . "</p>";
        
        // Save without embedding as fallback
        $wpdb->insert(
            $wpdb->prefix . 'rag_chunks',
            array(
                'document_id' => $doc->id,
                'chunk_text'  => $chunk['text'],
                'embedding'   => null,
                'bot_type'    => $doc->bot_type,
                'created_at'  => current_time( 'mysql' ),
            ),
            array( '%d', '%s', '%s', '%s', '%s' )
        );
    }
}

echo "</div>";

// 5. Ergebnis
echo "<div class='step'>";
echo "<h3>✨ Ergebnis</h3>";

if ( $processed > 0 ) {
    echo "<p class='success'>✅ ERFOLGREICH!</p>";
    echo "<p><strong>Verarbeitete Chunks:</strong> {$processed} / " . count( $chunks ) . "</p>";
    echo "<p><strong>Fehlgeschlagen:</strong> {$failed}</p>";
    
    if ( $failed > 0 ) {
        echo "<p class='warning'>⚠️ Einige Chunks konnten nicht verarbeitet werden, aber das Dokument ist nutzbar.</p>";
    }
    
    echo "<p style='background: #f0fdf4; padding: 15px; border-left: 4px solid #22c55e; margin-top: 20px;'>";
    echo "<strong>🎉 Der Chatbot kann jetzt '{$doc->title}' durchsuchen!</strong><br><br>";
    echo "Teste mit: <em>\"Was steht in § 1 der Statuten?\"</em>";
    echo "</p>";
    
} else {
    echo "<p class='error'>❌ FEHLER: Keine Chunks konnten verarbeitet werden!</p>";
    echo "<p>Mögliche Ursachen:</p>";
    echo "<ul>";
    echo "<li>OpenAI API Key ungültig</li>";
    echo "<li>Rate Limit erreicht</li>";
    echo "<li>Netzwerkprobleme</li>";
    echo "</ul>";
}

echo "</div>";

?>

<div style="margin-top: 30px; padding: 15px; background: #f9fafb; border-radius: 5px;">
    <h3>📚 Nächste Schritte</h3>
    <ol>
        <li>Gehe zurück zu <a href="/wordpress/wp-admin/admin.php?page=dual-chatbot-settings&tab=knowledge">Wissens-DB</a></li>
        <li>Aktualisiere die Seite (F5) - Du solltest jetzt Chunks sehen</li>
        <li>Teste den Chatbot mit einer Frage zu den Statuten</li>
        <li>Lade weitere PDFs hoch (EINZELN, nicht mehrere auf einmal!)</li>
    </ol>
</div>

</body>
</html>
