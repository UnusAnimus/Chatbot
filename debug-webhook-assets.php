<?php
/**
 * Debug: Webhook Asset Loading
 * 
 * Direkt aufrufen: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/debug-webhook-assets.php
 */

// WordPress laden
require_once('../../../wp-load.php');

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Webhook Assets Debug</title>
    <style>
        body { font-family: monospace; padding: 20px; background: #1e1e1e; color: #d4d4d4; }
        h1 { color: #4ec9b0; }
        h2 { color: #569cd6; margin-top: 30px; }
        .success { color: #4ec9b0; }
        .error { color: #f48771; }
        .info { color: #ce9178; }
        pre { background: #2d2d2d; padding: 15px; border-radius: 5px; overflow-x: auto; }
        code { background: #2d2d2d; padding: 2px 6px; border-radius: 3px; }
        .section { margin: 20px 0; padding: 15px; background: #252526; border-radius: 5px; }
    </style>
</head>
<body>
    <h1>🔍 Webhook Assets Debug</h1>

    <?php
    $plugin_dir = plugin_dir_path(__FILE__);
    $webhook_js = $plugin_dir . 'assets/js/chatbot-webhooks.js';
    $webhook_css = $plugin_dir . 'assets/css/chatbot-webhooks.css';
    ?>

    <div class="section">
        <h2>1. Datei-Existenz prüfen</h2>
        
        <p><strong>chatbot-webhooks.js:</strong></p>
        <?php if (file_exists($webhook_js)): ?>
            <p class="success">✓ Datei existiert</p>
            <pre>Pfad: <?php echo esc_html($webhook_js); ?>
Größe: <?php echo number_format(filesize($webhook_js)); ?> Bytes
Geändert: <?php echo date('d.m.Y H:i:s', filemtime($webhook_js)); ?>
Lesbar: <?php echo is_readable($webhook_js) ? '✓ Ja' : '✗ Nein'; ?></pre>
        <?php else: ?>
            <p class="error">✗ Datei NICHT gefunden!</p>
            <pre>Gesuchter Pfad: <?php echo esc_html($webhook_js); ?></pre>
        <?php endif; ?>

        <p><strong>chatbot-webhooks.css:</strong></p>
        <?php if (file_exists($webhook_css)): ?>
            <p class="success">✓ Datei existiert</p>
            <pre>Pfad: <?php echo esc_html($webhook_css); ?>
Größe: <?php echo number_format(filesize($webhook_css)); ?> Bytes
Geändert: <?php echo date('d.m.Y H:i:s', filemtime($webhook_css)); ?>
Lesbar: <?php echo is_readable($webhook_css) ? '✓ Ja' : '✗ Nein'; ?></pre>
        <?php else: ?>
            <p class="error">✗ Datei NICHT gefunden!</p>
            <pre>Gesuchter Pfad: <?php echo esc_html($webhook_css); ?></pre>
        <?php endif; ?>
    </div>

    <div class="section">
        <h2>2. Plugin-Status prüfen</h2>
        
        <?php
        $plugin_file = 'dual-chatbot-plugin-main/dual-chatbot-plugin.php';
        $is_active = is_plugin_active($plugin_file);
        ?>
        
        <p><strong>Plugin aktiv:</strong> 
            <?php if ($is_active): ?>
                <span class="success">✓ Ja</span>
            <?php else: ?>
                <span class="error">✗ Nein (Plugin muss aktiviert werden!)</span>
            <?php endif; ?>
        </p>

        <?php
        $plugin_data = get_plugin_data($plugin_dir . 'dual-chatbot-plugin.php');
        ?>
        <pre>Name: <?php echo esc_html($plugin_data['Name']); ?>
Version: <?php echo esc_html($plugin_data['Version']); ?></pre>
    </div>

    <div class="section">
        <h2>3. Enqueued Scripts prüfen</h2>
        
        <?php
        global $wp_scripts, $wp_styles;
        
        // Trigger wp_enqueue_scripts action
        do_action('wp_enqueue_scripts');
        
        $webhook_script_registered = isset($wp_scripts->registered['dual-chatbot-webhooks']);
        $webhook_style_registered = isset($wp_styles->registered['dual-chatbot-webhooks-style']);
        ?>
        
        <p><strong>dual-chatbot-webhooks Script:</strong>
            <?php if ($webhook_script_registered): ?>
                <span class="success">✓ Registriert</span>
                <?php
                $script = $wp_scripts->registered['dual-chatbot-webhooks'];
                ?>
                <pre>Handle: <?php echo esc_html($script->handle); ?>
Src: <?php echo esc_html($script->src); ?>
Deps: <?php echo implode(', ', $script->deps); ?>
Ver: <?php echo esc_html($script->ver); ?></pre>
            <?php else: ?>
                <span class="error">✗ NICHT registriert</span>
                <p class="info">Das Script wird nicht geladen!</p>
            <?php endif; ?>
        </p>

        <p><strong>dual-chatbot-webhooks-style CSS:</strong>
            <?php if ($webhook_style_registered): ?>
                <span class="success">✓ Registriert</span>
                <?php
                $style = $wp_styles->registered['dual-chatbot-webhooks-style'];
                ?>
                <pre>Handle: <?php echo esc_html($style->handle); ?>
Src: <?php echo esc_html($style->src); ?>
Ver: <?php echo esc_html($style->ver); ?></pre>
            <?php else: ?>
                <span class="error">✗ NICHT registriert</span>
                <p class="info">Das Stylesheet wird nicht geladen!</p>
            <?php endif; ?>
        </p>
    </div>

    <div class="section">
        <h2>4. Alle registrierten Chatbot-Assets</h2>
        
        <p><strong>Scripts:</strong></p>
        <pre><?php
        foreach ($wp_scripts->registered as $handle => $script) {
            if (strpos($handle, 'chatbot') !== false || strpos($script->src, 'chatbot') !== false) {
                echo "• {$handle}\n  → {$script->src}\n\n";
            }
        }
        ?></pre>

        <p><strong>Styles:</strong></p>
        <pre><?php
        foreach ($wp_styles->registered as $handle => $style) {
            if (strpos($handle, 'chatbot') !== false || strpos($style->src, 'chatbot') !== false) {
                echo "• {$handle}\n  → {$style->src}\n\n";
            }
        }
        ?></pre>
    </div>

    <div class="section">
        <h2>5. WordPress Debug-Info</h2>
        <pre>WP_DEBUG: <?php echo defined('WP_DEBUG') && WP_DEBUG ? 'true' : 'false'; ?>
WP_DEBUG_LOG: <?php echo defined('WP_DEBUG_LOG') && WP_DEBUG_LOG ? 'true' : 'false'; ?>
SCRIPT_DEBUG: <?php echo defined('SCRIPT_DEBUG') && SCRIPT_DEBUG ? 'true' : 'false'; ?>

WordPress Version: <?php echo get_bloginfo('version'); ?>
PHP Version: <?php echo PHP_VERSION; ?>
Theme: <?php echo wp_get_theme()->get('Name'); ?></pre>
    </div>

    <div class="section">
        <h2>6. Lösungsvorschläge</h2>
        
        <?php if (!$is_active): ?>
            <div class="error">
                <p><strong>⚠️ Plugin ist NICHT aktiv!</strong></p>
                <p>Lösung: WordPress Admin → Plugins → "Dual Chatbot" aktivieren</p>
            </div>
        <?php endif; ?>

        <?php if ($is_active && !$webhook_script_registered): ?>
            <div class="error">
                <p><strong>⚠️ Script wird nicht registriert, obwohl Plugin aktiv!</strong></p>
                <p>Mögliche Ursachen:</p>
                <ul>
                    <li>Plugin-Cache: Plugin deaktivieren → aktivieren</li>
                    <li>Object-Cache: <code>wp cache flush</code> (falls Redis/Memcached)</li>
                    <li>Browser-Cache: Strg + Shift + R</li>
                    <li>file_exists() gibt false: Dateipfad überprüfen</li>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($webhook_script_registered): ?>
            <div class="success">
                <p><strong>✓ Alles sieht gut aus!</strong></p>
                <p>Script wird korrekt registriert. Falls Frontend nicht funktioniert:</p>
                <ul>
                    <li>Browser-Cache leeren (Strg + Shift + R)</li>
                    <li>Browser Console öffnen (F12) und prüfen: <code>window.DualChatbotWebhooks</code></li>
                    <li>Network Tab prüfen: chatbot-webhooks.js wird geladen?</li>
                </ul>
            </div>
        <?php endif; ?>
    </div>

    <div class="section">
        <h2>7. Direkter URL-Test</h2>
        
        <?php
        $js_url = plugins_url('assets/js/chatbot-webhooks.js', __FILE__);
        $css_url = plugins_url('assets/css/chatbot-webhooks.css', __FILE__);
        ?>
        
        <p>Testen Sie, ob die Dateien direkt erreichbar sind:</p>
        <p>
            <a href="<?php echo esc_url($js_url); ?>" target="_blank" style="color: #4ec9b0;">
                → chatbot-webhooks.js öffnen
            </a>
        </p>
        <p>
            <a href="<?php echo esc_url($css_url); ?>" target="_blank" style="color: #4ec9b0;">
                → chatbot-webhooks.css öffnen
            </a>
        </p>
        <p class="info">Sollte den Dateiinhalt zeigen, nicht 404 Error!</p>
    </div>

    <div class="section">
        <h2>8. JavaScript Schnelltest</h2>
        
        <p>Kopieren Sie diesen Code in die Browser Console (F12) auf Ihrer WordPress-Seite:</p>
        <pre>// Prüfen ob Modul geladen
console.log('DualChatbotWebhooks:', window.DualChatbotWebhooks);

// Manuell Formular öffnen
if (window.DualChatbotWebhooks) {
    window.DualChatbotWebhooks.showLeadForm();
} else {
    console.error('Webhook-Modul nicht geladen!');
}</pre>
    </div>

    <p style="margin-top: 40px; color: #808080; text-align: center;">
        Debug-Timestamp: <?php echo date('d.m.Y H:i:s'); ?>
    </p>
</body>
</html>
