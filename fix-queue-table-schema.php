<?php
/**
 * Fix Queue Table Schema
 * Updates the wp_dcb_queue table to support create_chunks job type
 */

require_once __DIR__ . '/../../../wp-load.php';

global $wpdb;
$table = $wpdb->prefix . 'dcb_queue';

echo "<h1>Queue Table Schema Fix</h1>";

// Check current structure
$columns = $wpdb->get_results("SHOW COLUMNS FROM {$table}");

echo "<h2>Current Schema</h2>";
echo "<table border='1' cellpadding='10'>";
echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";
foreach ($columns as $col) {
	echo "<tr>";
	echo "<td>{$col->Field}</td>";
	echo "<td>{$col->Type}</td>";
	echo "<td>{$col->Null}</td>";
	echo "<td>{$col->Key}</td>";
	echo "<td>{$col->Default}</td>";
	echo "</tr>";
}
echo "</table>";

// Check for issues
$issues = array();

// Check job_type column
$job_type_col = null;
foreach ($columns as $col) {
	if ($col->Field === 'job_type') {
		$job_type_col = $col;
		break;
	}
}

if ($job_type_col && strpos($job_type_col->Type, 'enum') !== false) {
	$issues[] = "job_type is ENUM (should be VARCHAR to support 'create_chunks')";
}

// Check for scheduled_at vs created_at
$has_scheduled_at = false;
$has_created_at = false;
foreach ($columns as $col) {
	if ($col->Field === 'scheduled_at') $has_scheduled_at = true;
	if ($col->Field === 'created_at') $has_created_at = true;
}

if ($has_scheduled_at && !$has_created_at) {
	$issues[] = "Has 'scheduled_at' but missing 'created_at' column";
}

echo "<h2>Issues Found</h2>";
if (empty($issues)) {
	echo "<p class='success'>✅ Schema looks good!</p>";
} else {
	echo "<ul>";
	foreach ($issues as $issue) {
		echo "<li class='error'>❌ {$issue}</li>";
	}
	echo "</ul>";
}

// Fix button
if (!empty($issues)) {
	if (isset($_GET['fix'])) {
		echo "<h2>Applying Fixes...</h2>";
		
		// Backup existing data
		$jobs = $wpdb->get_results("SELECT * FROM {$table}");
		echo "<p>📦 Backed up " . count($jobs) . " existing jobs</p>";
		
		// Drop and recreate table with correct schema
		$wpdb->query("DROP TABLE IF EXISTS {$table}");
		echo "<p>🗑️ Dropped old table</p>";
		
		// Recreate with correct schema
		$charset_collate = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			job_type VARCHAR(50) NOT NULL,
			payload_json LONGTEXT NOT NULL,
			status ENUM('pending','running','failed','done') NOT NULL DEFAULT 'pending',
			attempts INT NOT NULL DEFAULT 0,
			last_error TEXT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NULL,
			PRIMARY KEY (id),
			KEY status (status),
			KEY job_type (job_type),
			KEY created_at (created_at)
		) {$charset_collate};";
		
		$result = $wpdb->query($sql);
		
		if ($result === false) {
			echo "<p class='error'>❌ Failed to create table: " . $wpdb->last_error . "</p>";
		} else {
			echo "<p class='success'>✅ Table recreated with correct schema!</p>";
			
			// Restore jobs (if any were not completed)
			if (!empty($jobs)) {
				$restored = 0;
				foreach ($jobs as $job) {
					// Convert scheduled_at to created_at if needed
					$created_at = $job->scheduled_at ?? $job->created_at ?? current_time('mysql');
					
					$wpdb->insert(
						$table,
						array(
							'job_type' => $job->job_type,
							'payload_json' => $job->payload_json,
							'status' => $job->status,
							'attempts' => $job->attempts,
							'last_error' => $job->last_error,
							'created_at' => $created_at,
							'updated_at' => $job->updated_at ?? null
						),
						array('%s', '%s', '%s', '%d', '%s', '%s', '%s')
					);
					
					if ($wpdb->insert_id) {
						$restored++;
					}
				}
				echo "<p>♻️ Restored {$restored} jobs</p>";
			}
		}
		
		echo "<p><a href='?'>✅ Done! Click to verify</a></p>";
	} else {
		echo "<p><a href='?fix=1' style='display: inline-block; padding: 15px 30px; background: #d63638; color: white; text-decoration: none; border-radius: 5px; font-size: 16px;'>🔧 Fix Table Schema Now</a></p>";
		echo "<p style='color: #666;'><small>This will drop and recreate the table with correct schema, preserving existing jobs.</small></p>";
	}
}

?>
<style>
	body { font-family: Arial; max-width: 1000px; margin: 30px auto; padding: 20px; }
	.success { color: green; font-weight: bold; }
	.error { color: red; font-weight: bold; }
	table { border-collapse: collapse; margin: 20px 0; }
	th { background: #f0f0f0; }
</style>
