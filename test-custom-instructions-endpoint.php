<?php
/**
 * Test Custom Instructions REST Endpoint
 * 
 * Run from browser: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/test-custom-instructions-endpoint.php
 */

// Load WordPress
require_once(__DIR__ . '/../../../wp-load.php');

header('Content-Type: text/plain; charset=utf-8');

echo "=== Custom Instructions REST Endpoint Test ===\n\n";

// Check if user is logged in
if (!is_user_logged_in()) {
    echo "❌ NOT LOGGED IN\n";
    echo "Please login to WordPress first!\n";
    exit;
}

echo "✓ User logged in: " . wp_get_current_user()->user_login . "\n";
echo "✓ Has manage_options: " . (current_user_can('manage_options') ? 'YES' : 'NO') . "\n\n";

// Check if REST API is available
echo "=== REST API Status ===\n";
$rest_url = rest_url('dual-chatbot/v1/custom_instructions');
echo "Endpoint URL: " . $rest_url . "\n\n";

// Test GET
echo "=== Test GET ===\n";
$request = new WP_REST_Request('GET', '/dual-chatbot/v1/custom_instructions');
$request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));

$rest_server = rest_get_server();
$response = $rest_server->dispatch($request);

if ($response->is_error()) {
    echo "❌ GET failed\n";
    print_r($response->as_error());
} else {
    echo "✓ GET successful\n";
    $data = $response->get_data();
    echo "Instructions length: " . $data['length'] . " chars\n";
    echo "First 200 chars: " . substr($data['instructions'], 0, 200) . "...\n\n";
}

// Test POST
echo "=== Test POST ===\n";
$test_content = "TEST INSTRUCTIONS FROM PHP SCRIPT\n" . date('Y-m-d H:i:s') . "\n\nThis is a test.";

$request = new WP_REST_Request('POST', '/dual-chatbot/v1/custom_instructions');
$request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
$request->set_param('instructions', $test_content);

$response = $rest_server->dispatch($request);

if ($response->is_error()) {
    echo "❌ POST failed\n";
    print_r($response->as_error());
} else {
    echo "✓ POST successful\n";
    $data = $response->get_data();
    print_r($data);
}

// Verify save
echo "\n=== Verify Save ===\n";
$saved = get_option('dual_chatbot_custom_instructions', false);
if ($saved === false) {
    echo "❌ Option does not exist!\n";
} else {
    echo "✓ Option exists\n";
    echo "Length: " . strlen($saved) . " chars\n";
    echo "Matches test: " . ($saved === $test_content ? 'YES' : 'NO') . "\n";
}

echo "\n=== Check Route Registration ===\n";
$routes = $rest_server->get_routes();
if (isset($routes['/dual-chatbot/v1/custom_instructions'])) {
    echo "✓ Route is registered\n";
    print_r($routes['/dual-chatbot/v1/custom_instructions']);
} else {
    echo "❌ Route NOT registered!\n";
    echo "Available routes starting with /dual-chatbot/:\n";
    foreach ($routes as $route => $handlers) {
        if (strpos($route, '/dual-chatbot/') === 0) {
            echo "  - $route\n";
        }
    }
}
