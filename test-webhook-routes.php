<?php
/**
 * Webhook Routes Direct Test
 * 
 * URL: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/test-webhook-routes.php
 */

// WordPress laden
require_once('../../../wp-load.php');

// Get WordPress data
$rest_url = rest_url();
$nonce = wp_create_nonce('wp_rest');
$user_id = get_current_user_id();

// Read HTML template
$html = file_get_contents(__DIR__ . '/test-webhook-routes.html');

// Replace placeholders
$html = str_replace('%%REST_URL%%', esc_js($rest_url), $html);
$html = str_replace('%%NONCE%%', esc_js($nonce), $html);
$html = str_replace('%%USER_ID%%', esc_js($user_id), $html);

// Output
header('Content-Type: text/html; charset=utf-8');
echo $html;
