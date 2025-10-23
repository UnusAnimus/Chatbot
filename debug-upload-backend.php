<!DOCTYPE html>
<html>
<head>
	<meta charset="UTF-8">
	<title>Backend Upload Debug</title>
	<style>
		body { font-family: Arial; max-width: 1000px; margin: 50px auto; padding: 20px; }
		.success { color: green; font-weight: bold; }
		.error { color: red; font-weight: bold; }
		.warning { color: orange; font-weight: bold; }
		pre { background: #f5f5f5; padding: 15px; border-radius: 5px; overflow-x: auto; font-size: 11px; }
		.box { border: 2px solid #ddd; padding: 20px; margin: 20px 0; border-radius: 5px; }
		h3 { margin-top: 0; color: #0073aa; }
	</style>
</head>
<body>
	<h1>🔍 Backend Upload Debug</h1>
	
	<?php
	require_once __DIR__ . '/../../../wp-load.php';
	
	if ( ! current_user_can( 'manage_options' ) ) {
		die( '<p class="error">Sie müssen als Administrator eingeloggt sein!</p>' );
	}
	
	global $wpdb;
	
	echo "<div class='box'>";
	echo "<h3>Step 1: Check if handle_upload is being called</h3>";
	
	// Get RAG API instance
	if ( ! class_exists( 'DCB_RAG_Rest_API' ) ) {
		echo "<p class='error'>❌ DCB_RAG_Rest_API class not found!</p>";
		exit;
	}
	
	$rag_api = DCB_RAG_Rest_API::get_instance();
	echo "<p class='success'>✅ RAG API instance created</p>";
	
	// Check if method exists
	$reflection = new ReflectionClass( $rag_api );
	if ( ! $reflection->hasMethod( 'handle_upload' ) ) {
		echo "<p class='error'>❌ handle_upload method not found!</p>";
		exit;
	}
	echo "<p class='success'>✅ handle_upload method exists</p>";
	
	echo "</div>";
	
	// Simulate upload request
	if ( isset( $_FILES['test_file'] ) && $_FILES['test_file']['error'] === UPLOAD_ERR_OK ) {
		
		echo "<div class='box'>";
		echo "<h3>Step 2: Processing Upload...</h3>";
		
		$file = $_FILES['test_file'];
		
		echo "<p><strong>File:</strong> {$file['name']}</p>";
		echo "<p><strong>Size:</strong> " . number_format( $file['size'] / 1024, 2 ) . " KB</p>";
		echo "<p><strong>Type:</strong> {$file['type']}</p>";
		
		// Create mock WP_REST_Request
		$request = new WP_REST_Request( 'POST', '/dual-chatbot/v1/upload' );
		$request->set_param( 'bot', 'advisor' );
		$request->set_param( 'visibility', 'members' );
		$request->set_file_params( array( 'file' => $file ) );
		
		echo "<p class='success'>✅ Mock request created</p>";
		
		// Enable debug logging
		$debug_output = '';
		
		// Call handle_upload
		try {
			echo "<p>Calling handle_upload()...</p>";
			
			// Capture any output
			ob_start();
			$response = $rag_api->handle_upload( $request );
			$output = ob_get_clean();
			
			if ( $output ) {
				echo "<p class='warning'>Output captured:</p>";
				echo "<pre>" . htmlspecialchars( $output ) . "</pre>";
			}
			
			echo "<p class='success'>✅ handle_upload() completed</p>";
			
			// Check response
			if ( is_wp_error( $response ) ) {
				echo "<p class='error'>❌ WP_Error returned!</p>";
				echo "<p><strong>Code:</strong> " . $response->get_error_code() . "</p>";
				echo "<p><strong>Message:</strong> " . $response->get_error_message() . "</p>";
				echo "<pre>" . print_r( $response->get_error_data(), true ) . "</pre>";
			} else {
				echo "<p class='success'>✅ Response is not an error</p>";
				
				$data = $response->get_data();
				echo "<p><strong>Response Data:</strong></p>";
				echo "<pre>" . print_r( $data, true ) . "</pre>";
				
				if ( isset( $data['success'] ) && $data['success'] ) {
					echo "<p class='success'>✅ Upload marked as successful</p>";
					
					if ( isset( $data['uploaded'] ) && is_array( $data['uploaded'] ) ) {
						echo "<p><strong>Uploaded documents:</strong></p>";
						foreach ( $data['uploaded'] as $doc ) {
							echo "<p>- Doc ID: {$doc['doc_id']}, Filename: {$doc['filename']}</p>";
							
							// Check if document exists in DB
							$db_doc = $wpdb->get_row( $wpdb->prepare(
								"SELECT * FROM {$wpdb->prefix}chatbot_knowledge WHERE id = %d",
								$doc['doc_id']
							) );
							
							if ( $db_doc ) {
								echo "<p class='success'>✅ Document found in chatbot_knowledge table</p>";
								echo "<p>Title: {$db_doc->title}</p>";
								echo "<p>Bot Type: {$db_doc->bot_type}</p>";
								echo "<p>Content Length: " . strlen( $db_doc->content ) . " chars</p>";
								
								// Check queue job
								$queue_job = $wpdb->get_row( $wpdb->prepare(
									"SELECT * FROM {$wpdb->prefix}dcb_queue 
									WHERE job_type = 'create_chunks' 
									AND payload_json LIKE %s 
									ORDER BY created_at DESC LIMIT 1",
									'%"document_id":' . $doc['doc_id'] . '%'
								) );
								
								if ( $queue_job ) {
									echo "<p class='success'>✅ Queue job created</p>";
									echo "<p>Job ID: {$queue_job->id}</p>";
									echo "<p>Status: {$queue_job->status}</p>";
									echo "<p>Payload:</p>";
									echo "<pre>" . htmlspecialchars( $queue_job->payload_json ) . "</pre>";
								} else {
									echo "<p class='error'>❌ NO queue job found for this document!</p>";
									echo "<p>This is why chunks are not being created!</p>";
								}
								
							} else {
								echo "<p class='error'>❌ Document NOT found in database!</p>";
							}
						}
					} else {
						echo "<p class='error'>❌ No 'uploaded' array in response!</p>";
					}
					
				} else {
					echo "<p class='error'>❌ Upload not marked as successful</p>";
				}
			}
			
		} catch ( Exception $e ) {
			echo "<p class='error'>❌ Exception thrown!</p>";
			echo "<p><strong>Message:</strong> " . htmlspecialchars( $e->getMessage() ) . "</p>";
			echo "<pre>" . htmlspecialchars( $e->getTraceAsString() ) . "</pre>";
		}
		
		echo "</div>";
		
		// Show all documents
		echo "<div class='box'>";
		echo "<h3>Step 3: All Documents in Database</h3>";
		
		$all_docs = $wpdb->get_results( "
			SELECT k.*, 
				(SELECT COUNT(*) FROM {$wpdb->prefix}rag_chunks WHERE document_id = k.id) as chunks
			FROM {$wpdb->prefix}chatbot_knowledge k 
			ORDER BY uploaded_at DESC 
			LIMIT 10
		" );
		
		if ( empty( $all_docs ) ) {
			echo "<p class='error'>❌ NO documents in database!</p>";
		} else {
			echo "<table border='1' cellpadding='8' style='border-collapse: collapse; width: 100%;'>";
			echo "<tr><th>ID</th><th>Title</th><th>Bot</th><th>Visibility</th><th>Chunks</th><th>Content</th><th>Uploaded</th></tr>";
			foreach ( $all_docs as $doc ) {
				echo "<tr>";
				echo "<td>{$doc->id}</td>";
				echo "<td>{$doc->title}</td>";
				echo "<td>{$doc->bot_type}</td>";
				echo "<td>{$doc->visibility}</td>";
				echo "<td>" . ( $doc->chunks > 0 ? "<span class='success'>{$doc->chunks}</span>" : "<span class='error'>0</span>" ) . "</td>";
				echo "<td>" . strlen( $doc->content ) . " chars</td>";
				echo "<td>{$doc->uploaded_at}</td>";
				echo "</tr>";
			}
			echo "</table>";
		}
		
		echo "</div>";
		
		// Show queue
		echo "<div class='box'>";
		echo "<h3>Step 4: Queue Jobs</h3>";
		
		$queue_jobs = $wpdb->get_results( "
			SELECT * FROM {$wpdb->prefix}dcb_queue 
			ORDER BY created_at DESC 
			LIMIT 10
		" );
		
		if ( empty( $queue_jobs ) ) {
			echo "<p class='error'>❌ NO jobs in queue!</p>";
		} else {
			echo "<table border='1' cellpadding='8' style='border-collapse: collapse; width: 100%;'>";
			echo "<tr><th>ID</th><th>Type</th><th>Status</th><th>Payload</th><th>Error</th><th>Created</th></tr>";
			foreach ( $queue_jobs as $job ) {
				echo "<tr>";
				echo "<td>{$job->id}</td>";
				echo "<td>{$job->job_type}</td>";
				echo "<td>{$job->status}</td>";
				echo "<td><pre style='max-width: 400px; overflow: auto; font-size: 10px;'>" . htmlspecialchars( $job->payload_json ) . "</pre></td>";
				echo "<td>" . htmlspecialchars( $job->last_error ?? '-' ) . "</td>";
				echo "<td>{$job->created_at}</td>";
				echo "</tr>";
			}
			echo "</table>";
		}
		
		echo "</div>";
		
	} else {
		// Show upload form
		echo "<div class='box'>";
		echo "<h3>Step 2: Upload a Test File</h3>";
		echo "<form method='post' enctype='multipart/form-data'>";
		echo "<input type='file' name='test_file' accept='.pdf,.txt,.docx' required>";
		echo "<br><br>";
		echo "<button type='submit' style='padding: 10px 20px; background: #0073aa; color: white; border: none; border-radius: 5px; cursor: pointer;'>Upload & Debug</button>";
		echo "</form>";
		echo "</div>";
	}
	
	// Check debug log
	echo "<div class='box'>";
	echo "<h3>Step 5: Recent Debug Log</h3>";
	
	$log_file = WP_CONTENT_DIR . '/debug.log';
	if ( file_exists( $log_file ) ) {
		$lines = file( $log_file );
		$recent = array_slice( $lines, -30 );
		
		echo "<pre>";
		foreach ( $recent as $line ) {
			if ( stripos( $line, 'upload' ) !== false || stripos( $line, 'queue' ) !== false || stripos( $line, 'chunk' ) !== false ) {
				echo "<strong style='color: blue;'>" . htmlspecialchars( $line ) . "</strong>";
			} else {
				echo htmlspecialchars( $line );
			}
		}
		echo "</pre>";
	} else {
		echo "<p class='warning'>⚠️ debug.log not found</p>";
	}
	
	echo "</div>";
	?>
	
</body>
</html>
