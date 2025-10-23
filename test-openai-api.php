<?php
/**
 * Test OpenAI API Connection
 * 
 * Directly tests if the OpenAI API key works with a simple chat completion request.
 */

// Load WordPress
require_once dirname(__FILE__, 4) . '/wp-load.php';

echo "<h1>OpenAI API Test</h1>\n";

// Get API key from database
$api_key = get_option('dual_chatbot_openai_api_key', '');

if (empty($api_key)) {
    echo "<p style='color:red;'>❌ ERROR: No API key found in database!</p>\n";
    exit;
}

echo "<p>✓ API Key found: " . substr($api_key, 0, 20) . "..." . substr($api_key, -10) . "</p>\n";
echo "<p>Key length: " . strlen($api_key) . " characters</p>\n";

// Test 1: Simple chat completion
echo "<h2>Test 1: Chat Completion API</h2>\n";

$endpoint = 'https://api.openai.com/v1/chat/completions';
$body = [
    'model' => 'gpt-4o',
    'messages' => [
        ['role' => 'user', 'content' => 'Sage nur "Test erfolgreich" auf Deutsch.']
    ],
    'max_tokens' => 50,
];

$args = [
    'headers' => [
        'Content-Type' => 'application/json',
        'Authorization' => 'Bearer ' . $api_key,
    ],
    'body' => wp_json_encode($body),
    'timeout' => 30,
];

echo "<p>Sending request to OpenAI...</p>\n";
flush();

$response = wp_remote_post($endpoint, $args);

if (is_wp_error($response)) {
    echo "<p style='color:red;'>❌ ERROR: " . esc_html($response->get_error_message()) . "</p>\n";
    exit;
}

$status = wp_remote_retrieve_response_code($response);
$body_raw = wp_remote_retrieve_body($response);

echo "<p><strong>HTTP Status:</strong> " . esc_html($status) . "</p>\n";

if ($status !== 200) {
    echo "<p style='color:red;'>❌ ERROR Response:</p>\n";
    echo "<pre>" . esc_html($body_raw) . "</pre>\n";
    exit;
}

$json = json_decode($body_raw, true);

if (isset($json['choices'][0]['message']['content'])) {
    echo "<p style='color:green;'>✅ SUCCESS! Response from GPT-4:</p>\n";
    echo "<blockquote>" . esc_html($json['choices'][0]['message']['content']) . "</blockquote>\n";
} else {
    echo "<p style='color:orange;'>⚠ Unexpected response structure:</p>\n";
    echo "<pre>" . esc_html($body_raw) . "</pre>\n";
}

// Test 2: Embeddings API (used by FAQ mode)
echo "<h2>Test 2: Embeddings API (FAQ-Bot Requirement)</h2>\n";

$endpoint = 'https://api.openai.com/v1/embeddings';
$body = [
    'model' => 'text-embedding-ada-002',
    'input' => 'Test embedding',
];

$args = [
    'headers' => [
        'Content-Type' => 'application/json',
        'Authorization' => 'Bearer ' . $api_key,
    ],
    'body' => wp_json_encode($body),
    'timeout' => 30,
];

echo "<p>Sending embedding request to OpenAI...</p>\n";
flush();

$response = wp_remote_post($endpoint, $args);

if (is_wp_error($response)) {
    echo "<p style='color:red;'>❌ ERROR: " . esc_html($response->get_error_message()) . "</p>\n";
    exit;
}

$status = wp_remote_retrieve_response_code($response);
$body_raw = wp_remote_retrieve_body($response);

echo "<p><strong>HTTP Status:</strong> " . esc_html($status) . "</p>\n";

if ($status !== 200) {
    echo "<p style='color:red;'>❌ ERROR Response:</p>\n";
    echo "<pre>" . esc_html($body_raw) . "</pre>\n";
    
    // Try to decode error message
    $json = json_decode($body_raw, true);
    if (isset($json['error']['message'])) {
        echo "<p><strong>Error Message:</strong> " . esc_html($json['error']['message']) . "</p>\n";
    }
} else {
    $json = json_decode($body_raw, true);
    
    if (isset($json['data'][0]['embedding'])) {
        $embedding_size = count($json['data'][0]['embedding']);
        echo "<p style='color:green;'>✅ SUCCESS! Embedding created with " . $embedding_size . " dimensions</p>\n";
        echo "<p>First 5 values: " . implode(', ', array_slice($json['data'][0]['embedding'], 0, 5)) . "...</p>\n";
    } else {
        echo "<p style='color:orange;'>⚠ Unexpected response structure:</p>\n";
        echo "<pre>" . esc_html(substr($body_raw, 0, 500)) . "...</pre>\n";
    }
}

echo "<hr>\n<p><em>Test completed at " . date('Y-m-d H:i:s') . "</em></p>\n";
