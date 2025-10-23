<?php
/**
 * Webhook-Manager für Förderverband-Events
 * 
 * Handles webhook triggers for lead generation and event registration.
 * Sends notifications via webhook or email fallback.
 * 
 * @package DualChatbot
 * @since 1.1.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Fallback logging if DCB_Log doesn't have the methods
if (!class_exists('DCB_Log') || !method_exists('DCB_Log', 'info')) {
    /**
     * Simple logging helper for webhooks
     */
    function dcb_webhook_log($level, $message) {
        if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
            error_log("[Dual Chatbot Webhook - {$level}] {$message}");
        }
    }
} else {
    function dcb_webhook_log($level, $message) {
        $method = strtolower($level);
        if (method_exists('DCB_Log', $method)) {
            DCB_Log::$method($message);
        } elseif (method_exists('DCB_Log', 'event')) {
            DCB_Log::event('webhook_' . $level, ['message' => $message]);
        }
    }
}

/**
 * DCB_Webhook_Manager Class
 * 
 * Manages webhook triggers for lead capture and event registrations.
 * Provides email fallback when no webhook is configured.
 */
class DCB_Webhook_Manager {
    
    /**
     * Singleton instance
     * 
     * @var DCB_Webhook_Manager|null
     */
    private static $instance = null;
    
    /**
     * Get singleton instance
     * 
     * @return DCB_Webhook_Manager
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Private constructor for singleton pattern
     */
    private function __construct() {
        // Hook into WordPress initialization
        add_action('init', [$this, 'init']);
    }
    
    /**
     * Initialize webhook manager
     */
    public function init() {
        // Allow plugins to hook into webhook initialization
        do_action('dcb_webhook_manager_init', $this);
    }
    
    /**
     * Trigger webhook after bot events
     * 
     * @param string $event_type Event type (lead.captured, event.registration)
     * @param array  $data       Event data
     * @return bool True on success, false on failure
     */
    public function trigger_webhook($event_type, $data) {
        // Validate event type
        $allowed_events = ['lead.captured', 'event.registration'];
        if (!in_array($event_type, $allowed_events, true)) {
            dcb_webhook_log('error', 'Invalid webhook event type: ' . $event_type);
            return false;
        }
        
        // Sanitize data
        $data = $this->sanitize_webhook_data($event_type, $data);
        
        // Allow plugins to filter webhook data
        $data = apply_filters('dcb_webhook_data', $data, $event_type);
        $data = apply_filters("dcb_webhook_data_{$event_type}", $data);
        
        $webhooks = get_option('dcb_webhooks', []);
        $webhook_sent = false;
        
        // Send to configured webhooks
        foreach ($webhooks as $webhook) {
            if ($webhook['event'] === $event_type && !empty($webhook['active'])) {
                $result = $this->send_webhook($webhook, $data);
                if ($result) {
                    $webhook_sent = true;
                    dcb_webhook_log('info', "Webhook sent for event: {$event_type}");
                }
            }
        }
        
        // Fallback: Send email if no webhook configured or webhook failed
        if (!$webhook_sent) {
            $this->send_fallback_email($event_type, $data);
        }
        
        // Log event for analytics
        $this->log_webhook_event($event_type, $data, $webhook_sent);
        
        // Allow plugins to react to webhook trigger
        do_action('dcb_webhook_triggered', $event_type, $data, $webhook_sent);
        
        return true;
    }
    
    /**
     * Sanitize webhook data based on event type
     * 
     * @param string $event_type Event type
     * @param array  $data       Raw data
     * @return array Sanitized data
     */
    private function sanitize_webhook_data($event_type, $data) {
        switch ($event_type) {
            case 'lead.captured':
                return [
                    'name'       => sanitize_text_field($data['name'] ?? ''),
                    'email'      => sanitize_email($data['email'] ?? ''),
                    'interest'   => sanitize_text_field($data['interest'] ?? ''),
                    'source'     => sanitize_text_field($data['source'] ?? 'faq_bot'),
                    'user_agent' => sanitize_text_field($data['user_agent'] ?? ''),
                    'ip_hash'    => sanitize_text_field($data['ip_hash'] ?? ''),
                ];
                
            case 'event.registration':
                return [
                    'event_name'      => sanitize_text_field($data['event_name'] ?? ''),
                    'attendee_count'  => absint($data['attendee_count'] ?? 1),
                    'message'         => sanitize_textarea_field($data['message'] ?? ''),
                    'member_id'       => absint($data['member_id'] ?? 0),
                    'member_name'     => sanitize_text_field($data['member_name'] ?? ''),
                    'member_email'    => sanitize_email($data['member_email'] ?? ''),
                ];
                
            default:
                return array_map('sanitize_text_field', $data);
        }
    }
    
