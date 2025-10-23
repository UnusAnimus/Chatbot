<?php
/**
 * Temporary script to flush WordPress rewrite rules and REST API cache
 * Run once via browser: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin/flush-routes.php
 * Then DELETE this file!
 */

// Load WordPress
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/wp-load.php';

// Check if user is admin
if (!current_user_can('manage_options')) {
    die('ERROR: Insufficient permissions. You must be logged in as administrator.');
}

echo "<h1>WordPress REST API Cache Flush</h1>\n";
echo "<pre>\n";

// 1. Flush rewrite rules (regenerates REST routes)
echo "1. Flushing rewrite rules...\n";
flush_rewrite_rules(true);
echo "   ✓ Done\n\n";

// 2. Delete REST API transients
echo "2. Deleting REST API caches...\n";
delete_transient('rest_api_route_cache');
delete_transient('rest_route_checklist');
wp_cache_flush();
echo "   ✓ Done\n\n";

// 3. Test if endpoint is now available
echo "3. Testing system-diagnostics endpoint...\n";
$url = home_url('/wp-json/dual-chatbot/v1/system-diagnostics');
echo "   URL: $url\n";

$response = wp_remote_get($url);
if (is_wp_error($response)) {
    echo "   ✗ ERROR: " . $response->get_error_message() . "\n";
} else {
    $code = wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);
    
    if ($code === 200) {
        echo "   ✓ SUCCESS! Status: $code\n";
        echo "   Response:\n";
        $data = json_decode($body, true);
        if ($data) {
            echo "   - PHP Version: " . ($data['php_version'] ?? 'N/A') . "\n";
            echo "   - WordPress: " . ($data['wordpress_version'] ?? 'N/A') . "\n";
            echo "   - Plugin: " . ($data['plugin_version'] ?? 'N/A') . "\n";
        }
    } else {
        echo "   ✗ FAILED! Status: $code\n";
        echo "   Response: " . substr($body, 0, 500) . "\n";
    }
}

echo "\n";
echo "4. Registered REST routes for 'dual-chatbot/v1':\n";
$server = rest_get_server();
$routes = $server->get_routes();
$found = false;
foreach ($routes as $route => $handlers) {
    if (strpos($route, '/dual-chatbot/v1') !== false) {
        echo "   - $route\n";
        $found = true;
    }
}
if (!$found) {
    echo "   ✗ No routes found for 'dual-chatbot/v1'!\n";
    echo "   This indicates the REST API class is not being initialized.\n";
}

echo "\n";
echo "</pre>\n";
echo "<hr>\n";
echo "<p><strong>✓ Flush complete!</strong></p>\n";
echo "<p>Reload your admin page and test the 'System Health Check' button.</p>\n";
echo "<p style='color: red;'><strong>IMPORTANT: Delete this file after use!</strong></p>\n";
