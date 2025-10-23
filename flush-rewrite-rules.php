<?php
/**
 * Flush WordPress Rewrite Rules
 * 
 * Direkt aufrufen: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/flush-rewrite-rules.php
 * 
 * Löscht den Permalink-Cache und registriert alle REST-Routen neu.
 */

// WordPress laden
require_once('../../../wp-load.php');

// Sicherheitscheck
if (!current_user_can('manage_options')) {
    wp_die('Sie haben keine Berechtigung, diese Seite aufzurufen.');
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rewrite Rules Flush</title>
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
            border-radius: 8px;
            padding: 30px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        h1 {
            color: #0066cc;
            margin-top: 0;
        }
        .success {
            background: #d4edda;
            color: #155724;
            padding: 15px;
            border-radius: 6px;
            border-left: 4px solid #28a745;
            margin: 20px 0;
        }
        .info {
            background: #d1ecf1;
            color: #0c5460;
            padding: 15px;
            border-radius: 6px;
            border-left: 4px solid #17a2b8;
            margin: 20px 0;
        }
        pre {
            background: #2d2d2d;
            color: #f8f8f2;
            padding: 15px;
            border-radius: 6px;
            overflow-x: auto;
        }
        .route {
            padding: 8px;
            background: #f4f4f4;
            border-radius: 4px;
            margin: 5px 0;
            font-family: monospace;
            font-size: 13px;
        }
        .route-success {
            border-left: 3px solid #28a745;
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
        a.button:hover {
            background: #0052a3;
        }
    </style>
</head>
<body>
    <div class="box">
        <h1>🔄 Rewrite Rules Flush</h1>

        <?php
        // Flush rewrite rules
        flush_rewrite_rules();
        ?>

        <div class="success">
            <strong>✓ Rewrite Rules wurden erfolgreich gelöscht!</strong>
            <p>Alle REST-Routen wurden neu registriert.</p>
        </div>

        <h2>📋 Registrierte Webhook-Routen:</h2>

        <?php
        // Get REST server
        $rest_server = rest_get_server();
        $namespaces = $rest_server->get_namespaces();
        $routes = $rest_server->get_routes();

        $webhook_routes = [];
        foreach ($routes as $route => $endpoints) {
            if (strpos($route, 'capture_lead') !== false || strpos($route, 'register_event') !== false) {
                $webhook_routes[$route] = $endpoints;
            }
        }

        if (!empty($webhook_routes)):
            foreach ($webhook_routes as $route => $endpoints):
                $full_url = rest_url($route);
                ?>
                <div class="route route-success">
                    <strong><?php echo esc_html($route); ?></strong><br>
                    <small><?php echo esc_url($full_url); ?></small><br>
                    <?php foreach ($endpoints as $endpoint): ?>
                        <small style="color: #666;">
                            → Methode: <?php echo implode(', ', $endpoint['methods']); ?>
                            <?php if (isset($endpoint['args'])): ?>
                                | Parameter: <?php echo implode(', ', array_keys($endpoint['args'])); ?>
                            <?php endif; ?>
                        </small><br>
                    <?php endforeach; ?>
                </div>
            <?php endforeach;
        else: ?>
            <div class="info">
                <strong>⚠️ Keine Webhook-Routen gefunden!</strong>
                <p>Die Routen könnten noch nicht registriert sein. Bitte aktivieren Sie das Plugin neu.</p>
            </div>
        <?php endif; ?>

        <h2>🧪 Test-URLs:</h2>

        <?php
        $base_url = rest_url('chatbot/v1');
        $lead_url = $base_url . '/capture_lead';
        $event_url = $base_url . '/register_event';
        ?>

        <div class="info">
            <p><strong>Lead Capture:</strong></p>
            <code><?php echo esc_url($lead_url); ?></code>
            
            <p style="margin-top: 15px;"><strong>Event Registration:</strong></p>
            <code><?php echo esc_url($event_url); ?></code>

            <p style="margin-top: 15px;"><strong>Test in Browser Console (F12):</strong></p>
            <pre>// Lead Capture Test
fetch('<?php echo esc_js($lead_url); ?>', {
  method: 'POST',
  headers: {
    'Content-Type': 'application/json',
    'X-WP-Nonce': '<?php echo wp_create_nonce('wp_rest'); ?>'
  },
  body: JSON.stringify({
    name: 'Test User',
    email: 'test@example.com',
    interest: 'Test'
  })
})
.then(r => r.json())
.then(console.log)
.catch(console.error);</pre>
        </div>

        <h2>📊 Alle Chatbot-Routen:</h2>

        <?php
        $all_chatbot_routes = [];
        foreach ($routes as $route => $endpoints) {
            if (strpos($route, 'chatbot') !== false) {
                $all_chatbot_routes[$route] = $endpoints;
            }
        }

        if (!empty($all_chatbot_routes)): ?>
            <div style="max-height: 400px; overflow-y: auto; background: #f9f9f9; padding: 15px; border-radius: 6px;">
                <?php foreach ($all_chatbot_routes as $route => $endpoints): ?>
                    <div style="margin: 8px 0; padding: 8px; background: white; border-radius: 4px; font-size: 12px;">
                        <strong style="color: #0066cc;"><?php echo esc_html($route); ?></strong><br>
                        <?php foreach ($endpoints as $endpoint): ?>
                            <small style="color: #666;">
                                <?php echo implode(', ', $endpoint['methods']); ?>
                            </small>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <h2>🔧 Weitere Aktionen:</h2>

        <a href="<?php echo admin_url('options-permalink.php'); ?>" class="button">
            → Permalink-Einstellungen öffnen
        </a>

        <a href="<?php echo admin_url('plugins.php'); ?>" class="button">
            → Plugins verwalten
        </a>

        <a href="javascript:location.reload();" class="button" style="background: #6c757d;">
            ↻ Seite neu laden
        </a>

        <div class="info" style="margin-top: 30px;">
            <h3>✅ Nächste Schritte:</h3>
            <ol>
                <li>Browser-Cache leeren (<code>Strg + Shift + R</code>)</li>
                <li>WordPress-Seite neu laden</li>
                <li>Chatbot testen: "Ich brauche Kontakt"</li>
                <li>Formular ausfüllen und absenden</li>
            </ol>
            <p><strong>Sollte jetzt funktionieren!</strong> ✨</p>
        </div>
    </div>
</body>
</html>
<?php
// Log for debugging
error_log('[Dual Chatbot] Rewrite rules flushed at ' . current_time('mysql'));
?>
