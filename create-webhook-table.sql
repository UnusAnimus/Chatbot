-- SQL-Script zum manuellen Erstellen der Webhook-Tabelle
-- Ausführen in phpMyAdmin oder MySQL Workbench

CREATE TABLE IF NOT EXISTS `wp_chatbot_webhook_log` (
    `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `event_type` VARCHAR(50) NOT NULL COMMENT 'lead.captured, event.registration',
    `webhook_sent` TINYINT(1) DEFAULT 0 COMMENT '1 if webhook sent, 0 if email fallback',
    `data_hash` VARCHAR(64) NOT NULL COMMENT 'SHA-256 hash of event data (no PII)',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `event_type` (`event_type`),
    KEY `created_at` (`created_at`),
    KEY `webhook_sent` (`webhook_sent`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Webhook event log (DSGVO-compliant, no PII)';
