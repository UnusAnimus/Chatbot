<?php
/**
 * Test bot_type mapping fix - verify RAG search finds chunks with bot_type='members'
 * 
 * Run: php test-bot-type-fix.php
 */

require_once __DIR__ . '/../../../wp-load.php';

echo "=== Testing Bot Type Mapping Fix ===\n\n";

global $wpdb;
$chunks_table = $wpdb->prefix . 'rag_chunks';
$docs_table = $wpdb->prefix . 'chatbot_knowledge';

// 1. Check chunks in database
echo "1. Checking chunks in database:\n";
$total_chunks = $wpdb->get_var("SELECT COUNT(*) FROM {$chunks_table}");
$members_chunks = $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$chunks_table} WHERE bot_type = %s",
    'members'
));
$advisor_chunks = $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$chunks_table} WHERE bot_type = %s",
    'advisor'
));

echo "   Total chunks: {$total_chunks}\n";
echo "   bot_type='members': {$members_chunks}\n";
echo "   bot_type='advisor': {$advisor_chunks}\n\n";

// 2. Simulate what get_similar_chunks() will do with 'members' context
echo "2. Testing get_similar_chunks() query with bot_type='members':\n";
$rows = $wpdb->get_results($wpdb->prepare(
    "SELECT c.id, c.document_id, LEFT(c.chunk_text, 100) as preview, k.title
     FROM {$chunks_table} c
     INNER JOIN {$docs_table} k ON c.document_id = k.id
     WHERE c.bot_type = %s AND c.embedding IS NOT NULL AND c.embedding != ''
     ORDER BY c.document_id, c.id
     LIMIT 10",
    'members'
), ARRAY_A);

if (empty($rows)) {
    echo "   ❌ ERROR: No chunks found with bot_type='members'!\n";
} else {
    echo "   ✅ SUCCESS: Found " . count($rows) . " chunks\n";
    echo "   Sample chunks:\n";
    foreach ($rows as $row) {
        $preview = str_replace("\n", " ", $row['preview']);
        echo "      - Chunk #{$row['id']} (doc {$row['document_id']}): {$preview}...\n";
        echo "        Document: {$row['title']}\n";
    }
}

echo "\n3. Expected behavior:\n";
echo "   - Frontend sends context='advisor'\n";
echo "   - process_advisor_message() calls get_similar_chunks(\$embedding, 25, 'members')\n";
echo "   - get_similar_chunks() uses bot_type='members' for database query\n";
echo "   - Query finds {$members_chunks} chunks and returns top 25 by similarity\n";
echo "   - Bot receives context and cites actual statute content\n\n";

echo "=== Test Complete ===\n";
echo "Next step: Ask bot 'Was steht in § 1 der Statuten?' to verify it quotes actual content.\n";
