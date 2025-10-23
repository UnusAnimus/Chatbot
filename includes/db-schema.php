<?php
/**
 * Database Schema Manager for FAQ Intelligence & Retention System
 *
 * Creates and manages 5 core tables for:
 * - FAQ Index with embeddings
 * - Retention policies (DSGVO & Austrian law)
 * - Audit trail
 * - FAQ categories
 * - FAQ feedback
 *
 * @package DualChatbot
 * @since 1.1.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class DCB_Database_Schema {
    
    /**
     * @var string Current schema version
     */
    const SCHEMA_VERSION = '1.1.0';
    
    /**
     * @var string Option key for tracking schema version
     */
    const VERSION_OPTION = 'dcb_schema_version';
    
    /**
     * Initialize and run migrations if needed
     */
    public static function init() {
        $current_version = get_option(self::VERSION_OPTION, '0.0.0');
        
        if (version_compare($current_version, self::SCHEMA_VERSION, '<')) {
            self::create_tables();
            self::create_webhook_log_table(); // Add webhook table
            self::create_stored_procedures();
            self::seed_default_data();
            self::migrate_existing_data();
            update_option(self::VERSION_OPTION, self::SCHEMA_VERSION);
            
            // Log migration
            error_log(sprintf(
                'DCB Schema upgraded: %s -> %s',
                $current_version,
                self::SCHEMA_VERSION
            ));
        }
    }
    
    /**
     * Create all required database tables
     */
    public static function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // Table 1: FAQ Index
        $table_faq_index = $wpdb->prefix . 'chatbot_faq_index';
        $sql_faq_index = "CREATE TABLE IF NOT EXISTS $table_faq_index (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            question_hash VARCHAR(64) NOT NULL UNIQUE COMMENT 'SHA-256 hash for deduplication',
            question_text TEXT NOT NULL,
            answer_text LONGTEXT NOT NULL,
            embedding_vector LONGTEXT DEFAULT NULL COMMENT 'JSON array of 1536 floats',
            confidence_score DECIMAL(5,2) DEFAULT 0.85 COMMENT 'Initial confidence 0.00-1.00',
            usage_count INT(11) DEFAULT 0,
            success_rate DECIMAL(5,2) DEFAULT NULL COMMENT 'Calculated from feedback',
            category_id BIGINT(20) UNSIGNED DEFAULT NULL,
            source_type ENUM('manual', 'wordpress_page', 'wordpress_post', 'document_upload') DEFAULT 'manual',
            source_id BIGINT(20) UNSIGNED DEFAULT NULL COMMENT 'Post/Page ID if applicable',
            language VARCHAR(10) DEFAULT 'de_DE',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY question_hash (question_hash),
            KEY category_id (category_id),
            KEY usage_count (usage_count DESC),
            KEY success_rate (success_rate DESC),
            KEY source_type_id (source_type, source_id),
            KEY language (language),
            FULLTEXT KEY question_text (question_text)
        ) $charset_collate COMMENT='FAQ Intelligence Index with embeddings';";
        
        dbDelta($sql_faq_index);
        
        // Table 2: Retention Policies
        $table_retention = $wpdb->prefix . 'chatbot_retention_policies';
        $sql_retention = "CREATE TABLE IF NOT EXISTS $table_retention (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            record_type VARCHAR(50) NOT NULL COMMENT 'chat_log, analytics_event, session, etc',
            record_id BIGINT(20) UNSIGNED NOT NULL COMMENT 'Foreign key to actual record',
            retention_category ENUM('accounting', 'legal', 'operational_member', 'operational_guest', 'operational_general', 'temporary') NOT NULL,
            retention_days INT(11) NOT NULL COMMENT 'Auto-calculated based on category',
            retention_until DATE NOT NULL COMMENT 'Deletion date',
            legal_hold TINYINT(1) DEFAULT 0 COMMENT 'Prevent deletion during litigation',
            legal_hold_reason TEXT DEFAULT NULL,
            legal_hold_by BIGINT(20) UNSIGNED DEFAULT NULL COMMENT 'User ID who set hold',
            legal_hold_until DATE DEFAULT NULL COMMENT 'Optional expiry for hold',
            deletion_scheduled DATETIME DEFAULT NULL,
            deletion_executed DATETIME DEFAULT NULL,
            user_id BIGINT(20) UNSIGNED DEFAULT NULL COMMENT 'Associated user for DSGVO requests',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY record_lookup (record_type, record_id),
            KEY retention_category (retention_category),
            KEY retention_until (retention_until),
            KEY legal_hold (legal_hold),
            KEY user_id (user_id),
            KEY deletion_scheduled (deletion_scheduled),
            KEY deletion_executed (deletion_executed)
        ) $charset_collate COMMENT='DSGVO & Austrian law compliance tracking';";
        
        dbDelta($sql_retention);
        
        // Table 3: Audit Log
        $table_audit = $wpdb->prefix . 'chatbot_audit_log';
        $sql_audit = "CREATE TABLE IF NOT EXISTS $table_audit (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            action_type ENUM('create', 'read', 'update', 'delete', 'export', 'legal_hold_apply', 'legal_hold_release') NOT NULL,
            resource_type VARCHAR(50) NOT NULL COMMENT 'faq, retention_policy, chat_log, etc',
            resource_id BIGINT(20) UNSIGNED DEFAULT NULL,
            performed_by BIGINT(20) UNSIGNED DEFAULT NULL COMMENT 'User ID or 0 for system',
            ip_address VARCHAR(45) DEFAULT NULL COMMENT 'IPv4 or IPv6',
            user_agent TEXT DEFAULT NULL,
            before_state LONGTEXT DEFAULT NULL COMMENT 'JSON snapshot before change',
            after_state LONGTEXT DEFAULT NULL COMMENT 'JSON snapshot after change',
            compliance_flag VARCHAR(50) DEFAULT NULL COMMENT 'DSGVO, BAO, ABGB, VereinsG',
            notes TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY action_type (action_type),
            KEY resource_lookup (resource_type, resource_id),
            KEY performed_by (performed_by),
            KEY compliance_flag (compliance_flag),
            KEY created_at (created_at DESC)
        ) $charset_collate COMMENT='Audit trail for compliance reporting';";
        
        dbDelta($sql_audit);
        
        // Table 4: FAQ Categories
        $table_categories = $wpdb->prefix . 'chatbot_faq_categories';
        $sql_categories = "CREATE TABLE IF NOT EXISTS $table_categories (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(100) NOT NULL,
            slug VARCHAR(100) NOT NULL UNIQUE,
            description TEXT DEFAULT NULL,
            icon VARCHAR(50) DEFAULT 'dashicons-editor-help' COMMENT 'Dashicon class',
            color VARCHAR(7) DEFAULT '#0073aa' COMMENT 'Hex color',
            display_order INT(11) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY slug (slug),
            KEY display_order (display_order)
        ) $charset_collate COMMENT='FAQ categorization';";
        
        dbDelta($sql_categories);
        
        // Table 5: FAQ Feedback
        $table_feedback = $wpdb->prefix . 'chatbot_faq_feedback';
        $sql_feedback = "CREATE TABLE IF NOT EXISTS $table_feedback (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            faq_id BIGINT(20) UNSIGNED NOT NULL,
            user_id BIGINT(20) UNSIGNED DEFAULT NULL COMMENT '0 for anonymous',
            session_id VARCHAR(64) DEFAULT NULL,
            feedback_type ENUM('positive', 'negative', 'report') NOT NULL,
            comment TEXT DEFAULT NULL,
            user_question TEXT DEFAULT NULL COMMENT 'Original user question for context',
            ip_address VARCHAR(45) DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY faq_id (faq_id),
            KEY feedback_type (feedback_type),
            KEY created_at (created_at DESC),
            KEY session_id (session_id)
        ) $charset_collate COMMENT='User feedback for FAQ quality tracking';";
        
        dbDelta($sql_feedback);
    }
    
    /**
     * Create stored procedures for complex calculations
     */
    public static function create_stored_procedures() {
        global $wpdb;
        
        // Procedure 1: Calculate FAQ Success Rate
        $proc_success_rate = "
        DROP PROCEDURE IF EXISTS dcb_calculate_faq_success_rate;
        CREATE PROCEDURE dcb_calculate_faq_success_rate(IN faq_id_param BIGINT)
        BEGIN
            DECLARE positive_count INT DEFAULT 0;
            DECLARE total_count INT DEFAULT 0;
            DECLARE calculated_rate DECIMAL(5,2) DEFAULT NULL;
            
            SELECT 
                SUM(CASE WHEN feedback_type = 'positive' THEN 1 ELSE 0 END),
                COUNT(*)
            INTO positive_count, total_count
            FROM {$wpdb->prefix}chatbot_faq_feedback
            WHERE faq_id = faq_id_param
                AND feedback_type IN ('positive', 'negative')
                AND created_at >= DATE_SUB(NOW(), INTERVAL 90 DAY);
            
            IF total_count > 0 THEN
                SET calculated_rate = (positive_count / total_count) * 100;
            END IF;
            
            UPDATE {$wpdb->prefix}chatbot_faq_index
            SET success_rate = calculated_rate
            WHERE id = faq_id_param;
        END;
        ";
        
        // Procedure 2: Schedule Retention Deletions
        $proc_schedule_deletions = "
        DROP PROCEDURE IF EXISTS dcb_schedule_retention_deletions;
        CREATE PROCEDURE dcb_schedule_retention_deletions()
        BEGIN
            UPDATE {$wpdb->prefix}chatbot_retention_policies
            SET deletion_scheduled = DATE_ADD(NOW(), INTERVAL 1 HOUR)
            WHERE retention_until <= CURDATE()
                AND legal_hold = 0
                AND deletion_scheduled IS NULL
                AND deletion_executed IS NULL
            LIMIT 100;
            
            SELECT ROW_COUNT() as scheduled_count;
        END;
        ";
        
        // Execute procedures (note: may fail on some shared hosting)
        try {
            $wpdb->query($proc_success_rate);
            $wpdb->query($proc_schedule_deletions);
        } catch (Exception $e) {
            error_log('DCB: Could not create stored procedures (may require elevated privileges): ' . $e->getMessage());
        }
    }
    
    /**
     * Seed default FAQ categories
     */
    public static function seed_default_data() {
        global $wpdb;
        
        $table_categories = $wpdb->prefix . 'chatbot_faq_categories';
        
        // Check if already seeded
        $count = $wpdb->get_var("SELECT COUNT(*) FROM $table_categories");
        if ($count > 0) {
            return;
        }
        
        $default_categories = [
            [
                'name' => 'Allgemein',
                'slug' => 'general',
                'description' => 'Allgemeine Fragen zum Verein',
                'icon' => 'dashicons-info',
                'color' => '#0073aa',
                'display_order' => 1
            ],
            [
                'name' => 'Mitgliedschaft',
                'slug' => 'membership',
                'description' => 'Fragen zu Mitgliedschaft, Beitritt und Kündigung',
                'icon' => 'dashicons-groups',
                'color' => '#46b450',
                'display_order' => 2
            ],
            [
                'name' => 'Beiträge & Zahlungen',
                'slug' => 'payments',
                'description' => 'Mitgliedsbeiträge, Zahlungsmethoden, Rechnungen',
                'icon' => 'dashicons-money-alt',
                'color' => '#f0b849',
                'display_order' => 3
            ],
            [
                'name' => 'Veranstaltungen',
                'slug' => 'events',
                'description' => 'Kommende Events, Anmeldungen, Teilnahme',
                'icon' => 'dashicons-calendar-alt',
                'color' => '#826eb4',
                'display_order' => 4
            ],
            [
                'name' => 'Datenschutz',
                'slug' => 'privacy',
                'description' => 'DSGVO, Datenschutzerklärung, Datenauskunft',
                'icon' => 'dashicons-lock',
                'color' => '#dc3232',
                'display_order' => 5
            ],
            [
                'name' => 'Support',
                'slug' => 'support',
                'description' => 'Technische Probleme, Kontakt, Feedback',
                'icon' => 'dashicons-sos',
                'color' => '#00a0d2',
                'display_order' => 6
            ]
        ];
        
        foreach ($default_categories as $category) {
            $wpdb->insert($table_categories, $category);
        }
    }
    
    /**
     * Migrate existing chat logs to retention system
     */
    public static function migrate_existing_data() {
        global $wpdb;
        
        $table_history = $wpdb->prefix . 'chatbot_history';
        $table_retention = $wpdb->prefix . 'chatbot_retention_policies';
        
        // Check if history table exists
        $history_exists = $wpdb->get_var("SHOW TABLES LIKE '$table_history'");
        if (!$history_exists) {
            return;
        }
        
        // Migrate chat logs without retention policies
        $sql = "
            INSERT INTO $table_retention 
                (record_type, record_id, retention_category, retention_days, retention_until, user_id, created_at)
            SELECT 
                'chat_log' as record_type,
                h.id as record_id,
                CASE 
                    WHEN h.user_id > 0 THEN 'operational_member'
                    ELSE 'operational_guest'
                END as retention_category,
                CASE 
                    WHEN h.user_id > 0 THEN 210
                    ELSE 30
                END as retention_days,
                DATE_ADD(h.created_at, INTERVAL 
                    CASE 
                        WHEN h.user_id > 0 THEN 210
                        ELSE 30
                    END DAY
                ) as retention_until,
                h.user_id,
                h.created_at
            FROM $table_history h
            LEFT JOIN $table_retention r ON r.record_type = 'chat_log' AND r.record_id = h.id
            WHERE r.id IS NULL
            LIMIT 1000
        ";
        
        $migrated = $wpdb->query($sql);
        
        if ($migrated > 0) {
            error_log("DCB: Migrated $migrated chat logs to retention system");
        }
    }
    
    /**
     * Get retention days for a category
     *
     * @param string $category Category name
     * @return int Days to retain
     */
    public static function get_retention_days($category) {
        $retention_map = [
            'accounting' => 2555,  // 7 years (§132 BAO)
            'legal' => 1095,       // 3 years (§1486 ABGB)
            'operational_member' => 210, // 7 months (DSGVO)
            'operational_guest' => 30,   // 30 days (DSGVO)
            'operational_general' => 90, // 90 days
            'temporary' => 7             // 7 days (test data)
        ];
        
        return $retention_map[$category] ?? 90;
    }
    
    /**
     * Drop all tables (for uninstall)
     */
    public static function drop_tables() {
        global $wpdb;
        
        $tables = [
            $wpdb->prefix . 'chatbot_faq_index',
            $wpdb->prefix . 'chatbot_retention_policies',
            $wpdb->prefix . 'chatbot_audit_log',
            $wpdb->prefix . 'chatbot_faq_categories',
            $wpdb->prefix . 'chatbot_faq_feedback'
        ];
        
        foreach ($tables as $table) {
            $wpdb->query("DROP TABLE IF EXISTS $table");
        }
        
        // Drop webhook log table
        $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}chatbot_webhook_log");
        
        delete_option(self::VERSION_OPTION);
    }
    
    /**
     * Create webhook log table
     */
    public static function create_webhook_log_table() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        $table = $wpdb->prefix . 'chatbot_webhook_log';
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        $sql = "CREATE TABLE IF NOT EXISTS $table (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            event_type VARCHAR(50) NOT NULL COMMENT 'lead.captured, event.registration',
            webhook_sent TINYINT(1) DEFAULT 0 COMMENT '1 if webhook sent, 0 if email fallback',
            data_hash VARCHAR(64) NOT NULL COMMENT 'SHA-256 hash of event data (no PII)',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY event_type (event_type),
            KEY created_at (created_at),
            KEY webhook_sent (webhook_sent)
        ) $charset_collate COMMENT='Webhook event log (DSGVO-compliant, no PII)';";
        
        dbDelta($sql);
    }
}

// Initialize on plugin activation
register_activation_hook(__FILE__, ['DCB_Database_Schema', 'init']);
