<!DOCTYPE html>
<html>
<head>
	<meta charset="UTF-8">
	<title>Detailed MySQL Verification</title>
	<style>
		body { font-family: Arial; max-width: 900px; margin: 30px auto; padding: 20px; }
		.success { color: green; font-weight: bold; }
		.error { color: red; font-weight: bold; }
		.warning { color: orange; font-weight: bold; }
		pre { background: #f5f5f5; padding: 15px; border-radius: 5px; overflow-x: auto; }
		table { border-collapse: collapse; width: 100%; margin: 20px 0; }
		th, td { border: 1px solid #ddd; padding: 12px; text-align: left; }
		th { background: #f0f0f0; }
	</style>
</head>
<body>
	<h1>Detailed MySQL Verification</h1>
	
	<?php
	require_once __DIR__ . '/../../../wp-load.php';
	
	global $wpdb;
	
	echo "<h2>MySQL Variables Related to Packet Size</h2>";
	echo "<table>";
	echo "<tr><th>Variable</th><th>Value</th><th>Status</th></tr>";
	
	$vars = array(
		'max_allowed_packet',
		'net_buffer_length',
		'max_heap_table_size',
		'tmp_table_size'
	);
	
	foreach ($vars as $var) {
		$value = $wpdb->get_var("SELECT @@{$var}");
		$mb = round($value / 1024 / 1024, 2);
		
		$status = '✅';
		if ($var === 'max_allowed_packet' && $value < 16 * 1024 * 1024) {
			$status = '❌ Too small';
		}
		
		echo "<tr><td><code>{$var}</code></td><td>{$mb} MB ({$value} bytes)</td><td>{$status}</td></tr>";
	}
	echo "</table>";
	
	echo "<h2>Character Set & Collation</h2>";
	$charset = $wpdb->get_var("SELECT @@character_set_database");
	$collation = $wpdb->get_var("SELECT @@collation_database");
	echo "<p><strong>Database Charset:</strong> {$charset}</p>";
	echo "<p><strong>Database Collation:</strong> {$collation}</p>";
	
	echo "<h2>Table Structure: wp_chatbot_knowledge</h2>";
	$table = $wpdb->prefix . 'chatbot_knowledge';
	$create_table = $wpdb->get_var("SHOW CREATE TABLE {$table}", 1);
	echo "<pre>" . htmlspecialchars($create_table) . "</pre>";
	
	echo "<h2>Test Small Insert</h2>";
	$test_content = "Test content - " . date('Y-m-d H:i:s');
	$result = $wpdb->insert(
		$table,
		array(
			'title' => 'Test Upload',
			'content' => $test_content,
			'bot_type' => 'advisor',
			'visibility' => 'active'
		),
		array('%s', '%s', '%s', '%s')
	);
	
	if ($result === false) {
		echo "<p class='error'>❌ Small insert FAILED!</p>";
		echo "<p>Error: " . $wpdb->last_error . "</p>";
	} else {
		$test_id = $wpdb->insert_id;
		echo "<p class='success'>✅ Small insert succeeded! ID: {$test_id}</p>";
		
		// Clean up
		$wpdb->delete($table, array('id' => $test_id), array('%d'));
	}
	
	echo "<h2>Test Large Insert (1 MB)</h2>";
	$large_content = str_repeat("This is test content for large insert testing. ", 20000); // ~1 MB
	$size_mb = round(strlen($large_content) / 1024 / 1024, 2);
	echo "<p>Testing with {$size_mb} MB of content...</p>";
	
	$result = $wpdb->insert(
		$table,
		array(
			'title' => 'Large Test Upload',
			'content' => $large_content,
			'bot_type' => 'advisor',
			'visibility' => 'active'
		),
		array('%s', '%s', '%s', '%s')
	);
	
	if ($result === false) {
		echo "<p class='error'>❌ Large insert FAILED!</p>";
		echo "<p>Error: " . htmlspecialchars($wpdb->last_error) . "</p>";
		echo "<p class='warning'>This means MySQL is still rejecting large content!</p>";
	} else {
		$test_id = $wpdb->insert_id;
		echo "<p class='success'>✅ Large insert succeeded! ID: {$test_id}</p>";
		
		// Verify content
		$retrieved = $wpdb->get_var($wpdb->prepare("SELECT content FROM {$table} WHERE id = %d", $test_id));
		if (strlen($retrieved) === strlen($large_content)) {
			echo "<p class='success'>✅ Content retrieved correctly ({$size_mb} MB)</p>";
		} else {
			echo "<p class='error'>❌ Content truncated! Retrieved: " . round(strlen($retrieved) / 1024 / 1024, 2) . " MB</p>";
		}
		
		// Clean up
		$wpdb->delete($table, array('id' => $test_id), array('%d'));
	}
	
	echo "<h2>MySQL Server Info</h2>";
	$version = $wpdb->get_var("SELECT VERSION()");
	echo "<p><strong>MySQL Version:</strong> {$version}</p>";
	
	$uptime = $wpdb->get_var("SELECT @@uptime");
	$uptime_mins = round($uptime / 60, 1);
	echo "<p><strong>Server Uptime:</strong> {$uptime_mins} minutes</p>";
	echo "<p class='warning'>⚠️ If uptime is very high, MySQL might not have been restarted after config change!</p>";
	
	?>
	
</body>
</html>
