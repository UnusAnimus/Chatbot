<!DOCTYPE html>
<html>
<head>
	<meta charset="UTF-8">
	<title>Fix Database Schema</title>
	<style>
		body { font-family: Arial; max-width: 800px; margin: 50px auto; padding: 20px; }
		.success { color: green; font-weight: bold; }
		.error { color: red; font-weight: bold; }
		.warning { color: orange; font-weight: bold; }
		pre { background: #f5f5f5; padding: 15px; border-radius: 5px; overflow-x: auto; font-size: 11px; }
		button { padding: 10px 20px; background: #0073aa; color: white; border: none; border-radius: 5px; cursor: pointer; }
	</style>
</head>
<body>
	<h1>🔧 Fix Database Schema</h1>
	
	<?php
	require_once __DIR__ . '/../../../wp-load.php';
	
	if ( ! current_user_can( 'manage_options' ) ) {
		die( '<p class="error">Administrator login required!</p>' );
	}
	
	global $wpdb;
	
	echo "<h2>Current Schema</h2>";
	
	$table = $wpdb->prefix . 'chatbot_knowledge';
	$columns = $wpdb->get_results( "DESCRIBE {$table}" );
	
	if ( empty( $columns ) ) {
		echo "<p class='error'>❌ Table {$table} does not exist!</p>";
		exit;
	}
	
	echo "<table border='1' cellpadding='8' style='border-collapse: collapse; width: 100%;'>";
	echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";
	
	$content_type = null;
	foreach ( $columns as $col ) {
		echo "<tr>";
		echo "<td><strong>{$col->Field}</strong></td>";
		echo "<td>{$col->Type}</td>";
		echo "<td>{$col->Null}</td>";
		echo "<td>{$col->Key}</td>";
		echo "<td>{$col->Default}</td>";
		echo "</tr>";
		
		if ( $col->Field === 'content' ) {
			$content_type = $col->Type;
		}
	}
	echo "</table>";
	
	echo "<h2>Diagnosis</h2>";
	
	if ( $content_type === 'text' ) {
		echo "<p class='error'>❌ Problem found: content field is TEXT (max 65KB)</p>";
		echo "<p><strong>Solution:</strong> Change to LONGTEXT (max 4GB)</p>";
	} elseif ( $content_type === 'mediumtext' ) {
		echo "<p class='warning'>⚠️ Content field is MEDIUMTEXT (max 16MB) - should work, but LONGTEXT is better</p>";
	} elseif ( $content_type === 'longtext' ) {
		echo "<p class='success'>✅ Content field is already LONGTEXT - this is correct!</p>";
		echo "<p class='warning'>But you still got an error. There might be another issue.</p>";
	} else {
		echo "<p class='error'>❌ Unexpected type: {$content_type}</p>";
	}
	
	if ( isset( $_POST['fix_schema'] ) ) {
		echo "<h2>Applying Fix...</h2>";
		
		// Backup current data (if any)
		$count = $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		echo "<p>Current documents in table: {$count}</p>";
		
		// Alter table
		$sql = "ALTER TABLE {$table} MODIFY COLUMN content LONGTEXT NOT NULL";
		echo "<p>Running: <code>{$sql}</code></p>";
		
		$result = $wpdb->query( $sql );
		
		if ( $result === false ) {
			echo "<p class='error'>❌ Failed to alter table: " . $wpdb->last_error . "</p>";
		} else {
			echo "<p class='success'>✅ Table altered successfully!</p>";
			
			// Verify
			$new_columns = $wpdb->get_results( "DESCRIBE {$table}" );
			foreach ( $new_columns as $col ) {
				if ( $col->Field === 'content' ) {
					echo "<p class='success'>✅ New type: {$col->Type}</p>";
					break;
				}
			}
			
			echo "<p><strong>Now try uploading again!</strong></p>";
		}
	}
	
	if ( $content_type === 'text' || $content_type === 'mediumtext' ) {
		echo "<h2>Fix Schema</h2>";
		echo "<form method='post'>";
		echo "<button type='submit' name='fix_schema'>🔧 Change content to LONGTEXT</button>";
		echo "</form>";
	}
	
	// Check max_allowed_packet
	echo "<h2>MySQL Configuration</h2>";
	
	$max_packet = $wpdb->get_var( "SELECT @@max_allowed_packet" );
	$max_packet_mb = round( $max_packet / 1024 / 1024, 2 );
	
	echo "<p><strong>max_allowed_packet:</strong> {$max_packet_mb} MB</p>";
	
	if ( $max_packet < 16 * 1024 * 1024 ) {
		echo "<p class='warning'>⚠️ max_allowed_packet is less than 16MB. Large documents might fail.</p>";
		echo "<p>To fix, add to my.ini/my.cnf:</p>";
		echo "<pre>max_allowed_packet = 64M</pre>";
	} else {
		echo "<p class='success'>✅ max_allowed_packet is sufficient</p>";
	}
	
	?>
	
	<h2>Next Steps</h2>
	<ol>
		<li>Click "Change content to LONGTEXT" above if needed</li>
		<li>Try <a href="debug-upload-backend.php">debug-upload-backend.php</a> again</li>
		<li>Upload should now work!</li>
	</ol>
	
</body>
</html>
