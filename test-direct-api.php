<?php
/**
 * Direct REST API Test
 */

require_once('../../../wp-load.php');

echo "=== Testing Lead Capture Endpoint ===\n\n";

// Simulate REST request
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['CONTENT_TYPE'] = 'application/json';

// Create request
$request = new WP_REST_Request('POST', '/chatbot/v1/capture_lead');
$request->set_header('Content-Type', 'application/json');
$request->set_param('name', 'Test User');
$request->set_param('email', 'test@example.com');
$request->set_param('interest', 'Test');

// Get REST server
$rest_server = rest_get_server();

// Check if route exists
$routes = $rest_server->get_routes();
$route_exists = isset($routes['/chatbot/v1/capture_lead']);

echo "Route registered: " . ($route_exists ? "YES\n" : "NO\n");

if ($route_exists) {
    echo "Route details:\n";
    print_r($routes['/chatbot/v1/capture_lead']);
    echo "\n";
}

// Try to dispatch request
echo "\n=== Attempting Request ===\n";
try {
    $response = $rest_server->dispatch($request);
    
    echo "Status: " . $response->get_status() . "\n";
    echo "Data: ";
    print_r($response->get_data());
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}

echo "\n=== All Chatbot Routes ===\n";
foreach ($routes as $route => $handlers) {
    if (strpos($route, 'chatbot') !== false) {
        echo $route . "\n";
    }
}
