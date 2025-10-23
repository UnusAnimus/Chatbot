<?php
/**
 * Directly test the RAG search without WordPress overhead
 */

// Database connection
$mysqli = new mysqli('localhost', 'root', '', 'wordpress');

if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}

echo "=== RAG Search Verification ===\n\n";

// 1. Check chunks with bot_type='members'
$result = $mysqli->query("SELECT COUNT(*) as count FROM wp_rag_chunks WHERE bot_type = 'members' AND embedding IS NOT NULL");
$row = $result->fetch_assoc();
echo "1. Chunks with bot_type='members' and embeddings: {$row['count']}\n";

// 2. Check chunks with bot_type='advisor'
$result = $mysqli->query("SELECT COUNT(*) as count FROM wp_rag_chunks WHERE bot_type = 'advisor' AND embedding IS NOT NULL");
$row = $result->fetch_assoc();
echo "2. Chunks with bot_type='advisor' and embeddings: {$row['count']}\n\n";

// 3. Sample query that get_similar_chunks() would execute
echo "3. Testing exact query from get_similar_chunks():\n";
$stmt = $mysqli->prepare("SELECT c.id, c.document_id, LEFT(c.chunk_text, 80) as preview, k.title
     FROM wp_rag_chunks c
     INNER JOIN wp_chatbot_knowledge k ON c.document_id = k.id
     WHERE c.bot_type = ? AND c.embedding IS NOT NULL AND c.embedding != ''
     ORDER BY c.document_id, c.id
     LIMIT 10");
$bot_type = 'members';
$stmt->bind_param('s', $bot_type);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo "   ❌ ERROR: Query returned 0 rows!\n";
} else {
    echo "   ✅ Query returned {$result->num_rows} rows:\n";
    while ($row = $result->fetch_assoc()) {
        $preview = str_replace("\n", " ", $row['preview']);
        echo "      - Chunk #{$row['id']}: {$preview}...\n";
    }
}

echo "\n=== Next Steps ===\n";
echo "If chunks are found above, the issue is likely:\n";
echo "1. PHP opcache is caching old code → Restart Apache\n";
echo "2. WordPress object cache → Clear cache\n";
echo "3. Browser cache → Hard refresh (Ctrl+Shift+R)\n";

$mysqli->close();
