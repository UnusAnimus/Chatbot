<?php
/**
 * Fix Bot Type Mapping
 * Changes bot_type from 'advisor' to 'members' for all documents and chunks
 */

require_once __DIR__ . '/../../../wp-load.php';

global $wpdb;

echo "<h1>Fix Bot Type Mapping</h1>";
echo "<p>The Advisor chatbot uses <code>bot_type='members'</code> internally.</p>";
echo "<p>Some documents were saved with <code>bot_type='advisor'</code> which causes them to not be found.</p>";

// Check current state
$advisor_docs = $wpdb->get_var(
	"SELECT COUNT(*) FROM {$wpdb->prefix}chatbot_knowledge WHERE bot_type = 'advisor'"
);

$members_docs = $wpdb->get_var(
	"SELECT COUNT(*) FROM {$wpdb->prefix}chatbot_knowledge WHERE bot_type = 'members'"
);

$advisor_chunks = $wpdb->get_var(
	"SELECT COUNT(*) FROM {$wpdb->prefix}rag_chunks WHERE bot_type = 'advisor'"
);

$members_chunks = $wpdb->get_var(
	"SELECT COUNT(*) FROM {$wpdb->prefix}rag_chunks WHERE bot_type = 'members'"
);

echo "<h2>Current State</h2>";
echo "<table border='1' cellpadding='10'>";
echo "<tr><th>Category</th><th>bot_type='advisor'</th><th>bot_type='members'</th></tr>";
echo "<tr><td><strong>Documents</strong></td><td>{$advisor_docs}</td><td>{$members_docs}</td></tr>";
echo "<tr><td><strong>Chunks</strong></td><td>{$advisor_chunks}</td><td>{$members_chunks}</td></tr>";
echo "</table>";

if ($advisor_docs > 0 || $advisor_chunks > 0) {
	echo "<p class='error'>❌ Found {$advisor_docs} document(s) and {$advisor_chunks} chunk(s) with bot_type='advisor'</p>";
	echo "<p>These should be changed to bot_type='members' to work with the Advisor chatbot.</p>";
	
	if (isset($_GET['fix'])) {
		echo "<h2>Fixing Bot Types...</h2>";
		
		// Update documents
		$doc_result = $wpdb->query(
			"UPDATE {$wpdb->prefix}chatbot_knowledge SET bot_type = 'members' WHERE bot_type = 'advisor'"
		);
		echo "<p class='success'>✅ Updated {$doc_result} document(s)</p>";
		
		// Update chunks
		$chunk_result = $wpdb->query(
			"UPDATE {$wpdb->prefix}rag_chunks SET bot_type = 'members' WHERE bot_type = 'advisor'"
		);
		echo "<p class='success'>✅ Updated {$chunk_result} chunk(s)</p>";
		
		echo "<p class='success'>🎉 Done! Now test your chatbot with 'Was steht in § 1 der Statuten?'</p>";
		echo "<p><a href='?'>← Back</a></p>";
	} else {
		echo "<p><a href='?fix=1' style='display: inline-block; padding: 15px 30px; background: #d63638; color: white; text-decoration: none; border-radius: 5px; font-size: 16px;'>🔧 Fix Bot Types Now</a></p>";
	}
} else {
	echo "<p class='success'>✅ No fixes needed! All documents and chunks use bot_type='members'</p>";
}

?>
<style>
	body { font-family: Arial; max-width: 1000px; margin: 30px auto; padding: 20px; }
	.success { color: green; font-weight: bold; }
	.error { color: red; font-weight: bold; }
	table { border-collapse: collapse; margin: 20px 0; }
	th { background: #f0f0f0; }
	th, td { padding: 10px; }
</style>