    /**
     * Send email fallback when no webhook is configured
     * 
     * @param string $event_type Event type
     * @param array  $data       Event data
     * @return bool True on success, false on failure
     */
    private function send_fallback_email($event_type, $data) {
        // Get email recipient from settings or use default
        $to = get_option('dcb_webhook_fallback_email', 'support@foerderverband.com');
        $to = apply_filters('dcb_webhook_fallback_email', $to, $event_type);
        
        if (empty($to) || !is_email($to)) {
            dcb_webhook_log('warning', 'Invalid fallback email address for webhook: ' . $event_type);
            return false;
        }
        
        switch ($event_type) {
            case 'lead.captured':
                $subject = '[Dual Chatbot] Neuer Interessent - Beratungsgespräch';
                $message = $this->format_lead_email($data);
                break;
                
            case 'event.registration':
                $subject = '[Dual Chatbot] Neue Veranstaltungs-Anmeldung';
                $message = $this->format_event_email($data);
                break;
                
            default:
                return false;
        }
        
        // Allow filtering of email subject and message
        $subject = apply_filters('dcb_webhook_email_subject', $subject, $event_type, $data);
        $message = apply_filters('dcb_webhook_email_message', $message, $event_type, $data);
        
        $headers = [
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . get_bloginfo('name') . ' <' . get_option('admin_email') . '>'
        ];
        
        $result = wp_mail($to, $subject, $message, $headers);
        
        if ($result) {
            dcb_webhook_log('info', "Fallback email sent for event: {$event_type}");
        } else {
            dcb_webhook_log('error', "Failed to send fallback email for event: {$event_type}");
        }
        
        return $result;
    }
    
