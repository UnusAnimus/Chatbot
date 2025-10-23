<?php
/**
 * Test actual RAG response with current settings
 */

define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../../wp-load.php';

// Manually instantiate the REST API class to use its methods
require_once plugin_dir_path(__FILE__) . 'includes/rest-api.php';

$rest_api = new Dual_Chatbot_Rest_API();

// Reflection to access private method
$reflection = new ReflectionClass($rest_api);
$method = $reflection->getMethod('get_similar_chunks');
$method->setAccessible(true);

$create_embedding_method = $reflection->getMethod('create_embedding');
$create_embedding_method->setAccessible(true);

$query = "Was steht in § 1 der Statuten?";
echo "=== Test: Aktuelle RAG-Response für '$query' ===\n\n";

try {
    // Create embedding
    echo "1. Erstelle Embedding...\n";
    $embedding = $create_embedding_method->invoke($rest_api, $query);
    echo "   Embedding erstellt: " . count($embedding) . " Dimensionen\n\n";
    
    // Get similar chunks (using current limit in code)
    echo "2. Hole ähnliche Chunks...\n";
    $chunks = $method->invoke($rest_api, $embedding, 10, 'advisor');
    echo "   Gefundene Chunks: " . count($chunks) . "\n\n";
    
    echo "=== Top-Chunks ===\n\n";
    foreach ($chunks as $i => $chunk) {
        $num = $i + 1;
        $sim = round($chunk['similarity'], 4);
        $preview = substr($chunk['chunk_text'], 0, 150);
        echo "[$num] Similarity: $sim\n";
        echo "    Text: $preview...\n\n";
        
        // Check if this chunk contains § 1
        if (stripos($chunk['chunk_text'], '§ 1') !== false) {
            echo "    ✅ Enthält § 1!\n\n";
        }
    }
    
    // Check if § 1 is in the results
    $has_s1 = false;
    foreach ($chunks as $chunk) {
        if (stripos($chunk['chunk_text'], '§ 1') !== false) {
            $has_s1 = true;
            break;
        }
    }
    
    if ($has_s1) {
        echo "\n✅ SUCCESS: § 1 ist in den Top-10 Chunks enthalten!\n";
        echo "Der Chatbot sollte jetzt antworten können.\n";
    } else {
        echo "\n❌ PROBLEM: § 1 ist NICHT in den Top-10 Chunks!\n";
        echo "Die Similarity-Scores sind zu niedrig.\n";
    }
    
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
}
