<?php
/**
 * Regenerate ALL embeddings with text-embedding-3-small
 * This ensures query embeddings match stored chunk embeddings
 */

require_once(__DIR__ . '/../../../wp-load.php');

if (!current_user_can('manage_options')) {
    die('Access denied');
}

global $wpdb;
$chunks_table = $wpdb->prefix . 'rag_chunks';

echo "<h1>Regenerate Embeddings</h1>\n";

// Get all chunks with bot_type='members'
$chunks = $wpdb->get_results($wpdb->prepare(
    "SELECT id, chunk_text FROM {$chunks_table} WHERE bot_type = %s ORDER BY id",
    'members'
), ARRAY_A);

echo "<p>Found " . count($chunks) . " chunks with bot_type='members'</p>\n";

if (empty($chunks)) {
    die("No chunks found!");
}

// Get OpenAI API key
$api_key = get_option('dual_chatbot_openai_api_key');
if (empty($api_key)) {
    die("OpenAI API key not configured!");
}

echo "<h2>Regenerating embeddings...</h2>\n";
echo "<pre>\n";

$success = 0;
$failed = 0;
$batch_size = 10; // Process in batches to avoid rate limits

foreach (array_chunk($chunks, $batch_size) as $batch_num => $batch) {
    echo "Processing batch " . ($batch_num + 1) . " (" . count($batch) . " chunks)...\n";
    flush();
    
    foreach ($batch as $chunk) {
        $chunk_id = $chunk['id'];
        $text = $chunk['chunk_text'];
        
        if (empty($text)) {
            echo "  Chunk {$chunk_id}: SKIPPED (empty text)\n";
            $failed++;
            continue;
        }
        
        // Call OpenAI Embeddings API
        $response = wp_remote_post('https://api.openai.com/v1/embeddings', [
            'timeout' => 30,
            'headers' => [
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $api_key,
            ],
            'body' => json_encode([
                'model' => 'text-embedding-3-small',
                'input' => $text,
            ]),
        ]);
        
        if (is_wp_error($response)) {
            echo "  Chunk {$chunk_id}: ERROR - " . $response->get_error_message() . "\n";
            $failed++;
            continue;
        }
        
        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        if (!isset($body['data'][0]['embedding'])) {
            echo "  Chunk {$chunk_id}: ERROR - No embedding in response\n";
            $failed++;
            continue;
        }
        
        $embedding = $body['data'][0]['embedding'];
        
        // Update database
        $updated = $wpdb->update(
            $chunks_table,
            ['embedding' => json_encode($embedding)],
            ['id' => $chunk_id],
            ['%s'],
            ['%d']
        );
        
        if ($updated === false) {
            echo "  Chunk {$chunk_id}: DB ERROR - " . $wpdb->last_error . "\n";
            $failed++;
        } else {
            echo "  Chunk {$chunk_id}: ✓\n";
            $success++;
        }
        
        // Rate limit: 3000 requests/min for text-embedding-3-small
        // Sleep 20ms between requests = max 50 req/sec = 3000/min
        usleep(20000);
    }
    
    echo "Batch complete. Sleeping 1 second...\n\n";
    sleep(1);
}

echo "</pre>\n";
echo "<h2>Results</h2>\n";
echo "<p>✅ Success: {$success}</p>\n";
echo "<p>❌ Failed: {$failed}</p>\n";
echo "<p><strong>Total: " . ($success + $failed) . "</strong></p>\n";

if ($success > 0) {
    echo "<p style='color: green; font-weight: bold;'>✓ Embeddings regenerated! Test the chatbot again with 'Was steht in § 1 der Statuten?'</p>\n";
}
