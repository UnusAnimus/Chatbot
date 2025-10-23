<?php
/**
 * Icon System Test Script
 * Tests DCB_Icons class functionality
 */

// Load WordPress
$wp_load = __DIR__ . '/../../../../wp-load.php';
if (!file_exists($wp_load)) {
    die("WordPress not found. Expected at: {$wp_load}\n");
}
require_once $wp_load;

// Load icons system
require_once __DIR__ . '/includes/icons.php';

echo "========================================\n";
echo "Icon System Test\n";
echo "========================================\n\n";

// Test 1: Available icons
echo "1. Available Icons:\n";
$available = DCB_Icons::get_available_icons();
echo "   " . implode(', ', $available) . "\n\n";

// Test 2: Load individual icons
echo "2. Loading Individual Icons:\n";
foreach (['send', 'mic', 'close', 'minimize', 'search'] as $icon) {
    $svg = DCB_Icons::get($icon);
    $length = strlen($svg);
    $has_current_color = strpos($svg, 'currentColor') !== false;
    $status = $length > 0 ? '✅' : '❌';
    echo "   {$status} {$icon}: {$length} bytes";
    echo ($has_current_color ? ' [currentColor ✓]' : ' [no currentColor]');
    echo "\n";
}

// Test 3: Custom chatbot icon
echo "\n3. Custom Chatbot Icon:\n";
$chatbot = DCB_Icons::get('chatbot');
$chatbot_length = strlen($chatbot);
$chatbot_status = $chatbot_length > 0 ? '✅' : '❌';
echo "   {$chatbot_status} chatbot: {$chatbot_length} bytes\n";

// Test 4: Icon with attributes
echo "\n4. Icon with Custom Attributes:\n";
$custom = DCB_Icons::get('send', ['class' => 'icon-test', 'width' => '32']);
$has_class = strpos($custom, 'icon-test') !== false;
$has_width = strpos($custom, 'width="32"') !== false;
echo "   Class attribute: " . ($has_class ? '✅ Found' : '❌ Missing') . "\n";
echo "   Width attribute: " . ($has_width ? '✅ Found' : '❌ Missing') . "\n";

// Test 5: JavaScript integration
echo "\n5. JavaScript Integration Test:\n";
$all_icons = DCB_Icons::get_all_for_js();
$icon_count = count($all_icons);
echo "   Icons for JS: {$icon_count} total\n";
foreach ($all_icons as $name => $svg) {
    $length = strlen($svg);
    echo "   - {$name}: {$length} bytes\n";
}

// Test 6: Data URI generation
echo "\n6. Data URI Generation:\n";
$data_uri = DCB_Icons::get_data_uri('send');
$is_data_uri = strpos($data_uri, 'data:image/svg+xml,') === 0;
echo "   Send icon data URI: " . ($is_data_uri ? '✅ Valid' : '❌ Invalid') . "\n";
echo "   Length: " . strlen($data_uri) . " bytes\n";

echo "\n========================================\n";
echo "Test Complete\n";
echo "========================================\n";
