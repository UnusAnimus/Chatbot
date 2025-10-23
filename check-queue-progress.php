<?php
/**
 * Quick Queue Progress Check
 * URL: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/check-queue-progress.php
 */

// Load WordPress
require_once __DIR__ . '/../../../wp-load.php';

global $wpdb;
$queue_table = $wpdb->prefix . 'dual_chatbot_queue';

// Check if table exists
$table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$queue_table}'");

if (!$table_exists) {
    die('<div style="padding: 50px; text-align: center;"><h1>⚠️ Queue table not found!</h1><p>Run regenerate-embeddings-queue.php first</p></div>');
}

// Get stats
$total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table}");
$pending = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE status = 'pending'");
$processing = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE status = 'processing'");
$completed = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE status = 'completed'");
$failed = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE status = 'failed'");

$progress = $total > 0 ? round(($completed / $total) * 100, 1) : 0;

// Get recent completions
$recent = $wpdb->get_results("
    SELECT id, created_at, completed_at, 
           TIMESTAMPDIFF(SECOND, created_at, completed_at) as duration
    FROM {$queue_table} 
    WHERE status = 'completed' 
    ORDER BY completed_at DESC 
    LIMIT 5
", ARRAY_A);

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta http-equiv="refresh" content="5">
    <title>Queue Progress</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            max-width: 800px;
            margin: 50px auto;
            padding: 20px;
            background: #f5f5f5;
        }
        .card {
            background: white;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        h1 {
            color: #333;
            margin-top: 0;
        }
        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin: 20px 0;
        }
        .stat {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 6px;
            text-align: center;
        }
        .stat-value {
            font-size: 32px;
            font-weight: bold;
            color: #2271b1;
        }
        .stat-label {
            font-size: 12px;
            color: #666;
            text-transform: uppercase;
            margin-top: 5px;
        }
        .progress-bar {
            width: 100%;
            height: 30px;
            background: #e0e0e0;
            border-radius: 15px;
            overflow: hidden;
            margin: 20px 0;
        }
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #4CAF50, #45a049);
            transition: width 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        th, td {
            padding: 10px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        th {
            background: #f8f9fa;
            font-weight: 600;
        }
        .status-pending { color: #f59e0b; }
        .status-processing { color: #3b82f6; }
        .status-completed { color: #10b981; }
        .status-failed { color: #ef4444; }
        .refresh-notice {
            text-align: center;
            color: #666;
            font-size: 14px;
            margin-top: 20px;
        }
    </style>
</head>
<body>
    <div class="card">
        <h1>🚀 Embedding Regeneration Progress</h1>
        
        <div class="progress-bar">
            <div class="progress-fill" style="width: <?php echo $progress; ?>%">
                <?php echo $progress; ?>%
            </div>
        </div>

        <div class="stats">
            <div class="stat">
                <div class="stat-value"><?php echo $total; ?></div>
                <div class="stat-label">Total Jobs</div>
            </div>
            <div class="stat">
                <div class="stat-value status-completed"><?php echo $completed; ?></div>
                <div class="stat-label">Completed</div>
            </div>
            <div class="stat">
                <div class="stat-value status-pending"><?php echo $pending; ?></div>
                <div class="stat-label">Pending</div>
            </div>
            <div class="stat">
                <div class="stat-value status-processing"><?php echo $processing; ?></div>
                <div class="stat-label">Processing</div>
            </div>
            <?php if ($failed > 0): ?>
            <div class="stat">
                <div class="stat-value status-failed"><?php echo $failed; ?></div>
                <div class="stat-label">Failed</div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($recent)): ?>
    <div class="card">
        <h2>📊 Recent Completions (with Batch API)</h2>
        <table>
            <thead>
                <tr>
                    <th>Job ID</th>
                    <th>Completed At</th>
                    <th>Duration</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recent as $job): ?>
                <tr>
                    <td>#<?php echo $job['id']; ?></td>
                    <td><?php echo $job['completed_at']; ?></td>
                    <td><strong><?php echo $job['duration']; ?>s</strong></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <div class="refresh-notice">
        ⏱️ Auto-refreshing every 5 seconds...
        <?php if ($pending > 0): ?>
        <br><strong>Note:</strong> Jobs process automatically in background. Keep this page open to monitor progress.
        <?php endif; ?>
    </div>

    <?php if ($progress >= 100): ?>
    <div class="card" style="background: #d1fae5; border: 2px solid #10b981;">
        <h2 style="color: #065f46; margin: 0;">✅ All Done!</h2>
        <p style="margin: 10px 0 0 0;">All embeddings regenerated with Batch API. You can now test § 1 retrieval!</p>
    </div>
    <?php endif; ?>
</body>
</html>
