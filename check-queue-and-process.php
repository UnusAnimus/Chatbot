<?php
/**
 * Check Queue Status and Process
 */

require_once __DIR__ . '/../../../wp-load.php';

global $wpdb;

echo "<h1>Queue Status Check</h1>";

// Get the latest document
$latest_doc = $wpdb->get_row(
    "SELECT * FROM {$wpdb->prefix}chatbot_knowledge ORDER BY id DESC LIMIT 1"
);

if (!$latest_doc) {
    echo "<p class='error'>❌ No documents in database!</p>";
    exit;
}

$doc_id = $latest_doc->id;
$doc = $latest_doc;

echo "<h2>Document Check</h2>";
if ($doc) {
    echo "<p class='success'>✅ Document found: {$doc->title}</p>";
    echo "<p>Content length: " . strlen($doc->content) . " bytes</p>";
    echo "<p>Bot type: {$doc->bot_type}</p>";
} else {
    echo "<p class='error'>❌ Document not found!</p>";
    exit;
}

// Check queue
$queue_table = $wpdb->prefix . 'dcb_queue';
$jobs = $wpdb->get_results(
    "SELECT * FROM {$queue_table} ORDER BY id DESC LIMIT 10"
);

echo "<h2>Queue Jobs (last 10)</h2>";
if (empty($jobs)) {
    echo "<p class='error'>❌ NO jobs in queue!</p>";
    echo "<p>This means the upload didn't create a queue job.</p>";
} else {
    echo "<table border='1' cellpadding='10'>";
    echo "<tr><th>ID</th><th>Job Type</th><th>Status</th><th>Attempts</th><th>Payload</th><th>Error</th><th>Scheduled</th></tr>";
    foreach ($jobs as $job) {
        $payload = json_decode($job->payload_json, true);
        $payload_str = json_encode($payload, JSON_PRETTY_PRINT);
        
        // Highlight if this is for document 36
        $row_class = '';
        if (isset($payload['document_id']) && $payload['document_id'] == 36) {
            $row_class = 'style="background: #ffffcc;"';
        }
        
        echo "<tr {$row_class}>";
        echo "<td>{$job->id}</td>";
        echo "<td>{$job->job_type}</td>";
        echo "<td><strong>{$job->status}</strong></td>";
        echo "<td>{$job->attempts}</td>";
        echo "<td><pre style='max-width: 400px; overflow: auto;'>" . htmlspecialchars($payload_str) . "</pre></td>";
        echo "<td>" . htmlspecialchars($job->last_error ?? '') . "</td>";
        echo "<td>" . ($job->scheduled_at ?? $job->created_at ?? 'N/A') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    // Check specifically for document 36
    $doc_36_jobs = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$queue_table} WHERE payload_json LIKE %s",
        '%"document_id":36%'
    ));
    
    if (empty($doc_36_jobs)) {
        echo "<p class='error'>❌ NO queue job found for document 36!</p>";
        echo "<p>The upload code did NOT create a queue job for this document.</p>";
    } else {
        echo "<p class='success'>✅ Found " . count($doc_36_jobs) . " job(s) for document 36</p>";
    }
}

// Check chunks
$chunks = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}rag_chunks WHERE document_id = %d",
    $doc_id
));

echo "<h2>Chunks for Document {$doc_id}</h2>";
echo "<p>Found: <strong>" . count($chunks) . "</strong> chunks</p>";

if (!empty($chunks)) {
    echo "<table border='1' cellpadding='10'>";
    echo "<tr><th>ID</th><th>Chunk Text (first 100 chars)</th><th>Has Embedding</th></tr>";
    foreach (array_slice($chunks, 0, 5) as $chunk) {
        $has_embedding = !empty($chunk->embedding) ? '✅' : '❌';
        echo "<tr>";
        echo "<td>{$chunk->id}</td>";
        echo "<td>" . htmlspecialchars(substr($chunk->chunk_text, 0, 100)) . "...</td>";
        echo "<td>{$has_embedding}</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// Button to manually trigger queue processing
echo "<h2>Manual Queue Processing</h2>";
if (isset($_GET['process'])) {
    echo "<p>🔄 Processing queue...</p>";
    
    require_once __DIR__ . '/includes/queue-worker.php';
    $worker = new DCB_Queue_Worker();
    $worker->process_queue();
    
    echo "<p class='success'>✅ Queue processing completed!</p>";
    echo "<p><a href='?'>Refresh to see results</a></p>";
} else {
    echo "<p><a href='?process=1' style='display: inline-block; padding: 10px 20px; background: #0073aa; color: white; text-decoration: none; border-radius: 5px;'>▶️ Process Queue Now</a></p>";
}

?>
<style>
    body { font-family: Arial; max-width: 1200px; margin: 30px auto; padding: 20px; }
    .success { color: green; font-weight: bold; }
    .error { color: red; font-weight: bold; }
    table { border-collapse: collapse; margin: 20px 0; }
    th { background: #f0f0f0; }
    pre { font-size: 12px; }
</style>
