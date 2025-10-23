<!DOCTYPE html>
<html>
<head>
	<meta charset="UTF-8">
	<title>Test Upload Direkt</title>
	<style>
		body { font-family: Arial; max-width: 800px; margin: 50px auto; padding: 20px; }
		.success { color: green; font-weight: bold; }
		.error { color: red; font-weight: bold; }
		pre { background: #f5f5f5; padding: 15px; border-radius: 5px; }
		input[type=file] { margin: 10px 0; }
		button { padding: 10px 20px; background: #0073aa; color: white; border: none; border-radius: 5px; cursor: pointer; }
	</style>
</head>
<body>
	<h1>🧪 Test: Direkter Upload</h1>
	
	<?php
	require_once __DIR__ . '/../../../wp-load.php';
	
	// Check if RAG REST API is registered
	echo "<h2>1. REST API Route Check</h2>";
	
	$routes = rest_get_server()->get_routes();
	
	$upload_route_exists = isset( $routes['/dual-chatbot/v1/upload'] );
	$docs_route_exists = isset( $routes['/dual-chatbot/v1/docs'] );
	
	if ( $upload_route_exists ) {
		echo "<p class='success'>✅ Upload-Route '/dual-chatbot/v1/upload' ist registriert</p>";
		echo "<pre>" . print_r( $routes['/dual-chatbot/v1/upload'], true ) . "</pre>";
	} else {
		echo "<p class='error'>❌ Upload-Route '/dual-chatbot/v1/upload' NICHT registriert!</p>";
		echo "<p>Verfügbare dual-chatbot Routes:</p>";
		echo "<ul>";
		foreach ( $routes as $route => $handlers ) {
			if ( strpos( $route, 'dual-chatbot' ) !== false ) {
				echo "<li><code>{$route}</code></li>";
			}
		}
		echo "</ul>";
	}
	
	if ( $docs_route_exists ) {
		echo "<p class='success'>✅ Docs-Route '/dual-chatbot/v1/docs' ist registriert</p>";
	} else {
		echo "<p class='error'>❌ Docs-Route '/dual-chatbot/v1/docs' NICHT registriert!</p>";
	}
	
	// Check if class exists
	echo "<h2>2. Class Check</h2>";
	
	if ( class_exists( 'Dual_Chatbot_RAG_REST_API' ) ) {
		echo "<p class='success'>✅ Dual_Chatbot_RAG_REST_API class existiert</p>";
		
		$instance = Dual_Chatbot_RAG_REST_API::get_instance();
		echo "<p>Instance: " . get_class( $instance ) . "</p>";
		
		// Check if routes are registered
		$reflection = new ReflectionClass( $instance );
		$method = $reflection->getMethod( 'register_routes' );
		echo "<p>register_routes() method: " . ( $method ? '✅ EXISTS' : '❌ MISSING' ) . "</p>";
		
	} else {
		echo "<p class='error'>❌ Dual_Chatbot_RAG_REST_API class NICHT gefunden!</p>";
	}
	
	// Manual upload test
	echo "<h2>3. Manueller Upload Test</h2>";
	
	if ( isset( $_FILES['test_file'] ) && $_FILES['test_file']['error'] === UPLOAD_ERR_OK ) {
		echo "<div style='border: 1px solid #ddd; padding: 15px; margin: 15px 0; border-radius: 5px;'>";
		echo "<h3>Upload wird verarbeitet...</h3>";
		
		global $wpdb;
		
		$file = $_FILES['test_file'];
		$filename = sanitize_file_name( $file['name'] );
		
		echo "<p>Dateiname: <strong>{$filename}</strong></p>";
		echo "<p>Größe: " . number_format( $file['size'] / 1024, 2 ) . " KB</p>";
		echo "<p>MIME Type: {$file['type']}</p>";
		
		try {
			// Save file
			$upload_dir = wp_upload_dir();
			$target_dir = trailingslashit( $upload_dir['basedir'] ) . 'dual-chatbot/';
			
			if ( ! file_exists( $target_dir ) ) {
				wp_mkdir_p( $target_dir );
			}
			
			$target_path = $target_dir . $filename;
			
			if ( move_uploaded_file( $file['tmp_name'], $target_path ) ) {
				echo "<p class='success'>✅ Datei gespeichert: {$target_path}</p>";
				
				// Extract text
				$content = '';
				if ( strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ) === 'pdf' ) {
					// Try to extract PDF text
					if ( class_exists( 'Dual_Chatbot_RAG_REST_API' ) ) {
						$rag_api = Dual_Chatbot_RAG_REST_API::get_instance();
						$reflection = new ReflectionClass( $rag_api );
						$method = $reflection->getMethod( 'extract_pdf_text' );
						$method->setAccessible( true );
						$content = $method->invoke( $rag_api, $target_path );
						
						echo "<p class='success'>✅ PDF-Text extrahiert: " . strlen( $content ) . " Zeichen</p>";
						echo "<p>Vorschau (erste 500 Zeichen):</p>";
						echo "<pre>" . htmlspecialchars( mb_substr( $content, 0, 500 ) ) . "...</pre>";
					} else {
						$content = file_get_contents( $target_path );
					}
				} else {
					$content = file_get_contents( $target_path );
					echo "<p class='success'>✅ Text gelesen: " . strlen( $content ) . " Zeichen</p>";
				}
				
				// Insert into database
				$result = $wpdb->insert(
					$wpdb->prefix . 'chatbot_knowledge',
					array(
						'title'       => $filename,
						'content'     => $content,
						'bot_type'    => 'advisor',
						'visibility'  => 'members',
						'uploaded_at' => current_time( 'mysql' ),
					),
					array( '%s', '%s', '%s', '%s', '%s' )
				);
				
				if ( $result ) {
					$doc_id = $wpdb->insert_id;
					echo "<p class='success'>✅ Dokument in DB gespeichert (ID: {$doc_id})</p>";
					
					// Create queue job
					$job_data = array(
						'document_id' => $doc_id,
						'filename'    => $filename,
						'bot_type'    => 'advisor',
						'content'     => $content,
					);
					
					$job_result = $wpdb->insert(
						$wpdb->prefix . 'dcb_queue',
						array(
							'job_type'     => 'create_chunks',
							'payload_json' => wp_json_encode( $job_data ),
							'status'       => 'pending',
							'created_at'   => current_time( 'mysql' ),
						),
						array( '%s', '%s', '%s', '%s' )
					);
					
					if ( $job_result ) {
						$job_id = $wpdb->insert_id;
						echo "<p class='success'>✅ Queue-Job erstellt (ID: {$job_id})</p>";
						echo "<p><a href='check-last-upload.php?process=1'>→ Queue jetzt verarbeiten</a></p>";
					} else {
						echo "<p class='error'>❌ Queue-Job konnte nicht erstellt werden: " . $wpdb->last_error . "</p>";
					}
					
				} else {
					echo "<p class='error'>❌ DB-Insert fehlgeschlagen: " . $wpdb->last_error . "</p>";
				}
				
				// Cleanup
				wp_delete_file( $target_path );
				
			} else {
				echo "<p class='error'>❌ Datei konnte nicht gespeichert werden</p>";
			}
			
		} catch ( Exception $e ) {
			echo "<p class='error'>❌ Fehler: " . $e->getMessage() . "</p>";
			echo "<pre>" . $e->getTraceAsString() . "</pre>";
		}
		
		echo "</div>";
	}
	?>
	
	<form method="post" enctype="multipart/form-data">
		<h3>Datei hochladen</h3>
		<input type="file" name="test_file" accept=".pdf,.txt,.docx" required>
		<br>
		<button type="submit">Hochladen & Testen</button>
	</form>
	
	<h2>4. Debug Info</h2>
	<p><strong>REST Base:</strong> <?php echo rest_url(); ?></p>
	<p><strong>Upload URL:</strong> <?php echo rest_url( 'dual-chatbot/v1/upload' ); ?></p>
	<p><strong>Docs URL:</strong> <?php echo rest_url( 'dual-chatbot/v1/docs' ); ?></p>
	<p><strong>Nonce:</strong> <?php echo wp_create_nonce( 'wp_rest' ); ?></p>
	
</body>
</html>
