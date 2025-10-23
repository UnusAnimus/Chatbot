<?php
/**
 * Force Plugin Re-activation
 * 
 * URL: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/force-reactivate.php
 */

// WordPress laden
require_once('../../../wp-load.php');

// Security check
if (!current_user_can('manage_options')) {
    wp_die('Keine Berechtigung!');
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Plugin Re-Activation</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            max-width: 800px;
            margin: 40px auto;
            padding: 20px;
            background: #f5f5f5;
        }
        .box {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        h1 { color: #0066cc; }
        .success {
            background: #d4edda;
            color: #155724;
            padding: 15px;
            border-radius: 6px;
            border-left: 4px solid #28a745;
            margin: 20px 0;
        }
        .error {
            background: #f8d7da;
            color: #721c24;
            padding: 15px;
            border-radius: 6px;
            border-left: 4px solid #dc3545;
            margin: 20px 0;
        }
        pre {
            background: #2d2d2d;
            color: #f8f8f2;
            padding: 15px;
            border-radius: 6px;
            overflow-x: auto;
        }
        a.button {
            display: inline-block;
            padding: 12px 24px;
            background: #0066cc;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            margin: 10px 5px;
        }
    </style>
</head>
<body>
    <div class="box">
        <h1>🔄 Plugin Re-Activation</h1>

        <?php
        $plugin_file = 'dual-chatbot-plugin-main/dual-chatbot-plugin.php';
        
        // Deactivate
        deactivate_plugins($plugin_file);
        echo '<p>⏳ Plugin deaktiviert...</p>';
        
        // Wait a moment
        usleep(500000); // 0.5 seconds
        
        // Activate
        $result = activate_plugin($plugin_file);
        
        if (is_wp_error($result)) {
            echo '<div class="error">';
            echo '<strong>❌ Fehler beim Aktivieren!</strong><br>';
            echo esc_html($result->get_error_message());
            echo '</div>';
        } else {
            echo '<div class="success">';
            echo '<strong>✅ Plugin erfolgreich reaktiviert!</strong><br>';
            echo 'Alle Hooks und Routen wurden neu registriert.';
            echo '</div>';
            
            // Flush rewrite rules
            flush_rewrite_rules();
            echo '<p>✅ Rewrite rules geflushed</p>';
            
            // Trigger rest_api_init
            do_action('rest_api_init');
            echo '<p>✅ REST API initialisiert</p>';
        }
        ?>

        <h2>📋 Registrierte Webhook-Routen:</h2>

        <?php
        $rest_server = rest_get_server();
        $routes = $rest_server->get_routes();

        $webhook_routes = [];
        foreach ($routes as $route => $endpoints) {
            if (strpos($route, 'capture_lead') !== false || strpos($route, 'register_event') !== false) {
                $webhook_routes[$route] = $endpoints;
            }
        }

        if (!empty($webhook_routes)): ?>
            <div class="success">
                <strong>✅ Webhook-Routen gefunden!</strong>
                <pre><?php
                foreach ($webhook_routes as $route => $endpoints) {
                    echo $route . "\n";
                    echo "  URL: " . rest_url($route) . "\n";
                    foreach ($endpoints as $endpoint) {
                        echo "  Methods: " . implode(', ', $endpoint['methods']) . "\n";
                    }
                    echo "\n";
                }
                ?></pre>
            </div>
        <?php else: ?>
            <div class="error">
                <strong>❌ Keine Webhook-Routen gefunden!</strong>
                <p>Die Routen wurden nicht registriert. Mögliche Ursachen:</p>
                <ul>
                    <li>PHP-Fehler in includes/rest-api.php</li>
                    <li>Klasse wird nicht instanziiert</li>
                    <li>Hook rest_api_init wird nicht aufgerufen</li>
                </ul>
            </div>
        <?php endif; ?>

        <h2>🧪 Nächste Schritte:</h2>
        
        <a href="test-webhook-routes.php" class="button">
            → Route-Tests öffnen
        </a>
        
        <a href="<?php echo admin_url('plugins.php'); ?>" class="button">
            → Plugins verwalten
        </a>

        <a href="../../../" class="button" style="background: #28a745;">
            → WordPress-Seite öffnen
        </a>
    </div>
</body>
</html>
