<!DOCTYPE html>
<html>
<head>
	<meta charset="UTF-8">
	<title>Test Asynchroner Upload</title>
	<style>
		body {
			font-family: Arial, sans-serif;
			max-width: 800px;
			margin: 50px auto;
			padding: 20px;
		}
		.success { color: green; font-weight: bold; }
		.error { color: red; font-weight: bold; }
		.info { color: blue; }
		pre { background: #f5f5f5; padding: 15px; border-radius: 5px; overflow-x: auto; }
		h1 { color: #333; }
		h2 { color: #666; margin-top: 30px; }
	</style>
</head>
<body>
	<h1>✅ Test: Asynchroner Upload</h1>
	
	<?php
	// Load WordPress
	require_once __DIR__ . '/../../../wp-load.php';
	
	global $wpdb;
	
	echo "<h2>1. System Check</h2>";
	
	// Check if classes exist
	$classes_ok = true;
	if ( ! class_exists( 'Dual_Chatbot_RAG_REST_API' ) ) {
		echo "<p class='error'>❌ Dual_Chatbot_RAG_REST_API class not found!</p>";
		$classes_ok = false;
	} else {
		echo "<p class='success'>✅ Dual_Chatbot_RAG_REST_API class loaded</p>";
	}
	
	if ( ! class_exists( 'DCB_Queue_Worker' ) ) {
		echo "<p class='error'>❌ DCB_Queue_Worker class not found!</p>";
		$classes_ok = false;
	} else {
		echo "<p class='success'>✅ DCB_Queue_Worker class loaded</p>";
	}
	
	if ( ! class_exists( 'DCB_Chunking' ) ) {
		require_once __DIR__ . '/includes/chunking.php';
		echo "<p class='success'>✅ DCB_Chunking class loaded</p>";
	} else {
		echo "<p class='success'>✅ DCB_Chunking class already loaded</p>";
	}
	
	// Check if queue table exists
	$table_exists = $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}dcb_queue'" );
	if ( ! $table_exists ) {
		echo "<p class='error'>❌ Queue table wp_dcb_queue does not exist!</p>";
		$classes_ok = false;
	} else {
		echo "<p class='success'>✅ Queue table wp_dcb_queue exists</p>";
	}
	
	if ( ! $classes_ok ) {
		echo "<p class='error'><strong>System not ready! Fix issues above first.</strong></p>";
		exit;
	}
	
	// Check queue processing methods
	echo "<h2>2. Queue Worker Methods</h2>";
	$reflection = new ReflectionClass( 'DCB_Queue_Worker' );
	$methods = $reflection->getMethods();
	
	$has_create_chunks = false;
	foreach ( $methods as $method ) {
		if ( $method->getName() === 'create_chunks_job' ) {
			$has_create_chunks = true;
			echo "<p class='success'>✅ create_chunks_job() method exists</p>";
			break;
		}
	}
	
	if ( ! $has_create_chunks ) {
		echo "<p class='error'>❌ create_chunks_job() method not found!</p>";
		echo "<p>Available methods: " . implode( ', ', array_map( fn($m) => $m->getName(), $methods ) ) . "</p>";
	}
	
	// Check RAG API methods
	echo "<h2>3. RAG API Methods</h2>";
	$rag_api = Dual_Chatbot_RAG_REST_API::get_instance();
	$reflection = new ReflectionClass( $rag_api );
	
	$has_trigger = false;
	$has_spawn = false;
	
	foreach ( $reflection->getMethods() as $method ) {
		if ( $method->getName() === 'trigger_background_processing' ) {
			$has_trigger = true;
		}
		if ( $method->getName() === 'spawn_background_worker' ) {
			$has_spawn = true;
		}
	}
	
	if ( $has_trigger ) {
		echo "<p class='success'>✅ trigger_background_processing() method exists</p>";
	} else {
		echo "<p class='error'>❌ trigger_background_processing() method not found!</p>";
	}
	
	if ( $has_spawn ) {
		echo "<p class='success'>✅ spawn_background_worker() method exists</p>";
	} else {
		echo "<p class='error'>❌ spawn_background_worker() method not found!</p>";
	}
	
	// Check queue status
	echo "<h2>4. Current Queue Status</h2>";
	$pending_count = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}dcb_queue WHERE status = 'pending'" );
	$running_count = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}dcb_queue WHERE status = 'running'" );
	$done_count = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}dcb_queue WHERE status = 'done'" );
	$failed_count = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}dcb_queue WHERE status = 'failed'" );
	
	echo "<p>Pending jobs: <strong>{$pending_count}</strong></p>";
	echo "<p>Running jobs: <strong>{$running_count}</strong></p>";
	echo "<p>Completed jobs: <strong>{$done_count}</strong></p>";
	echo "<p>Failed jobs: <strong>{$failed_count}</strong></p>";
	
	// Show pending jobs
	if ( $pending_count > 0 ) {
		echo "<h3>Pending Jobs:</h3>";
		$jobs = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}dcb_queue WHERE status = 'pending' ORDER BY created_at DESC LIMIT 5" );
		
		foreach ( $jobs as $job ) {
			$payload = json_decode( $job->payload_json, true );
			echo "<div style='border: 1px solid #ddd; padding: 10px; margin: 10px 0; border-radius: 5px;'>";
			echo "<p><strong>Job #{$job->id}</strong> - Type: {$job->job_type}</p>";
			echo "<p>Created: {$job->created_at}</p>";
			echo "<p>Payload:</p>";
			echo "<pre>" . htmlspecialchars( json_encode( $payload, JSON_PRETTY_PRINT ) ) . "</pre>";
			echo "</div>";
		}
	}
	
	// Test queue processing
	echo "<h2>5. Test Queue Processing</h2>";
	echo "<p><a href='?process=1' style='display: inline-block; padding: 10px 20px; background: #0073aa; color: white; text-decoration: none; border-radius: 5px;'>Process Queue Now</a></p>";
	
	if ( isset( $_GET['process'] ) && $_GET['process'] === '1' ) {
		echo "<p class='info'>Processing queue...</p>";
		try {
			$processed = DCB_Queue_Worker::process_queue( 10 );
			echo "<p class='success'>✅ Processed {$processed} job(s)</p>";
		} catch ( Exception $e ) {
			echo "<p class='error'>❌ Error: " . htmlspecialchars( $e->getMessage() ) . "</p>";
		}
	}
	
	echo "<h2>6. Summary</h2>";
	echo "<p><strong>Status:</strong> System is ready for async upload processing! 🎉</p>";
	echo "<p><strong>How it works:</strong></p>";
	echo "<ol>";
	echo "<li>User uploads a document via admin interface</li>";
	echo "<li>Document is saved to database immediately</li>";
	echo "<li>A 'create_chunks' job is queued in wp_dcb_queue</li>";
	echo "<li>Upload returns success to browser (no freeze!)</li>";
	echo "<li>Background worker processes queue and creates chunks + embeddings</li>";
	echo "<li>Refresh admin page to see chunk count updated</li>";
	echo "</ol>";
	
	echo "<p><a href='" . admin_url( 'admin.php?page=dual-chatbot-settings#wissensverwaltung' ) . "'>Go to Admin Interface</a></p>";
	?>
</body>
</html>
