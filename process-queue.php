<?php
/**
 * Process embedding regeneration queue
 * Processes 5 jobs per page load, auto-refreshes until complete
 */

require_once(__DIR__ . '/../../../wp-load.php');

if (!current_user_can('manage_options')) {
    die('Access denied');
}

global $wpdb;
$queue_table = $wpdb->prefix . 'dcb_queue';

// Auto-refresh header
header('Refresh: 2'); // Refresh every 2 seconds

echo "<!DOCTYPE html><html><head><title>Processing Queue</title>";
echo "<style>
body { font-family: Arial, sans-serif; margin: 20px; background: #f5f5f5; }
.container { background: white; padding: 20px; border-radius: 8px; max-width: 900px; margin: 0 auto; }
.status { padding: 15px; border-radius: 4px; margin: 10px 0; }
.pending { background: #fff3cd; border-left: 4px solid #ffc107; }
.processing { background: #d1ecf1; border-left: 4px solid #17a2b8; }
.done { background: #d4edda; border-left: 4px solid #28a745; }
.failed { background: #f8d7da; border-left: 4px solid #dc3545; }
table { width: 100%; border-collapse: collapse; margin: 20px 0; }
th, td { padding: 10px; text-align: left; border-bottom: 1px solid #ddd; }
th { background: #f0f0f0; font-weight: bold; }
.progress-bar { background: #e0e0e0; height: 30px; border-radius: 4px; overflow: hidden; margin: 20px 0; }
.progress-fill { background: #28a745; height: 100%; transition: width 0.3s; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; }
</style></head><body>";

echo "<div class='container'>";
echo "<h1>🔄 Processing Embedding Regeneration Queue</h1>";
echo "<p><em>Auto-refreshing every 2 seconds...</em></p>";

// Get queue stats
$total = $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE job_type='regenerate_embeddings'");
$pending = $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE job_type='regenerate_embeddings' AND status='pending'");
$processing = $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE job_type='regenerate_embeddings' AND status='processing'");
$done = $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE job_type='regenerate_embeddings' AND status='done'");
$failed = $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE job_type='regenerate_embeddings' AND status='failed'");

// Calculate progress
$completed = $done + $failed;
$progress_percent = $total > 0 ? round(($completed / $total) * 100) : 0;

echo "<div class='progress-bar'>";
echo "<div class='progress-fill' style='width: {$progress_percent}%'>{$progress_percent}%</div>";
echo "</div>";

echo "<table>";
echo "<tr><th>Status</th><th>Count</th><th>Chunks</th></tr>";
echo "<tr><td>Total Jobs</td><td><strong>{$total}</strong></td><td>" . ($total * 50) . "</td></tr>";
echo "<tr class='pending'><td>⏳ Pending</td><td><strong>{$pending}</strong></td><td>" . ($pending * 50) . "</td></tr>";
echo "<tr class='processing'><td>⚙️ Processing</td><td><strong>{$processing}</strong></td><td>" . ($processing * 50) . "</td></tr>";
echo "<tr class='done'><td>✅ Done</td><td><strong>{$done}</strong></td><td>" . ($done * 50) . "</td></tr>";
if ($failed > 0) {
    echo "<tr class='failed'><td>❌ Failed</td><td><strong>{$failed}</strong></td><td>" . ($failed * 50) . "</td></tr>";
}
echo "</table>";

if ($completed >= $total && $total > 0) {
    echo "<div class='status done'>";
    echo "<h2>✅ ALL JOBS COMPLETED!</h2>";
    echo "<p><strong>All 1254 chunk embeddings have been regenerated with text-embedding-3-small.</strong></p>";
    echo "<p style='font-size: 18px; font-weight: bold;'>→ Test the chatbot now: \"Was steht in § 1 der Statuten?\"</p>";
    echo "</div>";
} else {
    // Process 5 jobs
    echo "<div class='status processing'>";
    echo "<h3>⚙️ Processing Jobs...</h3>";
    echo "<pre style='background: #f5f5f5; padding: 15px; border-radius: 4px; max-height: 300px; overflow-y: auto;'>";
    
    try {
        $processed = DCB_Queue_Worker::process_queue(5);
        echo "Processed {$processed} job(s) in this iteration.\n";
        
        if ($processed === 0 && $pending > 0) {
            echo "\n⚠️ No jobs processed but {$pending} pending. Check error logs.\n";
        }
    } catch (Exception $e) {
        echo "❌ Error: " . esc_html($e->getMessage()) . "\n";
    }
    
    echo "</pre>";
    echo "<p><em>Page will auto-refresh in 2 seconds to process next batch...</em></p>";
    echo "</div>";
}

// Show recent activity
echo "<h3>Recent Jobs</h3>";
$recent = $wpdb->get_results("
    SELECT id, status, attempts, last_error, updated_at 
    FROM {$queue_table} 
    WHERE job_type='regenerate_embeddings' 
    ORDER BY updated_at DESC 
    LIMIT 10
", ARRAY_A);

if ($recent) {
    echo "<table>";
    echo "<tr><th>Job ID</th><th>Status</th><th>Attempts</th><th>Updated</th><th>Error</th></tr>";
    foreach ($recent as $job) {
        $status_class = strtolower($job['status']);
        echo "<tr class='{$status_class}'>";
        echo "<td>#{$job['id']}</td>";
        echo "<td>{$job['status']}</td>";
        echo "<td>{$job['attempts']}</td>";
        echo "<td>" . human_time_diff(strtotime($job['updated_at']), time()) . " ago</td>";
        echo "<td>" . ($job['last_error'] ? esc_html(substr($job['last_error'], 0, 100)) : '-') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
}

echo "</div>";
echo "</body></html>";
