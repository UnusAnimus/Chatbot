<?php
/**
 * Check and Fix All Bot Types
 * Shows all documents and their bot_types, allows fixing them
 */

require_once __DIR__ . '/../../../wp-load.php';

global $wpdb;

echo "<h1>Bot Type Overview & Fix</h1>";

// Get all documents with their chunk counts
$docs = $wpdb->get_results(
	"SELECT k.id, k.title, k.bot_type, k.visibility,
		(SELECT COUNT(*) FROM {$wpdb->prefix}rag_chunks WHERE document_id = k.id) as chunks
	FROM {$wpdb->prefix}chatbot_knowledge k
	ORDER BY k.id DESC"
);

echo "<h2>All Documents</h2>";
echo "<table border='1' cellpadding='10' style='width:100%;'>";
echo "<tr><th>ID</th><th>Title</th><th>Current bot_type</th><th>Visibility</th><th>Chunks</th><th>Should be</th></tr>";

foreach ($docs as $doc) {
	$should_be = ($doc->visibility === 'members') ? 'members' : 'faq';
	$is_correct = ($doc->bot_type === $should_be);
	$row_style = $is_correct ? '' : 'style="background: #ffe0e0;"';
	
	echo "<tr {$row_style}>";
	echo "<td>{$doc->id}</td>";
	echo "<td>" . htmlspecialchars($doc->title) . "</td>";
	echo "<td><strong>{$doc->bot_type}</strong></td>";
	echo "<td>{$doc->visibility}</td>";
	echo "<td>{$doc->chunks}</td>";
	echo "<td>" . ($is_correct ? '✅ OK' : "❌ Should be: <strong>{$should_be}</strong>") . "</td>";
	echo "</tr>";
}
echo "</table>";

// Check chunks
$chunks_by_bot = $wpdb->get_results(
	"SELECT bot_type, COUNT(*) as count FROM {$wpdb->prefix}rag_chunks GROUP BY bot_type"
);

echo "<h2>Chunks by Bot Type</h2>";
echo "<table border='1' cellpadding='10'>";
echo "<tr><th>Bot Type</th><th>Count</th></tr>";
foreach ($chunks_by_bot as $row) {
	echo "<tr>";
	echo "<td><strong>{$row->bot_type}</strong></td>";
	echo "<td>{$row->count}</td>";
	echo "</tr>";
}
echo "</table>";

// Fix button
if (isset($_GET['fix_all'])) {
	echo "<h2>Fixing All Bot Types...</h2>";
	
	// Strategy: Set bot_type based on visibility
	// visibility='members' → bot_type='members'
	// visibility='public' → bot_type='faq'
	
	$updated_docs = 0;
	$updated_chunks = 0;
	
	foreach ($docs as $doc) {
		$target_bot_type = ($doc->visibility === 'members') ? 'members' : 'faq';
		
		if ($doc->bot_type !== $target_bot_type) {
			// Update document
			$result = $wpdb->update(
				$wpdb->prefix . 'chatbot_knowledge',
				array('bot_type' => $target_bot_type),
				array('id' => $doc->id),
				array('%s'),
				array('%d')
			);
			
			if ($result !== false) {
				$updated_docs++;
				echo "<p>✅ Updated document {$doc->id}: {$doc->bot_type} → {$target_bot_type}</p>";
				
				// Update its chunks
				$chunk_result = $wpdb->update(
					$wpdb->prefix . 'rag_chunks',
					array('bot_type' => $target_bot_type),
					array('document_id' => $doc->id),
					array('%s'),
					array('%d')
				);
				
				if ($chunk_result !== false) {
					$updated_chunks += $chunk_result;
					echo "<p>  → Updated {$chunk_result} chunks</p>";
				}
			}
		}
	}
	
	echo "<p class='success'>✅ Updated {$updated_docs} document(s) and {$updated_chunks} chunk(s)</p>";
	echo "<p><a href='?'>← Back to overview</a></p>";
	
} else {
	echo "<h2>Fix Bot Types</h2>";
	echo "<p>This will set bot_type based on visibility:</p>";
	echo "<ul>";
	echo "<li>visibility='members' → bot_type='members' (appears in Mitglieder Dokumente tab)</li>";
	echo "<li>visibility='public' → bot_type='faq' (appears in FAQ Dokumente tab)</li>";
	echo "</ul>";
	echo "<p><a href='?fix_all=1' style='display: inline-block; padding: 15px 30px; background: #d63638; color: white; text-decoration: none; border-radius: 5px; font-size: 16px;'>🔧 Fix All Bot Types</a></p>";
}

?>
<style>
	body { font-family: Arial; max-width: 1400px; margin: 30px auto; padding: 20px; }
	.success { color: green; font-weight: bold; }
	.error { color: red; font-weight: bold; }
	table { border-collapse: collapse; margin: 20px 0; }
	th { background: #f0f0f0; }
	th, td { padding: 10px; text-align: left; }
</style>
