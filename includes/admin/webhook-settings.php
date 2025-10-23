<?php
/**
 * Admin-Seite: Webhook-Einstellungen
 * 
 * Provides UI for configuring webhooks for lead generation and event registration.
 * Includes test functionality and email fallback configuration.
 * 
 * @package DualChatbot
 * @since 1.1.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Render webhook settings page
 */
function dcb_render_webhook_settings_page() {
    // Security check
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Unzureichende Berechtigungen.', 'dual-chatbot'));
    }
    
    // Handle settings save
    if (isset($_POST['dcb_save_webhooks']) && check_admin_referer('dcb_webhook_settings')) {
        dcb_save_webhook_settings();
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Webhook-Einstellungen gespeichert.', 'dual-chatbot') . '</p></div>';
    }
    
    // Get current settings
    $webhooks = get_option('dcb_webhooks', []);
    $fallback_email = get_option('dcb_webhook_fallback_email', get_option('admin_email'));
    
    // Parse webhooks by type
    $lead_webhook = null;
    $event_webhook = null;
    
    foreach ($webhooks as $webhook) {
        if ($webhook['event'] === 'lead.captured') {
            $lead_webhook = $webhook;
        } elseif ($webhook['event'] === 'event.registration') {
            $event_webhook = $webhook;
        }
    }
    
    ?>
    <div class="wrap">
        <h1><?php echo esc_html__('Webhook-Integrationen', 'dual-chatbot'); ?></h1>
        
        <p class="description">
            <?php echo esc_html__('Konfigurieren Sie Webhooks für automatische Benachrichtigungen bei Lead-Generierung und Event-Anmeldungen.', 'dual-chatbot'); ?>
        </p>
        
        <div class="notice notice-info">
            <p>
                <strong><?php echo esc_html__('Standard-Verhalten:', 'dual-chatbot'); ?></strong>
                <?php echo esc_html__('Wenn keine Webhook-URL konfiguriert ist, werden alle Events automatisch per E-Mail an die unten angegebene Adresse gesendet.', 'dual-chatbot'); ?>
            </p>
        </div>
        
        <form method="post" action="">
            <?php wp_nonce_field('dcb_webhook_settings'); ?>
            
            <!-- Fallback Email Configuration -->
            <div class="postbox" style="margin-top: 20px;">
                <div class="inside">
                    <h2><?php echo esc_html__('E-Mail-Benachrichtigungen', 'dual-chatbot'); ?></h2>
                    <p class="description">
                        <?php echo esc_html__('Diese E-Mail-Adresse wird verwendet, wenn kein Webhook konfiguriert ist oder ein Webhook fehlschlägt.', 'dual-chatbot'); ?>
                    </p>
                    
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="fallback_email"><?php echo esc_html__('Empfänger-E-Mail', 'dual-chatbot'); ?></label>
                            </th>
                            <td>
                                <input type="email" 
                                       id="fallback_email" 
                                       name="fallback_email" 
                                       value="<?php echo esc_attr($fallback_email); ?>" 
                                       class="regular-text"
                                       required>
                                <p class="description">
                                    <?php echo esc_html__('Standard:', 'dual-chatbot'); ?> 
                                    <code><?php echo esc_html(get_option('admin_email')); ?></code>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>
            
            <!-- Lead Capture Webhook -->
            <div class="postbox" style="margin-top: 20px;">
                <div class="inside">
                    <h2><?php echo esc_html__('Lead-Generierung (FAQ-Bot)', 'dual-chatbot'); ?></h2>
                    <p class="description">
                        <?php echo esc_html__('Wird ausgelöst, wenn ein Interessent über den FAQ-Bot ein Beratungsgespräch anfragen möchte.', 'dual-chatbot'); ?>
                    </p>
                    
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="webhook_lead_url"><?php echo esc_html__('Webhook-URL', 'dual-chatbot'); ?></label>
                            </th>
                            <td>
                                <input type="url" 
                                       id="webhook_lead_url" 
                                       name="webhook_lead_url" 
                                       value="<?php echo esc_attr($lead_webhook['url'] ?? ''); ?>" 
                                       class="regular-text"
                                       placeholder="https://zapier.com/hooks/catch/...">
                                <p class="description">
                                    <?php echo esc_html__('Optional. Leer lassen für automatische E-Mail-Benachrichtigung.', 'dual-chatbot'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="webhook_lead_secret"><?php echo esc_html__('Secret (optional)', 'dual-chatbot'); ?></label>
                            </th>
                            <td>
                                <input type="text" 
                                       id="webhook_lead_secret" 
                                       name="webhook_lead_secret" 
                                       value="<?php echo esc_attr($lead_webhook['secret'] ?? ''); ?>" 
                                       class="regular-text"
                                       placeholder="<?php echo esc_attr__('Leer lassen für automatisches Secret', 'dual-chatbot'); ?>">
                                <p class="description">
                                    <?php echo esc_html__('Für HMAC-Signatur-Verifizierung. Wird automatisch generiert, wenn leer gelassen.', 'dual-chatbot'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__('Status', 'dual-chatbot'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" 
                                           name="webhook_lead_active" 
                                           value="1"
                                           <?php checked(!empty($lead_webhook['active'])); ?>>
                                    <?php echo esc_html__('Webhook aktivieren', 'dual-chatbot'); ?>
                                </label>
                                <p class="description">
                                    <?php echo esc_html__('Webhook muss aktiviert sein, um verwendet zu werden.', 'dual-chatbot'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>
            
            <!-- Event Registration Webhook -->
            <div class="postbox" style="margin-top: 20px;">
                <div class="inside">
                    <h2><?php echo esc_html__('Event-Anmeldungen (Advisor-Bot)', 'dual-chatbot'); ?></h2>
                    <p class="description">
                        <?php echo esc_html__('Wird ausgelöst, wenn ein Mitglied sich über den Advisor-Bot zu einer Veranstaltung anmeldet.', 'dual-chatbot'); ?>
                    </p>
                    
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="webhook_event_url"><?php echo esc_html__('Webhook-URL', 'dual-chatbot'); ?></label>
                            </th>
                            <td>
                                <input type="url" 
                                       id="webhook_event_url" 
                                       name="webhook_event_url" 
                                       value="<?php echo esc_attr($event_webhook['url'] ?? ''); ?>" 
                                       class="regular-text"
                                       placeholder="https://zapier.com/hooks/catch/...">
                                <p class="description">
                                    <?php echo esc_html__('Optional. Leer lassen für automatische E-Mail-Benachrichtigung.', 'dual-chatbot'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="webhook_event_secret"><?php echo esc_html__('Secret (optional)', 'dual-chatbot'); ?></label>
                            </th>
                            <td>
                                <input type="text" 
                                       id="webhook_event_secret" 
                                       name="webhook_event_secret" 
                                       value="<?php echo esc_attr($event_webhook['secret'] ?? ''); ?>" 
                                       class="regular-text">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php echo esc_html__('Status', 'dual-chatbot'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" 
                                           name="webhook_event_active" 
                                           value="1"
                                           <?php checked(!empty($event_webhook['active'])); ?>>
                                    <?php echo esc_html__('Webhook aktivieren', 'dual-chatbot'); ?>
                                </label>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>
            
            <?php submit_button(__('Einstellungen speichern', 'dual-chatbot'), 'primary', 'dcb_save_webhooks'); ?>
        </form>
        
        <!-- Test Section -->
        <div class="postbox" style="margin-top: 20px;">
            <div class="inside">
                <h2><?php echo esc_html__('Webhook testen', 'dual-chatbot'); ?></h2>
                <p class="description">
                    <?php echo esc_html__('Senden Sie Test-Daten an die konfigurierten Webhooks, um die Integration zu überprüfen.', 'dual-chatbot'); ?>
                </p>
                <p>
                    <button type="button" class="button" onclick="testWebhook('lead.captured')">
                        <?php echo esc_html__('Lead-Webhook testen', 'dual-chatbot'); ?>
                    </button>
                    <button type="button" class="button" onclick="testWebhook('event.registration')">
                        <?php echo esc_html__('Event-Webhook testen', 'dual-chatbot'); ?>
                    </button>
                </p>
                <div id="webhook-test-result" style="margin-top: 15px;"></div>
            </div>
        </div>
        
        <!-- Documentation -->
        <div class="postbox" style="margin-top: 20px;">
            <div class="inside">
                <h2><?php echo esc_html__('Webhook-Payload-Dokumentation', 'dual-chatbot'); ?></h2>
                
                <h3><?php echo esc_html__('Lead Capture Payload', 'dual-chatbot'); ?></h3>
                <pre style="background: #f5f5f5; padding: 15px; border-radius: 4px; overflow-x: auto;"><code>{
  "event": "lead.captured",
  "timestamp": "2025-10-22 14:30:00",
  "site": "Förderverband Website",
  "site_url": "https://example.com",
  "data": {
    "name": "Max Mustermann",
    "email": "max@example.com",
    "interest": "Mitgliedschaft",
    "source": "faq_bot",
    "user_agent": "Mozilla/5.0...",
    "ip_hash": "sha256_hash"
  },
  "signature": "hmac_sha256_signature"
}</code></pre>
                
                <h3><?php echo esc_html__('Event Registration Payload', 'dual-chatbot'); ?></h3>
                <pre style="background: #f5f5f5; padding: 15px; border-radius: 4px; overflow-x: auto;"><code>{
  "event": "event.registration",
  "timestamp": "2025-10-22 14:30:00",
  "site": "Förderverband Website",
  "site_url": "https://example.com",
  "data": {
    "event_name": "Jahreshauptversammlung 2025",
    "attendee_count": 2,
    "message": "Ich bringe meinen Partner mit",
    "member_id": 42,
    "member_name": "Max Mustermann",
    "member_email": "max@example.com"
  },
  "signature": "hmac_sha256_signature"
}</code></pre>
                
                <p class="description">
                    <strong><?php echo esc_html__('Hinweis:', 'dual-chatbot'); ?></strong>
                    <?php echo esc_html__('Die Signatur wird mit HMAC-SHA256 erstellt und kann zur Verifizierung der Webhook-Authentizität verwendet werden.', 'dual-chatbot'); ?>
                </p>
            </div>
        </div>
        
        <script>
        function testWebhook(eventType) {
            if (!confirm('<?php echo esc_js(__('Test-Daten an Webhook/E-Mail senden?', 'dual-chatbot')); ?>')) {
                return;
            }
            
            var resultDiv = document.getElementById('webhook-test-result');
            resultDiv.innerHTML = '<div class="notice notice-info"><p><?php echo esc_js(__('Sende Test-Webhook...', 'dual-chatbot')); ?></p></div>';
            
            // Check if jQuery is available
            if (typeof jQuery === 'undefined') {
                resultDiv.innerHTML = '<div class="notice notice-error"><p>✗ jQuery nicht geladen. Bitte Seite neu laden.</p></div>';
                return;
            }
            
            // Check if ajaxurl is available
            if (typeof ajaxurl === 'undefined') {
                resultDiv.innerHTML = '<div class="notice notice-error"><p>✗ ajaxurl nicht definiert. Bitte Seite neu laden.</p></div>';
                return;
            }
            
            jQuery.post(ajaxurl, {
                action: 'dcb_test_webhook',
                event_type: eventType,
                _wpnonce: '<?php echo esc_js(wp_create_nonce('dcb_test_webhook')); ?>'
            }, function(response) {
                if (response.success) {
                    resultDiv.innerHTML = '<div class="notice notice-success"><p>✓ ' + response.data + '</p></div>';
                } else {
                    resultDiv.innerHTML = '<div class="notice notice-error"><p>✗ <?php echo esc_js(__('Fehler:', 'dual-chatbot')); ?> ' + response.data + '</p></div>';
                }
                
                // Clear message after 5 seconds
                setTimeout(function() {
                    resultDiv.innerHTML = '';
                }, 5000);
            }).fail(function(jqXHR, textStatus, errorThrown) {
                var errorMsg = '✗ <?php echo esc_js(__('Netzwerkfehler beim Testen des Webhooks', 'dual-chatbot')); ?>';
                if (jqXHR.responseJSON && jqXHR.responseJSON.message) {
                    errorMsg += ': ' + jqXHR.responseJSON.message;
                } else if (textStatus) {
                    errorMsg += ' (' + textStatus + ')';
                }
                resultDiv.innerHTML = '<div class="notice notice-error"><p>' + errorMsg + '</p></div>';
                console.error('Webhook test failed:', jqXHR, textStatus, errorThrown);
            });
        }
        </script>
    </div>
    <?php
}

/**
 * Save webhook settings from POST data
 */
function dcb_save_webhook_settings() {
    // Validate nonce is already done by caller
    
    $webhooks = [];
    
    // Save fallback email
    if (isset($_POST['fallback_email'])) {
        $email = sanitize_email(wp_unslash($_POST['fallback_email']));
        update_option('dcb_webhook_fallback_email', $email, false);
    }
    
    // Lead Capture Webhook
    if (!empty($_POST['webhook_lead_url'])) {
        $webhooks[] = [
            'event'  => 'lead.captured',
            'url'    => esc_url_raw(wp_unslash($_POST['webhook_lead_url'])),
            'active' => isset($_POST['webhook_lead_active']),
            'secret' => isset($_POST['webhook_lead_secret']) ? sanitize_text_field(wp_unslash($_POST['webhook_lead_secret'])) : '',
        ];
    }
    
    // Event Registration Webhook
    if (!empty($_POST['webhook_event_url'])) {
        $webhooks[] = [
            'event'  => 'event.registration',
            'url'    => esc_url_raw(wp_unslash($_POST['webhook_event_url'])),
            'active' => isset($_POST['webhook_event_active']),
            'secret' => isset($_POST['webhook_event_secret']) ? sanitize_text_field(wp_unslash($_POST['webhook_event_secret'])) : '',
        ];
    }
    
    update_option('dcb_webhooks', $webhooks, false);
    
    do_action('dcb_webhook_settings_saved', $webhooks);
}

/**
 * AJAX handler for webhook tests
 */
function dcb_handle_test_webhook_ajax() {
    check_ajax_referer('dcb_test_webhook');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error(__('Keine Berechtigung', 'dual-chatbot'));
    }
    
    if (!isset($_POST['event_type'])) {
        wp_send_json_error(__('Event-Typ fehlt', 'dual-chatbot'));
    }
    
    $event_type = sanitize_text_field(wp_unslash($_POST['event_type']));
    
    // Prepare test data
    $test_data = [
        'lead.captured' => [
            'name'       => 'Max Mustermann (Test)',
            'email'      => get_option('admin_email'),
            'interest'   => 'Mitgliedschaft Förderverband',
            'source'     => 'webhook_test',
            'user_agent' => 'Dual Chatbot Webhook Test',
            'ip_hash'    => hash('sha256', 'test'),
        ],
        'event.registration' => [
            'event_name'     => 'Jahreshauptversammlung 2025 (Test)',
            'attendee_count' => 2,
            'message'        => 'Dies ist eine Test-Anmeldung über das Webhook-System.',
            'member_id'      => get_current_user_id(),
            'member_name'    => wp_get_current_user()->display_name,
            'member_email'   => wp_get_current_user()->user_email,
        ]
    ];
    
    if (!isset($test_data[$event_type])) {
        wp_send_json_error(__('Unbekannter Event-Typ', 'dual-chatbot'));
    }
    
    // Trigger webhook
    $result = DCB_Webhook_Manager::get_instance()->trigger_webhook($event_type, $test_data[$event_type]);
    
    if ($result) {
        wp_send_json_success(__('Test-Webhook erfolgreich gesendet (prüfen Sie E-Mail-Posteingang oder Webhook-Ziel)', 'dual-chatbot'));
    } else {
        wp_send_json_error(__('Test-Webhook konnte nicht gesendet werden', 'dual-chatbot'));
    }
}
add_action('wp_ajax_dcb_test_webhook', 'dcb_handle_test_webhook_ajax');

/**
 * Register webhook settings admin menu
 */
function dcb_register_webhook_admin_menu() {
    add_submenu_page(
        'dual-chatbot',                                    // Parent slug
        __('Webhooks', 'dual-chatbot'),                   // Page title
        __('Webhooks', 'dual-chatbot'),                   // Menu title
        'manage_options',                                  // Capability
        'dcb-webhooks',                                    // Menu slug
        'dcb_render_webhook_settings_page'                 // Callback
    );
}
add_action('admin_menu', 'dcb_register_webhook_admin_menu', 100);
