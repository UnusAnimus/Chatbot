<?php
/**
 * Plugin Name: Dual Chatbot Plugin
 * Plugin URI:  https://ki-kraft.at
 * Description: Provides a dual chatbot for FAQ and member advisory within WordPress. Implements server-side RAG retrieval and integration with OpenAI for conversational support.
 * Version:     1.0.6
 * Author:      KI-Kraft
 * Author URI:  https://ki-kraft.at
 * Text Domain: dual-chatbot
 * Domain Path: /languages
 * Requires PHP: 8.1
 * Requires at least: 6.8
 * Tested up to: 6.8
 *
 * Dieses Plugin stellt einen FAQ-Bot für Besucher und einen Berater-Bot nur für Mitglieder bereit.
 * Es indiziert hochgeladene Wissensdatenbank-Dateien in Vektor-Embeddings und speichert die
 * Gesprächsverläufe in einer benutzerdefinierten Datenbanktabelle. Alle API-Aufrufe werden
 * serverseitig durchgeführt und über WordPress-Nonces abgesichert.
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Load Composer autoloader for PDF parsing library
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

// Central constants for admin settings wiring
if (!defined('DCB_MENU_SLUG')) {
    define('DCB_MENU_SLUG', 'dual-chatbot-settings');
}
if (!defined('DCB_SETTINGS_G')) {
    define('DCB_SETTINGS_G', 'dual_chatbot_options');
}
// Present for potential future use (this plugin currently stores discrete options)
if (!defined('DCB_OPTION_NAME')) {
    define('DCB_OPTION_NAME', 'dcb_settings_option');
}

// Ensure textdomain is loaded early and exactly from /languages
add_action('plugins_loaded', function () {
    load_plugin_textdomain('dual-chatbot', false, dirname(plugin_basename(__FILE__)) . '/languages');
});

// i18n fallback: if de_AT MO is missing, fall back to de_DE for this plugin only.
add_filter('load_textdomain_mofile', function ($mofile, $domain) {
    if ($domain !== 'dual-chatbot') {
        return $mofile;
    }
    if (is_readable($mofile)) {
        return $mofile;
    }
    $locale = function_exists('determine_locale') ? determine_locale() : (function_exists('get_user_locale') ? get_user_locale() : get_locale());
    $looksLikeDeAT = (stripos((string)$locale, 'de_AT') === 0) || str_ends_with((string)$mofile, 'de_AT.mo');
    if ($looksLikeDeAT) {
        $fallback = plugin_dir_path(__FILE__) . 'languages/dual-chatbot-de_DE.mo';
        if (is_readable($fallback)) {
            return $fallback;
        }
    }
    return $mofile;
}, 10, 2);

// Ensure German labels render for de_* locales by force-loading de_DE.mo when needed.
add_action('admin_init', function () {
    $locale = function_exists('get_user_locale') ? get_user_locale() : get_locale();
    if (stripos((string)$locale, 'de_') !== 0) {
        return;
    }
    $probe = translate_with_gettext_context('Data & Privacy', 'settings tab label', 'dual-chatbot');
    if ($probe === 'Data & Privacy') {
        $fallback = plugin_dir_path(__FILE__) . 'languages/dual-chatbot-de_DE.mo';
        if (is_readable($fallback)) {
            unload_textdomain('dual-chatbot');
            load_textdomain('dual-chatbot', $fallback);
        }
    }
}, 1);

// As a safety net: enforce German labels/content on our settings page if translations didn't load.
add_action('current_screen', function ($screen) {
    if (!isset($screen->id)) { return; }
    $is_settings_screen = (strpos((string)$screen->id, 'settings_page_dual-chatbot') !== false);
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Read-only check for admin page
    $is_settings_page   = (!empty($_GET['page']) && strpos(sanitize_text_field(wp_unslash((string) $_GET['page'])), 'dual-chatbot') !== false);
    if (!$is_settings_screen && !$is_settings_page) { return; }
    $locale = function_exists('get_user_locale') ? get_user_locale() : get_locale();
    if (stripos((string)$locale, 'de') !== 0) { return; }
    // Only register fallback filters when explicitly enabled
    if ((int) get_option('dcb_force_de_labels', 0) !== 1) { return; }

    // Tab titles via context-aware gettext
    add_filter('gettext_with_context', function ($translation, $text, $context, $domain) {
        if ($domain !== 'dual-chatbot' || $context !== 'settings tab label') { return $translation; }
        $map = [
            'General'        => 'Allgemein',
            'Design'         => 'Design',
            'API'            => 'API',
            'Knowledge Base' => 'Wissensdatenbank',
            'Analytics'      => 'Analysen',
            'Data & Privacy' => 'Daten & Privatsphäre',
            'Tools'          => 'Werkzeuge',
            'Status'         => 'Status',
        ];
        return $map[$text] ?? $translation;
    }, 10, 4);

    // Data & Privacy content strings
    add_filter('gettext', function ($translation, $text, $domain) {
        if ($domain !== 'dual-chatbot') { return $translation; }
        // Exact matches
        $map = [
            'Data & Privacy' => 'Daten & Privatsphäre',
            'Control analytics, data retention and user data requests (GDPR).' => 'Steuern Sie Analysen, Aufbewahrung und Auskunftsersuchen (DSGVO).',
            'Enable usage analytics (opt-in)' => 'Nutzungsanalysen aktivieren (Opt-in)',
            'Allow anonymized usage analytics (costs, tokens, latency).' => 'Anonymisierte Nutzungsanalysen erlauben (Kosten, Tokens, Latenz).',
            'Retention (days)' => 'Aufbewahrung (Tage)',
            'Older records will be purged automatically by a daily cleanup job.' => 'Ältere Einträge werden täglich automatisch bereinigt.',
            'User Data Requests (DSAR)' => 'Nutzerdaten-Anfragen (DSAR)',
            'User E-mail or User ID' => 'E-Mail des Nutzers oder Nutzer-ID',
            'Export User Data (JSON)' => 'Nutzerdaten exportieren (JSON)',
            'Delete User Data' => 'Nutzerdaten löschen',
            'Delete all saved records for this user? This cannot be undone.' => 'Alle gespeicherten Einträge für diesen Nutzer löschen? Dies kann nicht rückgängig gemacht werden.',
            'Insufficient permissions.' => 'Unzureichende Berechtigungen.',
            'Invalid nonce.' => 'Ungültiger Nonce.',
            'User not found.' => 'Nutzer nicht gefunden.',
        ];
        if (isset($map[$text])) { return $map[$text]; }
        // Robust partial match for the long paragraph
        if (strpos($text, 'We store chat metadata and messages for operation and quality') !== false) {
            return 'für Betrieb und Qualität speichern wir Chat-Metadaten und Nachrichten. Analysen sind optional (Opt-in). Sie können die Daten eines Nutzers jederzeit exportieren oder löschen.';
        }
        return $translation;
    }, 10, 3);
});

// One-time i18n probe (QA): verify msgctxt translation for settings tab labels.
add_action('admin_init', function () {
    if (!current_user_can('manage_options')) { return; }
    if (get_option('dcb_i18n_probe_done') === '1') { return; }
    $probe = translate_with_gettext_context('Data & Privacy', 'settings tab label', 'dual-chatbot');
    error_log('[dual-chatbot] i18n probe (settings tab label): ' . $probe);
    update_option('dcb_i18n_probe_done', '1');
});

class Dual_Chatbot_Plugin {
    // Store admin page hooks for proper enqueue gating
    private $dashboard_hook = '';
    private $settings_hook = '';
    private $knowledge_base_hook = '';
    private $rag_hook = '';

    /**
     * Option keys used throughout the plugin.  These are defined once here to
     * avoid typos and allow for easy refactoring later.
     */
    const OPTION_ENABLED          = 'dual_chatbot_enabled';
    const OPTION_FAQ_ENABLED      = 'dual_chatbot_faq_enabled';
    const OPTION_ADVISOR_ENABLED  = 'dual_chatbot_advisor_enabled';
    const OPTION_PRIMARY_COLOR    = 'dual_chatbot_primary_color';
    // New minimal design options
    const OPTION_THEME            = 'dual_chatbot_theme'; // 'light' | 'dark'
    const OPTION_COLOR_THEME      = 'dual_chatbot_color_theme'; // Theme preset ID
    const OPTION_ICON_COLOR       = 'dual_chatbot_icon_color'; // empty = inherit
    const OPTION_OPENAI_API_KEY   = 'dual_chatbot_openai_api_key';
    const OPTION_WHISPER_API_KEY  = 'dual_chatbot_whisper_api_key';
    // Dynamic profile URL settings
    const OPTION_PROFILE_URL_OVERRIDE = 'myplugin_profile_url_override';
    const OPTION_ACCOUNT_PAGE_ID      = 'myplugin_account_page_id';
    // Profile redirect option
    // Deprecated legacy option (kept for backward compatibility)
    const OPTION_PROFILE_URL     = 'dual_chatbot_profile_url';

    // Text color option

    // Additional color options for advanced customization

    // Sidebar text color

    // Appearance & popup customization options
    const OPTION_BUBBLE_SHAPE     = 'dual_chatbot_bubble_shape';
    const OPTION_BUBBLE_SIZE      = 'dual_chatbot_bubble_size';
    const OPTION_BUBBLE_POSITION  = 'dual_chatbot_bubble_position';
    const OPTION_BUBBLE_COLOR     = 'dual_chatbot_bubble_color';
    const OPTION_POPUP_WIDTH      = 'dual_chatbot_popup_width';
    const OPTION_POPUP_HEIGHT     = 'dual_chatbot_popup_height';
    const OPTION_POPUP_GREETING   = 'dual_chatbot_popup_greeting';
    // Header customization options
    const OPTION_FAQ_HEADER_TITLE     = 'dual_chatbot_faq_header_title';
    const OPTION_ADVISOR_HEADER_TITLE = 'dual_chatbot_advisor_header_title';
    const OPTION_HEADER_TEXT_COLOR    = 'dual_chatbot_header_text_color';

    // Additional appearance & behavior options
    const OPTION_BUBBLE_ICON_URL       = 'dual_chatbot_bubble_icon_url';
    const OPTION_SEND_BTN_TEXT_COLOR   = 'dual_chatbot_send_btn_text_color';
    const OPTION_NEWCHAT_BTN_TEXT_COLOR= 'dual_chatbot_newchat_btn_text_color';
    const OPTION_INPUT_PLACEHOLDER     = 'dual_chatbot_input_placeholder';
    // Validation constraints
    const OPTION_MAX_MESSAGE_LENGTH    = 'dual_chatbot_max_message_length';
    const OPTION_MAX_RESPONSE_LENGTH   = 'dual_chatbot_max_response_length';
    // FAQ-Bot specific limits
    const OPTION_FAQ_MAX_MESSAGE_LENGTH   = 'dual_chatbot_faq_max_message_length';
    const OPTION_FAQ_MAX_RESPONSE_LENGTH  = 'dual_chatbot_faq_max_response_length';
    // Advisor-Bot specific limits
    const OPTION_ADVISOR_MAX_MESSAGE_LENGTH   = 'dual_chatbot_advisor_max_message_length';
    const OPTION_ADVISOR_MAX_RESPONSE_LENGTH  = 'dual_chatbot_advisor_max_response_length';
    
    // Icon colors (SVG recolor options)
    const OPTION_SEND_ICON_COLOR       = 'dual_chatbot_send_icon_color';
    const OPTION_MIC_ICON_COLOR        = 'dual_chatbot_mic_icon_color';

    // Behavior options
    // Removed: auto-open delay option
    // Removed: pre-chat form options (OPTION_PRECHAT_ENABLED, OPTION_PRECHAT_REQUIRE_NAME, OPTION_PRECHAT_REQUIRE_EMAIL)

    // Tools and debug options.
    const OPTION_SIMULATE_MEMBERSHIP = 'dual_chatbot_simulate_membership';
    const OPTION_DEBUG_LOG          = 'dual_chatbot_debug_log';

    // Disclaimer option
    const OPTION_SHOW_DISCLAIMER     = 'dual_chatbot_show_disclaimer';
    // OPTION_DISCLAIMER_TEXT removed - no longer used (was for admin display only)
    const OPTION_DISCLAIMER_NOTICE   = 'dual_chatbot_disclaimer_notice';

    // Popup customisation options
    const OPTION_POPUP_HEADER_BG_COLOR  = 'dual_chatbot_popup_header_bg_color';
    const OPTION_POPUP_HEADER_TEXT_COLOR= 'dual_chatbot_popup_header_text_color';
    const OPTION_POPUP_BODY_BG_COLOR    = 'dual_chatbot_popup_body_bg_color';
    const OPTION_POPUP_BORDER_RADIUS    = 'dual_chatbot_popup_border_radius';
    const OPTION_POPUP_BORDER_COLOR     = 'dual_chatbot_popup_border_color';
    // Analytics
    const OPTION_ANALYTICS_OPTOUT       = 'dual_chatbot_analytics_optout';
    const OPTION_ANALYTICS_SALT         = 'dual_chatbot_analytics_salt';
    
    // Legal Links - Hybrid System (WordPress Page OR External URL)
    // Privacy / Datenschutzerklärung
    const OPTION_PRIVACY_SOURCE_TYPE    = 'dual_chatbot_privacy_source_type'; // 'wordpress' | 'external'
    const OPTION_PRIVACY_PAGE_ID        = 'dual_chatbot_privacy_page_id';
    const OPTION_PRIVACY_URL            = 'dual_chatbot_privacy_url'; // For external URLs
    
    // Imprint / Impressum
    const OPTION_IMPRINT_SOURCE_TYPE    = 'dual_chatbot_imprint_source_type';
    const OPTION_IMPRINT_PAGE_ID        = 'dual_chatbot_imprint_page_id';
    const OPTION_IMPRINT_URL            = 'dual_chatbot_imprint_url';
    
    // Terms / AGB
    const OPTION_TERMS_SOURCE_TYPE      = 'dual_chatbot_terms_source_type';
    const OPTION_TERMS_PAGE_ID          = 'dual_chatbot_terms_page_id';
    const OPTION_TERMS_URL              = 'dual_chatbot_terms_url';
    
    /**
     * @deprecated Since version 1.6.0 - Use OPTION_DISCLAIMER_NOTICE instead
     * This option is kept for backwards compatibility only.
     * Old privacy notice text should be migrated to OPTION_DISCLAIMER_NOTICE.
     */
    const OPTION_PRIVACY_NOTICE         = 'dual_chatbot_privacy_notice';

    // Label displayed when advisor chat is minimized
    const OPTION_MINIMIZED_LABEL        = 'dual_chatbot_minimized_label';

    // Greeting options (admin > Allgemein > Begrüßung)
    const OPTION_GREETING_FAQ      = 'dual_chatbot_greeting_faq';
    const OPTION_GREETING_MEMBERS  = 'dual_chatbot_greeting_members';

    // ChatGPT model options for FAQ and advisor modes
    // These allow the site administrator to select which OpenAI model should be used
    // when generating answers.  Default values fall back to the models previously
    // hard?coded in the plugin (gpt?3.5?turbo for FAQ and gpt?4o for advisor).
    const OPTION_FAQ_MODEL           = 'dual_chatbot_faq_model';
    const OPTION_ADVISOR_MODEL       = 'dual_chatbot_advisor_model';
    const OPTION_CUSTOM_INSTRUCTIONS = 'dual_chatbot_custom_instructions'; // Legacy/deprecated
    const OPTION_FAQ_CUSTOM_INSTRUCTIONS = 'dual_chatbot_faq_custom_instructions';
    const OPTION_ADVISOR_CUSTOM_INSTRUCTIONS = 'dual_chatbot_advisor_custom_instructions';

    /**
     * Centralized defaults for key options.
     * Used for register_setting defaults, reset actions and migration fallback.
     */
    const DEFAULTS = [
        // General
        'dual_chatbot_enabled'          => '1',
        'dual_chatbot_faq_enabled'      => '1',
        'dual_chatbot_advisor_enabled'  => '1',
        // removed: auto-open delay
        // Design
        'dual_chatbot_theme'            => 'light',
        'dual_chatbot_color_theme'      => 'default',
        'dual_chatbot_primary_color'    => '#10a37f',
        'dual_chatbot_icon_color'       => '',
        // Profile URL settings defaults
        'myplugin_profile_url_override' => '',
        'myplugin_account_page_id'      => 0,
        // Profile URL default (used in advisor sidebar profile link)
        'dual_chatbot_profile_url'      => '/profil',
        // Header customization defaults
        'dual_chatbot_faq_header_title'     => 'FAQ',
        'dual_chatbot_advisor_header_title' => 'Berater-Chat',
        'dual_chatbot_header_text_color'    => '',
        // UI text defaults
        // Greetings for initial assistant message (used when opening the chat)
        'dual_chatbot_greeting_faq'     => 'Hallo! Ich bin der FAQ-Bot. Wobei kann ich helfen?',
        'dual_chatbot_greeting_members' => 'Willkommen! Ich bin der Mitglieder-Bot. Wie darf ich unterstützen?',
        'dual_chatbot_popup_greeting'   => 'Hallo! Wie können wir Ihnen heute helfen?',
        'dual_chatbot_minimized_label'  => 'fürderverband Chat',
        // API defaults empty by default
        'dual_chatbot_openai_api_key'   => '',
        'dual_chatbot_whisper_api_key'  => '',
        // Models
        'dual_chatbot_faq_model'        => 'gpt-3.5-turbo',
        'dual_chatbot_advisor_model'    => 'gpt-4o',
        // Validation (in CHARACTERS, not words - changed for consistency)
        'dual_chatbot_max_message_length' => 2000,
        'dual_chatbot_max_response_length' => 4000,
        // FAQ-Bot specific limits (in CHARACTERS)
        'dual_chatbot_faq_max_message_length' => 1000,
        'dual_chatbot_faq_max_response_length' => 3000,
        // Advisor-Bot specific limits (in CHARACTERS)
        'dual_chatbot_advisor_max_message_length' => 2000,
        'dual_chatbot_advisor_max_response_length' => 8000,
        // Disclaimer
        'dual_chatbot_show_disclaimer'  => '1',
    ];

    /**
     * Constructor registers all of the hooks necessary to set up the plugin.
     */
    public function __construct() {
        register_activation_hook(__FILE__, [self::class, 'activate']);
        register_deactivation_hook(__FILE__, [self::class, 'deactivate']);
        
        // Security: Add CSP headers for admin pages
        add_action('admin_init', [$this, 'add_csp_headers']);

        // Multisite: create tables for newly created sites
        if (is_multisite()) {
            add_action('wpmu_new_blog', [$this, 'activate_new_site'], 10, 1);
        }

        add_action('init', [$this, 'register_assets']);
        // Load translations as early as possible after plugins are loaded
        add_action('plugins_loaded', [$this, 'load_textdomain']);
        add_action('init', [$this, 'maybe_schedule_cron']);
        add_action('init', [$this, 'maybe_upgrade_schema']);
        add_action('init', [$this, 'register_knowledge_base_cpt']);
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_init', [$this, 'enforce_no_autoload_for_keys']);
        // Ensure redirect to correct tab after saving settings
        add_filter('wp_redirect', [__CLASS__, 'redirect_to_current_tab'], 10, 1);
        // Admin assets (color picker for settings)
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        // Migrate to new design options on admin
        add_action('admin_init', [$this, 'maybe_migrate_design_options']);
        // Migrate privacy settings and show admin notice if needed
        add_action('admin_init', [__CLASS__, 'migrate_privacy_settings']);
        add_action('admin_notices', [__CLASS__, 'check_privacy_url_notice']);

        // REST API endpoints are registered in their own class.
        require_once __DIR__ . '/includes/rest-api.php';
        Dual_Chatbot_Rest_API::get_instance();

        // RAG REST API endpoints.
        require_once __DIR__ . '/includes/rag-rest-api.php';
        DCB_RAG_Rest_API::get_instance();

        // Queue Worker for background processing.
        require_once __DIR__ . '/includes/queue-worker.php';
        
        // Debug: RAG test admin page
        if (is_admin() && file_exists(__DIR__ . '/test-rag-admin-page.php')) {
            require_once __DIR__ . '/test-rag-admin-page.php';
        }
        
        // Debug: Reset stuck jobs
        if (is_admin() && file_exists(__DIR__ . '/reset-stuck-jobs.php')) {
            require_once __DIR__ . '/reset-stuck-jobs.php';
        }

        // RAG Shortcode.
        require_once __DIR__ . '/includes/shortcode.php';

        // RAG Admin pages.
        if ( is_admin() ) {
            require_once __DIR__ . '/includes/rag-admin.php';
        }

        // WP-CLI commands.
        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            require_once __DIR__ . '/includes/cli-commands.php';
        }

        // Enqueue scripts on the front end when enabled.
        add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_assets']);
        // Add body class for theme forcing
        add_filter('body_class', [$this, 'add_theme_body_class']);
        // Ensure analytics table exists after updates
        add_action('init', [$this, 'maybe_install_analytics_table']);
        add_action('dual_chatbot_daily_maintenance', [$this, 'handle_daily_maintenance']);
        // Add CSP headers for security
        add_action('send_headers', [$this, 'add_csp_headers']);
    }

    /**
     * Activation callback.  Creates custom database tables used by the
     * plugin.  Utilises dbDelta to safely add or modify columns without
     * destroying data.
     * 
     * Supports multisite: creates tables for each site when network-activated.
     */
    public static function activate(): void {
        if (is_multisite() && function_exists('get_sites')) {
            // Network activation: create tables for all sites
            $sites = get_sites(['number' => 0]);
            foreach ($sites as $site) {
                switch_to_blog($site->blog_id);
                self::activate_single_site();
                restore_current_blog();
            }
        } else {
            // Single site activation
            self::activate_single_site();
        }
    }

    /**
     * Activation for a single site.
     * Separated for multisite support.
     */
    private static function activate_single_site(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset_collate = $wpdb->get_charset_collate();

        // Create RAG-related tables and assign capabilities.
        require_once __DIR__ . '/includes/rag-db.php';
        dcb_create_rag_tables();
        dcb_assign_capabilities();
        dcb_initialize_rag_options();
        
        // Run privacy settings migration
        self::migrate_privacy_settings();

        // Table for storing chat history.
        $history_table = $wpdb->prefix . 'chatbot_history';
        $sql = "CREATE TABLE $history_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NULL,
            session_id VARCHAR(255) NOT NULL,
            `timestamp` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            sender ENUM('user','bot') NOT NULL,
            message_content LONGTEXT NOT NULL,
            context VARCHAR(20) NOT NULL DEFAULT 'faq',
            PRIMARY KEY  (id),
            KEY session_id (session_id),
            KEY user_id (user_id),
            KEY context (context)
        ) $charset_collate;";
        dbDelta($sql);

        // Table for storing knowledge base chunks and embeddings.
        $knowledge_table = $wpdb->prefix . 'chatbot_knowledge';
        $sql2 = "CREATE TABLE $knowledge_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            file_name VARCHAR(255) NOT NULL,
            chunk_index INT NOT NULL,
            chunk_text LONGTEXT NOT NULL,
            visibility VARCHAR(20) NOT NULL DEFAULT 'public',
            embedding LONGTEXT NULL,
            PRIMARY KEY  (id),
            KEY file_name (file_name),
            KEY visibility (visibility)
        ) $charset_collate;";
        dbDelta($sql2);

        // Table for storing chat sessions with titles and context.  One row per session.
        $sessions_table = $wpdb->prefix . 'chatbot_sessions';
        $sql3 = "CREATE TABLE $sessions_table (
            session_id VARCHAR(255) NOT NULL,
            user_id BIGINT UNSIGNED NULL,
            context VARCHAR(20) NOT NULL,
            title VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (session_id),
            KEY user_id (user_id),
            KEY context (context)
        ) $charset_collate;";
        dbDelta($sql3);
        // Analytics table (privacy-friendly, no content)
        $analytics_table = $wpdb->prefix . 'dual_chatbot_analytics';
        $sql4 = "CREATE TABLE $analytics_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            ts DATETIME NOT NULL,
            session_id CHAR(36) NOT NULL,
            user_id BIGINT UNSIGNED NULL,
            client_id VARCHAR(128) NOT NULL DEFAULT '',
            type VARCHAR(32) NOT NULL,
            latency_ms INT NULL,
            kb_hit TINYINT(1) NULL,
            PRIMARY KEY (id),
            KEY ts (ts),
            KEY session_id (session_id),
            KEY user_id (user_id),
            KEY client_id (client_id),
            KEY type (type)
        ) $charset_collate;";
        dbDelta($sql4);
        // Ensure a private salt for client id hashing exists
        if (!get_option(self::OPTION_ANALYTICS_SALT)) {
            $salt = wp_generate_password(64, true, true);
            update_option(self::OPTION_ANALYTICS_SALT, $salt, false);
        }
        // Ensure rewrite rules reflect any custom pages/permalinks
        flush_rewrite_rules();
        // Schedule cron
        if (!wp_next_scheduled('dual_chatbot_daily_maintenance')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'dual_chatbot_daily_maintenance');
        }
    }

    /**
     * Activate plugin for a newly created site in a multisite network.
     *
     * @param int $blog_id The ID of the new blog.
     */
    public function activate_new_site(int $blog_id): void {
        if (!function_exists('switch_to_blog')) {
            return;
        }
        switch_to_blog($blog_id);
        self::activate_single_site();
        restore_current_blog();
    }

    /** Ensure analytics table and salt exist even on upgrade. */
    public function maybe_install_analytics_table(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'dual_chatbot_analytics';
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(1) FROM information_schema.TABLES WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s",
            $wpdb->dbname ? $wpdb->dbname : DB_NAME,
            $table
        ));
        if ((int)$exists === 0) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            $charset_collate = $wpdb->get_charset_collate();
            $sql = "CREATE TABLE $table (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                ts DATETIME NOT NULL,
                session_id CHAR(36) NOT NULL,
                user_id BIGINT UNSIGNED NULL,
                client_id VARCHAR(128) NOT NULL DEFAULT '',
                type VARCHAR(32) NOT NULL,
                latency_ms INT NULL,
                kb_hit TINYINT(1) NULL,
                PRIMARY KEY (id),
                KEY ts (ts),
                KEY session_id (session_id),
                KEY user_id (user_id),
                KEY client_id (client_id),
                KEY type (type)
            ) $charset_collate;";
            dbDelta($sql);
        }
        // Ensure 'type' column is VARCHAR(32) (migrate from ENUM if needed)
        try {
            $col = $wpdb->get_row("SHOW COLUMNS FROM $table LIKE 'type'");
            if ($col && stripos((string)$col->Type, 'varchar') === false) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $wpdb->query("ALTER TABLE `$table` MODIFY COLUMN `type` VARCHAR(32) NOT NULL"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared - DDL; no user input
            }
        } catch (\Throwable $e) { /* ignore */ }
        // Ensure client_id column is wide enough for prefixed SHA-256 (e.g., 'u:'+64 hex = 66)
        try {
            $col = $wpdb->get_row("SHOW COLUMNS FROM $table LIKE 'client_id'");
            if ($col) {
                $type = (string) $col->Type; // e.g., char(64) or varchar(64)
                if (!preg_match('/varchar\((\d+)\)/i', $type) || (int)preg_replace('/\D+/', '', $type) < 66) {
                    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                    $wpdb->query("ALTER TABLE `$table` MODIFY COLUMN `client_id` VARCHAR(128) NOT NULL DEFAULT ''"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared - DDL; no user input
                }
            }
        } catch (\Throwable $e) { /* ignore */ }
        if (!get_option(self::OPTION_ANALYTICS_SALT)) {
            $salt = wp_generate_password(64, true, true);
            update_option(self::OPTION_ANALYTICS_SALT, $salt, false);
        }
    }

    /**
     * Add Content-Security-Policy headers for admin pages.
     * Hardens against XSS by restricting script sources.
     */
    public function add_csp_headers(): void {
        // Only apply CSP on our admin pages
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if (strpos($page, 'dual-chatbot') === false) {
            return;
        }
        
        // Generate nonce for inline scripts
        $nonce = wp_create_nonce('dcb-csp-' . get_current_user_id());
        
        // CSP: Allow self, WordPress core, inline scripts, and workers
        $csp = "default-src 'self'; ";
        $csp .= "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://www.wordpress.com; ";
        $csp .= "worker-src 'self' blob:; ";  // Allow blob: workers for React/WP components
        $csp .= "child-src 'self' blob:; ";   // Also allow blob: for legacy browser support
        $csp .= "style-src 'self' 'unsafe-inline'; ";
        $csp .= "img-src 'self' data: https:; ";
        $csp .= "font-src 'self' data:; ";
        $csp .= "connect-src 'self'; ";
        $csp .= "frame-ancestors 'self';";
        
        header("Content-Security-Policy: " . $csp);
        header("X-Content-Type-Options: nosniff");
        header("X-Frame-Options: SAMEORIGIN");
        header("X-XSS-Protection: 1; mode=block");
        header("Referrer-Policy: strict-origin-when-cross-origin");
    }

    /**
     * Deactivation callback.  Currently does nothing; custom tables and data
     * remain until the user deletes them manually via the admin panel.
     */
    public static function deactivate(): void {
        // Unschedule maintenance
        $ts = wp_next_scheduled('dual_chatbot_daily_maintenance');
        if ($ts) { wp_unschedule_event($ts, 'dual_chatbot_daily_maintenance'); }
        // We intentionally do not drop tables on deactivation to avoid data loss.
        flush_rewrite_rules();
    }

    /** Schedule maintenance if missing (idempotent). */
    public function maybe_schedule_cron(): void {
        if (!wp_next_scheduled('dual_chatbot_daily_maintenance')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'dual_chatbot_daily_maintenance');
        }
    }

    /** Delete old analytics/history/sessions according to retention (default 180 days). */
    public function handle_daily_maintenance(): void {
        $days = (int) apply_filters('dual_chatbot_retention_days', 180);
        if ($days < 30) { $days = 30; }
        $threshold_ts = current_time('timestamp') - ($days * DAY_IN_SECONDS);
        $threshold = date('Y-m-d H:i:s', $threshold_ts);
        global $wpdb;
        $analytics = $wpdb->prefix . 'dual_chatbot_analytics';
        $history   = $wpdb->prefix . 'chatbot_history';
        $sessions  = $wpdb->prefix . 'chatbot_sessions';
        // Delete old analytics
        $wpdb->query($wpdb->prepare("DELETE FROM $analytics WHERE ts < %s", $threshold));
        // Delete old messages
        $wpdb->query($wpdb->prepare("DELETE FROM $history WHERE `timestamp` < %s", $threshold));
        // Delete old sessions (no recent activity)
        $wpdb->query($wpdb->prepare("DELETE FROM $sessions WHERE `updated_at` < %s", $threshold));
    }

    /** Check whether a specific index exists on a table. */
    private function index_exists(string $table, string $index_name): bool {
        global $wpdb;
        $sql = $wpdb->prepare("SHOW INDEX FROM `$table` WHERE Key_name = %s", $index_name);
        return (bool) $wpdb->get_var($sql);
    }

    /** Create an index if it does not already exist (idempotent). */
    private function ensure_index(string $table, string $index_name, string $columns_sql): void {
        if (!$this->index_exists($table, $index_name)) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $wpdb->query("CREATE INDEX $index_name ON `$table` ($columns_sql)"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared - DDL; no user input
        }
    }

    /** Best-effort schema upgrades: collation and missing indexes/columns. */
    public function maybe_upgrade_schema(): void {
        global $wpdb;
        // Version gate for upgrades
        $installed = get_option('dual_chatbot_db_version', '0');
        $target    = '1.3.1';

        // Prefer utf8mb4_unicode_520_ci if available
        $collation = 'utf8mb4_unicode_520_ci';
        try {
            $ok = $wpdb->get_var("SHOW COLLATION LIKE 'utf8mb4_unicode_520_ci'");
            if (!$ok) { $collation = ''; }
        } catch (\Throwable $e) { $collation = ''; }
        $tables = [
            $wpdb->prefix . 'chatbot_history',
            $wpdb->prefix . 'chatbot_sessions',
            $wpdb->prefix . 'dual_chatbot_analytics',
            $wpdb->prefix . 'chatbot_knowledge',
        ];
        if ($collation) {
            foreach ($tables as $t) {
                try { $wpdb->query("ALTER TABLE `$t` CONVERT TO CHARACTER SET utf8mb4 COLLATE $collation"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared - DDL; no user input
                } catch (\Throwable $e) { /* ignore */ }
            }
        }
        // Idempotent indexes
        $this->ensure_index($wpdb->prefix . 'chatbot_history',        'idx_history_userpid',   'user_pid');
        $this->ensure_index($wpdb->prefix . 'chatbot_history',        'idx_history_session',   'session_id');
        $this->ensure_index($wpdb->prefix . 'chatbot_sessions',       'idx_sessions_userpid',  'user_pid');
        $this->ensure_index($wpdb->prefix . 'dual_chatbot_analytics', 'idx_analytics_ts',      'ts');
        $this->ensure_index($wpdb->prefix . 'dual_chatbot_analytics', 'idx_analytics_session', 'session_id');

        // Version 1.3.0: Remove deprecated pre-chat form options
        if (version_compare($installed, '1.3.0', '<')) {
            delete_option('dual_chatbot_prechat_enabled');
            delete_option('dual_chatbot_prechat_require_name');
            delete_option('dual_chatbot_prechat_require_email');
        }

        // Version 1.3.1: Remove deprecated disclaimer_text option (orphaned, not used in frontend)
        if (version_compare($installed, '1.3.1', '<')) {
            delete_option('dual_chatbot_disclaimer_text');
        }

        if (version_compare($installed, $target, '<')) {
            update_option('dual_chatbot_db_version', $target, true);
        }
    }

    /**
 * Register and localise the frontend assets.
 * Enqueue nur, wenn Plugin und mind. ein Modus aktiv ist.
 */
public function enqueue_frontend_assets(): void {
    $enabled         = get_option(self::OPTION_ENABLED, '0');
    $faq_enabled     = get_option(self::OPTION_FAQ_ENABLED, '0');
    $advisor_enabled = get_option(self::OPTION_ADVISOR_ENABLED, '0');

    if ($enabled !== '1' || ($faq_enabled !== '1' && $advisor_enabled !== '1')) {
        return;
    }

    // Determine asset versions via file modification time for cache busting
    // Prefer minified assets if they exist (built via esbuild), fallback to sources
    $use_min = !(defined('SCRIPT_DEBUG') && SCRIPT_DEBUG);
    $style_rel   = $use_min && file_exists(plugin_dir_path(__FILE__) . 'assets/css/chatbot.min.css') ? 'assets/css/chatbot.min.css' : 'assets/css/chatbot.css';
    $script_rel  = $use_min && file_exists(plugin_dir_path(__FILE__) . 'assets/js/chatbot.min.js') ? 'assets/js/chatbot.min.js' : 'assets/js/chatbot.js';
    $style_path  = plugin_dir_path(__FILE__) . $style_rel;
    $script_path = plugin_dir_path(__FILE__) . $script_rel;
    // Force cache bust with timestamp + random
    $cache_buster = time() . '-' . wp_rand(1000, 9999);
    $style_ver   = file_exists($style_path) ? ((string) filemtime($style_path) . '-' . $cache_buster) : '1.0.6';
    $script_ver  = file_exists($script_path) ? ((string) filemtime($script_path) . '-' . $cache_buster) : '1.0.6';

    // CSS
    wp_enqueue_style(
        'dual-chatbot-style',
        plugins_url($style_rel, __FILE__),
        [],
        $style_ver
    );

    // Icon system: Get bubble icon (custom or default)
    $custom_bubble_icon = get_option(self::OPTION_BUBBLE_ICON_URL, '');
    $bubble_icon = !empty($custom_bubble_icon) ? esc_url_raw($custom_bubble_icon) : plugins_url('assets/img/chatbot-icon.svg', __FILE__);
    
    // Lucide icons: Convert to data URIs for CSS variables
    $send_icon_data = DCB_Icons::get_data_uri('send');
    $mic_icon_data = DCB_Icons::get_data_uri('mic');
    $close_icon_data = DCB_Icons::get_data_uri('close');
    $minimize_icon_data = DCB_Icons::get_data_uri('minimize');
    $search_icon_data = DCB_Icons::get_data_uri('search');
    
    // Inject all icon CSS variables
    $icon_css = ":root{";
    $icon_css .= "--dual-chatbot-icon:url('{$bubble_icon}');";
    $icon_css .= "--dual-chatbot-send-icon:url('{$send_icon_data}');";
    $icon_css .= "--dual-chatbot-mic-icon:url('{$mic_icon_data}');";
    $icon_css .= "--dual-chatbot-close-icon:url('{$close_icon_data}');";
    $icon_css .= "--dual-chatbot-minimize-icon:url('{$minimize_icon_data}');";
    $icon_css .= "--dual-chatbot-search-icon:url('{$search_icon_data}');";
    $icon_css .= "}";
    
    wp_add_inline_style('dual-chatbot-style', $icon_css);

    // Inline CSS variables: theme, primary, optional icon color, and color theme
    $theme       = get_option(self::OPTION_THEME, self::DEFAULTS[self::OPTION_THEME] ?? 'light');
    $color_theme = get_option(self::OPTION_COLOR_THEME, self::DEFAULTS[self::OPTION_COLOR_THEME] ?? 'default');
    $primary     = get_option(self::OPTION_PRIMARY_COLOR, self::DEFAULTS[self::OPTION_PRIMARY_COLOR] ?? '#10a37f');
    $icon        = get_option(self::OPTION_ICON_COLOR, self::DEFAULTS[self::OPTION_ICON_COLOR] ?? '');

    $sanitize = static function(string $v): string {
        $v = trim($v);
        if ($v === '') return '';
        if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $v)) return $v;
        if (preg_match('/^rgba?\([\d\s.,%]+\)$/i', $v)) return $v;
        if (in_array($v, ['light','dark'], true)) return $v;
        return '';
    };
    $pairs = [];
    $t = $sanitize((string)$theme);
    $p = $sanitize((string)$primary);
    $i = $sanitize((string)$icon);
    if ($t !== '') { $pairs[] = '--dual-chatbot-theme:' . $t; }
    if ($p !== '') { $pairs[] = '--dual-chatbot-primary:' . $p; }
    if ($i !== '') { $pairs[] = '--dual-chatbot-icon-color:' . $i; }
    
    // Color theme colors are applied via individual options (primaryColor, headerTextColor, etc.)
    // No need for additional theme CSS generation
    
    if (!empty($pairs)) {
        wp_add_inline_style('dual-chatbot-style', ':root{' . implode(';', $pairs) . '}');
    }
    // Provide simplified primary variable expected by new CSS mapping
    wp_add_inline_style('dual-chatbot-style', ':root{--your-primary-color:' . esc_attr($primary) . ';}');
    // Header text color: admin override or automatic contrast vs primary
    $hdr_color_opt = self::sanitize_hex_or_empty(get_option(self::OPTION_HEADER_TEXT_COLOR, ''));
    $hdr_text = $hdr_color_opt !== '' ? $hdr_color_opt : self::contrast_color((string)$primary);
    wp_add_inline_style('dual-chatbot-style', ':root{--dual-chatbot-header-text-color:' . esc_attr($hdr_text) . ';}');

    // JS
    wp_enqueue_script(
        'dual-chatbot-script',
        plugins_url($script_rel, __FILE__),
        [],
        $script_ver,
        true
    );
    
    // Cookie Consent Script (only if analytics enabled)
    if (get_option(self::OPTION_ANALYTICS_OPTOUT, '0') !== '1') {
        wp_enqueue_script(
            'dual-chatbot-cookie-consent',
            plugins_url('assets/js/cookie-consent.js', __FILE__),
            [],
            $script_ver,
            true
        );
    }
    
    // Accessibility Enhancements
    wp_enqueue_script(
        'dual-chatbot-accessibility',
        plugins_url('assets/js/accessibility.js', __FILE__),
        ['dual-chatbot-script'],
        $script_ver,
        true
    );
    
    // FAQ Badge System (Enterprise Feature v1.1.0)
    $faq_badge_script_path = plugin_dir_path(__FILE__) . 'assets/js/chatbot-faq-badge.js';
    if (file_exists($faq_badge_script_path)) {
        wp_enqueue_script(
            'dual-chatbot-faq-badge',
            plugins_url('assets/js/chatbot-faq-badge.js', __FILE__),
            ['dual-chatbot-script'],
            (string) filemtime($faq_badge_script_path),
            true
        );
        
        // Localize FAQ Badge script with API URL and nonce
        wp_localize_script('dual-chatbot-faq-badge', 'dualChatbotFAQ', [
            'apiUrl' => rest_url('chatbot/v1/faq/feedback'),
            'nonce' => wp_create_nonce('wp_rest')
        ]);
    }
    
    // FAQ Badge CSS
    $faq_badge_css_path = plugin_dir_path(__FILE__) . 'assets/css/chatbot-faq-badge.css';
    if (file_exists($faq_badge_css_path)) {
        wp_enqueue_style(
            'dual-chatbot-faq-badge-style',
            plugins_url('assets/css/chatbot-faq-badge.css', __FILE__),
            ['dual-chatbot-style'],
            (string) filemtime($faq_badge_css_path)
        );
    }
    
    // Webhook Integration (Lead Capture & Event Registration)
    $webhook_script_path = plugin_dir_path(__FILE__) . 'assets/js/chatbot-webhooks.js';
    if (file_exists($webhook_script_path)) {
        wp_enqueue_script(
            'dual-chatbot-webhooks',
            plugins_url('assets/js/chatbot-webhooks.js', __FILE__),
            ['dual-chatbot-script'],
            (string) filemtime($webhook_script_path),
            true
        );
    }
    
    $webhook_css_path = plugin_dir_path(__FILE__) . 'assets/css/chatbot-webhooks.css';
    if (file_exists($webhook_css_path)) {
        wp_enqueue_style(
            'dual-chatbot-webhooks-style',
            plugins_url('assets/css/chatbot-webhooks.css', __FILE__),
            ['dual-chatbot-style'],
            (string) filemtime($webhook_css_path)
        );
    }
    
    // Event Cleanup System
    wp_enqueue_script(
        'dual-chatbot-event-cleanup',
        plugins_url('assets/js/event-cleanup.js', __FILE__),
        [],
        $script_ver,
        true
    );
    
    // UX Improvements
    wp_enqueue_script(
        'dual-chatbot-ux',
        plugins_url('assets/js/ux-improvements.js', __FILE__),
        [],
        $script_ver,
        true
    );

    // ==== Daten für das Frontend vorbereiten ====
    // Load all icons via DCB_Icons system (Lucide + custom chatbot icon)
    $icons = DCB_Icons::get_all_for_js();

    $current_user = wp_get_current_user();
    $user_name    = '';
    $user_avatar  = '';
    if ($current_user && !empty($current_user->ID)) {
        $user_name   = $current_user->display_name ?: $current_user->user_login;
        $user_avatar = get_avatar_url($current_user->ID, ['size' => 64]);
    }

    // ALLE Daten in EINEM Aufruf b�ndeln

        wp_localize_script(
            'dual-chatbot-script',
            'DualChatbotConfig',
            [
            'pluginUrl'         => plugins_url('', __FILE__),
            'restUrl'           => esc_url_raw(rest_url(Dual_Chatbot_Rest_API::public_base())),
            'analyticsRestUrl'  => esc_url_raw(rest_url(Dual_Chatbot_Rest_API::internal_base())),
            'logRestUrl'        => esc_url_raw(rest_url(Dual_Chatbot_Rest_API::internal_base() . '/client-log')),
            'nonce'             => wp_create_nonce('wp_rest'),
            'analyticsEnabled'  => (get_option(self::OPTION_ANALYTICS_OPTOUT, '0') !== '1'),
            'debugEnabled'      => (get_option(self::OPTION_DEBUG_LOG, '0') === '1'),
            'maxMessageLength'  => (int) get_option(self::OPTION_MAX_MESSAGE_LENGTH, self::DEFAULTS[self::OPTION_MAX_MESSAGE_LENGTH] ?? 2000),
            'faqEnabled'        => ($faq_enabled === '1'),
            'advisorEnabled'    => ($advisor_enabled === '1'),
            'mode'              => ($advisor_enabled === '1' ? 'advisor' : (($faq_enabled === '1') ? 'faq' : 'none')),
            'whisperApiUrl'     => esc_url_raw(rest_url(Dual_Chatbot_Rest_API::public_base() . '/transcribe_audio')),
            'bubbleIconUrl'     => $bubble_icon,
            'faqHeaderTitle'    => get_option(Dual_Chatbot_Plugin::OPTION_FAQ_HEADER_TITLE, Dual_Chatbot_Plugin::DEFAULTS[Dual_Chatbot_Plugin::OPTION_FAQ_HEADER_TITLE] ?? 'FAQ'),
            'advisorHeaderTitle'=> get_option(Dual_Chatbot_Plugin::OPTION_ADVISOR_HEADER_TITLE, Dual_Chatbot_Plugin::DEFAULTS[Dual_Chatbot_Plugin::OPTION_ADVISOR_HEADER_TITLE] ?? 'Berater-Chat'),
            'icons'             => $icons,
            'userName'          => $user_name,
            'userAvatar'        => $user_avatar,
            'profileUrl'        => esc_url_raw( ( is_user_logged_in() && ( $ov = get_option(self::OPTION_PROFILE_URL_OVERRIDE, '') ) ) ? $ov : myplugin_get_profile_url( $current_user ? $current_user->ID : 0 ) ),
            'iconColor'         => get_option(self::OPTION_ICON_COLOR, ''),
            'theme'             => $theme, // 'light' or 'dark'
            'colorTheme'        => $color_theme, // Selected color theme ID

            // Design is handled via CSS variables injected above

            // Bubble & Popup
            'bubbleShape'       => get_option(self::OPTION_BUBBLE_SHAPE, 'circle'),
            'bubbleSize'        => get_option(self::OPTION_BUBBLE_SIZE, 'medium'),
            'bubblePosition'    => get_option(self::OPTION_BUBBLE_POSITION, 'right'),
            'bubbleColor'       => get_option(self::OPTION_BUBBLE_COLOR, ''),
            'popupWidth'        => intval(get_option(self::OPTION_POPUP_WIDTH, 380)),
            'popupHeight'       => intval(get_option(self::OPTION_POPUP_HEIGHT, 500)),
            'popupGreeting'     => get_option(self::OPTION_POPUP_GREETING, self::DEFAULTS[self::OPTION_POPUP_GREETING] ?? ''),
            'popupHeaderBgColor'=> get_option(self::OPTION_POPUP_HEADER_BG_COLOR, ''),
            'popupHeaderTextColor'=> get_option(self::OPTION_POPUP_HEADER_TEXT_COLOR, ''),
            'popupBodyBgColor'  => get_option(self::OPTION_POPUP_BODY_BG_COLOR, ''),
            'popupBorderRadius' => intval(get_option(self::OPTION_POPUP_BORDER_RADIUS, 8)),
            'popupBorderColor'  => get_option(self::OPTION_POPUP_BORDER_COLOR, ''),

            // Verhalten
            'isLoggedIn'        => is_user_logged_in(),
            
            'simulateMembership'=> get_option(self::OPTION_SIMULATE_MEMBERSHIP, '0') === '1',
            'minimizedLabel'    => get_option(self::OPTION_MINIMIZED_LABEL, self::DEFAULTS[self::OPTION_MINIMIZED_LABEL] ?? __('Chat', 'dual-chatbot')),
            // Greetings passed to JS
            'greetingFaq'       => get_option(self::OPTION_GREETING_FAQ, self::DEFAULTS[self::OPTION_GREETING_FAQ] ?? ''),
            'greetingMembers'   => get_option(self::OPTION_GREETING_MEMBERS, self::DEFAULTS[self::OPTION_GREETING_MEMBERS] ?? ''),
            // A11y labels
            'labelSend'         => __('Senden', 'dual-chatbot'),
            'labelClose'        => __('Schließen', 'dual-chatbot'),
            'labelMinimize'     => __('Minimieren', 'dual-chatbot'),
            'labelMicrophone'   => __('Mikrofon', 'dual-chatbot'),
            'labelStop'         => __('Stopp', 'dual-chatbot'),
            'labelAccept'       => __('übernehmen', 'dual-chatbot'),
            'labelCancel'       => __('Abbrechen', 'dual-chatbot'),
            'ariaChatLog'       => __('Chatverlauf', 'dual-chatbot'),
            // Disclaimer settings
            'showDisclaimer'    => get_option(self::OPTION_SHOW_DISCLAIMER, '1') === '1',
            'disclaimerText'    => self::get_frontend_disclaimer_notice(),
            'privacyUrl'        => self::get_privacy_url(), // Dynamically resolved from WordPress Page or External URL
        ]
    );
}


 /**
     * Register any additional scripts (none needed at this stage).  Kept for
     * completeness should future assets be needed.
     */
    public function register_assets(): void {
        // Placeholder for potential future asset registration.
    }

    /**
     * Register Knowledge Base Custom Post Type
     * Internal CPT for knowledge base entries with scope meta
     */
    public function register_knowledge_base_cpt(): void {
        register_post_type('dcb_kb_entry', [
            'label' => __('Knowledge Base Entries', 'dual-chatbot'),
            'public' => false,
            'show_ui' => false,
            'show_in_rest' => false,
            'capability_type' => 'post',
            'supports' => ['title', 'editor', 'excerpt'],
            'rewrite' => false,
            'query_var' => false,
        ]);
    }

    /**
     * Show a small notice when a manual profile URL override is active.
     */
    /**
     * Sanitize a hex color or allow empty string to mean "use default".
     */
    public static function sanitize_hex_or_empty($value): string {
        $value = is_string($value) ? trim($value) : '';
        if ($value === '') {
            return '';
        }
        $hex = sanitize_hex_color($value);
        return is_string($hex) ? $hex : '';
    }

    /** Sanitize boolean-like values to string '1' or '0'. */
    public static function sanitize_bool_str($value): string {
        $b = false;
        if (function_exists('rest_sanitize_boolean')) {
            $b = rest_sanitize_boolean($value);
        } else {
            $b = filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }
        return $b ? '1' : '0';
    }

    /**
     * Get the full disclaimer text (German).
     * Translatable via gettext.
     * Returns custom text if set, otherwise returns default.
     * 
     * @deprecated This method is deprecated. The full disclaimer text is no longer used.
     *             Use get_frontend_disclaimer_notice() instead.
     */
    public static function get_disclaimer_text(): string {
        // Keep for backwards compatibility but note it's deprecated
        // This was used for admin area display only and is no longer actively used
        return __(
            'Nutzung auf eigenes Risiko. Der Verein übernimmt keine Gew�hr für Richtigkeit, Vollst�ndigkeit, Verf�gbarkeit oder Eignung der Plugin-Funktionen. Es besteht kein Anspruch auf ununterbrochene Verf�gbarkeit oder fehlerfreie Funktion. Der Verein haftet nicht für mittelbare Sch�den, entgangenen Gewinn oder Folgesch�den, soweit gesetzlich zul�ssig.',
            'dual-chatbot'
        );
    }

    /**
     * Get the short frontend disclaimer notice (German).
     * Translatable via gettext.
     * Returns custom text if set, otherwise returns default.
     */
    public static function get_frontend_disclaimer_notice(): string {
        $custom = get_option(self::OPTION_DISCLAIMER_NOTICE, '');
        if (!empty($custom)) {
            return $custom;
        }
        return __(
            'Hinweis: Eingaben werden zur Verarbeitung an externe KI-Dienste übermittelt. Nutzung auf eigenes Risiko.',
            'dual-chatbot'
        );
    }

    /**
     * Migrate old privacy notice to new disclaimer system.
     * Runs once on plugin activation or admin init.
     * 
     * @since 1.6.0
     */
    public static function migrate_privacy_settings(): void {
        // Check if migration already done
        if (get_option('dual_chatbot_privacy_migrated_v16', '') === '1') {
            return;
        }
        
        // 1. Migrate old privacy notice text to disclaimer notice
        $old_notice = get_option('dual_chatbot_privacy_notice', '');
        $current_disclaimer = get_option(self::OPTION_DISCLAIMER_NOTICE, '');
        
        if (!empty($old_notice) && empty($current_disclaimer)) {
            update_option(self::OPTION_DISCLAIMER_NOTICE, $old_notice);
        }
        
        // 2. Ensure privacy URL has no hardcoded fallback
        $privacy_url = get_option(self::OPTION_PRIVACY_URL, '');
        if ($privacy_url === 'https://kikraft.at/datenschutz') {
            // Reset to empty - force admin to set their own
            update_option(self::OPTION_PRIVACY_URL, '');
        }
        
        // Mark migration as complete
        update_option('dual_chatbot_privacy_migrated_v16', '1');
    }

    /**
     * Get resolved privacy URL (dynamically based on Source Type).
     * Supports WordPress Pages (with multilingual) and external URLs.
     * 
     * @since 1.6.0
     * @return string Resolved URL or empty string
     */
    public static function get_privacy_url(): string {
        $source_type = get_option(self::OPTION_PRIVACY_SOURCE_TYPE, 'external');
        
        if ($source_type === 'wordpress') {
            $page_id = (int) get_option(self::OPTION_PRIVACY_PAGE_ID, 0);
            if ($page_id > 0) {
                return self::get_multilingual_permalink($page_id);
            }
        }
        
        // Fallback: External URL
        return get_option(self::OPTION_PRIVACY_URL, '');
    }

    /**
     * Get multilingual permalink for a page ID.
     * Supports WPML, Polylang, TranslatePress.
     * 
     * @since 1.6.0
     * @param int $page_id WordPress Page ID
     * @return string Permalink or empty string if page doesn't exist
     */
    private static function get_multilingual_permalink(int $page_id): string {
        // Check if page exists and is published (allow draft/private for testing)
        $post_status = get_post_status($page_id);
        if (!$post_status) {
            return ''; // Page doesn't exist
        }
        
        // Allow publish, draft, private, and pending (but not trash, auto-draft, etc.)
        $allowed_statuses = ['publish', 'draft', 'private', 'pending'];
        if (!in_array($post_status, $allowed_statuses, true)) {
            return ''; // Page is trashed or invalid
        }
        
        // WPML Support
        if (function_exists('icl_object_id')) {
            $translated_id = icl_object_id($page_id, 'page', true);
            if ($translated_id) {
                $permalink = get_permalink($translated_id);
                return $permalink ?: '';
            }
        }
        
        // Polylang Support
        if (function_exists('pll_get_post')) {
            $translated_id = pll_get_post($page_id);
            $permalink = get_permalink($translated_id ?: $page_id);
            return $permalink ?: '';
        }
        
        // Standard WordPress (or TranslatePress/WeGlot - use same URL with language parameter)
        $permalink = get_permalink($page_id);
        return $permalink ?: '';
    }

    /**
     * Show admin notice if disclaimer is enabled but privacy URL is missing.
     * 
     * @since 1.6.0
     */
    public static function check_privacy_url_notice(): void {
        // Only for admins
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Only on relevant admin pages
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'dual-chatbot') === false) {
            return;
        }
        
        $show_disclaimer = get_option(self::OPTION_SHOW_DISCLAIMER, '1');
        $privacy_url = self::get_privacy_url(); // Use dynamic resolution (WordPress Page OR External URL)
        
        // Warning if disclaimer active BUT no privacy URL set
        if ($show_disclaimer === '1' && empty($privacy_url)) {
            echo '<div class="notice notice-warning is-dismissible">';
            echo '<p><strong>' . esc_html__('Dual Chatbot: Datenschutzerklärung-URL fehlt!', 'dual-chatbot') . '</strong></p>';
            echo '<p>' . esc_html__('Sie haben den Datenschutz-Hinweis aktiviert, aber keine URL zur Datenschutzerklärung konfiguriert. Bitte setzen Sie diese im Tab "Rechtliche Pflichtangaben" ? "Datenschutzerklärung".', 'dual-chatbot') . '</p>';
            echo '<p><a href="' . esc_url(admin_url('admin.php?page=dual-chatbot-settings&section=legal-links&highlight=privacyUrl')) . '" class="button button-primary">' . esc_html__('Jetzt konfigurieren', 'dual-chatbot') . '</a></p>';
            echo '</div>';
        }
    }

    /** Sanitize enum values by whitelist, otherwise return default. */
    public static function sanitize_enum($value, array $allowed, string $default): string {
        $v = is_string($value) ? trim($value) : '';
        return in_array($v, $allowed, true) ? $v : $default;
    }

    /**
     * Sanitize secret options (API keys). If the submitted value is empty or looks like a masked placeholder,
     * keep the existing stored value. Otherwise, trim and store the new value. Also enforce autoload = 'no'.
     */
    public static function sanitize_secret($value, string $option_name): string {
        $raw = is_string($value) ? trim($value) : '';
        $current = get_option($option_name, '');
        // Detect bullet-masked placeholder (e.g., ����1234) or empty
        $is_masked = (bool) preg_match('/^�{3,}[A-Za-z0-9+\/=\-]{0,8}$/u', $raw);
        $final = ($raw === '' || $is_masked) ? (string) $current : $raw;
        // Ensure autoload is disabled for secrets
        try { self::set_option_no_autoload($option_name); } catch (\Throwable $e) { /* ignore */ }
        return $final;
    }

    /** Mask a secret for UI: returns bullets plus last 4 characters. */
    public static function mask_secret(string $secret): string {
        $s = trim((string) $secret);
        if ($s === '') return '';
        $last4 = substr($s, -4);
        return '����' . $last4;
    }

    /**
     * Preserve unsubmitted settings when saving forms from different tabs.
     * This filter prevents WordPress from updating options that weren't included
     * in the submitted form. When a setting is not in $_POST, we return the
     * current stored value instead of allowing it to be reset.
     *
     * @param mixed $value The sanitized option value
     * @param string $option The option name
     * @param mixed $original_value The original value passed to the filter
     * @return mixed The current value if option not in POST, otherwise the sanitized value
     */
    /**
     * Preserve values for options that were not submitted (e.g., checkboxes).
     * This filter is called by WordPress Settings API which handles nonce verification.
     */
    public static function preserve_unsubmitted_setting($value, $option, $original_value) {
        // Only apply this logic when processing settings from our admin page
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by WordPress Settings API
        if (!isset($_POST['option_page']) || $_POST['option_page'] !== DCB_SETTINGS_G) {
            return $value;
        }

        // If the option was not submitted in the form, preserve its current value
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by WordPress Settings API
        if (!isset($_POST[$option]) && !array_key_exists($option, $_POST)) {
            return get_option($option, $value);
        }

        // If the option was submitted, use the sanitized value
        return $value;
    }

    /**
     * Redirect to the correct tab after saving settings.
     * This ensures users stay on the same tab after clicking Save.
     * This filter is called by WordPress after Settings API handles nonce verification.
     *
     * @param string $location The redirect location
     * @return string Modified redirect location with the tab parameter
     */
    public static function redirect_to_current_tab($location) {
        // Only apply for our settings page
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by WordPress Settings API
        if (isset($_POST['option_page']) && $_POST['option_page'] === DCB_SETTINGS_G) {
            // Check if a custom tab was specified
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by WordPress Settings API
            if (isset($_POST['dcb_current_tab'])) {
                $tab = sanitize_key(wp_unslash($_POST['dcb_current_tab']));
                // Add the tab parameter to the redirect URL
                $location = add_query_arg('tab', $tab, $location);
            }
        }
        return $location;
    }

    /** Enforce autoload = 'no' for secret options. */
    public function enforce_no_autoload_for_keys(): void {
        $keys = [
            self::OPTION_OPENAI_API_KEY,
            self::OPTION_WHISPER_API_KEY,
        ];
        foreach ($keys as $opt) {
            try { self::set_option_no_autoload($opt); } catch (\Throwable $e) { /* ignore */ }
        }
    }

    private static function set_option_no_autoload(string $option_name): void {
        global $wpdb;
        $wpdb->update($wpdb->options, ['autoload' => 'no'], ['option_name' => $option_name]);
    }

    /**
     * Compute a contrasting text color (#000000 or #ffffff) for the given hex background.
     */
    public static function contrast_color(string $hex): string {
        $hex = trim($hex);
        if ($hex === '' || !preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $hex)) {
            return '#000000';
        }
        if (strlen($hex) === 4) {
            $hex = '#' . $hex[1].$hex[1] . $hex[2].$hex[2] . $hex[3].$hex[3];
        }
        $r = hexdec(substr($hex, 1, 2));
        $g = hexdec(substr($hex, 3, 2));
        $b = hexdec(substr($hex, 5, 2));
        $yiq = (($r * 299) + ($g * 587) + ($b * 114)) / 1000;
        return ($yiq >= 128) ? '#000000' : '#ffffff';
    }

    /**
     * Default color values mapped to their option keys.
     * These mirror the CSS tokens in assets/css/chatbot.css :root.
     */
    public static function get_default_color_options(): array {
        // Only primary is kept; all other granular colors are derived in CSS.
        return [ self::OPTION_PRIMARY_COLOR => '#10a37f' ];
    }

    /**
     * Enqueue admin-only assets for the dashboard and settings pages.
     */
    public function enqueue_admin_assets(string $hook): void {
        // Only load on our specific admin pages using hook comparison
        $admin_hooks = [
            $this->dashboard_hook,
            $this->settings_hook,
            $this->knowledge_base_hook,
            $this->rag_hook
        ];
        
        if (!in_array($hook, $admin_hooks, true)) {
            return;
        }
        
        // Determine which page we're on
        $is_dashboard = ($hook === $this->dashboard_hook);
        $is_settings = ($hook === $this->settings_hook);
        $is_knowledge_base = ($hook === $this->knowledge_base_hook);
        $is_rag = ($hook === $this->rag_hook);
        
        // Enqueue admin-specific CSS
        $admin_css_rel  = 'assets/css/admin.css';
        $admin_css_path = plugin_dir_path(__FILE__) . $admin_css_rel;
        $admin_css_ver  = file_exists($admin_css_path) ? (string) filemtime($admin_css_path) : '1.0.0';
        wp_enqueue_style(
            'dual-chatbot-admin-style',
            plugins_url($admin_css_rel, __FILE__),
            [],
            $admin_css_ver
        );
        
        // Enqueue theme selector CSS
        
        // Enqueue WordPress Media Library (required for image uploads)
        wp_enqueue_media();
        
        // Enqueue WordPress component styles (required for Gutenberg components)
        wp_enqueue_style('wp-components');
        
        // Enqueue admin responsive CSS (mobile navigation & theme carousel)
        $responsive_css_path = plugin_dir_path(__FILE__) . 'assets/css/admin-responsive.css';
        if (file_exists($responsive_css_path)) {
            wp_enqueue_style(
                'dual-chatbot-admin-responsive',
                plugins_url('assets/css/admin-responsive.css', __FILE__),
                ['dual-chatbot-admin-style', 'wp-components'],
                (string) filemtime($responsive_css_path)
            );
        }
        
        // Enqueue admin extensions CSS
        $extensions_css_path = plugin_dir_path(__FILE__) . 'assets/css/admin-extensions.css';
        if (file_exists($extensions_css_path)) {
            wp_enqueue_style(
                'dual-chatbot-admin-extensions',
                plugins_url('assets/css/admin-extensions.css', __FILE__),
                ['dual-chatbot-admin-style', 'wp-components'],
                (string) filemtime($extensions_css_path)
            );
        }
        
        // Enqueue admin-specific JavaScript (React-based UI)
        $admin_js_rel  = 'assets/js/admin.js';
        $admin_js_path = plugin_dir_path(__FILE__) . $admin_js_rel;
        $admin_js_ver  = file_exists($admin_js_path) ? (string) filemtime($admin_js_path) : '1.0.0';
        wp_enqueue_script(
            'dual-chatbot-admin-script',
            plugins_url($admin_js_rel, __FILE__),
            ['wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n'],
            $admin_js_ver,
            true
        );
        
        // Enterprise Components (v1.1.0)
        $enterprise_js_path = plugin_dir_path(__FILE__) . 'assets/js/admin-enterprise-components.js';
        if (file_exists($enterprise_js_path)) {
            wp_enqueue_script(
                'dual-chatbot-enterprise-components',
                plugins_url('assets/js/admin-enterprise-components.js', __FILE__),
                ['dual-chatbot-admin-script', 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n'],
                (string) filemtime($enterprise_js_path),
                true
            );
        }
        
        // Admin Extensions (FAQ Intelligence, Retention & Compliance, Legal Links)
        $extensions_js_path = plugin_dir_path(__FILE__) . 'assets/js/admin-extensions.js';
        if (file_exists($extensions_js_path)) {
            wp_enqueue_script(
                'dual-chatbot-admin-extensions',
                plugins_url('assets/js/admin-extensions.js', __FILE__),
                ['dual-chatbot-admin-script', 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n'],
                (string) filemtime($extensions_js_path),
                true
            );
        }
        
        // Pass data to JavaScript including icon system
        $admin_icons = DCB_Icons::get_all_for_js();
        wp_localize_script('dual-chatbot-admin-script', 'dualChatbotAdmin', [
            'isSettingsPage' => $is_settings,
            'isDashboardPage' => $is_dashboard,
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'restUrl' => rest_url(),
            'pluginUrl' => plugins_url('', __FILE__),
            'nonce' => wp_create_nonce('wp_rest'),
            'pluginEnabled' => get_option(self::OPTION_ENABLED, '0'),
            'faqEnabled' => get_option(self::OPTION_FAQ_ENABLED, '0'),
            'advisorEnabled' => get_option(self::OPTION_ADVISOR_ENABLED, '0'),
            'maxMessageLength' => get_option(self::OPTION_MAX_MESSAGE_LENGTH, '1000'),
            'maxResponseLength' => get_option(self::OPTION_MAX_RESPONSE_LENGTH, '800'),
            'faqMaxMessageLength' => get_option(self::OPTION_FAQ_MAX_MESSAGE_LENGTH, '1000'),
            'faqMaxResponseLength' => get_option(self::OPTION_FAQ_MAX_RESPONSE_LENGTH, '800'),
            'advisorMaxMessageLength' => get_option(self::OPTION_ADVISOR_MAX_MESSAGE_LENGTH, '2000'),
            'advisorMaxResponseLength' => get_option(self::OPTION_ADVISOR_MAX_RESPONSE_LENGTH, '2000'),
            'openaiKey' => !empty(get_option(self::OPTION_OPENAI_API_KEY, '')),
            'whisperKey' => !empty(get_option(self::OPTION_WHISPER_API_KEY, '')),
            'wpVersion' => get_bloginfo('version'),
            'phpVersion' => PHP_VERSION,
            'colorThemes' => dcb_get_color_themes(),
            'activeTheme' => get_option(self::OPTION_COLOR_THEME, 'default'),
            'icons' => $admin_icons,
        ]);
    }

    /**
     * Load plugin text domain for translations.
     */
    public function load_textdomain(): void {
        load_plugin_textdomain(
            'dual-chatbot',
            false,
            dirname(plugin_basename(__FILE__)) . '/languages'
        );
    }

    /**
     * Add the Chatbot settings page to the WordPress admin menu.
     */
    public function add_admin_menu(): void {
        // Add top-level menu and store hook
        $this->dashboard_hook = add_menu_page(
            __('Dual Chatbot', 'dual-chatbot'),           // Page title
            __('Dual Chatbot', 'dual-chatbot'),           // Menu title
            'manage_options',                              // Capability
            'dual-chatbot',                                // Menu slug
            [$this, 'render_dashboard_page'],              // Callback
            'dashicons-format-chat',                       // Icon
            65                                             // Position
        );
        
        // Add Dashboard submenu (same slug as parent to replace default)
        add_submenu_page(
            'dual-chatbot',                                // Parent slug
            __('Dashboard', 'dual-chatbot'),               // Page title
            __('Dashboard', 'dual-chatbot'),               // Menu title
            'manage_options',                              // Capability
            'dual-chatbot',                                // Menu slug (same as parent)
            [$this, 'render_dashboard_page']               // Callback
        );
        
        // Add Settings submenu and store hook
        $this->settings_hook = add_submenu_page(
            'dual-chatbot',                                // Parent slug
            __('Einstellungen', 'dual-chatbot'),           // Page title
            __('Einstellungen', 'dual-chatbot'),           // Menu title
            'manage_options',                              // Capability
            DCB_MENU_SLUG,                                 // Menu slug (dual-chatbot-settings)
            [$this, 'render_settings_page']                // Callback
        );
        
        // Note: Knowledge Base and RAG menus removed - now unified under Settings > Wissensbasis tab
    }

    /**
     * Register settings using the WordPress Settings API.
     */
    public function register_settings(): void {
        // Prevent settings not in the current form from being reset when saving
        add_filter('sanitize_option_' . self::OPTION_ENABLED, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_FAQ_ENABLED, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_ADVISOR_ENABLED, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_PRIMARY_COLOR, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_THEME, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_ICON_COLOR, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_OPENAI_API_KEY, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_WHISPER_API_KEY, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_PROFILE_URL_OVERRIDE, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_ACCOUNT_PAGE_ID, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_PROFILE_URL, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_MAX_MESSAGE_LENGTH, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_MAX_RESPONSE_LENGTH, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_FAQ_MAX_MESSAGE_LENGTH, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_FAQ_MAX_RESPONSE_LENGTH, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_ADVISOR_MAX_MESSAGE_LENGTH, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_ADVISOR_MAX_RESPONSE_LENGTH, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_FAQ_HEADER_TITLE, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_ADVISOR_HEADER_TITLE, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_HEADER_TEXT_COLOR, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_BUBBLE_SHAPE, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_BUBBLE_SIZE, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_BUBBLE_POSITION, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_POPUP_WIDTH, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_POPUP_HEIGHT, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_POPUP_GREETING, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_GREETING_FAQ, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_GREETING_MEMBERS, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_BUBBLE_ICON_URL, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_INPUT_PLACEHOLDER, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        // removed: pre-chat form option filters
        add_filter('sanitize_option_' . self::OPTION_SIMULATE_MEMBERSHIP, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_DEBUG_LOG, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_PRIVACY_SOURCE_TYPE, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_PRIVACY_PAGE_ID, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_PRIVACY_URL, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_SHOW_DISCLAIMER, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_DISCLAIMER_NOTICE, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_ANALYTICS_OPTOUT, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_MINIMIZED_LABEL, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_FAQ_MODEL, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_ADVISOR_MODEL, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_CUSTOM_INSTRUCTIONS, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_FAQ_CUSTOM_INSTRUCTIONS, [self::class, 'preserve_unsubmitted_setting'], 1, 3);
        add_filter('sanitize_option_' . self::OPTION_ADVISOR_CUSTOM_INSTRUCTIONS, [self::class, 'preserve_unsubmitted_setting'], 1, 3);

        // General section.
        register_setting(DCB_SETTINGS_G, self::OPTION_ENABLED, ['type' => 'string', 'sanitize_callback' => [self::class, 'sanitize_bool_str']]);
        register_setting(DCB_SETTINGS_G, self::OPTION_FAQ_ENABLED, ['type' => 'string', 'sanitize_callback' => [self::class, 'sanitize_bool_str']]);
        register_setting(DCB_SETTINGS_G, self::OPTION_ADVISOR_ENABLED, ['type' => 'string', 'sanitize_callback' => [self::class, 'sanitize_bool_str']]);
        register_setting(DCB_SETTINGS_G, self::OPTION_PRIMARY_COLOR, ['type' => 'string', 'sanitize_callback' => [self::class, 'sanitize_hex_or_empty']]);
        // New minimal design settings
        register_setting(DCB_SETTINGS_G, self::OPTION_THEME, ['type' => 'string', 'sanitize_callback' => function($v){
            $v = is_string($v) ? trim($v) : 'light';
            return in_array($v, ['light','dark'], true) ? $v : 'light';
        }]);
        register_setting(DCB_SETTINGS_G, self::OPTION_COLOR_THEME, ['type' => 'string', 'sanitize_callback' => function($v){
            $v = is_string($v) ? trim($v) : 'default';
            $themes = dcb_get_color_themes();
            return array_key_exists($v, $themes) ? $v : 'default';
        }]);
        register_setting(DCB_SETTINGS_G, self::OPTION_ICON_COLOR, ['type' => 'string', 'sanitize_callback' => [self::class, 'sanitize_hex_or_empty']]);
        // Secrets: keep autoload off and do not overwrite when empty/masked
        register_setting(DCB_SETTINGS_G, self::OPTION_OPENAI_API_KEY, [
            'type' => 'string',
            'sanitize_callback' => function($v){ return Dual_Chatbot_Plugin::sanitize_secret($v, self::OPTION_OPENAI_API_KEY); }
        ]);
        register_setting(DCB_SETTINGS_G, self::OPTION_WHISPER_API_KEY, [
            'type' => 'string',
            'sanitize_callback' => function($v){ return Dual_Chatbot_Plugin::sanitize_secret($v, self::OPTION_WHISPER_API_KEY); }
        ]);
        // Dynamic profile URL settings
        register_setting(DCB_SETTINGS_G, self::OPTION_PROFILE_URL_OVERRIDE, ['type' => 'string', 'sanitize_callback' => 'esc_url_raw']);
        register_setting(DCB_SETTINGS_G, self::OPTION_ACCOUNT_PAGE_ID, ['type' => 'integer', 'sanitize_callback' => 'absint']);
        // Profile URL setting
        register_setting(DCB_SETTINGS_G, self::OPTION_PROFILE_URL, ['type' => 'string', 'sanitize_callback' => 'esc_url_raw']);

        // Validation constraints
        register_setting(DCB_SETTINGS_G, self::OPTION_MAX_MESSAGE_LENGTH, [
            'type' => 'integer',
            'sanitize_callback' => function($v){
                $v = absint($v);
                if ($v < 50) { $v = 50; }
                if ($v > 8000) { $v = 8000; }
                return $v;
            }
        ]);
        
        // FAQ-Bot specific limits
        register_setting(DCB_SETTINGS_G, self::OPTION_FAQ_MAX_MESSAGE_LENGTH, [
            'type' => 'integer',
            'sanitize_callback' => function($v){
                $v = absint($v);
                if ($v < 50) { $v = 50; }
                if ($v > 4000) { $v = 4000; }
                return $v;
            }
        ]);
        register_setting(DCB_SETTINGS_G, self::OPTION_FAQ_MAX_RESPONSE_LENGTH, [
            'type' => 'integer',
            'sanitize_callback' => function($v){
                $v = absint($v);
                if ($v < 100) { $v = 100; }
                if ($v > 4000) { $v = 4000; }
                return $v;
            }
        ]);
        
        // Advisor-Bot specific limits
        register_setting(DCB_SETTINGS_G, self::OPTION_ADVISOR_MAX_MESSAGE_LENGTH, [
            'type' => 'integer',
            'sanitize_callback' => function($v){
                $v = absint($v);
                if ($v < 50) { $v = 50; }
                if ($v > 4000) { $v = 4000; }
                return $v;
            }
        ]);
        register_setting(DCB_SETTINGS_G, self::OPTION_ADVISOR_MAX_RESPONSE_LENGTH, [
            'type' => 'integer',
            'sanitize_callback' => function($v){
                $v = absint($v);
                if ($v < 100) { $v = 100; }
                if ($v > 4000) { $v = 4000; }
                return $v;
            }
        ]);

        // Header titles & color
        register_setting(DCB_SETTINGS_G, self::OPTION_FAQ_HEADER_TITLE, ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field']);
        register_setting(DCB_SETTINGS_G, self::OPTION_ADVISOR_HEADER_TITLE, ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field']);
        register_setting(DCB_SETTINGS_G, self::OPTION_HEADER_TEXT_COLOR, ['type' => 'string', 'sanitize_callback' => [self::class, 'sanitize_hex_or_empty']]);
        // Removed legacy granular color settings
        // (Send/Mic icon recolor moved out to CSS defaults; not configurable)

        // Appearance customization settings
        register_setting(DCB_SETTINGS_G, self::OPTION_BUBBLE_SHAPE, ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field']);
        register_setting(DCB_SETTINGS_G, self::OPTION_BUBBLE_SIZE, ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field']);
        register_setting(DCB_SETTINGS_G, self::OPTION_BUBBLE_POSITION, ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field']);
        // Bubble color removed to simplify design; use primary color / theme
        register_setting(DCB_SETTINGS_G, self::OPTION_POPUP_WIDTH, ['type' => 'integer', 'sanitize_callback' => 'absint']);
        register_setting(DCB_SETTINGS_G, self::OPTION_POPUP_HEIGHT, ['type' => 'integer', 'sanitize_callback' => 'absint']);
        register_setting(DCB_SETTINGS_G, self::OPTION_POPUP_GREETING, ['type' => 'string', 'sanitize_callback' => 'wp_kses_post']);
        // New greeting settings (separate for FAQ and Members/Advisor)
        register_setting(DCB_SETTINGS_G, self::OPTION_GREETING_FAQ, ['type' => 'string', 'sanitize_callback' => 'wp_kses_post']);
        register_setting(DCB_SETTINGS_G, self::OPTION_GREETING_MEMBERS, ['type' => 'string', 'sanitize_callback' => 'wp_kses_post']);

        // Additional appearance & behaviour settings
        register_setting(DCB_SETTINGS_G, self::OPTION_BUBBLE_ICON_URL, ['type' => 'string', 'sanitize_callback' => 'esc_url_raw']);
        register_setting(DCB_SETTINGS_G, self::OPTION_INPUT_PLACEHOLDER, ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field']);

        // Behaviour settings
        // removed: auto-open delay option registration
        // removed: pre-chat form option registrations

        // Tools settings.
        register_setting(DCB_SETTINGS_G, self::OPTION_SIMULATE_MEMBERSHIP, ['type' => 'string', 'sanitize_callback' => [self::class, 'sanitize_bool_str']]);
        register_setting(DCB_SETTINGS_G, self::OPTION_DEBUG_LOG, ['type' => 'string', 'sanitize_callback' => [self::class, 'sanitize_bool_str']]);

        // Legal Links settings (Privacy URL configuration)
        register_setting(DCB_SETTINGS_G, self::OPTION_PRIVACY_SOURCE_TYPE, [
            'type' => 'string',
            'sanitize_callback' => function($v) {
                return in_array($v, ['wordpress', 'external'], true) ? $v : 'external';
            },
            'default' => 'external'
        ]);
        register_setting(DCB_SETTINGS_G, self::OPTION_PRIVACY_PAGE_ID, [
            'type' => 'integer',
            'sanitize_callback' => 'absint',
            'default' => 0
        ]);
        register_setting(DCB_SETTINGS_G, self::OPTION_PRIVACY_URL, [
            'type' => 'string',
            'sanitize_callback' => 'esc_url_raw',
            'default' => ''
        ]);

        // Disclaimer setting
        register_setting(DCB_SETTINGS_G, self::OPTION_SHOW_DISCLAIMER, [
            'type' => 'string',
            'sanitize_callback' => function($value) {
                $bool_value = self::sanitize_bool_str($value);
                
                // If trying to enable disclaimer, check if privacy URL is configured
                if ($bool_value === '1') {
                    $privacy_url = self::get_privacy_url();
                    if (empty($privacy_url)) {
                        add_settings_error(
                            self::OPTION_SHOW_DISCLAIMER,
                            'missing_privacy_url',
                            __('Um den Datenschutz-Hinweis zu aktivieren, muss zuerst eine Datenschutzerklärung-URL im Tab "Rechtliche Pflichtangaben" konfiguriert werden.', 'dual-chatbot'),
                            'error'
                        );
                        // Keep current value (don't enable)
                        return get_option(self::OPTION_SHOW_DISCLAIMER, '0');
                    }
                }
                
                return $bool_value;
            }
        ]);
        register_setting(DCB_SETTINGS_G, self::OPTION_DISCLAIMER_NOTICE, ['type' => 'string', 'sanitize_callback' => 'wp_kses_post']);

        register_setting(DCB_SETTINGS_G, self::OPTION_ANALYTICS_OPTOUT, ['type' => 'string', 'sanitize_callback' => [self::class, 'sanitize_bool_str']]);

        // Popup customisation color settings removed; rely on theme/CSS

        // Minimized label setting
        register_setting(DCB_SETTINGS_G, self::OPTION_MINIMIZED_LABEL, ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field']);

        // ChatGPT model settings
        register_setting(DCB_SETTINGS_G, self::OPTION_FAQ_MODEL, ['type' => 'string', 'sanitize_callback' => function($v){
            return Dual_Chatbot_Plugin::sanitize_enum($v, ['gpt-3.5-turbo','gpt-4','gpt-4o'], 'gpt-3.5-turbo');
        }]);
        register_setting(DCB_SETTINGS_G, self::OPTION_ADVISOR_MODEL, ['type' => 'string', 'sanitize_callback' => function($v){
            return Dual_Chatbot_Plugin::sanitize_enum($v, ['gpt-3.5-turbo','gpt-4','gpt-4o'], 'gpt-4o');
        }]);
        
        // Custom Instructions - separate for FAQ and Advisor
        register_setting(DCB_SETTINGS_G, self::OPTION_FAQ_CUSTOM_INSTRUCTIONS, [
            'type' => 'string',
            'sanitize_callback' => 'wp_kses_post',
            'show_in_rest' => [
                'schema' => [
                    'type' => 'string',
                    'description' => 'Custom instructions for FAQ bot behavior',
                    'default' => ''
                ]
            ],
            'default' => ''
        ]);
        
        register_setting(DCB_SETTINGS_G, self::OPTION_ADVISOR_CUSTOM_INSTRUCTIONS, [
            'type' => 'string',
            'sanitize_callback' => 'wp_kses_post',
            'show_in_rest' => [
                'schema' => [
                    'type' => 'string',
                    'description' => 'Custom instructions for Advisor bot behavior',
                    'default' => ''
                ]
            ],
            'default' => ''
        ]);
        
        // Legacy option (deprecated, kept for backwards compatibility)
        register_setting(DCB_SETTINGS_G, self::OPTION_CUSTOM_INSTRUCTIONS, [
            'type' => 'string',
            'sanitize_callback' => 'wp_kses_post',
            'show_in_rest' => [
                'schema' => [
                    'type' => 'string',
                    'description' => 'Legacy custom instructions',
                    'default' => ''
                ]
            ],
            'default' => ''
        ]);

        // Sections for each tab.  We will render only the relevant sections based on the current tab.
        add_settings_section('dual_chatbot_general', __('Allgemeine Einstellungen', 'dual-chatbot'), function() {
            echo '<p>' . esc_html__('Aktiviere oder deaktiviere die verschiedenen Chatbot-Modi und passe die Farben an.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-general');

        add_settings_field(self::OPTION_ENABLED, __('Plugin aktivieren', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_ENABLED, '0');
            // Hidden field to ensure a value is always sent
            echo '<input type="hidden" name="' . esc_attr(self::OPTION_ENABLED) . '" value="0" />';
            echo '<input type="checkbox" name="' . esc_attr(self::OPTION_ENABLED) . '" value="1" ' . checked($value, '1', false) . ' />';
        }, 'dual-chatbot-settings-general', 'dual_chatbot_general');

        add_settings_field(self::OPTION_FAQ_ENABLED, __('FAQ-Bot aktivieren', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_FAQ_ENABLED, '0');
            echo '<input type="hidden" name="' . esc_attr(self::OPTION_FAQ_ENABLED) . '" value="0" />';
            echo '<input type="checkbox" name="' . esc_attr(self::OPTION_FAQ_ENABLED) . '" value="1" ' . checked($value, '1', false) . ' />';
        }, 'dual-chatbot-settings-general', 'dual_chatbot_general');

        add_settings_field(self::OPTION_ADVISOR_ENABLED, __('Berater-Bot aktivieren', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_ADVISOR_ENABLED, '0');
            echo '<input type="hidden" name="' . esc_attr(self::OPTION_ADVISOR_ENABLED) . '" value="0" />';
            echo '<input type="checkbox" name="' . esc_attr(self::OPTION_ADVISOR_ENABLED) . '" value="1" ' . checked($value, '1', false) . ' />';
        }, 'dual-chatbot-settings-general', 'dual_chatbot_general');

        // Profile URL (override) field
        add_settings_field(self::OPTION_PROFILE_URL_OVERRIDE, __('Profil-URL (optional)', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_PROFILE_URL_OVERRIDE, self::DEFAULTS[self::OPTION_PROFILE_URL_OVERRIDE]);
            echo '<input type="url" class="regular-text" name="' . esc_attr(self::OPTION_PROFILE_URL_OVERRIDE) . '" value="' . esc_attr($value) . '" placeholder="https://example.com/account" />';
            echo '<p class="description">' . esc_html__('Nur für Sonderf�lle � Standard ist die automatische Ermittlung über UM/BuddyPress/Account-Seite.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-general', 'dual_chatbot_general');

        // Account page selection (optional)
        add_settings_field(self::OPTION_ACCOUNT_PAGE_ID, __('Account-Seite (optional)', 'dual-chatbot'), function() {
            $value = (int) get_option(self::OPTION_ACCOUNT_PAGE_ID, self::DEFAULTS[self::OPTION_ACCOUNT_PAGE_ID]);
            wp_dropdown_pages([
                'name'              => self::OPTION_ACCOUNT_PAGE_ID,
                'echo'              => 1,
                'show_option_none'  => __('-- Keine --', 'dual-chatbot'),
                'option_none_value' => '0',
                'selected'          => $value,
            ]);
            echo '<p class="description">' . esc_html__('Falls gesetzt, wird das Permalink dieser Seite als Profilziel genutzt (sprachspezifisch).', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-general', 'dual_chatbot_general');

        // Max message length
        add_settings_field(self::OPTION_MAX_MESSAGE_LENGTH, __('Maximale Eingabel�nge', 'dual-chatbot'), function() {
            $value = (int) get_option(self::OPTION_MAX_MESSAGE_LENGTH, self::DEFAULTS[self::OPTION_MAX_MESSAGE_LENGTH] ?? 2000);
            $value = $value > 0 ? $value : 2000;
            echo '<input type="number" class="small-text" name="' . esc_attr(self::OPTION_MAX_MESSAGE_LENGTH) . '" value="' . esc_attr($value) . '" min="50" max="8000" step="50" />';
            echo '<p class="description">' . esc_html__('Maximale Zeichenanzahl je Nutzer-Nachricht (50�8000).', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-general', 'dual_chatbot_general');

        // Max response length (Bot output)
        add_settings_field(self::OPTION_MAX_RESPONSE_LENGTH, __('Maximale Antwortl�nge (Bot)', 'dual-chatbot'), function() {
            $value = (int) get_option(self::OPTION_MAX_RESPONSE_LENGTH, self::DEFAULTS[self::OPTION_MAX_RESPONSE_LENGTH] ?? 800);
            $value = $value > 0 ? $value : 800;
            $field_id = 'dcb_max_response_length';
            
            // Calculate progress percentage for gradient
            $progress_percent = (($value - 100) / (4000 - 100)) * 100;
            
            echo '<div class="dcb-range-slider-container">';
            echo '<input type="range" '
                . 'id="' . esc_attr($field_id) . '_slider" '
                . 'class="dcb-range-slider" '
                . 'min="100" '
                . 'max="4000" '
                . 'step="50" '
                . 'value="' . esc_attr($value) . '" '
                . 'style="--slider-progress: ' . esc_attr($progress_percent) . '%" '
                . 'aria-label="' . esc_attr__('Maximale Antwortl�nge in Tokens', 'dual-chatbot') . '" '
                . '/>';
            echo '<input type="number" '
                . 'id="' . esc_attr($field_id) . '_value" '
                . 'class="dcb-range-input" '
                . 'name="' . esc_attr(self::OPTION_MAX_RESPONSE_LENGTH) . '" '
                . 'value="' . esc_attr($value) . '" '
                . 'min="100" '
                . 'max="4000" '
                . 'step="50" '
                . 'aria-label="' . esc_attr__('Tokenwert eingeben', 'dual-chatbot') . '" '
                . '/>';
            echo '<span id="' . esc_attr($field_id) . '_label" class="dcb-range-label">' 
                . esc_html($value) . ' ' . __('Tokens', 'dual-chatbot') 
                . '</span>';
            echo '</div>';
            echo '<p class="description">' 
                . esc_html__('Maximale L�nge der Bot-Antworten in Tokens (� 0.75 W�rter pro Token). 100-4000 Tokens empfohlen.', 'dual-chatbot') 
                . '</p>';
            echo '<script>
            (function() {
                var slider = document.getElementById("' . esc_js($field_id) . '_slider");
                var input = document.getElementById("' . esc_js($field_id) . '_value");
                var label = document.getElementById("' . esc_js($field_id) . '_label");
                
                function updateProgress(value) {
                    var progress = ((value - 100) / (4000 - 100)) * 100;
                    slider.style.setProperty("--slider-progress", progress + "%");
                }
                
                if (slider && input && label) {
                    slider.addEventListener("input", function() {
                        input.value = slider.value;
                        label.textContent = slider.value + " ' . esc_js(__('Tokens', 'dual-chatbot')) . '";
                        label.classList.add("updating");
                        updateProgress(slider.value);
                        setTimeout(function() { label.classList.remove("updating"); }, 300);
                    });
                    
                    input.addEventListener("input", function() {
                        var val = parseInt(input.value) || 800;
                        if (val < 100) val = 100;
                        if (val > 4000) val = 4000;
                        input.value = val;
                        slider.value = val;
                        label.textContent = val + " ' . esc_js(__('Tokens', 'dual-chatbot')) . '";
                        label.classList.add("updating");
                        updateProgress(val);
                        setTimeout(function() { label.classList.remove("updating"); }, 300);
                    });
                }
            })();
            </script>';
        }, 'dual-chatbot-settings-general', 'dual_chatbot_general');

        // Begrüßung section inside Allgemein tab
        add_settings_section('dual_chatbot_greeting', __('Begrüßung', 'dual-chatbot'), function() {
            echo '<p>' . esc_html__('Konfiguriere die anf�nglichen Begrüßungstexte für FAQ- und Mitglieder-Bot. Die Texte werden beim �ffnen des Chats angezeigt.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-general');

        add_settings_field(self::OPTION_GREETING_FAQ, __('Begrüßung (FAQ-Bot)', 'dual-chatbot'), function() {
            $default = __('Hallo! Ich bin der FAQ�Bot. Wobei kann ich helfen?', 'dual-chatbot');
            $value = get_option(self::OPTION_GREETING_FAQ, $default);
            echo '<div class="wp-editor-container">';
            echo '<textarea class="large-text" rows="4" name="' . esc_attr(self::OPTION_GREETING_FAQ) . '">' . esc_textarea($value) . '</textarea>';
            echo '</div>';
            echo '<p class="description">' . esc_html__('Mehrzeiliger Text, der beim �ffnen des FAQ-Chats erscheint.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-general', 'dual_chatbot_greeting');

        add_settings_field(self::OPTION_GREETING_MEMBERS, __('Begrüßung (Mitglieder-Bot)', 'dual-chatbot'), function() {
            $default = __('Willkommen! Ich bin der Mitglieder�Bot. Wie darf ich unterstützen?', 'dual-chatbot');
            $value = get_option(self::OPTION_GREETING_MEMBERS, $default);
            echo '<div class="wp-editor-container">';
            echo '<textarea class="large-text" rows="4" name="' . esc_attr(self::OPTION_GREETING_MEMBERS) . '">' . esc_textarea($value) . '</textarea>';
            echo '</div>';
            echo '<p class="description">' . esc_html__('Mehrzeiliger Text, der beim �ffnen des Mitglieder-Chats erscheint.', 'dual-chatbot') . '</p>';
            // Live preview (server-rendered, no inline JS)
            $faq_greeting = get_option(self::OPTION_GREETING_FAQ, __('Hallo! Ich bin der FAQ�Bot. Wobei kann ich helfen?', 'dual-chatbot'));
            $mem_greeting = get_option(self::OPTION_GREETING_MEMBERS, __('Willkommen! Ich bin der Mitglieder�Bot. Wie darf ich unterstützen?', 'dual-chatbot'));
            echo '<div class="dual-chatbot-admin-preview" style="margin-top:12px; padding:12px; background:#fff; border:1px solid #e5e7eb; border-radius:8px;">';
            echo '<div style="font-weight:600; margin-bottom:8px;">' . esc_html__('Live-Vorschau', 'dual-chatbot') . '</div>';
            echo '<div class="dual-chatbot-main-chat" style="max-height:220px; overflow:auto; background:#fafafa; padding:14px; border-radius:8px;">';
            echo '  <div class="dual-chatbot-message dual-chatbot-bot"><div class="dual-chatbot-message-content">' . wp_kses_post($faq_greeting) . '</div></div>';
            echo '  <div class="dual-chatbot-message dual-chatbot-bot"><div class="dual-chatbot-message-content">' . wp_kses_post($mem_greeting) . '</div></div>';
            echo '</div>';
            echo '</div>';
        }, 'dual-chatbot-settings-general', 'dual_chatbot_greeting');

        

        // Auto-open delay (removed)
        // Design section (new consolidated design tab)
        add_settings_section('dual_chatbot_design', __('Design', 'dual-chatbot'), function() {
            echo '<p>' . esc_html__('Thema, Prim�rfarbe und (optional) Icon-Farbe. Alle weiteren Farben werden automatisch abgeleitet.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-design');
        add_settings_field(self::OPTION_THEME, __('Thema', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_THEME, self::DEFAULTS[self::OPTION_THEME]);
            echo '<select name="' . esc_attr(self::OPTION_THEME) . '">';
            foreach ([
                'light' => __('Hell', 'dual-chatbot'),
                'dark' => __('Dunkel', 'dual-chatbot'),
            ] as $k => $label) {
                echo '<option value="' . esc_attr($k) . '"' . selected($value, $k, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</select>';
        }, 'dual-chatbot-settings-design', 'dual_chatbot_design');
        
        // Color Theme Selector with Live Preview
        
        // Color Theme field removed - now handled by React admin interface
        
        add_settings_field(self::OPTION_PRIMARY_COLOR, __('Prim�rfarbe', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_PRIMARY_COLOR, self::DEFAULTS[self::OPTION_PRIMARY_COLOR]);
            echo '<input type="text" class="regular-text" '
                . 'name="' . esc_attr(self::OPTION_PRIMARY_COLOR) . '" '
                . 'value="' . esc_attr($value) . '" '
                . 'placeholder="#10a37f" data-default-color="#10a37f" />';
        }, 'dual-chatbot-settings-design', 'dual_chatbot_design');
        add_settings_field(self::OPTION_ICON_COLOR, __('Icon-Farbe (optional)', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_ICON_COLOR, self::DEFAULTS[self::OPTION_ICON_COLOR]);
            echo '<input type="text" class="regular-text" name="' . esc_attr(self::OPTION_ICON_COLOR) . '" value="' . esc_attr($value) . '" placeholder="' . esc_attr__('leer = erben', 'dual-chatbot') . '" />';
            echo '<p class="description">' . esc_html__('Leer lassen, um von der Textfarbe zu erben.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-design', 'dual_chatbot_design');
        add_settings_field(self::OPTION_FAQ_HEADER_TITLE, __('FAQ Header-Titel', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_FAQ_HEADER_TITLE, self::DEFAULTS[self::OPTION_FAQ_HEADER_TITLE]);
            echo '<input type="text" class="regular-text" name="' . esc_attr(self::OPTION_FAQ_HEADER_TITLE) . '" value="' . esc_attr($value) . '" />';
        }, 'dual-chatbot-settings-design', 'dual_chatbot_design');
        add_settings_field(self::OPTION_ADVISOR_HEADER_TITLE, __('Berater Header-Titel', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_ADVISOR_HEADER_TITLE, self::DEFAULTS[self::OPTION_ADVISOR_HEADER_TITLE]);
            echo '<input type="text" class="regular-text" name="' . esc_attr(self::OPTION_ADVISOR_HEADER_TITLE) . '" value="' . esc_attr($value) . '" />';
        }, 'dual-chatbot-settings-design', 'dual_chatbot_design');
        add_settings_field(self::OPTION_HEADER_TEXT_COLOR, __('Header-Textfarbe', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_HEADER_TEXT_COLOR, '');
            echo '<input type="text" class="regular-text" name="' . esc_attr(self::OPTION_HEADER_TEXT_COLOR) . '" value="' . esc_attr($value) . '" placeholder="#ffffff" data-default-color="" />';
            echo '<p class="description">' . esc_html__('Leer lassen = automatische Kontrastfarbe zur Prim�rfarbe.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-design', 'dual_chatbot_design');
        add_settings_field('dual_chatbot_reset_colors', __('Farben auf Standard', 'dual-chatbot'), [$this, 'render_reset_colors_button'], 'dual-chatbot-settings-design', 'dual_chatbot_design');

        // API section.
        add_settings_section('dual_chatbot_api', __('API Schl�ssel', 'dual-chatbot'), function() {
            echo '<p>' . esc_html__('Hinterlege hier die ben�tigten API-Schl�ssel. Diese werden ausschlie�lich serverseitig verwendet.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-api');
        add_settings_field(self::OPTION_OPENAI_API_KEY, __('OpenAI API-Key', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_OPENAI_API_KEY, '');
            echo '<input type="password" class="regular-text" name="' . esc_attr(self::OPTION_OPENAI_API_KEY) . '" value="' . esc_attr($value) . '" autocomplete="off" />';
        }, 'dual-chatbot-settings-api', 'dual_chatbot_api');
        add_settings_field(self::OPTION_WHISPER_API_KEY, __('Whisper API-Key', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_WHISPER_API_KEY, '');
            echo '<input type="password" class="regular-text" name="' . esc_attr(self::OPTION_WHISPER_API_KEY) . '" value="' . esc_attr($value) . '" autocomplete="off" />';
        }, 'dual-chatbot-settings-api', 'dual_chatbot_api');

        // ChatGPT model selection for FAQ and advisor modes
        add_settings_field(self::OPTION_FAQ_MODEL, __('FAQ ChatGPT Modell', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_FAQ_MODEL, 'gpt-3.5-turbo');
            $models = [
                'gpt-3.5-turbo' => 'gpt-3.5-turbo',
                'gpt-4'        => 'gpt-4',
                'gpt-4o'       => 'gpt-4o',
            ];
            echo '<select name="' . esc_attr(self::OPTION_FAQ_MODEL) . '">';
            foreach ($models as $model_value => $label) {
                echo '<option value="' . esc_attr($model_value) . '"' . selected($value, $model_value, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</select>';
            echo '<p class="description">' . esc_html__('W�hle das ChatGPT-Modell für den FAQ-Bot.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-api', 'dual_chatbot_api');

        add_settings_field(self::OPTION_ADVISOR_MODEL, __('Berater ChatGPT Modell', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_ADVISOR_MODEL, 'gpt-4o');
            $models = [
                'gpt-3.5-turbo' => 'gpt-3.5-turbo',
                'gpt-4'        => 'gpt-4',
                'gpt-4o'       => 'gpt-4o',
            ];
            echo '<select name="' . esc_attr(self::OPTION_ADVISOR_MODEL) . '">';
            foreach ($models as $model_value => $label) {
                echo '<option value="' . esc_attr($model_value) . '"' . selected($value, $model_value, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</select>';
            echo '<p class="description">' . esc_html__('W�hle das ChatGPT-Modell für den Berater-Bot.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-api', 'dual_chatbot_api');

        // Knowledge base section.
        add_settings_section('dual_chatbot_knowledge', __('Wissensdatenbank', 'dual-chatbot'), function() {
            echo '<p>' . esc_html__('Lade Text- oder PDF-Dateien hoch, die der FAQ-Bot als Wissensquelle nutzen soll. Nachdem Dateien hochgeladen wurden, kannst Du sie indizieren.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-knowledge');
        add_settings_field('dual_chatbot_file_upload', __('FAQ-Dokumente', 'dual-chatbot'), [$this, 'render_file_upload_field'], 'dual-chatbot-settings-knowledge', 'dual_chatbot_knowledge');
        add_settings_field('dual_chatbot_index_button', __('Wissen neu indizieren', 'dual-chatbot'), [$this, 'render_index_button'], 'dual-chatbot-settings-knowledge', 'dual_chatbot_knowledge');
        add_settings_field('dual_chatbot_cleanup_button', __('Gesprächsverläufe löschen', 'dual-chatbot'), [$this, 'render_cleanup_button'], 'dual-chatbot-settings-knowledge', 'dual_chatbot_knowledge');

        // Tools section.
        add_settings_section('dual_chatbot_tools', __('Werkzeuge', 'dual-chatbot'), function() {
            echo '<p>' . esc_html__('N�tzliche Werkzeuge für Tests, Logging und Wartung.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-tools');
        add_settings_field(self::OPTION_SIMULATE_MEMBERSHIP, __('Mitglieder-Verifizierung simulieren', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_SIMULATE_MEMBERSHIP, '0');
            // Hidden input ensures a value is always submitted when unchecked
            echo '<input type="hidden" name="' . esc_attr(self::OPTION_SIMULATE_MEMBERSHIP) . '" value="0" />';
            echo '<input type="checkbox" name="' . esc_attr(self::OPTION_SIMULATE_MEMBERSHIP) . '" value="1" ' . checked($value, '1', false) . ' /> ';
            echo '<span class="description">' . esc_html__('Wenn aktiv, werden alle Benutzer als Mitglieder behandelt (Testmodus).', 'dual-chatbot') . '</span>';
        }, 'dual-chatbot-settings-tools', 'dual_chatbot_tools');
        add_settings_field(self::OPTION_DEBUG_LOG, __('Debug-Log aktivieren', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_DEBUG_LOG, '0');
            echo '<input type="hidden" name="' . esc_attr(self::OPTION_DEBUG_LOG) . '" value="0" />';
            echo '<input type="checkbox" name="' . esc_attr(self::OPTION_DEBUG_LOG) . '" value="1" ' . checked($value, '1', false) . ' /> ';
            echo '<span class="description">' . esc_html__('Protokolliere API-Aufrufe und Fehler in eine Log-Datei. Pfad: wp-content/uploads/chatbot-debug.log. Erfasst zus�tzlich Browser-Fehler (Client-Logs).', 'dual-chatbot') . '</span>';
        }, 'dual-chatbot-settings-tools', 'dual_chatbot_tools');
        add_settings_field('dual_chatbot_clear_cache', __('Cache leeren', 'dual-chatbot'), [$this, 'render_clear_cache_button'], 'dual-chatbot-settings-tools', 'dual_chatbot_tools');
        add_settings_field('dual_chatbot_reset_settings', __('Einstellungen zur�cksetzen', 'dual-chatbot'), [$this, 'render_reset_settings_button'], 'dual-chatbot-settings-tools', 'dual_chatbot_tools');

        // Behaviour section: controls when the popup opens and pre-chat form.
        add_settings_section('dual_chatbot_behavior', __('Verhalten & Trigger', 'dual-chatbot'), function() {
            echo '<p>' . esc_html__('Steuere, wann das Chatfenster automatisch ge�ffnet wird und ob ein Vorab-Formular angezeigt wird.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-behavior');
        // Auto-open delay field
        // removed: auto-open delay field (deprecated)
        // Pre-chat form fields removed (simplified developer tools)

        // Appearance section: controls the look and feel of the popup and icon.
        add_settings_section('dual_chatbot_appearance', __('Popup & Erscheinungsbild', 'dual-chatbot'), function() {
            echo '<p>' . esc_html__('Passe Aussehen und Verhalten des Popup-Buttons sowie des Chatfensters an.', 'dual-chatbot') . '</p>';
            echo '<p class="description">' . esc_html__('Hinweis: Leere Farbk�stchen nutzen automatisch die im Stylesheet definierten Standardfarben. �Auf Standard zur�cksetzen" l�scht alle Overrides.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-appearance');
        // Bubble shape select field
        add_settings_field(self::OPTION_BUBBLE_SHAPE, __('Form der Chat-Blase', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_BUBBLE_SHAPE, 'circle');
            echo '<select name="' . esc_attr(self::OPTION_BUBBLE_SHAPE) . '">';
            $options = ['circle' => __('Rund', 'dual-chatbot'), 'square' => __('Quadratisch', 'dual-chatbot')];
            foreach ($options as $val => $label) {
                echo '<option value="' . esc_attr($val) . '"' . selected($value, $val, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</select>';
        }, 'dual-chatbot-settings-appearance', 'dual_chatbot_appearance');
        // Bubble size select field
        add_settings_field(self::OPTION_BUBBLE_SIZE, __('Gr��e der Chat-Blase', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_BUBBLE_SIZE, 'medium');
            echo '<select name="' . esc_attr(self::OPTION_BUBBLE_SIZE) . '">';
            $options = ['small' => __('Klein', 'dual-chatbot'), 'medium' => __('Mittel', 'dual-chatbot'), 'large' => __('Gro�', 'dual-chatbot')];
            foreach ($options as $val => $label) {
                echo '<option value="' . esc_attr($val) . '"' . selected($value, $val, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</select>';
            echo '<p class="description">' . esc_html__('Bestimmt Breite und H�he des Chat-Icons.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-appearance', 'dual_chatbot_appearance');
        // Bubble position select field
        add_settings_field(self::OPTION_BUBBLE_POSITION, __('Position des Chat-Icons', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_BUBBLE_POSITION, 'right');
            echo '<select name="' . esc_attr(self::OPTION_BUBBLE_POSITION) . '">';
            $options = ['right' => __('Unten rechts', 'dual-chatbot'), 'left' => __('Unten links', 'dual-chatbot')];
            foreach ($options as $val => $label) {
                echo '<option value="' . esc_attr($val) . '"' . selected($value, $val, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</select>';
            echo '<p class="description">' . esc_html__('Bestimmt, ob das Icon rechts oder links unten angezeigt wird.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-appearance', 'dual_chatbot_appearance');
        // Bubble and icon colors removed; rely on theme and CSS defaults
        // Popup width field
        add_settings_field(self::OPTION_POPUP_WIDTH, __('Popup-Breite (px)', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_POPUP_WIDTH, 380);
            echo '<input type="number" class="small-text" name="' . esc_attr(self::OPTION_POPUP_WIDTH) . '" value="' . esc_attr($value) . '" min="200" max="800" />';
            echo '<p class="description">' . esc_html__('Breite des FAQ-Popups in Pixel.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-appearance', 'dual_chatbot_appearance');
        // Popup height field
        add_settings_field(self::OPTION_POPUP_HEIGHT, __('Popup-H�he (px)', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_POPUP_HEIGHT, 500);
            echo '<input type="number" class="small-text" name="' . esc_attr(self::OPTION_POPUP_HEIGHT) . '" value="' . esc_attr($value) . '" min="200" max="1000" />';
            echo '<p class="description">' . esc_html__('H�he des FAQ-Popups in Pixel.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-appearance', 'dual_chatbot_appearance');
        // Greeting message field
        add_settings_field(self::OPTION_POPUP_GREETING, __('Begrüßungsnachricht', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_POPUP_GREETING, self::DEFAULTS[self::OPTION_POPUP_GREETING] ?? '');
            echo '<textarea name="' . esc_attr(self::OPTION_POPUP_GREETING) . '" rows="3" cols="50" class="large-text">' . esc_textarea($value) . '</textarea>';
            echo '<p class="description">' . esc_html__('Text, der automatisch als Begrüßung angezeigt wird, wenn der FAQ-Chat ge�ffnet wird.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-appearance', 'dual_chatbot_appearance');

        // Custom bubble icon URL field
        add_settings_field(self::OPTION_BUBBLE_ICON_URL, __('Eigenes Icon (URL)', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_BUBBLE_ICON_URL, '');
            echo '<input type="text" class="regular-text" name="' . esc_attr(self::OPTION_BUBBLE_ICON_URL) . '" value="' . esc_attr($value) . '" placeholder="https://" />';
            echo '<p class="description">' . esc_html__('Optional: URL zu einem eigenen Icon. Wenn angegeben, ersetzt das Bild den Standard-Sprechblasen-Button.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-appearance', 'dual_chatbot_appearance');
        // Removed: button text color fields (simplified UI)
        // Input placeholder text
        add_settings_field(self::OPTION_INPUT_PLACEHOLDER, __('Eingabe-Platzhalter', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_INPUT_PLACEHOLDER, __('Nachricht�', 'dual-chatbot'));
            echo '<input type="text" class="regular-text" name="' . esc_attr(self::OPTION_INPUT_PLACEHOLDER) . '" value="' . esc_attr($value) . '" />';
            echo '<p class="description">' . esc_html__('Platzhaltertext im Eingabefeld des Chatfensters.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-appearance', 'dual_chatbot_appearance');

        // Removed: popup header colors (use theme/primary)

        // Removed: popup body/background/border controls (simplified UI)

        // Minimized chat label
        add_settings_field(self::OPTION_MINIMIZED_LABEL, __('Titel im minimierten Chat', 'dual-chatbot'), function() {
            $value = get_option(self::OPTION_MINIMIZED_LABEL, self::DEFAULTS[self::OPTION_MINIMIZED_LABEL] ?? __('Chat', 'dual-chatbot'));
            echo '<input type="text" class="regular-text" name="' . esc_attr(self::OPTION_MINIMIZED_LABEL) . '" value="' . esc_attr($value) . '" />';
            echo '<p class="description">' . esc_html__('Beschriftung des minimierten Chatfensters.', 'dual-chatbot') . '</p>';
        }, 'dual-chatbot-settings-appearance', 'dual_chatbot_appearance');

        // Reset colors to defaults (stylesheet tokens)
        add_settings_field('dual_chatbot_reset_colors', __('Farben auf Standard zur�cksetzen', 'dual-chatbot'), [$this, 'render_reset_colors_button'], 'dual-chatbot-settings-appearance', 'dual_chatbot_appearance');
    }

    /**
     * Render the dashboard page with React root element.
     */
    public function render_dashboard_page(): void {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        echo '<div class="wrap dual-chatbot-dashboard-wrap">';
        echo '<h1>' . esc_html__('Dual Chatbot Dashboard', 'dual-chatbot') . '</h1>';
        echo '<div id="dual-chatbot-admin-root"></div>';
        echo '</div>';
    }

    /**
     * Render the settings page HTML.
     */
    public function render_settings_page(): void {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        echo '<div class="wrap dual-chatbot-settings-wrap">';
        echo '<div id="dual-chatbot-admin-root"></div>';
        echo '</div>';
    }

    /**
     * Render the Knowledge Base Management page (deep-link to SPA).
     */
    public function render_knowledge_base_page(): void {
        if (!current_user_can('dcb_manage_faq')) {
            wp_die(esc_html__('Insufficient permissions.', 'dual-chatbot'));
        }
        
        echo '<div class="wrap dual-chatbot-settings-wrap">';
        echo '<h1>' . esc_html__('Wissensbasisverwaltung', 'dual-chatbot') . '</h1>';
        echo '<div id="dual-chatbot-admin-root" data-initial-tab="knowledge-base"></div>';
        echo '</div>';
    }

    /**
     * Render the RAG / Embeddings page (deep-link to SPA).
     */
    public function render_rag_page(): void {
        if (!current_user_can('dcb_manage_faq')) {
            wp_die(esc_html__('Insufficient permissions.', 'dual-chatbot'));
        }
        
        echo '<div class="wrap dual-chatbot-settings-wrap">';
        echo '<h1>' . esc_html__('RAG / Embeddings', 'dual-chatbot') . '</h1>';
        echo '<div id="dual-chatbot-admin-root" data-initial-tab="knowledge"></div>';
        echo '</div>';
    }

    /**
     * Render the Analytics tab UI with period filter and KPI cards.
     */
    private function render_analytics_tab(): void {
        if (!current_user_can('manage_options')) { return; }
        $range = isset($_GET['range']) ? sanitize_key($_GET['range']) : 'today';
        if (!in_array($range, ['today','7d','30d'], true)) { $range = 'today'; }
        echo '<div class="dual-chatbot-analytics">';
        echo '<h2 class="title">' . esc_html__('Analytics', 'dual-chatbot') . '</h2>';
        echo '<p>' . esc_html__('Datenschutzfreundliche Nutzungsmetriken. Inhalte werden nicht gespeichert.', 'dual-chatbot') . '</p>';

        // Opt-out checkbox
        $optout = get_option(self::OPTION_ANALYTICS_OPTOUT, '0') === '1';
        echo '<input type="hidden" name="' . esc_attr(self::OPTION_ANALYTICS_OPTOUT) . '" value="0" />';
        echo '<label style="display:block;margin:12px 0;">';
        echo '<input type="checkbox" name="' . esc_attr(self::OPTION_ANALYTICS_OPTOUT) . '" value="1" ' . checked($optout, true, false) . ' /> ';
        echo esc_html__('Tracking deaktivieren (Opt-out)', 'dual-chatbot');
        echo '</label>';
        echo '<p class="description">' . esc_html__('Wenn aktiviert, sendet der Client keine Analytics-Events.', 'dual-chatbot') . '</p>';

        // Filter select
        $base = admin_url('admin.php?page=' . DCB_MENU_SLUG . '&tab=analytics');
        echo '<div style="margin:16px 0;">';
        echo '<label for="dual-analytics-range" style="margin-right:8px;">' . esc_html__('Zeitraum', 'dual-chatbot') . ':</label>';
        echo '<select id="dual-analytics-range" onchange="location.href=\'' . esc_url($base) . '&range=\'+this.value;">';
        $opts = [ 'today' => __('Heute', 'dual-chatbot'), '7d' => __('7 Tage', 'dual-chatbot'), '30d' => __('30 Tage', 'dual-chatbot') ];
        foreach ($opts as $k => $lbl) {
            echo '<option value="' . esc_attr($k) . '" ' . selected($range, $k, false) . '>' . esc_html($lbl) . '</option>';
        }
        echo '</select>';
        echo '</div>';

        $metrics = $this->compute_analytics_metrics($range);

        // KPI cards
        $card_css = 'display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;';
        echo '<div class="dual-analytics-cards" style="' . esc_attr($card_css) . '">';
        $cards = [
            [ __('Sessions pro User (�)', 'dual-chatbot'), isset($metrics['sessions_per_user_avg']) ? number_format_i18n($metrics['sessions_per_user_avg'], 2) : '0.00', __('Summe Sessions / Distinct Nutzer', 'dual-chatbot') ],
            [ __('Nachrichten pro Session (�)', 'dual-chatbot'), isset($metrics['messages_per_session_avg']) ? number_format_i18n($metrics['messages_per_session_avg'], 2) : '0.00', __('User+Bot Nachrichten / Session', 'dual-chatbot') ],
            [ __('Durchschnittliche Antwortzeit', 'dual-chatbot'), isset($metrics['avg_latency_ms']) ? number_format_i18n(round($metrics['avg_latency_ms'] / 1000, 2), 2) . ' s' : __('n/v', 'dual-chatbot'), __('Zeit bis zur ersten Bot-Antwort', 'dual-chatbot') ],
            [ __('KB-Anteil (Hit-Rate)', 'dual-chatbot'), isset($metrics['kb_hit_rate']) ? number_format_i18n(round($metrics['kb_hit_rate'] * 100, 1), 1) . '%' : '0%', __('Anteil Bot-Antworten mit Knowledge-Base', 'dual-chatbot') ],
        ];
        foreach ($cards as $c) {
            echo '<div class="card" style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:14px;">';
            echo '<div style="font-size:13px;color:#555;margin-bottom:6px;">' . esc_html($c[0]) . '</div>';
            echo '<div style="font-size:24px;font-weight:600;">' . esc_html($c[1]) . '</div>';
            echo '<div style="font-size:12px;color:#777;margin-top:4px;">' . esc_html($c[2]) . '</div>';
            echo '</div>';
        }
        echo '</div>';
        echo '</div>';
    }

    /**
     * Compute analytics metrics for a given period.
     * @param string $range 'today'|'7d'|'30d'
     * @return array<string,mixed>
     */
    private function compute_analytics_metrics(string $range): array {
        global $wpdb;
        $table = $wpdb->prefix . 'dual_chatbot_analytics';
        $now = current_time('mysql');
        // Determine start datetime
        if ($range === '7d') {
            $start = gmdate('Y-m-d H:i:s', time() - 7*DAY_IN_SECONDS + ( get_option('gmt_offset') * HOUR_IN_SECONDS ));
        } elseif ($range === '30d') {
            $start = gmdate('Y-m-d H:i:s', time() - 30*DAY_IN_SECONDS + ( get_option('gmt_offset') * HOUR_IN_SECONDS ));
        } else {
            // today from midnight local time
            $ts = current_time('timestamp');
            $start = date('Y-m-d 00:00:00', $ts);
        }

        // Always use prepare() for dynamic values (defense-in-depth)
        // Sessions per user average: (#distinct sessions) / (#distinct users)
        $distinct_sessions = (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(DISTINCT session_id) FROM $table WHERE ts BETWEEN %s AND %s", $start, $now)
        );
        $distinct_users = (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(DISTINCT COALESCE(NULLIF(user_id,0), CONCAT('c:', client_id))) FROM $table WHERE ts BETWEEN %s AND %s", $start, $now)
        );
        $sessions_per_user_avg = ($distinct_users > 0) ? ($distinct_sessions / $distinct_users) : 0.0;

        // Messages per session average: count of message_* divided by distinct sessions with any messages
        $msg_counts = (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM $table WHERE ts BETWEEN %s AND %s AND type IN ('message_user','message_bot')", $start, $now)
        );
        $msg_sessions = (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(DISTINCT session_id) FROM $table WHERE ts BETWEEN %s AND %s AND type IN ('message_user','message_bot')", $start, $now)
        );
        $messages_per_session_avg = ($msg_sessions > 0) ? ($msg_counts / $msg_sessions) : 0.0;

        // Average latency from bot messages with latency
        $avg_latency_ms = (float) $wpdb->get_var(
            $wpdb->prepare("SELECT AVG(latency_ms) FROM $table WHERE ts BETWEEN %s AND %s AND type='message_bot' AND latency_ms IS NOT NULL", $start, $now)
        );

        // KB hit rate: percentage of bot messages with kb_hit=1
        $bot_total = (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM $table WHERE ts BETWEEN %s AND %s AND type='message_bot'", $start, $now)
        );
        $bot_kb = (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM $table WHERE ts BETWEEN %s AND %s AND type='message_bot' AND kb_hit=1", $start, $now)
        );
        $kb_hit_rate = ($bot_total > 0) ? ($bot_kb / $bot_total) : 0.0;

        return [
            'sessions_per_user_avg'   => (float) $sessions_per_user_avg,
            'messages_per_session_avg'=> (float) $messages_per_session_avg,
            'avg_latency_ms'          => (float) $avg_latency_ms,
            'kb_hit_rate'             => (float) $kb_hit_rate,
        ];
    }

    /**
     * Render the "Reset Colors" button (appearance tab).
     */
    public function render_reset_colors_button(): void {
        echo '<button type="button" class="button" id="dual-chatbot-reset-colors-button">' . esc_html__('Auf Standard zur�cksetzen', 'dual-chatbot') . '</button>';
        echo '<p class="description">' . esc_html__('Setzt alle Farboptionen zur�ck, sodass die im Stylesheet definierten Standardwerte wieder greifen.', 'dual-chatbot') . '</p>';
    }

    /**
     * Add a theme class to the body to force light/dark or auto behavior via CSS.
     */
    public function add_theme_body_class(array $classes): array {
        $theme = get_option(self::OPTION_THEME, self::DEFAULTS[self::OPTION_THEME] ?? 'light');
        $classes[] = 'dual-chatbot-theme-' . (in_array($theme, ['light','dark'], true) ? $theme : 'light');
        return $classes;
    }

    /**
     * One-time migration to new design options. If the new keys are unset, seed them.
     */
    public function maybe_migrate_design_options(): void {
        $has_theme   = get_option(self::OPTION_THEME, null);
        $has_primary = get_option(self::OPTION_PRIMARY_COLOR, null);
        $has_icon    = get_option(self::OPTION_ICON_COLOR, null);
        if ($has_theme !== null && $has_primary !== null && $has_icon !== null) {
            return; // Already migrated/initialized
        }
        $primary = is_string($has_primary) && $has_primary !== '' ? $has_primary : (self::DEFAULTS[self::OPTION_PRIMARY_COLOR] ?? '#10a37f');
        update_option(self::OPTION_THEME, self::DEFAULTS[self::OPTION_THEME] ?? 'light');
        update_option(self::OPTION_PRIMARY_COLOR, $primary);
        update_option(self::OPTION_ICON_COLOR, self::DEFAULTS[self::OPTION_ICON_COLOR] ?? '');
    }

    /**
     * Render the file upload field for knowledge documents.  Supports multiple
     * files and stores them in the WordPress uploads directory.  Files are not
     * automatically processed until the admin clicks "Wissen neu indizieren".
     */
    public function render_file_upload_field(): void {
        // Nonce to protect file upload handling
        wp_nonce_field('dual_chatbot_indexer', '_dcb_idx_nonce');
        echo '<input type="file" name="dual_chatbot_documents[]" multiple="multiple" accept=".txt,.pdf,.md,.docx,.csv" />';
        // Show existing uploaded files list (if any).
        $uploads = get_option('dual_chatbot_uploaded_files', []);
        if (!empty($uploads)) {
            echo '<ul class="dual-chatbot-upload-list">';
            foreach ($uploads as $index => $file) {
                $basename = basename($file);
                echo '<li data-index="' . esc_attr($index) . '">' . esc_html($basename) . ' <a href="#" class="dual-chatbot-delete-file" data-index="' . esc_attr($index) . '">' . esc_html__('Entfernen', 'dual-chatbot') . '</a></li>';
            }
            echo '</ul>';
            ?>
            <script type="text/javascript">
            (function($){
                $(function(){
                    $('.dual-chatbot-upload-list').on('click', '.dual-chatbot-delete-file', function(e){
                        e.preventDefault();
                        var index = $(this).data('index');
                        if (confirm('<?php echo esc_js(__('Datei wirklich löschen?', 'dual-chatbot')); ?>')) {
                            $.post(ajaxurl, {
                                action: 'dual_chatbot_delete_file',
                                _wpnonce: '<?php echo wp_create_nonce('dual_chatbot_delete_file'); ?>',
                                index: index
                            }, function(response){
                                if (response.success) {
                                    $('li[data-index="' + index + '"]').remove();
                                } else {
                                    alert(response.data.message);
                                }
                            });
                        }
                    });
                });
            })(jQuery);
            </script>
            <?php
        }
    }

    /**
     * Render the "Reindex Knowledge" button.  When clicked it triggers
     * knowledge indexing via a custom action.  We use a nonce to secure the
     * request.
     */
    public function render_index_button(): void {
        echo '<button type="button" class="button button-secondary" id="dual-chatbot-reindex-button">' . esc_html__('Wissen neu indizieren', 'dual-chatbot') . '</button>';
        // Inline script to handle the index button click via AJAX.
        ?>
        <script type="text/javascript">
        (function($){
            $(function(){
                $('#dual-chatbot-reindex-button').on('click', function(){
                    if(confirm('<?php echo esc_js(__('M�chtest Du die Wissensdatenbank neu indizieren? Dies kann einige Minuten dauern.', 'dual-chatbot')); ?>')){
                        var $btn = $(this);
                        $btn.prop('disabled', true).text('<?php echo esc_js(__('Indizierung l�uft�', 'dual-chatbot')); ?>');
                        $.post(ajaxurl, {
                            action: 'dual_chatbot_reindex',
                            _wpnonce: '<?php echo wp_create_nonce('dual_chatbot_reindex'); ?>'
                        }, function(response){
                            alert(response.data.message);
                            $btn.prop('disabled', false).text('<?php echo esc_js(__('Wissen neu indizieren', 'dual-chatbot')); ?>');
                        }).fail(function(xhr){
                            alert(xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data.message : '<?php echo esc_js(__('Ein Fehler ist aufgetreten.', 'dual-chatbot')); ?>');
                            $btn.prop('disabled', false).text('<?php echo esc_js(__('Wissen neu indizieren', 'dual-chatbot')); ?>');
                        });
                    }
                });
            });
        })(jQuery);
        </script>
        <?php
    }

    /**
     * Render the "Delete chat logs" button.  This triggers deletion of all
     * chat history in the custom table.  Secured via nonce.
     */
    public function render_cleanup_button(): void {
        echo '<button type="button" class="button button-danger" id="dual-chatbot-cleanup-button">' . esc_html__('Gesprächsverläufe löschen', 'dual-chatbot') . '</button>';
        ?>
        <script type="text/javascript">
        (function($){
            $(function(){
                $('#dual-chatbot-cleanup-button').on('click', function(){
                    if(confirm('<?php echo esc_js(__('Alle Gesprächsverläufe werden gel�scht. Fortfahren?', 'dual-chatbot')); ?>')){
                        var $btn = $(this);
                        $btn.prop('disabled', true).text('<?php echo esc_js(__('L�sche�', 'dual-chatbot')); ?>');
                        $.post(ajaxurl, {
                            action: 'dual_chatbot_cleanup',
                            _wpnonce: '<?php echo wp_create_nonce('dual_chatbot_cleanup'); ?>'
                        }, function(response){
                            alert(response.data.message);
                            $btn.prop('disabled', false).text('<?php echo esc_js(__('Gesprächsverläufe löschen', 'dual-chatbot')); ?>');
                        }).fail(function(xhr){
                            alert(xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data.message : '<?php echo esc_js(__('Ein Fehler ist aufgetreten.', 'dual-chatbot')); ?>');
                            $btn.prop('disabled', false).text('<?php echo esc_js(__('Gesprächsverläufe löschen', 'dual-chatbot')); ?>');
                        });
                    }
                });
            });
        })(jQuery);
        </script>
        <?php
    }

    /**
     * Render the "Clear Cache" button.  This triggers deletion of all cached
     * knowledge entries and embeddings.  Secured via nonce.
     */
    public function render_clear_cache_button(): void {
        echo '<button type="button" class="button" id="dual-chatbot-clear-cache-button">' . esc_html__('Cache der Wissensdatenbank leeren', 'dual-chatbot') . '</button>';
        ?>
        <script type="text/javascript">
        (function($){
            $(function(){
                $('#dual-chatbot-clear-cache-button').on('click', function(){
                    if(confirm('<?php echo esc_js(__('Bist Du sicher, dass Du alle Wissensdatenbank-Daten löschen m�chtest?', 'dual-chatbot')); ?>')){
                        var $btn = $(this);
                        $btn.prop('disabled', true).text('<?php echo esc_js(__('Leere Cache�', 'dual-chatbot')); ?>');
                        $.post(ajaxurl, {
                            action: 'dual_chatbot_clear_cache',
                            _wpnonce: '<?php echo wp_create_nonce('dual_chatbot_clear_cache'); ?>'
                        }, function(response){
                            alert(response.data.message);
                            $btn.prop('disabled', false).text('<?php echo esc_js(__('Cache der Wissensdatenbank leeren', 'dual-chatbot')); ?>');
                        }).fail(function(xhr){
                            alert(xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data.message : '<?php echo esc_js(__('Ein Fehler ist aufgetreten.', 'dual-chatbot')); ?>');
                            $btn.prop('disabled', false).text('<?php echo esc_js(__('Cache der Wissensdatenbank leeren', 'dual-chatbot')); ?>');
                        });
                    }
                });            });
        })(jQuery);
        </script>
        <?php
    }

    /**
     * Render the "Reset Settings" button.  Resets plugin settings to defaults.
     */
    public function render_reset_settings_button(): void {
        echo '<button type="button" class="button" id="dual-chatbot-reset-settings-button">' . esc_html__('Alle Einstellungen zur�cksetzen', 'dual-chatbot') . '</button>';
        ?>
        <script type="text/javascript">
        (function($){
            $(function(){
                $('#dual-chatbot-reset-settings-button').on('click', function(){
                    if(confirm('<?php echo esc_js(__('Alle Einstellungen (aber nicht die Daten) zur�cksetzen?', 'dual-chatbot')); ?>')){
                        var $btn = $(this);
                        $btn.prop('disabled', true).text('<?php echo esc_js(__('Setze zur�ck�', 'dual-chatbot')); ?>');
                        $.post(ajaxurl, {
                            action: 'dual_chatbot_reset_settings',
                            _wpnonce: '<?php echo wp_create_nonce('dual_chatbot_reset_settings'); ?>'
                        }, function(response){
                            alert(response.data.message);
                            $btn.prop('disabled', false).text('<?php echo esc_js(__('Alle Einstellungen zur�cksetzen', 'dual-chatbot')); ?>');
                            if (response.success) {
                                // Reload to reflect defaults
                                location.reload();
                            }
                        }).fail(function(xhr){
                            alert(xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data.message : '<?php echo esc_js(__('Ein Fehler ist aufgetreten.', 'dual-chatbot')); ?>');
                            $btn.prop('disabled', false).text('<?php echo esc_js(__('Alle Einstellungen zur�cksetzen', 'dual-chatbot')); ?>');
                        });
                    }
                });
            });
        })(jQuery);
        </script>
        <?php
    }
}

// Initialise the plugin.
new Dual_Chatbot_Plugin();

// Admin notice for missing PDF extraction tools (triggered by knowledge indexer)
add_action('admin_init', function () {
    if (!current_user_can('manage_options')) { return; }
    if (isset($_GET['dcb_pdf_notice']) && $_GET['dcb_pdf_notice'] === 'dismiss') {
        if (check_admin_referer('dcb_pdf_notice')) {
            delete_transient('dcb_pdf_extract_missing');
            delete_option('dcb_pdf_extract_missing_time');
            $redirect = add_query_arg([
                'page' => DCB_MENU_SLUG,
                'tab'  => 'status',
            ], admin_url('admin.php'));
            wp_safe_redirect($redirect);
            exit;
        }
    }
});

add_action('admin_notices', function () {
    if (!current_user_can('manage_options')) { return; }
    if (!get_transient('dcb_pdf_extract_missing')) { return; }
    $dismiss_url = wp_nonce_url(add_query_arg(['dcb_pdf_notice' => 'dismiss']), 'dcb_pdf_notice');
    echo '<div class="notice notice-warning">'
        . '<p>' . esc_html__('PDF-Extraktion nicht verfuegbar. Bitte installieren Sie entweder die PHP-Bibliothek Smalot\\PdfParser oder das Server-Tool "pdftotext".', 'dual-chatbot') . '</p>'
        . '<p><a class="button button-secondary" href="' . esc_url($dismiss_url) . '">' . esc_html__('Verstanden', 'dual-chatbot') . '</a></p>'
        . '</div>';
});

/**
 * Handle AJAX actions defined in the settings page.  These functions reside
 * outside of the class because WordPress hooks expect global functions for
 * AJAX actions.  Each handler validates a nonce to ensure the request is
 * legitimate, then performs the requested operation.
 */
add_action('wp_ajax_dual_chatbot_reindex', 'dual_chatbot_handle_reindex');
function dual_chatbot_handle_reindex(): void {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Keine Berechtigung.', 'dual-chatbot')], 403);
    }
    if (!check_ajax_referer('dual_chatbot_reindex', '_wpnonce', false)) {
        wp_send_json_error(['message' => __('Ung�ltige Anfrage.', 'dual-chatbot')], 400);
    }
    // Process uploaded files and index knowledge.
    require_once __DIR__ . '/includes/knowledge-indexer.php';
    try {
        $indexer = new Dual_Chatbot_Knowledge_Indexer();
        $count = $indexer->process_uploaded_files();
        wp_send_json_success(['message' => sprintf(__('Indizierung abgeschlossen. %d Abschnitte verarbeitet.', 'dual-chatbot'), $count)]);
    } catch (Exception $e) {
        wp_send_json_error(['message' => $e->getMessage()], 500);
    }
}

add_action('wp_ajax_dual_chatbot_cleanup', 'dual_chatbot_handle_cleanup');
function dual_chatbot_handle_cleanup(): void {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Keine Berechtigung.', 'dual-chatbot')], 403);
    }
    if (!check_ajax_referer('dual_chatbot_cleanup', '_wpnonce', false)) {
        wp_send_json_error(['message' => __('Ung�ltige Anfrage.', 'dual-chatbot')], 400);
    }
    global $wpdb;
    $history_table = $wpdb->prefix . 'chatbot_history';
    $safe = (int) get_option('dcb_safe_cleanup', 0);
    if ($safe) {
        $total = 0;
        $start = microtime(true);
        while (microtime(true) - $start < 5) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared - Controlled table name, no user input
            $affected = $wpdb->query("DELETE FROM `$history_table` ORDER BY id ASC LIMIT 500");
            if ($affected === false) {
                wp_send_json_error(['message' => __('Datenbankfehler beim löschen.', 'dual-chatbot')], 500);
            }
            $total += (int) $affected;
            if ((int) $affected === 0) { break; }
        }
        wp_send_json_success(['message' => sprintf(__('L�schung abgeschlossen. %d Einträge gel�scht.', 'dual-chatbot'), $total)]);
    } else {
        $deleted = $wpdb->query("TRUNCATE TABLE $history_table"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared - DDL; no user input
        if ($deleted === false) {
            wp_send_json_error(['message' => __('Datenbankfehler beim löschen.', 'dual-chatbot')], 500);
        } else {
            wp_send_json_success(['message' => __('Alle Gesprächsverläufe wurden gel�scht.', 'dual-chatbot')]);
        }
    }
}

// Delete a single uploaded file from the knowledge base list and DB.
add_action('wp_ajax_dual_chatbot_delete_file', 'dual_chatbot_handle_delete_file');
function dual_chatbot_handle_delete_file(): void {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Keine Berechtigung.', 'dual-chatbot')], 403);
    }
    if (!check_ajax_referer('dual_chatbot_delete_file', '_wpnonce', false)) {
        wp_send_json_error(['message' => __('Ung�ltige Anfrage.', 'dual-chatbot')], 400);
    }
    $index = isset($_POST['index']) ? intval($_POST['index']) : -1;
    $files = get_option('dual_chatbot_uploaded_files', []);
    if ($index < 0 || !isset($files[$index])) {
        wp_send_json_error(['message' => __('Datei nicht gefunden.', 'dual-chatbot')]);
    }
    $file_path = $files[$index];
    // Remove from list.
    unset($files[$index]);
    $files = array_values($files);
    update_option('dual_chatbot_uploaded_files', $files);
    // Delete DB entries for this file.
    global $wpdb;
    $knowledge_table = $wpdb->prefix . 'chatbot_knowledge';
    $wpdb->delete($knowledge_table, ['file_name' => basename($file_path)], ['%s']);
    // Optionally delete physical file.
    if (file_exists($file_path)) {
        @unlink($file_path);
    }
    wp_send_json_success(['message' => __('Datei gel�scht.', 'dual-chatbot')]);
}

/**
 * Write a log message to the debug file if debug logging is enabled.  Log
 * entries are timestamped and appended to wp-content/uploads/chatbot-debug.log.
 *
 * @param string $message The message to log.
 */
function dual_chatbot_log(string $message): void {
    $enabled = get_option(Dual_Chatbot_Plugin::OPTION_DEBUG_LOG, '0');
    if ($enabled !== '1') { return; }
    $timestamp = date('c');
    $line = '[' . $timestamp . '] ' . $message . PHP_EOL;
    // Destination can be overridden for multi-server setups
    $dest = apply_filters('dual_chatbot_log_destination', 'file'); // 'file' | 'error_log'
    if ($dest === 'error_log') {
        @error_log(trim($line));
        return;
    }
    $path = apply_filters('dual_chatbot_log_path', '');
    if (!is_string($path) || $path === '') {
        $upload = wp_upload_dir();
        $path = trailingslashit($upload['basedir']) . 'chatbot-debug.log';
    }
    // Ensure directory exists
    $dir = dirname($path);
    if (!is_dir($dir)) { @wp_mkdir_p($dir); }
    $ok = @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
    if ($ok === false) { @error_log(trim($line)); }
}

// Clear knowledge base cache (embeddings & file list).
add_action('wp_ajax_dual_chatbot_clear_cache', 'dual_chatbot_handle_clear_cache');
function dual_chatbot_handle_clear_cache(): void {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Keine Berechtigung.', 'dual-chatbot')], 403);
    }
    if (!check_ajax_referer('dual_chatbot_clear_cache', '_wpnonce', false)) {
        wp_send_json_error(['message' => __('Ung�ltige Anfrage.', 'dual-chatbot')], 400);
    }
    global $wpdb;
    $knowledge_table = $wpdb->prefix . 'chatbot_knowledge';
    $safe = (int) get_option('dcb_safe_cleanup', 0);
    if ($safe) {
        $total = 0;
        $start = microtime(true);
        while (microtime(true) - $start < 5) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared - Controlled table name, no user input
            $affected = $wpdb->query("DELETE FROM `$knowledge_table` ORDER BY id ASC LIMIT 500");
            if ($affected === false) {
                wp_send_json_error(['message' => __('Datenbankfehler beim löschen.', 'dual-chatbot')], 500);
            }
            $total += (int) $affected;
            if ((int) $affected === 0) { break; }
        }
        // Reset uploaded file list.
        update_option('dual_chatbot_uploaded_files', []);
        wp_send_json_success(['message' => sprintf(__('Die Wissensdatenbank wurde geleert. %d Einträge gel�scht.', 'dual-chatbot'), $total)]);
    } else {
        $wpdb->query("TRUNCATE TABLE $knowledge_table"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared - DDL; no user input
        // Reset uploaded file list.
        update_option('dual_chatbot_uploaded_files', []);
        wp_send_json_success(['message' => __('Die Wissensdatenbank wurde geleert.', 'dual-chatbot')]);
    }
}

// Reset plugin settings to defaults.
add_action('wp_ajax_dual_chatbot_reset_settings', 'dual_chatbot_handle_reset_settings');
function dual_chatbot_handle_reset_settings(): void {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Keine Berechtigung.', 'dual-chatbot')], 403);
    }
    if (!check_ajax_referer('dual_chatbot_reset_settings', '_wpnonce', false)) {
        wp_send_json_error(['message' => __('Ung�ltige Anfrage.', 'dual-chatbot')], 400);
    }
    // Colors ? set explicit Plugin-Defaults
    $color_defaults = Dual_Chatbot_Plugin::get_default_color_options();
    foreach ($color_defaults as $opt => $val) {
        update_option($opt, $val);
    }
    // Ensure minimal design keys are set
    update_option(Dual_Chatbot_Plugin::OPTION_THEME,         Dual_Chatbot_Plugin::DEFAULTS[Dual_Chatbot_Plugin::OPTION_THEME]);
    update_option(Dual_Chatbot_Plugin::OPTION_ICON_COLOR,    Dual_Chatbot_Plugin::DEFAULTS[Dual_Chatbot_Plugin::OPTION_ICON_COLOR]);
    // Non-token color options → remove
    $extra_color_opts = [
        Dual_Chatbot_Plugin::OPTION_SEND_BTN_TEXT_COLOR,
        Dual_Chatbot_Plugin::OPTION_NEWCHAT_BTN_TEXT_COLOR,
        Dual_Chatbot_Plugin::OPTION_BUBBLE_COLOR,
        Dual_Chatbot_Plugin::OPTION_POPUP_HEADER_BG_COLOR,
        Dual_Chatbot_Plugin::OPTION_POPUP_HEADER_TEXT_COLOR,
        Dual_Chatbot_Plugin::OPTION_POPUP_BODY_BG_COLOR,
        Dual_Chatbot_Plugin::OPTION_POPUP_BORDER_COLOR,
        Dual_Chatbot_Plugin::OPTION_SEND_ICON_COLOR,
        Dual_Chatbot_Plugin::OPTION_MIC_ICON_COLOR,
    ];
    foreach ($extra_color_opts as $opt) { delete_option($opt); }

    // Booleans & misc: clear to defaults
    $other_opts = [
        Dual_Chatbot_Plugin::OPTION_ENABLED,
        Dual_Chatbot_Plugin::OPTION_FAQ_ENABLED,
        Dual_Chatbot_Plugin::OPTION_ADVISOR_ENABLED,
        Dual_Chatbot_Plugin::OPTION_OPENAI_API_KEY,
        Dual_Chatbot_Plugin::OPTION_WHISPER_API_KEY,
        Dual_Chatbot_Plugin::OPTION_BUBBLE_SHAPE,
        Dual_Chatbot_Plugin::OPTION_BUBBLE_SIZE,
        Dual_Chatbot_Plugin::OPTION_BUBBLE_POSITION,
        Dual_Chatbot_Plugin::OPTION_BUBBLE_ICON_URL,
        Dual_Chatbot_Plugin::OPTION_POPUP_WIDTH,
        Dual_Chatbot_Plugin::OPTION_POPUP_HEIGHT,
        Dual_Chatbot_Plugin::OPTION_POPUP_GREETING,
        Dual_Chatbot_Plugin::OPTION_INPUT_PLACEHOLDER,
        Dual_Chatbot_Plugin::OPTION_MINIMIZED_LABEL,
        Dual_Chatbot_Plugin::OPTION_FAQ_MODEL,
        Dual_Chatbot_Plugin::OPTION_ADVISOR_MODEL,
        Dual_Chatbot_Plugin::OPTION_GREETING_FAQ,
        Dual_Chatbot_Plugin::OPTION_GREETING_MEMBERS,
    ];
    foreach ($other_opts as $opt) { delete_option($opt); }

    wp_send_json_success(['message' => __('Alle Einstellungen wurden auf Plugin-Defaults gesetzt.', 'dual-chatbot')]);
}
// Reset only color-related options to stylesheet defaults (by deleting overrides)
add_action('wp_ajax_dual_chatbot_reset_colors', 'dual_chatbot_handle_reset_colors');
function dual_chatbot_handle_reset_colors(): void {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Keine Berechtigung.', 'dual-chatbot')], 403);
    }
    if (!check_ajax_referer('dual_chatbot_reset_colors', '_wpnonce', false)) {
        wp_send_json_error(['message' => __('Ung�ltige Anfrage.', 'dual-chatbot')], 400);
    }
    // Reset minimal design keys (theme, primary, icon) and return early
    update_option(Dual_Chatbot_Plugin::OPTION_THEME,         Dual_Chatbot_Plugin::DEFAULTS[Dual_Chatbot_Plugin::OPTION_THEME]);
    update_option(Dual_Chatbot_Plugin::OPTION_PRIMARY_COLOR, Dual_Chatbot_Plugin::DEFAULTS[Dual_Chatbot_Plugin::OPTION_PRIMARY_COLOR]);
    update_option(Dual_Chatbot_Plugin::OPTION_ICON_COLOR,    Dual_Chatbot_Plugin::DEFAULTS[Dual_Chatbot_Plugin::OPTION_ICON_COLOR]);
    wp_send_json_success(['message' => __('Farben wurden auf Standard zur�ckgesetzt.', 'dual-chatbot')]);
    return;
    /*
    // Remove non-token color overrides so they fall back to theme/CSS behavior
    $all_colors = [
        Dual_Chatbot_Plugin::OPTION_PRIMARY_COLOR,
        Dual_Chatbot_Plugin::OPTION_SECONDARY_COLOR,
        Dual_Chatbot_Plugin::OPTION_TEXT_COLOR,
        Dual_Chatbot_Plugin::OPTION_BOT_BG_COLOR,
        Dual_Chatbot_Plugin::OPTION_USER_BG_COLOR,
        Dual_Chatbot_Plugin::OPTION_SIDEBAR_BG_COLOR,
        Dual_Chatbot_Plugin::OPTION_SIDEBAR_TEXT_COLOR,
        Dual_Chatbot_Plugin::OPTION_MAIN_BG_COLOR,
        Dual_Chatbot_Plugin::OPTION_SEND_BTN_COLOR,
        Dual_Chatbot_Plugin::OPTION_NEWCHAT_BTN_COLOR,
        Dual_Chatbot_Plugin::OPTION_SEND_BTN_TEXT_COLOR,
        Dual_Chatbot_Plugin::OPTION_NEWCHAT_BTN_TEXT_COLOR,
        Dual_Chatbot_Plugin::OPTION_BUBBLE_COLOR,
        Dual_Chatbot_Plugin::OPTION_POPUP_HEADER_BG_COLOR,
        Dual_Chatbot_Plugin::OPTION_POPUP_HEADER_TEXT_COLOR,
        Dual_Chatbot_Plugin::OPTION_POPUP_BODY_BG_COLOR,
        Dual_Chatbot_Plugin::OPTION_POPUP_BORDER_COLOR,
        Dual_Chatbot_Plugin::OPTION_SEND_ICON_COLOR,
        Dual_Chatbot_Plugin::OPTION_MIC_ICON_COLOR,
    ];
    foreach ($all_colors as $opt) {
        if (!array_key_exists($opt, $defaults)) {
            delete_option($opt);
        }
    }
    wp_send_json_success(['message' => __('Farben wurden exakt auf die Plugin-Defaults gesetzt.', 'dual-chatbot')]);
    */
}
// === Whisper Speech-to-Text Endpoint (für OpenAI Whisper v1 Integration) ===
// Dummy/Beispiel: Antwortet immer mit transcript "Speech-to-text-Test!"

add_action('rest_api_init', function () {
    register_rest_route('chatbot/v1', '/whisper', [
        'methods' => 'POST',
        'callback' => 'dual_chatbot_whisper_endpoint',
        'permission_callback' => '__return_true', // für Produktiv ggf. absichern!
    ]);
});
function dual_chatbot_whisper_endpoint(WP_REST_Request $request) {
    // 1. Check & get file from request
    $files = $request->get_file_params();
    if (empty($files['audio']) || empty($files['audio']['tmp_name'])) {
        return new WP_REST_Response(['error' => 'Keine Audiodatei empfangen.'], 400);
    }
    $audio_path = $files['audio']['tmp_name'];
    $audio_name = $files['audio']['name'];
    $audio_type = $files['audio']['type'] ?: 'audio/webm';

    // 2. Lade OpenAI Whisper API-Key aus WP-Option
    $openai_api_key = get_option(Dual_Chatbot_Plugin::OPTION_WHISPER_API_KEY, '');
    if (!$openai_api_key) {
        return new WP_REST_Response(['error' => 'Kein OpenAI Whisper API-Key gesetzt.'], 400);
    }

    // 3. Baue Request für Whisper v1 API (https://api.openai.com/v1/audio/transcriptions)
    $endpoint = "https://api.openai.com/v1/audio/transcriptions";
    $cfile = new CURLFile($audio_path, $audio_type, $audio_name);

    $post_fields = [
        'file' => $cfile,
        'model' => 'whisper-1',   // Modellname: whisper-1 für OpenAI Whisper v1
        'response_format' => 'json',
        // 'language' => 'de', // optional für deutsche Sprache
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $endpoint);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_fields);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $openai_api_key,
    ]);
    $response = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err) {
        return new WP_REST_Response(['error' => 'Fehler bei Whisper-Anfrage: ' . $err], 500);
    }
    $data = json_decode($response, true);

    if (!isset($data['text'])) {
        return new WP_REST_Response(['error' => 'Transkript nicht erhalten: ' . $response], 500);
    }
    // R�ckgabe wie bisher (Frontend erwartet: { transcript: "..." })
    return new WP_REST_Response(['transcript' => $data['text']], 200);
}




/**
 * Resolve a robust profile URL for a user with sensible fallbacks.
 *
 * Order:
 * 1) If not logged in: return login URL with redirect_to current page
 * 2) Ultimate Member (if active): user profile URL
 * 3) BuddyPress/BuddyBoss (if active): user domain
 * 4) Account page option (Page ID): its permalink (language-aware)
 * 5) Logged-in fallback: WP admin profile.php
 * 6) Final fallback: site home
 *
 * Result is filtered via 'myplugin_profile_url'.
 */
function myplugin_get_profile_url(int $user_id = 0): string {
    // Build current URL for redirect target.
    $scheme = is_ssl() ? 'https://' : 'http://';
    $host   = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : parse_url(home_url('/'), PHP_URL_HOST);
    $uri    = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/';
    $current_url = esc_url_raw($scheme . $host . $uri);

    if ($user_id <= 0) {
        $user_id = get_current_user_id();
    }

    if (!is_user_logged_in() || !$user_id || !user_can($user_id, 'read')) {
        $login = wp_login_url($current_url);
        return apply_filters('myplugin_profile_url', $login, 0);
    }

    // 2) Ultimate Member
    if (function_exists('um_user_profile_url')) {
        $um_url = um_user_profile_url($user_id);
        if (!empty($um_url)) {
            return apply_filters('myplugin_profile_url', esc_url_raw($um_url), $user_id);
        }
    }

    // 3) BuddyPress / BuddyBoss
    if (function_exists('bp_core_get_user_domain')) {
        $bp_url = bp_core_get_user_domain($user_id);
        if (!empty($bp_url)) {
            return apply_filters('myplugin_profile_url', esc_url_raw($bp_url), $user_id);
        }
    }

    // 4) Custom account page (Page ID)
    $page_id = (int) get_option(Dual_Chatbot_Plugin::OPTION_ACCOUNT_PAGE_ID, 0);
    if ($page_id > 0) {
        $permalink = get_permalink($page_id);
        if ($permalink) {
            return apply_filters('myplugin_profile_url', esc_url_raw($permalink), $user_id);
        }
    }

    // 5) Admin profile for logged-in users
    $admin_profile = admin_url('profile.php');
    if ($admin_profile) {
        return apply_filters('myplugin_profile_url', esc_url_raw($admin_profile), $user_id);
    }

    // 6) Final fallback
    return apply_filters('myplugin_profile_url', esc_url_raw(home_url('/')), $user_id);
}



// Load Data & Privacy admin section and cron/DB helpers
require_once __DIR__ . '/includes/class-dcb-config.php'; // Configuration constants
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/cron.php';
require_once __DIR__ . '/includes/themes.php';
require_once __DIR__ . '/includes/icons.php';
require_once __DIR__ . '/includes/admin/privacy-settings.php';

// Load Webhook System (v1.1.0)
require_once __DIR__ . '/includes/webhooks.php';
require_once __DIR__ . '/includes/admin/webhook-settings.php';

// Load new FAQ Intelligence & Retention System (v1.1.0)
require_once __DIR__ . '/includes/db-schema.php';
require_once __DIR__ . '/includes/faq-matcher.php';
require_once __DIR__ . '/includes/retention-engine.php';
require_once __DIR__ . '/includes/content-sync.php';
require_once __DIR__ . '/includes/cron.php';

// Initialize database schema on plugin activation
register_activation_hook(__FILE__, ['DCB_Database_Schema', 'init']);

// Schedule cron jobs on plugin activation
register_activation_hook(__FILE__, ['DCB_Cron_Manager', 'schedule_all']);

// Unschedule cron jobs on plugin deactivation
register_deactivation_hook(__FILE__, ['DCB_Cron_Manager', 'unschedule_all']);
