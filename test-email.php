<?php
/**
 * E-Mail Debug-Test für Webhook-System
 * 
 * Öffnen Sie im Browser: 
 * http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/test-email.php
 */

// WordPress laden
$wp_load = __DIR__ . '/../../../wp-load.php';
if (!file_exists($wp_load)) {
    die('WordPress nicht gefunden. Bitte Pfad prüfen.');
}
require_once $wp_load;

// Admin-Check
if (!current_user_can('manage_options')) {
    die('Zugriff verweigert - Admin-Rechte erforderlich');
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>E-Mail Test - Dual Chatbot</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 20px; background: #f1f1f1; }
        .container { max-width: 800px; margin: 0 auto; background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        h1 { color: #2271b1; }
        .success { color: #00a32a; padding: 15px; background: #dff0d8; border-left: 4px solid #00a32a; margin: 15px 0; }
        .error { color: #d63638; padding: 15px; background: #f8d7da; border-left: 4px solid #d63638; margin: 15px 0; }
        .info { color: #2271b1; padding: 15px; background: #e5f5fa; border-left: 4px solid #2271b1; margin: 15px 0; }
        .warning { color: #dba617; padding: 15px; background: #fcf8e3; border-left: 4px solid #dba617; margin: 15px 0; }
        pre { background: #f5f5f5; padding: 15px; border-radius: 4px; overflow-x: auto; }
        .button { background: #2271b1; color: white; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; font-size: 16px; text-decoration: none; display: inline-block; }
        .button:hover { background: #135e96; }
        table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background-color: #2271b1; color: white; }
    </style>
</head>
<body>
    <div class="container">
        <h1>📧 E-Mail-System Test</h1>
        
        <?php
        // E-Mail-Konfiguration prüfen
        echo '<h2>1. System-Konfiguration</h2>';
        
        $admin_email = get_option('admin_email');
        $webhook_email = get_option('dcb_webhook_fallback_email', $admin_email);
        
        echo '<table>';
        echo '<tr><th>Einstellung</th><th>Wert</th></tr>';
        echo '<tr><td>WordPress Admin-E-Mail</td><td>' . esc_html($admin_email) . '</td></tr>';
        echo '<tr><td>Webhook-Fallback-E-Mail</td><td>' . esc_html($webhook_email) . '</td></tr>';
        echo '<tr><td>Server</td><td>' . php_uname('n') . '</td></tr>';
        echo '<tr><td>PHP Version</td><td>' . PHP_VERSION . '</td></tr>';
        echo '<tr><td>sendmail_path</td><td>' . ini_get('sendmail_path') . '</td></tr>';
        echo '<tr><td>SMTP</td><td>' . ini_get('SMTP') . '</td></tr>';
        echo '<tr><td>smtp_port</td><td>' . ini_get('smtp_port') . '</td></tr>';
        echo '</table>';
        
        // Test 1: PHP mail() Funktion
        echo '<h2>2. PHP mail() Funktion Test</h2>';
        
        if (function_exists('mail')) {
            echo '<div class="success">✓ PHP mail() Funktion ist verfügbar</div>';
            
            // Versuche eine Test-E-Mail zu senden
            $to = $webhook_email;
            $subject = '[Test] Dual Chatbot - PHP mail() Test';
            $message = "Dies ist eine Test-E-Mail vom Dual Chatbot Plugin.\n\nZeitpunkt: " . current_time('d.m.Y H:i:s');
            $headers = "From: WordPress <{$admin_email}>";
            
            $result = @mail($to, $subject, $message, $headers);
            
            if ($result) {
                echo '<div class="success">✓ PHP mail() hat TRUE zurückgegeben (E-Mail möglicherweise gesendet)</div>';
            } else {
                echo '<div class="error">✗ PHP mail() hat FALSE zurückgegeben (E-Mail NICHT gesendet)</div>';
            }
        } else {
            echo '<div class="error">✗ PHP mail() Funktion ist NICHT verfügbar</div>';
        }
        
        // Test 2: WordPress wp_mail() Funktion
        echo '<h2>3. WordPress wp_mail() Test</h2>';
        
        // Hook für Fehlerprotokollierung
        $mail_error = '';
        add_action('wp_mail_failed', function($error) use (&$mail_error) {
            $mail_error = $error->get_error_message();
        });
        
        $to = $webhook_email;
        $subject = '[Test] Dual Chatbot - wp_mail() Test';
        $message = '<h2>Test-E-Mail vom Dual Chatbot Plugin</h2>';
        $message .= '<p>Dies ist eine HTML-Test-E-Mail.</p>';
        $message .= '<p><strong>Zeitpunkt:</strong> ' . current_time('d.m.Y H:i:s') . '</p>';
        $message .= '<p><strong>Plugin:</strong> Dual Chatbot v1.1.0</p>';
        $message .= '<hr>';
        $message .= '<p><em>Wenn Sie diese E-Mail erhalten, funktioniert das E-Mail-System korrekt!</em></p>';
        
        $headers = [
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . get_bloginfo('name') . ' <' . $admin_email . '>'
        ];
        
        $wp_result = wp_mail($to, $subject, $message, $headers);
        
        if ($wp_result) {
            echo '<div class="success">✓ wp_mail() hat TRUE zurückgegeben</div>';
            echo '<div class="info">Bitte prüfen Sie Ihren Posteingang: <strong>' . esc_html($to) . '</strong></div>';
        } else {
            echo '<div class="error">✗ wp_mail() hat FALSE zurückgegeben</div>';
            if (!empty($mail_error)) {
                echo '<div class="error">Fehler: ' . esc_html($mail_error) . '</div>';
            }
        }
        
        // Test 3: Webhook-System testen
        echo '<h2>4. Webhook-System Test</h2>';
        
        if (function_exists('dcb_capture_lead')) {
            echo '<div class="success">✓ dcb_capture_lead() Funktion verfügbar</div>';
            
            // Test-Lead triggern
            $test_result = dcb_capture_lead(
                'Test User (Debug)',
                $webhook_email,
                'E-Mail-System Test'
            );
            
            if ($test_result) {
                echo '<div class="success">✓ Webhook/E-Mail wurde getriggert</div>';
            } else {
                echo '<div class="error">✗ Webhook/E-Mail konnte nicht getriggert werden</div>';
            }
        } else {
            echo '<div class="error">✗ dcb_capture_lead() Funktion NICHT verfügbar</div>';
        }
        
        // XAMPP-spezifische Hinweise
        echo '<h2>5. XAMPP E-Mail-Konfiguration</h2>';
        
        if (stripos(php_uname('s'), 'win') !== false) {
            echo '<div class="warning">';
            echo '<p><strong>⚠️ Windows/XAMPP erkannt!</strong></p>';
            echo '<p>XAMPP kann standardmäßig KEINE E-Mails senden. Sie haben folgende Optionen:</p>';
            echo '<ol>';
            echo '<li><strong>XAMPP sendmail konfigurieren</strong> (kompliziert)</li>';
            echo '<li><strong>WP Mail SMTP Plugin installieren</strong> (empfohlen):<br>';
            echo 'WordPress Admin → Plugins → Installieren → "WP Mail SMTP"</li>';
            echo '<li><strong>Webhook statt E-Mail verwenden</strong>:<br>';
            echo 'Testen Sie mit <a href="https://webhook.site" target="_blank">webhook.site</a></li>';
            echo '</ol>';
            echo '</div>';
            
            // Zeige sendmail-Konfiguration
            $php_ini = php_ini_loaded_file();
            echo '<h3>PHP Konfiguration</h3>';
            echo '<p><strong>Geladene php.ini:</strong> ' . esc_html($php_ini) . '</p>';
            
            echo '<h3>XAMPP sendmail konfigurieren (Optional)</h3>';
            echo '<p>Bearbeiten Sie: <code>C:\\xampp\\sendmail\\sendmail.ini</code></p>';
            echo '<pre>';
            echo '[sendmail]' . "\n";
            echo 'smtp_server=smtp.gmail.com' . "\n";
            echo 'smtp_port=587' . "\n";
            echo 'auth_username=ihre-email@gmail.com' . "\n";
            echo 'auth_password=ihr-app-passwort' . "\n";
            echo 'force_sender=ihre-email@gmail.com' . "\n";
            echo '</pre>';
        } else {
            echo '<div class="info">✓ Linux/Unix-System - mail() sollte funktionieren</div>';
        }
        
        // Webhook-Alternative
        echo '<h2>6. Alternative: Webhook verwenden</h2>';
        echo '<div class="info">';
        echo '<p>Statt E-Mail können Sie einen Webhook verwenden:</p>';
        echo '<ol>';
        echo '<li>Gehen Sie zu <a href="https://webhook.site" target="_blank">webhook.site</a></li>';
        echo '<li>Kopieren Sie die "Your unique URL"</li>';
        echo '<li>Fügen Sie sie in <strong>Dual Chatbot → Webhooks → Lead-Generierung → Webhook-URL</strong> ein</li>';
        echo '<li>Aktivieren Sie den Webhook</li>';
        echo '<li>Testen Sie erneut</li>';
        echo '</ol>';
        echo '</div>';
        
        ?>
        
        <p style="margin-top: 30px;">
            <a href="<?php echo admin_url('admin.php?page=dcb-webhooks'); ?>" class="button">← Zurück zu Webhooks</a>
        </p>
    </div>
</body>
</html>
