<!DOCTYPE html>
<html>
<head>
	<meta charset="UTF-8">
	<title>Test MySQL Config</title>
	<style>
		body { font-family: Arial; max-width: 800px; margin: 50px auto; padding: 20px; }
		.success { color: green; font-weight: bold; }
		.error { color: red; font-weight: bold; }
		.warning { color: orange; font-weight: bold; }
		pre { background: #f5f5f5; padding: 15px; border-radius: 5px; }
	</style>
</head>
<body>
	<h1>MySQL Configuration Test</h1>
	
	<?php
	require_once __DIR__ . '/../../../wp-load.php';
	
	global $wpdb;
	
	$max_packet = $wpdb->get_var( "SELECT @@max_allowed_packet" );
	$max_packet_mb = round( $max_packet / 1024 / 1024, 2 );
	
	echo "<h2>Current Configuration</h2>";
	echo "<p><strong>max_allowed_packet:</strong> {$max_packet_mb} MB</p>";
	
	if ( $max_packet >= 64 * 1024 * 1024 ) {
		echo "<p class='success'>✅ EXCELLENT! 64 MB or more - ready for large documents!</p>";
	} elseif ( $max_packet >= 16 * 1024 * 1024 ) {
		echo "<p class='success'>✅ GOOD! 16 MB or more - should handle most documents</p>";
	} elseif ( $max_packet >= 4 * 1024 * 1024 ) {
		echo "<p class='warning'>⚠️ OK but limited. 4 MB might be too small for large PDFs</p>";
	} else {
		echo "<p class='error'>❌ TOO SMALL! Less than 4 MB will cause upload failures!</p>";
	}
	
	echo "<h2>How to Fix</h2>";
	echo "<ol>";
	echo "<li>Open XAMPP Control Panel</li>";
	echo "<li>Click <strong>Stop</strong> next to MySQL</li>";
	echo "<li>Open <code>C:\\xampp\\mysql\\bin\\my.ini</code> in Notepad</li>";
	echo "<li>Find <code>[mysqld]</code> section</li>";
	echo "<li>Add or change: <code>max_allowed_packet = 64M</code></li>";
	echo "<li>Save file</li>";
	echo "<li>Click <strong>Start</strong> next to MySQL in XAMPP</li>";
	echo "<li>Refresh this page to verify</li>";
	echo "</ol>";
	
	echo "<h2>Example my.ini Section</h2>";
	echo "<pre>[mysqld]
port = 3306
socket = \"C:/xampp/mysql/mysql.sock\"
basedir = \"C:/xampp/mysql\"
datadir = \"C:/xampp/mysql/data\"
max_allowed_packet = 64M
default_storage_engine = InnoDB
...</pre>";
	
	echo "<p><a href='?refresh=1' style='display: inline-block; padding: 10px 20px; background: #0073aa; color: white; text-decoration: none; border-radius: 5px;'>🔄 Refresh & Test Again</a></p>";
	?>
	
</body>
</html>
