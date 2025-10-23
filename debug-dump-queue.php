<?php
/**
 * Debug dump of dcb_queue
 * URL: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/debug-dump-queue.php
 */

require_once __DIR__ . '/../../../wp-load.php';

if (!current_user_can('manage_options')) {
    wp_die('Access denied');
}

global $wpdb;
$queue_table = $wpdb->prefix . 'dcb_queue';

if ($wpdb->get_var("SHOW TABLES LIKE '{$queue_table}'") != $queue_table) {
    wp_die('Queue table not found');
}

// Check column names
$columns = $wpdb->get_col("DESCRIBE {$queue_table}", 0);

$rows = $wpdb->get_results("SELECT * FROM {$queue_table} ORDER BY id DESC LIMIT 50", ARRAY_A);

// Get status breakdown
$status_counts = $wpdb->get_results("SELECT status, COUNT(*) as count FROM {$queue_table} GROUP BY status", ARRAY_A);

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>DCB Queue Dump</title>
<style>
body{font-family:Arial,Helvetica,sans-serif;font-size:13px;padding:20px}
table{border-collapse:collapse;width:100%;margin:20px 0}
th,td{border:1px solid #ddd;padding:8px;text-align:left}
th{background:#f5f5f5;font-weight:600}
.status-pending{color:#f59e0b;font-weight:bold}
.status-processing{color:#3b82f6;font-weight:bold}
.status-completed{color:#10b981;font-weight:bold}
.status-failed{color:#ef4444;font-weight:bold}
pre{background:#f5f5f5;padding:10px;border-radius:4px;overflow-x:auto}
</style>
</head>
<body>
<h1>🔍 DCB Queue Debug</h1>

<h2>Status Summary</h2>
<table style="width:300px">
<tr><th>Status</th><th>Count</th></tr>
<?php foreach ($status_counts as $sc): ?>
<tr>
<td class="status-<?php echo esc_attr($sc['status']); ?>"><?php echo esc_html($sc['status']); ?></td>
<td><strong><?php echo $sc['count']; ?></strong></td>
</tr>
<?php endforeach; ?>
<tr style="background:#f9fafb">
<td><strong>TOTAL</strong></td>
<td><strong><?php echo (int)$wpdb->get_var("SELECT COUNT(*) FROM {$queue_table}"); ?></strong></td>
</tr>
</table>

<h2>Table Columns</h2>
<pre><?php echo implode(', ', $columns); ?></pre>

<h2>Recent 50 Rows (newest first)</h2>
<?php if (empty($rows)): ?>
<p style="color:red">No rows found!</p>
<?php else: ?>
<table>
<thead>
<tr>
<?php foreach (array_keys($rows[0]) as $col): ?>
<th><?php echo esc_html($col); ?></th>
<?php endforeach; ?>
</tr>
</thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
<?php foreach ($r as $key => $val): ?>
<td <?php if ($key === 'status') echo 'class="status-' . esc_attr($val) . '"'; ?>>
<?php 
if (strlen($val) > 100) {
    echo '<pre style="max-width:400px;font-size:11px">' . esc_html(substr($val, 0, 200)) . '...</pre>';
} else {
    echo esc_html($val);
}
?>
</td>
<?php endforeach; ?>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<?php endif; ?>
</body>
</html>