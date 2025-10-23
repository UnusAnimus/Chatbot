<?php
/**
 * Queue job to regenerate embeddings in background
 * Avoids PHP timeout by processing in batches via queue
 */

require_once(__DIR__ . '/../../../wp-load.php');

if (!current_user_can('manage_options')) {
    die('Access denied');
}

global $wpdb;
$chunks_table = $wpdb->prefix . 'rag_chunks';
$queue_table = $wpdb->prefix . 'dcb_queue';

echo "<h1>Queue Embedding Regeneration</h1>\n";

// Get chunks that need re-embedding
$chunks = $wpdb->get_results($wpdb->prepare(
    "SELECT id FROM {$chunks_table} WHERE bot_type = %s ORDER BY id",
    'members'
), ARRAY_A);

echo "<p>Found " . count($chunks) . " chunks to re-embed</p>\n";

if (empty($chunks)) {
    die("No chunks found!");
}

// Create batches of 50 chunks each
$batch_size = 50;
$batches = array_chunk($chunks, $batch_size);

echo "<p>Creating " . count($batches) . " queue jobs (batch size: {$batch_size})...</p>\n";
echo "<pre>\n";

$queued = 0;
foreach ($batches as $batch_num => $batch) {
    $chunk_ids = array_column($batch, 'id');
    
    $result = $wpdb->insert(
        $queue_table,
        [
            'job_type' => 'regenerate_embeddings',
            'payload_json' => json_encode(['chunk_ids' => $chunk_ids]),
            'status' => 'pending',
            'created_at' => current_time('mysql'),
        ],
        ['%s', '%s', '%s', '%s']
    );
    
    if ($result) {
        echo "Batch " . ($batch_num + 1) . ": Queued " . count($chunk_ids) . " chunks (IDs: " . min($chunk_ids) . "-" . max($chunk_ids) . ")\n";
        $queued++;
    } else {
        echo "Batch " . ($batch_num + 1) . ": FAILED - " . $wpdb->last_error . "\n";
    }
}

echo "</pre>\n";
echo "<h2>Results</h2>\n";
echo "<p>✅ Queued {$queued} batch jobs</p>\n";
echo "<p>Total chunks to process: " . count($chunks) . "</p>\n";

// Trigger queue processing
echo "<h2>Triggering Queue Worker...</h2>\n";
$trigger_url = home_url('/wp-json/dualchatbot/v1/queue-trigger');
$trigger_response = wp_remote_post($trigger_url, [
    'blocking' => false,
    'timeout' => 1,
]);

echo "<p>Queue worker triggered. Processing will happen in background.</p>\n";
echo "<p><strong>Refresh this page in 30 seconds to check progress.</strong></p>\n";

// Show current queue status
echo "<h2>Queue Status</h2>\n";
$pending = $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE job_type='regenerate_embeddings' AND status='pending'");
$processing = $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE job_type='regenerate_embeddings' AND status='processing'");
$completed = $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE job_type='regenerate_embeddings' AND status='completed'");
$failed = $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE job_type='regenerate_embeddings' AND status='failed'");

echo "<table border='1' cellpadding='5'>";
echo "<tr><th>Status</th><th>Count</th></tr>";
echo "<tr><td>Pending</td><td>{$pending}</td></tr>";
echo "<tr><td>Processing</td><td>{$processing}</td></tr>";
echo "<tr><td>Completed</td><td>{$completed}</td></tr>";
echo "<tr><td>Failed</td><td>{$failed}</td></tr>";
echo "</table>";

if ($completed == count($batches)) {
    echo "<p style='color: green; font-size: 18px; font-weight: bold;'>✓ ALL BATCHES COMPLETED! Test the chatbot now.</p>";
}
