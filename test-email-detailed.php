<?php
/**
 * Detaillierter E-Mail-Test für Dual Chatbot Webhook-System
 * 
 * Öffnen Sie: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/test-email-detailed.php
 */

// WordPress Bootstrap
$wp_load = dirname(__DIR__, 3) . '/wp-load.php';
if (!file_exists($wp_load)) {
    die('<h1>WordPress nicht gefunden</h1><p>Bitte stellen Sie sicher, dass WordPress korrekt installiert ist.</p>');
}
require_once $wp_load;

// Sicherheitscheck
if (!current_user_can('manage_options')) {
    wp_die('Keine Berechtigung für diesen Test.');
}

header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dual Chatbot - E-Mail Test</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; padding: 20px; background: #f5f5f5; margin: 0; }
        .container { max-width: 900px; margin: 0 auto; background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        h1 { color: #2271b1; border-bottom: 3px solid #2271b1; padding-bottom: 10px; margin-top: 0; }
        h2 { color: #333; margin-top: 30px; font-size: 20px; }
        h3 { color: #555; font-size: 16px; margin-top: 20px; }
        .success { background: #d4edda; border-left: 4px solid #28a745; color: #155724; padding: 15px; border-radius: 4px; margin: 15px 0; }
        .error { background: #f8d7da; border-left: 4px solid #dc3545; color: #721c24; padding: 15px; border-radius: 4px; margin: 15px 0; }
        .warning { background: #fff3cd; border-left: 4px solid #ffc107; color: #856404; padding: 15px; border-radius: 4px; margin: 15px 0; }
        .info { background: #d1ecf1; border-left: 4px solid #17a2b8; color: #0c5460; padding: 15px; border-radius: 4px; margin: 15px 0; }
        pre { background: #f8f9fa; padding: 15px; border-radius: 4px; overflow-x: auto; font-size: 13px; }
        code { background: #e9ecef; padding: 2px 6px; border-radius: 3px; font-family: 'Courier New', monospace; font-size: 13px; }
        .btn { display: inline-block; padding: 10px 20px; background: #2271b1; color: white; text-decoration: none; border-radius: 4px; margin: 10px 5px 10px 0; cursor: pointer; }
        .btn:hover { background: #135e96; }
        table { width: 100%; border-collapse: collapse; margin: 15px 0; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #f8f9fa; font-weight: 600; }
        .status-ok { color: #28a745; font-weight: bold; }
        .status-error { color: #dc3545; font-weight: bold; }
        .status-warning { color: #ffc107; font-weight: bold; }
    </style>
</head>
<body>
    <div class="container">
        <h1>📧 Dual Chatbot - E-Mail System Test</h1>
        
        <?php
        // Test 1: System-Konfiguration
        echo '<h2>1️⃣ System-Konfiguration</h2>';
        echo '<table>';
        echo '<tr><th style="width:40%">Parameter</th><th style="width:40%">Wert</th><th style="width:20%">Status</th></tr>';
        
        // PHP mail() Funktion
        $mail_function = function_exists('mail');
        echo '<tr>';
        echo '<td><strong>PHP mail() Funktion</strong></td>';
        echo '<td>' . ($mail_function ? '✓ Verfügbar' : '✗ Nicht verfügbar') . '</td>';
        echo '<td class="' . ($mail_function ? 'status-ok' : 'status-error') . '">' . ($mail_function ? 'OK' : 'FEHLER') . '</td>';
        echo '</tr>';
        
        // SMTP Konfiguration
        $smtp_host = ini_get('SMTP');
        $smtp_port = ini_get('smtp_port');
        echo '<tr>';
        echo '<td><strong>SMTP Host</strong></td>';
        echo '<td>' . ($smtp_host ? esc_html($smtp_host) : '<em>Nicht konfiguriert</em>') . '</td>';
        echo '<td class="' . ($smtp_host ? 'status-ok' : 'status-warning') . '">' . ($smtp_host ? 'OK' : 'WARNUNG') . '</td>';
        echo '</tr>';
        
        echo '<tr>';
        echo '<td><strong>SMTP Port</strong></td>';
        echo '<td>' . ($smtp_port ? esc_html($smtp_port) : '<em>Nicht konfiguriert</em>') . '</td>';
        echo '<td class="' . ($smtp_port ? 'status-ok' : 'status-warning') . '">' . ($smtp_port ? 'OK' : 'WARNUNG') . '</td>';
        echo '</tr>';
        
        // WordPress E-Mail
        $admin_email = get_option('admin_email');
        echo '<tr>';
        echo '<td><strong>WordPress Admin E-Mail</strong></td>';
        echo '<td>' . esc_html($admin_email) . '</td>';
        echo '<td class="' . (is_email($admin_email) ? 'status-ok' : 'status-error') . '">' . (is_email($admin_email) ? 'OK' : 'FEHLER') . '</td>';
        echo '</tr>';
        
        // Webhook Fallback E-Mail
        $fallback_email = get_option('dcb_webhook_fallback_email', get_option('admin_email'));
        echo '<tr>';
        echo '<td><strong>Webhook Fallback E-Mail</strong></td>';
        echo '<td>' . esc_html($fallback_email) . '</td>';
        echo '<td class="' . (is_email($fallback_email) ? 'status-ok' : 'status-error') . '">' . (is_email($fallback_email) ? 'OK' : 'FEHLER') . '</td>';
        echo '</tr>';
        
        // Betriebssystem
        echo '<tr>';
        echo '<td><strong>Betriebssystem</strong></td>';
        echo '<td>' . PHP_OS . '</td>';
        echo '<td class="status-ok">INFO</td>';
        echo '</tr>';
        
        echo '</table>';
        
        // XAMPP Warning
        if (!$smtp_host && stripos(PHP_OS, 'WIN') !== false) {
            echo '<div class="warning">';
            echo '<strong>⚠️ XAMPP auf Windows erkannt - E-Mail-Versand nicht konfiguriert!</strong>';
            echo '<p>XAMPP kann standardmäßig keine E-Mails versenden. Lösungen:</p>';
            echo '<ol>';
            echo '<li><strong>WP Mail SMTP Plugin</strong> installieren (WordPress Admin → Plugins → Installieren → "WP Mail SMTP")</li>';
            echo '<li><strong>Webhook verwenden</strong> statt E-Mail (empfohlen für Tests!) → <a href="https://webhook.site" target="_blank">webhook.site</a></li>';
            echo '<li><strong>SMTP in php.ini konfigurieren</strong> (kompliziert, nicht empfohlen)</li>';
            echo '</ol>';
            echo '</div>';
        }
        
        // Test 2: WordPress wp_mail() Test
        echo '<h2>2️⃣ WordPress wp_mail() Test</h2>';
        
        $test_email = $fallback_email;
        $test_subject = '[Test] Dual Chatbot E-Mail-System (' . date('H:i:s') . ')';
        $test_message = '
        <html>
        <body style="font-family: Arial, sans-serif; padding: 20px; background: #f5f5f5;">
            <div style="max-width: 600px; margin: 0 auto; background: white; padding: 30px; border-radius: 8px;">
                <h2 style="color: #2271b1; border-bottom: 2px solid #2271b1; padding-bottom: 10px;">
                    Test-E-Mail vom Dual Chatbot Plugin
                </h2>
                <p>Dies ist eine automatische Test-E-Mail.</p>
                <table style="width: 100%; margin: 20px 0;">
                    <tr>
                        <td style="padding: 8px; background: #f8f9fa;"><strong>Zeitpunkt:</strong></td>
                        <td style="padding: 8px;">' . current_time('d.m.Y H:i:s') . '</td>
                    </tr>
                    <tr>
                        <td style="padding: 8px; background: #f8f9fa;"><strong>Plugin:</strong></td>
                        <td style="padding: 8px;">Dual Chatbot v1.1.0</td>
                    </tr>
                    <tr>
                        <td style="padding: 8px; background: #f8f9fa;"><strong>System:</strong></td>
                        <td style="padding: 8px;">' . PHP_OS . '</td>
                    </tr>
                </table>
                <hr style="border: 1px solid #ddd;">
                <p style="color: #666; font-size: 14px;">
                    <em>Wenn Sie diese E-Mail erhalten, funktioniert das E-Mail-System korrekt! ✓</em>
                </p>
            </div>
        </body>
        </html>';
        
        // E-Mail-Fehler abfangen
        $mail_error_message = '';
        add_action('wp_mail_failed', function($error) use (&$mail_error_message) {
            $mail_error_message = $error->get_error_message();
        });
        
        // E-Mail senden
        $mail_result = wp_mail(
            $test_email,
            $test_subject,
            $test_message,
            [
                'Content-Type: text/html; charset=UTF-8',
                'From: ' . get_bloginfo('name') . ' <' . $admin_email . '>'
            ]
        );
        
        if ($mail_result) {
            echo '<div class="success">';
            echo '<strong>✓ wp_mail() gab TRUE zurück</strong>';
            echo '<p>Eine Test-E-Mail wurde verarbeitet und an <strong>' . esc_html($test_email) . '</strong> übergeben.</p>';
            echo '<p><em><strong>Wichtig:</strong> "TRUE" bedeutet nur, dass PHP die E-Mail entgegengenommen hat. Die tatsächliche Zustellung hängt von Ihrer SMTP-Konfiguration ab!</em></p>';
            echo '<p>Bitte prüfen Sie:</p>';
            echo '<ul>';
            echo '<li>Posteingang von <strong>' . esc_html($test_email) . '</strong></li>';
            echo '<li>Spam-Ordner</li>';
            echo '<li>Server-Logs (falls verfügbar)</li>';
            echo '</ul>';
            echo '</div>';
        } else {
            echo '<div class="error">';
            echo '<strong>✗ wp_mail() gab FALSE zurück</strong>';
            echo '<p>Die E-Mail konnte nicht verarbeitet werden.</p>';
            if (!empty($mail_error_message)) {
                echo '<p><strong>Fehlermeldung:</strong> ' . esc_html($mail_error_message) . '</p>';
            }
            echo '</div>';
        }
        
        // Test 3: Webhook-Manager Test
        echo '<h2>3️⃣ Webhook-Manager Test</h2>';
        
        if (function_exists('dcb_capture_lead')) {
            echo '<div class="info">';
            echo '<strong>✓ dcb_capture_lead() Funktion gefunden</strong>';
            echo '</div>';
            
            echo '<h3>Lead-Capture Event Test:</h3>';
            
            $webhook_result = dcb_capture_lead(
                'Test-Interessent (E-Mail-Test)',
                $test_email,
                'E-Mail Funktionstest vom ' . current_time('d.m.Y H:i:s')
            );
            
            if ($webhook_result) {
                echo '<div class="success">';
                echo '<strong>✓ Lead-Capture erfolgreich ausgelöst</strong>';
                echo '<p>Das Webhook-System hat das Event verarbeitet. Prüfen Sie:</p>';
                echo '<ul>';
                echo '<li>E-Mail-Posteingang (falls kein Webhook konfiguriert)</li>';
                echo '<li>Webhook-Ziel (z.B. webhook.site, falls konfiguriert)</li>';
                echo '</ul>';
                echo '</div>';
            } else {
                echo '<div class="error">';
                echo '<strong>✗ Lead-Capture fehlgeschlagen</strong>';
                echo '</div>';
            }
            
        } else {
            echo '<div class="error">';
            echo '<strong>✗ dcb_capture_lead() Funktion nicht gefunden</strong>';
            echo '<p>Bitte stellen Sie sicher, dass <code>includes/webhooks.php</code> korrekt geladen wird.</p>';
            echo '</div>';
        }
        
        // Empfehlungen
        echo '<h2>4️⃣ Empfehlungen & Lösungen</h2>';
        
        echo '<div class="info">';
        echo '<h3>🔗 Für lokale Tests: Webhooks verwenden (empfohlen!)</h3>';
        echo '<ol>';
        echo '<li>Öffnen Sie <a href="https://webhook.site" target="_blank" style="color: #2271b1; text-decoration: underline;">webhook.site</a> in einem neuen Tab</li>';
        echo '<li>Kopieren Sie die angezeigte URL (z.B. <code>https://webhook.site/abc123...</code>)</li>';
        echo '<li>Gehen Sie zu <a href="' . admin_url('admin.php?page=dcb-webhooks') . '">Dual Chatbot → Webhooks</a></li>';
        echo '<li>Fügen Sie die URL unter <strong>"Lead-Generierung → Webhook-URL"</strong> ein</li>';
        echo '<li>Aktivieren Sie den Webhook und speichern Sie</li>';
        echo '<li>Testen Sie - Sie sehen die Daten LIVE auf webhook.site!</li>';
        echo '</ol>';
        echo '</div>';
        
        if (!$smtp_host) {
            echo '<div class="warning">';
            echo '<h3>📧 Für Produktiv-Server: E-Mail richtig konfigurieren</h3>';
            echo '<ol>';
            echo '<li><strong>WP Mail SMTP Plugin</strong> installieren und konfigurieren</li>';
            echo '<li>SMTP-Provider auswählen: Gmail, SendGrid, Mailgun, AWS SES, etc.</li>';
            echo '<li>SMTP-Zugangsdaten eintragen</li>';
            echo '<li>Test-E-Mail über das Plugin senden</li>';
            echo '</ol>';
            echo '</div>';
        }
        
        // Webhook-Konfiguration prüfen
        $webhooks = get_option('dcb_webhooks', []);
        $has_webhook = false;
        foreach ($webhooks as $webhook) {
            if (!empty($webhook['url']) && !empty($webhook['active'])) {
                $has_webhook = true;
                break;
            }
        }
        
        if ($has_webhook) {
            echo '<div class="success">';
            echo '<strong>✓ Webhook ist konfiguriert und aktiv</strong>';
            echo '<p>Leads und Events werden an die konfigurierte Webhook-URL gesendet, nicht per E-Mail.</p>';
            echo '</div>';
        } else {
            echo '<div class="warning">';
            echo '<strong>⚠️ Kein Webhook konfiguriert</strong>';
            echo '<p>Events werden per E-Mail gesendet. Auf XAMPP funktioniert das nur, wenn SMTP konfiguriert ist!</p>';
            echo '<p><a href="' . admin_url('admin.php?page=dcb-webhooks') . '" class="btn">Webhook jetzt konfigurieren</a></p>';
            echo '</div>';
        }
        
        // Navigation
        echo '<div style="margin-top: 40px; padding-top: 20px; border-top: 2px solid #ddd;">';
        echo '<a href="' . admin_url('admin.php?page=dcb-webhooks') . '" class="btn">← Zurück zu Webhook-Einstellungen</a>';
        echo '<a href="' . $_SERVER['PHP_SELF'] . '" class="btn" style="background: #6c757d;">🔄 Test wiederholen</a>';
        echo '</div>';
        ?>
    </div>
</body>
</html>
