<?php
/**
 * Process embedding regeneration queue NOW
 * URL: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/process-embedding-queue.php
 */

require_once __DIR__ . '/../../../wp-load.php';

if (!current_user_can('manage_options')) {
    wp_die('Access denied');
}

// Load queue worker
require_once __DIR__ . '/includes/queue-worker.php';

set_time_limit(600); // 10 minutes

global $wpdb;
$queue_table = $wpdb->prefix . 'dcb_queue';

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Process Embedding Queue</title>
<style>
body{font-family:Arial,sans-serif;padding:20px;max-width:1000px;margin:0 auto;background:#f9fafb}
.card{background:white;padding:20px;margin:20px 0;border-radius:8px;box-shadow:0 2px 4px rgba(0,0,0,0.1)}
pre{background:#f5f5f5;padding:15px;border-radius:4px;font-size:12px;overflow-x:auto;max-height:500px;overflow-y:auto}
.success{color:#10b981;font-weight:bold}
.error{color:#ef4444;font-weight:bold}
table{border-collapse:collapse;width:100%;margin:15px 0}
th,td{border:1px solid #ddd;padding:10px;text-align:left}
th{background:#f8f9fa;font-weight:600}
.progress-info{background:#e0f2fe;border-left:4px solid #0284c7;padding:15px;margin:10px 0}
</style>
</head>
<body>

<div class="card">
<h1>🚀 Process Embedding Regeneration Queue</h1>

<?php
// Reset stuck 'running' jobs
$reset = $wpdb->query("UPDATE {$queue_table} SET status='pending' WHERE status='running' AND job_type='regenerate_embeddings'");
if ($reset > 0) {
    echo "<p>🔄 Reset {$reset} stuck 'running' jobs to 'pending'</p>";
}

// Get initial stats
$pending = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE status='pending' AND job_type='regenerate_embeddings'");
$done = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE status='done' AND job_type='regenerate_embeddings'");

echo "<div class='progress-info'>";
echo "<strong>Starting with:</strong> {$pending} pending jobs, {$done} already completed";
echo "</div>";

if ($pending == 0) {
    echo "<div style='background:#d1fae5;border:2px solid #10b981;padding:20px;border-radius:8px'>";
    echo "<h2 style='color:#065f46;margin:0'>✅ Queue is empty!</h2>";
    echo "<p>All jobs already processed.</p>";
    echo "</div>";
    echo "</div></body></html>";
    exit;
}

echo "<h2>Processing {$pending} jobs now...</h2>";
echo "<pre id='log'>";
flush();

$batch_size = 3; // Process 3 jobs at a time
$total_processed = 0;
$start_time = time();
$errors = [];

while ($pending > 0) {
    $batch_start = microtime(true);
    echo "\n━━━ Batch " . (floor($total_processed / $batch_size) + 1) . " ━━━\n";
    
    try {
        $processed = DCB_Queue_Worker::process_queue($batch_size);
        $batch_time = round(microtime(true) - $batch_start, 2);
        
        $total_processed += $processed;
        
        if ($processed > 0) {
            echo "✓ Processed {$processed} jobs in {$batch_time}s\n";
        } else {
            echo "⚠️ No jobs processed (might be locked or invalid)\n";
        }
        
        // Update stats
        $pending = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE status='pending' AND job_type='regenerate_embeddings'");
        $done = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE status='done' AND job_type='regenerate_embeddings'");
        $failed = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE status='failed' AND job_type='regenerate_embeddings'");
        
        echo "📊 Status: {$done} done, {$pending} pending, {$failed} failed\n";
        
        if ($processed === 0) {
            echo "\n⚠️ No progress in this batch. Checking for errors...\n";
            
            // Get failed job details
            $failed_job = $wpdb->get_row("SELECT id, last_error FROM {$queue_table} WHERE status='failed' AND job_type='regenerate_embeddings' LIMIT 1", ARRAY_A);
            if ($failed_job) {
                echo "❌ Failed job #{$failed_job['id']}: " . $failed_job['last_error'] . "\n";
                $errors[] = $failed_job;
            }
            
            break;
        }
        
        // Safety timeout
        if (time() - $start_time > 540) { // 9 minutes
            echo "\n⏱️ Timeout: 9 minutes elapsed. Stopping to avoid server timeout.\n";
            break;
        }
        
        flush();
        ob_flush();
        
    } catch (Exception $e) {
        echo "❌ EXCEPTION: " . $e->getMessage() . "\n";
        $errors[] = ['error' => $e->getMessage()];
        break;
    }
    
    usleep(100000); // 100ms pause between batches
}

echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "Processing complete!\n";
echo "</pre>";
?>

</div>

<div class="card">
<h2>📊 Final Statistics</h2>

<?php
// Get final counts
$done_final = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE status='done' AND job_type='regenerate_embeddings'");
$pending_final = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE status='pending' AND job_type='regenerate_embeddings'");
$failed_final = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE status='failed' AND job_type='regenerate_embeddings'");
$total = $done_final + $pending_final + $failed_final;

$elapsed = time() - $start_time;
$avg_time = $total_processed > 0 ? round($elapsed / $total_processed, 2) : 0;
?>

<table>
<tr><th>Metric</th><th>Value</th></tr>
<tr><td><span class="success">✓ Done</span></td><td><strong><?php echo $done_final; ?></strong></td></tr>
<tr><td><span class="error">✗ Failed</span></td><td><strong><?php echo $failed_final; ?></strong></td></tr>
<tr><td>⏳ Pending</td><td><strong><?php echo $pending_final; ?></strong></td></tr>
<tr style="background:#f9fafb"><td><strong>Total</strong></td><td><strong><?php echo $total; ?></strong></td></tr>
<tr><td>⚡ Processed this run</td><td><strong><?php echo $total_processed; ?></strong></td></tr>
<tr><td>⏱️ Time elapsed</td><td><?php echo $elapsed; ?> seconds</td></tr>
<tr><td>📈 Avg time/job</td><td><?php echo $avg_time; ?>s</td></tr>
</table>

<?php if ($pending_final == 0 && $failed_final == 0): ?>
<div style="background:#d1fae5;border:2px solid #10b981;padding:20px;margin:20px 0;border-radius:8px">
<h2 style="color:#065f46;margin:0">🎉 ALL JOBS COMPLETED!</h2>
<p style="margin:10px 0 0 0">All <?php echo $done_final; ?> embedding regeneration jobs finished successfully!</p>
<p style="margin:10px 0 0 0"><strong>→ Test the chatbot now: "Was steht in § 1 der Statuten?"</strong></p>
</div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
<h3 style="color:#ef4444">⚠️ Errors Encountered</h3>
<table>
<tr><th>Job ID</th><th>Error</th></tr>
<?php foreach (array_slice($errors, 0, 10) as $err): ?>
<tr>
<td><?php echo isset($err['id']) ? '#' . $err['id'] : 'N/A'; ?></td>
<td><?php echo esc_html($err['last_error'] ?? $err['error'] ?? 'Unknown error'); ?></td>
</tr>
<?php endforeach; ?>
</table>
<?php endif; ?>

</div>

<div class="card">
<h3>🔄 Next Steps</h3>
<ul>
<li><a href="debug-dump-queue.php">View queue table rows</a></li>
<li><a href="check-queue-progress.php">Check progress dashboard</a></li>
<?php if ($pending_final > 0): ?>
<li><strong><a href="process-embedding-queue.php">Run this script again</a> to process remaining <?php echo $pending_final; ?> jobs</strong></li>
<?php endif; ?>
</ul>
</div>

</body>
</html>
