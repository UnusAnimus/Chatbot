<?php
/**
 * Re-process Documents with 0 Chunks
 * Finds all documents with 0 chunks and creates queue jobs for them
 */

require_once __DIR__ . '/../../../wp-load.php';

global $wpdb;

echo "<h1>Re-process Documents with 0 Chunks</h1>";

// Find all documents
$documents = $wpdb->get_results(
	"SELECT k.* 
	FROM {$wpdb->prefix}chatbot_knowledge k
	LEFT JOIN (
		SELECT document_id, COUNT(*) as chunk_count 
		FROM {$wpdb->prefix}rag_chunks 
		GROUP BY document_id
	) c ON k.id = c.document_id
	WHERE c.chunk_count IS NULL OR c.chunk_count = 0
	ORDER BY k.id DESC"
);

echo "<h2>Documents with 0 Chunks</h2>";

if (empty($documents)) {
	echo "<p class='success'>✅ All documents have chunks!</p>";
	exit;
}

echo "<p>Found <strong>" . count($documents) . "</strong> document(s) without chunks:</p>";

echo "<table border='1' cellpadding='10'>";
echo "<tr><th>ID</th><th>Title</th><th>Bot Type</th><th>Content Length</th><th>Uploaded</th><th>Action</th></tr>";

foreach ($documents as $doc) {
	$content_length = strlen($doc->content);
	$content_mb = round($content_length / 1024 / 1024, 2);
	
	// Check if already queued
	$queued = $wpdb->get_var($wpdb->prepare(
		"SELECT COUNT(*) FROM {$wpdb->prefix}dcb_queue 
		WHERE payload_json LIKE %s AND status IN ('pending', 'running')",
		'%"document_id":' . $doc->id . '%'
	));
	
	echo "<tr>";
	echo "<td>{$doc->id}</td>";
	echo "<td>" . htmlspecialchars($doc->title) . "</td>";
	echo "<td>{$doc->bot_type}</td>";
	echo "<td>{$content_length} bytes ({$content_mb} MB)</td>";
	echo "<td>{$doc->uploaded_at}</td>";
	
	if ($queued > 0) {
		echo "<td><em>Already queued</em></td>";
	} else {
		echo "<td><a href='?reprocess=" . $doc->id . "' style='padding: 5px 10px; background: #0073aa; color: white; text-decoration: none; border-radius: 3px;'>🔄 Reprocess</a></td>";
	}
	echo "</tr>";
}
echo "</table>";

// Handle reprocess request
if (isset($_GET['reprocess'])) {
	$doc_id = intval($_GET['reprocess']);
	$doc = $wpdb->get_row($wpdb->prepare(
		"SELECT * FROM {$wpdb->prefix}chatbot_knowledge WHERE id = %d",
		$doc_id
	));
	
	if (!$doc) {
		echo "<p class='error'>❌ Document not found!</p>";
		exit;
	}
	
	echo "<h2>Reprocessing Document {$doc_id}</h2>";
	echo "<p><strong>Title:</strong> " . htmlspecialchars($doc->title) . "</p>";
	
	// Create queue job
	$job_data = array(
		'document_id' => $doc->id,
		'filename'    => $doc->title,
		'bot_type'    => $doc->bot_type,
		'content'     => $doc->content,
	);
	
	$result = $wpdb->insert(
		$wpdb->prefix . 'dcb_queue',
		array(
			'job_type'     => 'create_chunks',
			'payload_json' => wp_json_encode($job_data),
			'status'       => 'pending',
			'created_at'   => current_time('mysql'),
		),
		array('%s', '%s', '%s', '%s')
	);
	
	if ($result) {
		$job_id = $wpdb->insert_id;
		echo "<p class='success'>✅ Queue job {$job_id} created!</p>";
		
		// Trigger immediate processing
		require_once __DIR__ . '/includes/queue-worker.php';
		echo "<p>🔄 Processing queue...</p>";
		
		$processed = DCB_Queue_Worker::process_queue(1);
		
		if ($processed > 0) {
			echo "<p class='success'>✅ Processed {$processed} job(s)!</p>";
			
			// Check chunks created
			$chunk_count = $wpdb->get_var($wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}rag_chunks WHERE document_id = %d",
				$doc_id
			));
			
			echo "<p><strong>Chunks created:</strong> {$chunk_count}</p>";
			
			if ($chunk_count > 0) {
				echo "<p class='success'>🎉 SUCCESS! Document now has chunks!</p>";
			} else {
				echo "<p class='error'>⚠️ No chunks created - check for errors</p>";
			}
		} else {
			echo "<p class='error'>⚠️ Queue processing returned 0</p>";
		}
		
		echo "<p><a href='?'>← Back to list</a></p>";
	} else {
		echo "<p class='error'>❌ Failed to create queue job: " . $wpdb->last_error . "</p>";
	}
}

// Button to process all
if (!isset($_GET['reprocess']) && !empty($documents)) {
	echo "<h2>Bulk Actions</h2>";
	
	if (isset($_GET['reprocess_all'])) {
		echo "<h3>Reprocessing All Documents...</h3>";
		
		$created = 0;
		foreach ($documents as $doc) {
			// Check if already queued
			$queued = $wpdb->get_var($wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}dcb_queue 
				WHERE payload_json LIKE %s AND status IN ('pending', 'running')",
				'%"document_id":' . $doc->id . '%'
			));
			
			if ($queued > 0) {
				echo "<p>⏭️ Document {$doc->id} already queued, skipping...</p>";
				continue;
			}
			
			$job_data = array(
				'document_id' => $doc->id,
				'filename'    => $doc->title,
				'bot_type'    => $doc->bot_type,
				'content'     => $doc->content,
			);
			
			$result = $wpdb->insert(
				$wpdb->prefix . 'dcb_queue',
				array(
					'job_type'     => 'create_chunks',
					'payload_json' => wp_json_encode($job_data),
					'status'       => 'pending',
					'created_at'   => current_time('mysql'),
				),
				array('%s', '%s', '%s', '%s')
			);
			
			if ($result) {
				$created++;
				echo "<p class='success'>✅ Queued document {$doc->id}: {$doc->title}</p>";
			}
		}
		
		echo "<p><strong>Created {$created} queue jobs</strong></p>";
		
		if ($created > 0) {
			require_once __DIR__ . '/includes/queue-worker.php';
			echo "<p>🔄 Processing queue...</p>";
			
			$processed = DCB_Queue_Worker::process_queue(10);
			echo "<p class='success'>✅ Processed {$processed} job(s)!</p>";
		}
		
		echo "<p><a href='?'>✅ Done! Click to refresh</a></p>";
	} else {
		echo "<p><a href='?reprocess_all=1' style='display: inline-block; padding: 10px 20px; background: #d63638; color: white; text-decoration: none; border-radius: 5px; font-size: 16px;'>🔄 Reprocess All Documents</a></p>";
		echo "<p style='color: #666;'><small>This will create queue jobs for all documents with 0 chunks and process them immediately.</small></p>";
	}
}

?>
<style>
	body { font-family: Arial; max-width: 1200px; margin: 30px auto; padding: 20px; }
	.success { color: green; font-weight: bold; }
	.error { color: red; font-weight: bold; }
	table { border-collapse: collapse; margin: 20px 0; width: 100%; }
	th { background: #f0f0f0; }
	th, td { padding: 10px; }
</style>
