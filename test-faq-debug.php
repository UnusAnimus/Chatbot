<?php
/**
 * Debug Test: FAQ Message Processing
 * 
 * Simulates exactly what happens when a message is submitted to the FAQ bot.
 */

// Load WordPress
require_once dirname(__FILE__, 4) . '/wp-load.php';

// Load plugin class
require_once __DIR__ . '/dual-chatbot-plugin.php';

echo "<h1>FAQ Bot Debug Test</h1>\n";
echo "<p><em>Simulating FAQ message submission...</em></p>\n";

// Test message
$test_message = "Hallo, das ist ein Test";

echo "<h2>Step 1: Check Plugin State</h2>\n";

$plugin_enabled = get_option('dual_chatbot_enabled', '0');
echo "<p>Plugin enabled: <strong>" . ($plugin_enabled === '1' ? '✅ YES' : '❌ NO') . "</strong></p>\n";

$api_key = get_option('dual_chatbot_openai_api_key', '');
echo "<p>API Key: <strong>" . (empty($api_key) ? '❌ NOT SET' : '✅ SET (' . strlen($api_key) . ' chars)') . "</strong></p>\n";

echo "<h2>Step 2: Check FAQ Matcher Class</h2>\n";

if (class_exists('DCB_FAQ_Matcher')) {
    echo "<p>✅ DCB_FAQ_Matcher class exists</p>\n";
    
    try {
        $matcher = new DCB_FAQ_Matcher();
        echo "<p>✅ DCB_FAQ_Matcher instantiated successfully</p>\n";
        
        $match_result = $matcher->find_match($test_message, 'faq');
        
        if ($match_result && isset($match_result['answer'])) {
            echo "<p style='color:green;'>✅ FAQ Matcher found a match!</p>\n";
            echo "<blockquote>" . esc_html($match_result['answer']) . "</blockquote>\n";
        } else {
            echo "<p style='color:orange;'>⚠ FAQ Matcher returned no match (will fallback to RAG)</p>\n";
            echo "<pre>" . print_r($match_result, true) . "</pre>\n";
        }
    } catch (Exception $e) {
        echo "<p style='color:red;'>❌ FAQ Matcher ERROR: " . esc_html($e->getMessage()) . "</p>\n";
        echo "<pre>" . esc_html($e->getTraceAsString()) . "</pre>\n";
    }
} else {
    echo "<p style='color:orange;'>⚠ DCB_FAQ_Matcher class does not exist</p>\n";
}

echo "<h2>Step 3: Check Knowledge Base</h2>\n";

global $wpdb;
$knowledge_table = $wpdb->prefix . 'chatbot_knowledge';

$total = $wpdb->get_var("SELECT COUNT(*) FROM $knowledge_table");
echo "<p>Total knowledge entries: <strong>$total</strong></p>\n";

if ($total > 0) {
    $public_count = $wpdb->get_var("SELECT COUNT(*) FROM $knowledge_table WHERE visibility='public'");
    $member_count = $wpdb->get_var("SELECT COUNT(*) FROM $knowledge_table WHERE visibility='members'");
    
    echo "<p>Public (FAQ) entries: <strong>$public_count</strong></p>\n";
    echo "<p>Members (Advisor) entries: <strong>$member_count</strong></p>\n";
} else {
    echo "<p style='color:orange;'>⚠ Knowledge Base is EMPTY - FAQ bot will work without RAG context</p>\n";
}

echo "<h2>Step 4: Simulate Embedding Creation</h2>\n";

try {
    $endpoint = 'https://api.openai.com/v1/embeddings';
    $body = [
        'model' => 'text-embedding-ada-002',
        'input' => mb_substr($test_message, 0, 2048),
    ];
    
    $args = [
        'headers' => [
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . $api_key,
        ],
        'body' => wp_json_encode($body),
        'timeout' => 60,
    ];
    
    echo "<p>Creating embedding for: <em>" . esc_html($test_message) . "</em></p>\n";
    flush();
    
    $response = wp_remote_post($endpoint, $args);
    
    if (is_wp_error($response)) {
        echo "<p style='color:red;'>❌ Embedding ERROR: " . esc_html($response->get_error_message()) . "</p>\n";
    } else {
        $status = wp_remote_retrieve_response_code($response);
        
        if ($status !== 200) {
            $body_raw = wp_remote_retrieve_body($response);
            echo "<p style='color:red;'>❌ Embedding API returned status $status</p>\n";
            echo "<pre>" . esc_html($body_raw) . "</pre>\n";
        } else {
            $json = json_decode(wp_remote_retrieve_body($response), true);
            if (!empty($json['data'][0]['embedding'])) {
                $embedding = $json['data'][0]['embedding'];
                echo "<p style='color:green;'>✅ Embedding created: " . count($embedding) . " dimensions</p>\n";
            } else {
                echo "<p style='color:red;'>❌ Unexpected embedding response structure</p>\n";
            }
        }
    }
} catch (Exception $e) {
    echo "<p style='color:red;'>❌ Exception: " . esc_html($e->getMessage()) . "</p>\n";
}

