<!DOCTYPE html>
<html>
<head>
	<meta charset="UTF-8">
	<title>Upload System Test</title>
	<style>
		body { font-family: Arial; max-width: 900px; margin: 50px auto; padding: 20px; }
		.success { color: green; font-weight: bold; }
		.error { color: red; font-weight: bold; }
		.warning { color: orange; font-weight: bold; }
		.box { border: 1px solid #ddd; padding: 15px; margin: 15px 0; border-radius: 5px; background: #f9f9f9; }
		button { padding: 10px 20px; background: #0073aa; color: white; border: none; border-radius: 5px; cursor: pointer; margin: 5px; }
		button:hover { background: #005a87; }
		pre { background: #f5f5f5; padding: 10px; border-radius: 3px; overflow-x: auto; font-size: 12px; }
	</style>
</head>
<body>
	<h1>✅ Upload System - Final Test</h1>
	
	<?php
	require_once __DIR__ . '/../../../wp-load.php';
	
	echo "<div class='box'>";
	echo "<h2>1. System Status</h2>";
	
	$all_ok = true;
	
	// Check DCB_RAG_Rest_API
	if ( class_exists( 'DCB_RAG_Rest_API' ) ) {
		echo "<p class='success'>✅ DCB_RAG_Rest_API class loaded</p>";
	} else {
		echo "<p class='error'>❌ DCB_RAG_Rest_API class NOT found!</p>";
		$all_ok = false;
	}
	
	// Check DCB_Queue_Worker
	if ( class_exists( 'DCB_Queue_Worker' ) ) {
		echo "<p class='success'>✅ DCB_Queue_Worker class loaded</p>";
		
		// Check create_chunks_job method
		$reflection = new ReflectionClass( 'DCB_Queue_Worker' );
		$methods = $reflection->getMethods();
		$has_method = false;
		foreach ( $methods as $method ) {
			if ( $method->getName() === 'create_chunks_job' ) {
				$has_method = true;
				break;
			}
		}
		
		if ( $has_method ) {
			echo "<p class='success'>✅ create_chunks_job() method exists</p>";
		} else {
			echo "<p class='error'>❌ create_chunks_job() method NOT found!</p>";
			$all_ok = false;
		}
		
	} else {
		echo "<p class='error'>❌ DCB_Queue_Worker class NOT found!</p>";
		echo "<p>queue-worker.php is not loaded in dual-chatbot-plugin.php</p>";
		$all_ok = false;
	}
	
	// Check DCB_Chunking
	if ( ! class_exists( 'DCB_Chunking' ) ) {
		require_once __DIR__ . '/includes/chunking.php';
	}
	
	if ( class_exists( 'DCB_Chunking' ) ) {
		echo "<p class='success'>✅ DCB_Chunking class available</p>";
	} else {
		echo "<p class='error'>❌ DCB_Chunking class NOT found!</p>";
		$all_ok = false;
	}
	
	// Check REST route
	$routes = rest_get_server()->get_routes();
	if ( isset( $routes['/dual-chatbot/v1/upload'] ) ) {
		echo "<p class='success'>✅ Upload route registered</p>";
	} else {
		echo "<p class='error'>❌ Upload route NOT registered!</p>";
		$all_ok = false;
	}
	
	// Check queue table
	global $wpdb;
	$table_exists = $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}dcb_queue'" );
	if ( $table_exists ) {
		echo "<p class='success'>✅ Queue table exists</p>";
	} else {
		echo "<p class='error'>❌ Queue table does NOT exist!</p>";
		$all_ok = false;
	}
	
	if ( $all_ok ) {
		echo "<p class='success'><strong>🎉 ALL SYSTEMS GO!</strong></p>";
	} else {
		echo "<p class='error'><strong>⚠️ FIX ERRORS ABOVE FIRST!</strong></p>";
	}
	
	echo "</div>";
	
	// Current queue status
	echo "<div class='box'>";
	echo "<h2>2. Queue Status</h2>";
	
	$pending = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}dcb_queue WHERE status = 'pending'" );
	$running = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}dcb_queue WHERE status = 'running'" );
	$done = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}dcb_queue WHERE status = 'done'" );
	$failed = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}dcb_queue WHERE status = 'failed'" );
	
	echo "<p>Pending: <strong class='" . ($pending > 0 ? 'warning' : '') . "'>{$pending}</strong></p>";
	echo "<p>Running: <strong class='" . ($running > 0 ? 'warning' : '') . "'>{$running}</strong></p>";
	echo "<p>Done: <strong class='success'>{$done}</strong></p>";
	echo "<p>Failed: <strong class='" . ($failed > 0 ? 'error' : '') . "'>{$failed}</strong></p>";
	
	if ( $pending > 0 || $running > 0 ) {
		echo "<form method='post' style='margin-top: 20px;'>";
		echo "<button type='submit' name='process_queue'>🔄 Process Queue Now</button>";
		echo "</form>";
	}
	
	echo "</div>";
	
	// Process queue if requested
	if ( isset( $_POST['process_queue'] ) ) {
		echo "<div class='box'>";
		echo "<h3>Processing Queue...</h3>";
		
		try {
			$processed = DCB_Queue_Worker::process_queue( 10 );
			echo "<p class='success'>✅ Processed {$processed} job(s)</p>";
			echo "<script>setTimeout(() => window.location.reload(), 2000);</script>";
		} catch ( Exception $e ) {
			echo "<p class='error'>❌ Error: " . htmlspecialchars( $e->getMessage() ) . "</p>";
			echo "<pre>" . htmlspecialchars( $e->getTraceAsString() ) . "</pre>";
		}
		
		echo "</div>";
	}
	
	// Recent documents
	echo "<div class='box'>";
	echo "<h2>3. Recent Documents</h2>";
	
	$docs = $wpdb->get_results( "
		SELECT k.id, k.title, k.bot_type, k.uploaded_at,
			(SELECT COUNT(*) FROM {$wpdb->prefix}rag_chunks WHERE document_id = k.id) as chunks
		FROM {$wpdb->prefix}chatbot_knowledge k
		ORDER BY k.uploaded_at DESC
		LIMIT 5
	" );
	
	if ( empty( $docs ) ) {
		echo "<p class='warning'>No documents uploaded yet</p>";
	} else {
		echo "<table border='1' cellpadding='10' style='width: 100%; border-collapse: collapse;'>";
		echo "<tr><th>ID</th><th>Title</th><th>Bot</th><th>Chunks</th><th>Uploaded</th></tr>";
		foreach ( $docs as $doc ) {
			$chunk_class = $doc->chunks > 0 ? 'success' : 'error';
			echo "<tr>";
			echo "<td>{$doc->id}</td>";
			echo "<td>{$doc->title}</td>";
			echo "<td>{$doc->bot_type}</td>";
			echo "<td class='{$chunk_class}'><strong>{$doc->chunks}</strong></td>";
			echo "<td>{$doc->uploaded_at}</td>";
			echo "</tr>";
		}
		echo "</table>";
	}
	
	echo "</div>";
	
	// Instructions
	echo "<div class='box'>";
	echo "<h2>4. Next Steps</h2>";
	echo "<ol>";
	echo "<li><strong>Refresh WordPress</strong>: Clear browser cache and reload admin page</li>";
	echo "<li><strong>Go to Admin</strong>: <a href='" . admin_url('admin.php?page=dual-chatbot-settings') . "'>Dual Chatbot Settings</a></li>";
	echo "<li><strong>Click Wissensverwaltung tab</strong></li>";
	echo "<li><strong>Upload a document</strong> (PDF, TXT, DOCX)</li>";
	echo "<li><strong>Wait 30-60 seconds</strong> and refresh page</li>";
	echo "<li><strong>Chunks should appear!</strong> 🎉</li>";
	echo "</ol>";
	echo "</div>";
	?>
	
</body>
</html>
