<?php
/**
 * Debug Upload with Content Analysis
 * Tests the exact upload flow and analyzes content
 */

require_once __DIR__ . '/../../../wp-load.php';

// Check if this is a form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['pdf_file'])) {
	echo "<h2>Processing Upload...</h2>";
	
	$file = $_FILES['pdf_file'];
	$filepath = $file['tmp_name'];
	$filename = $file['name'];
	
	echo "<p><strong>File:</strong> " . htmlspecialchars($filename) . "</p>";
	echo "<p><strong>Size:</strong> " . round($file['size'] / 1024, 2) . " KB</p>";
	echo "<p><strong>Temp Path:</strong> " . htmlspecialchars($filepath) . "</p>";
	
	// Extract text using the same method as the plugin
	require_once __DIR__ . '/includes/rag-rest-api.php';
	$rag_api = DCB_RAG_Rest_API::get_instance();
	
	// Use reflection to call private method
	$reflection = new ReflectionClass($rag_api);
	$method = $reflection->getMethod('extract_pdf_text');
	$method->setAccessible(true);
	
	echo "<h3>Step 1: Extract PDF Text</h3>";
	$content = $method->invoke($rag_api, $filepath);
	
	if (empty($content)) {
		echo "<p class='error'>❌ Text extraction FAILED!</p>";
		exit;
	}
	
	$content_length = strlen($content);
	$content_mb = round($content_length / 1024 / 1024, 2);
	echo "<p class='success'>✅ Text extracted: {$content_length} bytes ({$content_mb} MB)</p>";
	
	// Show first 500 chars
	echo "<h3>Content Preview (first 500 chars):</h3>";
	echo "<pre>" . htmlspecialchars(substr($content, 0, 500)) . "...</pre>";
	
	// Character encoding analysis
	echo "<h3>Step 2: Character Encoding Analysis</h3>";
	$encoding = mb_detect_encoding($content, ['UTF-8', 'ISO-8859-1', 'Windows-1252'], true);
	echo "<p><strong>Detected Encoding:</strong> " . ($encoding ?: 'Unknown') . "</p>";
	
	if ($encoding !== 'UTF-8') {
		echo "<p class='warning'>⚠️ Content is not UTF-8! Converting...</p>";
		$content = mb_convert_encoding($content, 'UTF-8', $encoding);
		echo "<p class='success'>✅ Converted to UTF-8</p>";
	}
	
	// Check for problematic characters
	$has_null_bytes = strpos($content, "\0") !== false;
	if ($has_null_bytes) {
		echo "<p class='error'>❌ Content contains NULL bytes! Removing...</p>";
		$content = str_replace("\0", '', $content);
		echo "<p class='success'>✅ NULL bytes removed</p>";
	}
	
	// Validate UTF-8
	if (!mb_check_encoding($content, 'UTF-8')) {
		echo "<p class='error'>❌ Content has invalid UTF-8 sequences!</p>";
		$content = mb_scrub($content, 'UTF-8');
		echo "<p class='success'>✅ Invalid sequences cleaned</p>";
	}
	
	echo "<h3>Step 3: Test Database Insert</h3>";
	global $wpdb;
	
	$table = $wpdb->prefix . 'chatbot_knowledge';
	$sanitized_filename = sanitize_file_name($filename);
	
	echo "<p>Inserting into: <code>{$table}</code></p>";
	echo "<p>Content length: {$content_length} bytes</p>";
	
	$insert_result = $wpdb->insert(
		$table,
		array(
			'title' => $sanitized_filename,
			'content' => $content,
			'bot_type' => 'advisor',
			'visibility' => 'active',
			'uploaded_at' => current_time('mysql')
		),
		array('%s', '%s', '%s', '%s', '%s')
	);
	
	if ($insert_result === false) {
		echo "<p class='error'>❌ INSERT FAILED!</p>";
		echo "<p><strong>Error:</strong> " . htmlspecialchars($wpdb->last_error) . "</p>";
		echo "<p><strong>Last Query:</strong></p>";
		echo "<pre>" . htmlspecialchars($wpdb->last_query) . "</pre>";
		
		// Try to identify the issue
		echo "<h3>Debug Information:</h3>";
		echo "<ul>";
		echo "<li>Content encoding valid: " . (mb_check_encoding($content, 'UTF-8') ? 'Yes' : 'No') . "</li>";
		echo "<li>Has NULL bytes: " . ($has_null_bytes ? 'Yes (removed)' : 'No') . "</li>";
		echo "<li>Content size: {$content_mb} MB</li>";
		echo "</ul>";
	} else {
		$doc_id = $wpdb->insert_id;
		echo "<p class='success'>✅ INSERT SUCCEEDED! Document ID: {$doc_id}</p>";
		
		// Verify content was saved correctly
		$saved_content = $wpdb->get_var($wpdb->prepare(
			"SELECT content FROM {$table} WHERE id = %d",
			$doc_id
		));
		
		$saved_length = strlen($saved_content);
		$saved_mb = round($saved_length / 1024 / 1024, 2);
		
		echo "<p><strong>Saved content length:</strong> {$saved_length} bytes ({$saved_mb} MB)</p>";
		
		if ($saved_length === $content_length) {
			echo "<p class='success'>✅ Content saved completely!</p>";
		} else {
			echo "<p class='error'>❌ Content was truncated! Original: {$content_length}, Saved: {$saved_length}</p>";
		}
	}
	
	exit;
}

?>
<!DOCTYPE html>
<html>
<head>
	<meta charset="UTF-8">
	<title>Debug Upload with Content Analysis</title>
	<style>
		body { font-family: Arial; max-width: 900px; margin: 30px auto; padding: 20px; }
		.success { color: green; font-weight: bold; }
		.error { color: red; font-weight: bold; }
		.warning { color: orange; font-weight: bold; }
		pre { background: #f5f5f5; padding: 15px; border-radius: 5px; overflow-x: auto; max-height: 400px; }
		form { background: #f9f9f9; padding: 20px; border-radius: 8px; margin: 20px 0; }
		input[type="file"] { margin: 10px 0; }
		button { background: #0073aa; color: white; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer; font-size: 16px; }
		button:hover { background: #005a87; }
	</style>
</head>
<body>
	<h1>Debug Upload with Content Analysis</h1>
	
	<p>This tool will:</p>
	<ul>
		<li>Extract text from your PDF using the same method as the plugin</li>
		<li>Analyze character encoding and detect issues</li>
		<li>Clean NULL bytes and invalid UTF-8 sequences</li>
		<li>Attempt database insert with detailed error reporting</li>
	</ul>
	
	<form method="POST" enctype="multipart/form-data">
		<label for="pdf_file"><strong>Select PDF to upload:</strong></label><br>
		<input type="file" name="pdf_file" id="pdf_file" accept=".pdf" required><br>
		<button type="submit">🔍 Analyze & Upload</button>
	</form>
	
</body>
</html>