echo "<h2>Step 5: Simulate Chat Completion</h2>\n";

try {
    $prompt_messages = [
        ['role' => 'system', 'content' => "Du bist ausschließlich ein Experte für österreichisches Gemeinnützigkeits- und Vereinsrecht. Du beantwortest nur Fragen zu diesem Thema und verweigerst höflich jede Auskunft zu anderen juristischen, steuerlichen oder gesellschaftlichen Themen, insbesondere zu anderen Ländern. Wenn eine Frage nichts mit dem österreichischen Gemeinnützigkeits- oder Vereinsrecht zu tun hat, bitte erkläre freundlich, dass du dazu keine Auskunft geben darfst und ausschließlich auf dieses Spezialgebiet beschränkt bist."],
        ['role' => 'system', 'content' => 'Antworte ausschließlich auf Deutsch, in korrekter Rechtschreibung und Grammatik, ohne Begrüßungen, Floskeln oder Entschuldigungen. Formuliere präzise und klar.'],
        ['role' => 'user', 'content' => $test_message]
    ];
    
    $model = get_option('dual_chatbot_faq_model', 'gpt-4o');
    
    echo "<p>Using model: <strong>$model</strong></p>\n";
    echo "<p>Sending chat completion request...</p>\n";
    flush();
    
    $endpoint = 'https://api.openai.com/v1/chat/completions';
    $body = [
        'model' => $model,
        'messages' => $prompt_messages,
        'temperature' => 0.7,
    ];
    
    $args = [
        'headers' => [
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . $api_key,
        ],
        'body' => wp_json_encode($body),
        'timeout' => 60,
    ];
    
    $response = wp_remote_post($endpoint, $args);
    
    if (is_wp_error($response)) {
        echo "<p style='color:red;'>❌ Chat Completion ERROR: " . esc_html($response->get_error_message()) . "</p>\n";
    } else {
        $status = wp_remote_retrieve_response_code($response);
        $body_raw = wp_remote_retrieve_body($response);
        
        if ($status !== 200) {
            echo "<p style='color:red;'>❌ Chat Completion API returned status $status</p>\n";
            echo "<pre>" . esc_html($body_raw) . "</pre>\n";
        } else {
            $json = json_decode($body_raw, true);
            
            if (isset($json['choices'][0]['message']['content'])) {
                $response_text = $json['choices'][0]['message']['content'];
                echo "<p style='color:green;'>✅ SUCCESS! Bot Response:</p>\n";
                echo "<blockquote>" . nl2br(esc_html($response_text)) . "</blockquote>\n";
            } else {
                echo "<p style='color:red;'>❌ Unexpected response structure</p>\n";
                echo "<pre>" . esc_html(substr($body_raw, 0, 500)) . "...</pre>\n";
            }
        }
    }
} catch (Exception $e) {
    echo "<p style='color:red;'>❌ Exception: " . esc_html($e->getMessage()) . "</p>\n";
    echo "<pre>" . esc_html($e->getTraceAsString()) . "</pre>\n";
}

echo "<hr>\n";
echo "<h2>Summary</h2>\n";
echo "<p>If all steps above passed, the FAQ bot SHOULD work. If you still get a 500 error, check:</p>\n";
echo "<ul>\n";
echo "<li>Browser console for JavaScript errors</li>\n";
echo "<li>WordPress debug.log (enable WP_DEBUG_LOG in wp-config.php)</li>\n";
echo "<li>Apache error.log (C:\\xampp\\apache\\logs\\error.log)</li>\n";
echo "<li>PHP error.log (C:\\xampp\\php\\logs\\php_error_log)</li>\n";
echo "</ul>\n";

echo "<p><em>Test completed at " . date('Y-m-d H:i:s') . "</em></p>\n";
