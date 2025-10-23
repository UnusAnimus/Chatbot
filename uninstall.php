<?php
// If uninstall not called from WordPress, then exit.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Unschedule cron task if present
if (function_exists('wp_next_scheduled')) {
    $ts = wp_next_scheduled('dual_chatbot_daily_maintenance');
    if ($ts) { wp_unschedule_event($ts, 'dual_chatbot_daily_maintenance'); }
}

// Respect admin setting: only purge data if explicitly enabled
$purge = (int) get_option('dcb_uninstall_purge', 0);
if (!$purge) { return; }

// Delete all Knowledge Base CPT entries
$kb_posts = get_posts([
    'post_type' => 'dcb_kb_entry',
    'posts_per_page' => -1,
    'post_status' => 'any',
]);
foreach ($kb_posts as $kb_post) {
    wp_delete_post($kb_post->ID, true);
}

// Drop plugin tables (best-effort)
global $wpdb;
if (isset($wpdb)) {
    $tables = [
        'dual_chatbot_analytics',
        'chatbot_history',
        'chatbot_knowledge',
        'chatbot_sessions',
        'dcb_docs',
        'dcb_chunks',
        'dcb_embeddings',
        'dcb_queue',
    ];
    foreach ($tables as $t) {
        $full = $wpdb->prefix . $t;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $wpdb->query("DROP TABLE IF EXISTS `$full`");
    }
}

// Remove custom capabilities from roles.
$roles = ['administrator', 'editor', 'subscriber'];
foreach ($roles as $role_name) {
    $role = get_role($role_name);
    if ($role) {
        $role->remove_cap('dcb_manage_faq');
        $role->remove_cap('dcb_manage_members');
        $role->remove_cap('dcb_members_access');
    }
}

// Remove options (explicit list, no wildcard)
$options = [
    // Uninstall preference
    'dcb_uninstall_purge',
    // I18n fallback preference
    'dcb_force_de_labels',
    // Core enablement and modes
    'dual_chatbot_enabled',
    'dual_chatbot_faq_enabled',
    'dual_chatbot_advisor_enabled',
    // Design
    'dual_chatbot_theme',
    'dual_chatbot_color_theme',
    'dual_chatbot_primary_color',
    'dual_chatbot_icon_color',
    'dual_chatbot_faq_header_title',
    'dual_chatbot_advisor_header_title',
    'dual_chatbot_header_text_color',
    // UI text
    'dual_chatbot_greeting_faq',
    'dual_chatbot_greeting_members',
    'dual_chatbot_popup_greeting',
    'dual_chatbot_minimized_label',
    // Behavior
    // removed: pre-chat form options (cleaned up via upgrade routine)
    // API keys and endpoints
    'dual_chatbot_openai_api_key',
    'dual_chatbot_whisper_api_key',
    // Profile URL options
    'myplugin_profile_url_override',
    'myplugin_account_page_id',
    'dual_chatbot_profile_url',
    // Appearance & popup
    'dual_chatbot_bubble_shape',
    'dual_chatbot_bubble_size',
    'dual_chatbot_bubble_position',
    'dual_chatbot_bubble_color',
    'dual_chatbot_popup_width',
    'dual_chatbot_popup_height',
    'dual_chatbot_popup_header_bg_color',
    'dual_chatbot_popup_header_text_color',
    'dual_chatbot_popup_body_bg_color',
    'dual_chatbot_popup_border_radius',
    'dual_chatbot_popup_border_color',
    'dual_chatbot_bubble_icon_url',
    'dual_chatbot_send_btn_text_color',
    'dual_chatbot_newchat_btn_text_color',
    'dual_chatbot_input_placeholder',
    'dual_chatbot_send_icon_color',
    'dual_chatbot_mic_icon_color',
    // Tools & debug
    'dual_chatbot_simulate_membership',
    'dual_chatbot_debug_log',
    // Analytics/privacy
    'dcb_analytics_opt_in',
    'dcb_retention_days',
    'dual_chatbot_analytics_optout',
    'dual_chatbot_analytics_salt',
    // Models
    'dual_chatbot_faq_model',
    'dual_chatbot_advisor_model',
    // Validation
    'dual_chatbot_max_message_length',
    // Uploaded files list
    'dual_chatbot_uploaded_files',
    // RAG options (deprecated dcb_* keys)
    'dcb_prompt_global',
    'dcb_prompt_faq',
    'dcb_prompt_members',
    'dcb_chunk_size',
    'dcb_chunk_overlap',
    'dcb_allowed_mimes',
    'dcb_max_upload_mb',
    'dcb_provider',
    'dcb_provider_key',
    'dcb_index_namespace_prefix',
    'dcb_top_k',
    'dcb_score_threshold',
    'dcb_rate_limit_faq',
    'dcb_members_access_map',
    'dcb_delete_on_uninstall',
    'dcb_grant_subscriber_access',
    'dcb_feature_rag_v2',
    'dcb_settings_migrated',
    // RAG options (canonical dual_chatbot_* keys)
    'dual_chatbot_chunk_size',
    'dual_chatbot_chunk_overlap',
    'dual_chatbot_allowed_mimes',
    'dual_chatbot_max_upload_mb',
    'dual_chatbot_top_k',
    'dual_chatbot_score_threshold',
    'dual_chatbot_rate_limit_faq',
    'dual_chatbot_prompt_global',
    'dual_chatbot_prompt_faq',
    'dual_chatbot_prompt_members',
    'dual_chatbot_members_access_map',
];
foreach ($options as $opt) {
    delete_option($opt);
}