    /**
     * Format lead capture email
     * 
     * @param array $data Lead data
     * @return string HTML email content
     */
    private function format_lead_email($data) {
        $html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
        h2 { color: #2271b1; border-bottom: 2px solid #2271b1; padding-bottom: 10px; }
        .field { margin: 15px 0; }
        .field strong { display: inline-block; width: 150px; }
        .footer { margin-top: 30px; padding-top: 20px; border-top: 1px solid #ccc; font-size: 0.9em; color: #666; }
    </style>
</head>
<body>
    <div class="container">
        <h2>🎯 Neuer Interessent über FAQ-Bot</h2>
        
        <div class="field">
            <strong>Zeitpunkt:</strong> ' . esc_html(current_time('d.m.Y H:i')) . ' Uhr
        </div>
        
        <div class="field">
            <strong>Name:</strong> ' . esc_html($data['name'] ?: 'Nicht angegeben') . '
        </div>
        
        <div class="field">
            <strong>E-Mail:</strong> <a href="mailto:' . esc_attr($data['email']) . '">' . esc_html($data['email'] ?: 'Nicht angegeben') . '</a>
        </div>
        
        <div class="field">
            <strong>Interesse:</strong> ' . esc_html($data['interest'] ?: 'Allgemeine Mitgliedschaft') . '
        </div>
        
        <div class="footer">
            <p><em>Bitte kontaktieren Sie den Interessenten zeitnah für ein Beratungsgespräch.</em></p>
            <p>Gesendet von <strong>' . esc_html(get_bloginfo('name')) . '</strong> via Dual Chatbot Plugin</p>
        </div>
    </div>
</body>
</html>';
        
        return apply_filters('dcb_lead_email_html', $html, $data);
    }
    
    /**
     * Format event registration email
     * 
     * @param array $data Event registration data
     * @return string HTML email content
     */
    private function format_event_email($data) {
        $html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
        h2 { color: #2271b1; border-bottom: 2px solid #2271b1; padding-bottom: 10px; }
        .section { margin: 20px 0; padding: 15px; background: #f5f5f5; border-radius: 5px; }
        .field { margin: 10px 0; }
        .field strong { display: inline-block; min-width: 150px; }
        .message-box { margin-top: 20px; padding: 15px; background: #fff; border-left: 4px solid #2271b1; }
        .footer { margin-top: 30px; padding-top: 20px; border-top: 1px solid #ccc; font-size: 0.9em; color: #666; }
    </style>
</head>
<body>
    <div class="container">
        <h2>📅 Neue Veranstaltungs-Anmeldung</h2>
        
        <div class="section">
            <h3>Veranstaltungsdetails</h3>
            <div class="field">
                <strong>Veranstaltung:</strong> ' . esc_html($data['event_name']) . '
            </div>
            <div class="field">
                <strong>Anmeldedatum:</strong> ' . esc_html(current_time('d.m.Y H:i')) . ' Uhr
            </div>
            <div class="field">
                <strong>Personenanzahl:</strong> ' . esc_html($data['attendee_count']) . '
            </div>
        </div>
        
        <div class="section">
            <h3>Mitgliederdaten</h3>
            <div class="field">
                <strong>Name:</strong> ' . esc_html($data['member_name']) . '
            </div>
            <div class="field">
                <strong>Mitglieds-ID:</strong> ' . esc_html($data['member_id']) . '
            </div>
            <div class="field">
                <strong>E-Mail:</strong> <a href="mailto:' . esc_attr($data['member_email']) . '">' . esc_html($data['member_email']) . '</a>
            </div>
        </div>';
        
        if (!empty($data['message'])) {
            $html .= '
        <div class="message-box">
            <strong>Nachricht des Mitglieds:</strong>
            <p>' . nl2br(esc_html($data['message'])) . '</p>
        </div>';
        }
        
        $html .= '
        
        <div class="footer">
            <p>Gesendet von <strong>' . esc_html(get_bloginfo('name')) . '</strong> via Dual Chatbot Plugin</p>
        </div>
    </div>
</body>
</html>';
        
        return apply_filters('dcb_event_email_html', $html, $data);
    }
    
    /**
     * Send webhook to external URL
     * 
     * @param array $webhook Webhook configuration
     * @param array $data    Event data
     * @return bool True on success, false on failure
     */
    private function send_webhook($webhook, $data) {
        if (empty($webhook['url']) || !filter_var($webhook['url'], FILTER_VALIDATE_URL)) {
            dcb_webhook_log('warning', 'Invalid webhook URL: ' . ($webhook['url'] ?? 'empty'));
            return false;
        }
        
        // Prepare payload
        $payload = [
            'event'     => $webhook['event'],
            'timestamp' => current_time('mysql'),
            'site'      => get_bloginfo('name'),
            'site_url'  => home_url(),
            'data'      => $data,
            'signature' => $this->generate_signature($data, $webhook['secret'] ?? '')
        ];
        
        // Allow filtering of webhook payload
        $payload = apply_filters('dcb_webhook_payload', $payload, $webhook, $data);
        
        $response = wp_remote_post($webhook['url'], [
            'body'    => wp_json_encode($payload),
            'headers' => [
                'Content-Type'  => 'application/json',
                'X-DCB-Webhook' => '1.0',
                'X-DCB-Event'   => $webhook['event'],
                'X-DCB-Site'    => home_url(),
            ],
            'timeout' => 15,
            'blocking' => true,
        ]);
        
        if (is_wp_error($response)) {
            dcb_webhook_log('error', 'Webhook request failed: ' . $response->get_error_message());
            return false;
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        
        if ($status_code < 200 || $status_code >= 300) {
            dcb_webhook_log('warning', "Webhook returned non-success status: {$status_code}");
            return false;
        }
        
        return true;
    }
    
    /**
     * Generate HMAC signature for webhook security
     * 
     * @param array  $data   Webhook data
     * @param string $secret Secret key (optional)
     * @return string HMAC signature
     */
    private function generate_signature($data, $secret = '') {
        if (empty($secret)) {
            $secret = get_option('dcb_webhook_secret');
            if (empty($secret)) {
                $secret = wp_generate_password(32, false);
                update_option('dcb_webhook_secret', $secret, false);
            }
        }
        
        return hash_hmac('sha256', wp_json_encode($data), $secret);
    }
    
    /**
     * Log webhook event for analytics
     * 
     * @param string $event_type  Event type
     * @param array  $data        Event data
     * @param bool   $webhook_sent Whether webhook was sent
     */
    private function log_webhook_event($event_type, $data, $webhook_sent) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'chatbot_webhook_log';
        
        // Check if table exists
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ($wpdb->get_var("SHOW TABLES LIKE '{$table}'") !== $table) {
            return; // Table doesn't exist yet
        }
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->insert(
            $table,
            [
                'event_type'   => $event_type,
                'webhook_sent' => $webhook_sent ? 1 : 0,
                'data_hash'    => hash('sha256', wp_json_encode($data)),
                'created_at'   => current_time('mysql'),
            ],
            ['%s', '%d', '%s', '%s']
        );
    }
}

// === Helper Functions ===

/**
 * Trigger lead capture webhook
 * 
 * @param string $name     Lead name
 * @param string $email    Lead email
 * @param string $interest Area of interest
 * @return bool True on success
 */
function dcb_capture_lead($name, $email, $interest = '') {
    $data = [
        'name'       => sanitize_text_field($name),
        'email'      => sanitize_email($email),
        'interest'   => sanitize_text_field($interest),
        'source'     => 'faq_bot',
        'user_agent' => sanitize_text_field($_SERVER['HTTP_USER_AGENT'] ?? ''),
        'ip_hash'    => hash('sha256', sanitize_text_field($_SERVER['REMOTE_ADDR'] ?? '')),
    ];
    
    return DCB_Webhook_Manager::get_instance()->trigger_webhook('lead.captured', $data);
}

/**
 * Trigger event registration webhook
 * 
 * @param string $event_name      Event name
 * @param int    $attendee_count  Number of attendees
 * @param string $message         Additional message
 * @return bool|WP_Error True on success, WP_Error on failure
 */
function dcb_register_event($event_name, $attendee_count = 1, $message = '') {
    $user = wp_get_current_user();
    
    if (!$user->ID) {
        return new WP_Error('not_logged_in', 'Benutzer nicht eingeloggt');
    }
    
    $data = [
        'event_name'     => sanitize_text_field($event_name),
        'attendee_count' => absint($attendee_count),
        'message'        => sanitize_textarea_field($message),
        'member_id'      => $user->ID,
        'member_name'    => $user->display_name,
        'member_email'   => $user->user_email,
    ];
    
    $result = DCB_Webhook_Manager::get_instance()->trigger_webhook('event.registration', $data);
    
    return $result ? true : new WP_Error('webhook_failed', 'Webhook konnte nicht gesendet werden');
}

// Initialize webhook manager
DCB_Webhook_Manager::get_instance();
