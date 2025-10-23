<?php
/**
 * Cron Jobs für automatisierte Wartung (Enterprise Edition)
 *
 * Implementiert 5 Cron-Jobs:
 * 1. Täglich 02:00 - Retention Check & Deletion
 * 2. Täglich 03:00 - Content Sync (Changed Posts)
 * 3. Wöchentlich Sonntag 04:00 - Full Content Sync
 * 4. Wöchentlich Sonntag 03:00 - Compliance E-Mail Report
 * 5. Monatlich 1. Tag 04:00 - Compliance Audit
 *
 * @package DualChatbot
 * @since 1.1.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class DCB_Cron_Manager {
    
    /**
     * Initialize cron hooks
     */
    public static function init() {
        // Register cron hooks
        add_action('dcb_daily_retention_check', [__CLASS__, 'daily_retention_check']);
        add_action('dcb_daily_content_sync', [__CLASS__, 'daily_content_sync']);
        add_action('dcb_weekly_full_sync', [__CLASS__, 'weekly_full_sync']);
        add_action('dcb_weekly_compliance_report', [__CLASS__, 'weekly_compliance_report']);
        add_action('dcb_monthly_audit', [__CLASS__, 'monthly_audit']);
    }
    
    /**
     * Schedule all cron jobs
     * Called on plugin activation
     */
    public static function schedule_all() {
        // Clear existing schedules first
        self::unschedule_all();
        
        // Schedule: Daily 02:00 - Retention Check
        if (!wp_next_scheduled('dcb_daily_retention_check')) {
            wp_schedule_event(
                self::get_next_run_time('02:00'),
                'daily',
                'dcb_daily_retention_check'
            );
        }
        
        // Schedule: Daily 03:00 - Content Sync
        if (!wp_next_scheduled('dcb_daily_content_sync')) {
            wp_schedule_event(
                self::get_next_run_time('03:00'),
                'daily',
                'dcb_daily_content_sync'
            );
        }
        
        // Schedule: Weekly Sunday 04:00 - Full Sync
        if (!wp_next_scheduled('dcb_weekly_full_sync')) {
            wp_schedule_event(
                self::get_next_run_time('04:00', 'Sunday'),
                'weekly',
                'dcb_weekly_full_sync'
            );
        }
        
        // Schedule: Weekly Sunday 03:00 - Compliance Report
        if (!wp_next_scheduled('dcb_weekly_compliance_report')) {
            wp_schedule_event(
                self::get_next_run_time('03:00', 'Sunday'),
                'weekly',
                'dcb_weekly_compliance_report'
            );
        }
        
        // Schedule: Monthly 1st day 04:00 - Audit
        if (!wp_next_scheduled('dcb_monthly_audit')) {
            wp_schedule_event(
                self::get_next_run_time('04:00', 'first day of next month'),
                'monthly',
                'dcb_monthly_audit'
            );
        }
        
        error_log('DCB Cron: All jobs scheduled successfully');
    }
    
    /**
     * Unschedule all cron jobs
     * Called on plugin deactivation
     */
    public static function unschedule_all() {
        wp_clear_scheduled_hook('dcb_daily_retention_check');
        wp_clear_scheduled_hook('dcb_daily_content_sync');
        wp_clear_scheduled_hook('dcb_weekly_full_sync');
        wp_clear_scheduled_hook('dcb_weekly_compliance_report');
        wp_clear_scheduled_hook('dcb_monthly_audit');
        
        error_log('DCB Cron: All jobs unscheduled');
    }
    
    /**
     * Cron Job 1: Daily Retention Check (02:00)
     * Schedules and executes data deletions based on retention policies
     */
    public static function daily_retention_check() {
        $start_time = microtime(true);
        
        try {
            require_once plugin_dir_path(__FILE__) . 'retention-engine.php';
            $engine = new DCB_Retention_Engine();
            
            // Step 1: Schedule deletions (batch of 100)
            $scheduled = $engine->schedule_deletions();
            
            // Step 2: Execute scheduled deletions
            $stats = $engine->execute_deletions();
            
            $elapsed = round(microtime(true) - $start_time, 2);
            
            error_log(sprintf(
                'DCB Retention Check: Scheduled %d, Deleted %d chat_logs, %d analytics, %d sessions, %d other (%.2fs)',
                $scheduled,
                $stats['chat_log'],
                $stats['analytics_event'],
                $stats['session'],
                $stats['other'],
                $elapsed
            ));
            
            // Store stats for admin dashboard
            update_option('dcb_last_retention_check', [
                'timestamp' => current_time('mysql'),
                'scheduled' => $scheduled,
                'deleted' => array_sum($stats),
                'stats' => $stats,
                'duration' => $elapsed
            ]);
            
        } catch (Exception $e) {
            error_log('DCB Retention Check ERROR: ' . $e->getMessage());
        }
    }
    
    /**
     * Cron Job 2: Daily Content Sync (03:00)
     * Syncs changed posts/pages from last 24 hours
     */
    public static function daily_content_sync() {
        $start_time = microtime(true);
        
        try {
            require_once plugin_dir_path(__FILE__) . 'content-sync.php';
            $sync = new DCB_Content_Sync();
            
            $stats = $sync->sync_all_posts('changed');
            
            $elapsed = round(microtime(true) - $start_time, 2);
            
            error_log(sprintf(
                'DCB Content Sync: Processed %d posts, Extracted %d FAQs, Errors %d (%.2fs)',
                $stats['processed'],
                $stats['faqs_extracted'],
                $stats['errors'],
                $elapsed
            ));
            
            // Store stats
            update_option('dcb_last_content_sync', [
                'timestamp' => current_time('mysql'),
                'type' => 'changed',
                'stats' => $stats,
                'duration' => $elapsed
            ]);
            
        } catch (Exception $e) {
            error_log('DCB Content Sync ERROR: ' . $e->getMessage());
        }
    }
    
    /**
     * Cron Job 3: Weekly Full Sync (Sunday 04:00)
     * Full sync of all published posts/pages
     */
    public static function weekly_full_sync() {
        $start_time = microtime(true);
        
        try {
            require_once plugin_dir_path(__FILE__) . 'content-sync.php';
            $sync = new DCB_Content_Sync();
            
            $stats = $sync->sync_all_posts('full');
            
            $elapsed = round(microtime(true) - $start_time, 2);
            
            error_log(sprintf(
                'DCB Full Sync: Processed %d posts, Extracted %d FAQs, Errors %d (%.2fs)',
                $stats['processed'],
                $stats['faqs_extracted'],
                $stats['errors'],
                $elapsed
            ));
            
            // Store stats
            update_option('dcb_last_full_sync', [
                'timestamp' => current_time('mysql'),
                'stats' => $stats,
                'duration' => $elapsed
            ]);
            
        } catch (Exception $e) {
            error_log('DCB Full Sync ERROR: ' . $e->getMessage());
        }
    }
    
    /**
     * Cron Job 4: Weekly Compliance Report (Sunday 03:00)
     * Generates compliance report and sends email to admin
     */
    public static function weekly_compliance_report() {
        $start_time = microtime(true);
        
        try {
            require_once plugin_dir_path(__FILE__) . 'retention-engine.php';
            $engine = new DCB_Retention_Engine();
            
            // Generate report for last 7 days
            $report = $engine->generate_compliance_report(
                date('Y-m-d', strtotime('-7 days')),
                date('Y-m-d')
            );
            
            // Send email to admin
            $admin_email = get_option('admin_email');
            $site_name = get_bloginfo('name');
            
            $subject = sprintf('[%s] Wöchentlicher Compliance-Report - Dual Chatbot', $site_name);
            $message = self::generate_email_html($report);
            
            $headers = [
                'Content-Type: text/html; charset=UTF-8',
                'From: ' . $site_name . ' <' . $admin_email . '>'
            ];
            
            $sent = wp_mail($admin_email, $subject, $message, $headers);
            
            $elapsed = round(microtime(true) - $start_time, 2);
            
            error_log(sprintf(
                'DCB Compliance Report: Email %s to %s (%.2fs)',
                $sent ? 'SENT' : 'FAILED',
                $admin_email,
                $elapsed
            ));
            
            // Store report
            update_option('dcb_last_compliance_report', [
                'timestamp' => current_time('mysql'),
                'report' => $report,
                'email_sent' => $sent,
                'duration' => $elapsed
            ]);
            
        } catch (Exception $e) {
            error_log('DCB Compliance Report ERROR: ' . $e->getMessage());
        }
    }
    
    /**
     * Cron Job 5: Monthly Audit (1st day 04:00)
     * Comprehensive compliance audit for the entire month
     */
    public static function monthly_audit() {
        global $wpdb;
        $start_time = microtime(true);
        
        try {
            require_once plugin_dir_path(__FILE__) . 'retention-engine.php';
            $engine = new DCB_Retention_Engine();
            
            // Generate monthly report
            $report = $engine->generate_compliance_report(
                date('Y-m-01', strtotime('last month')), // First day of last month
                date('Y-m-t', strtotime('last month'))   // Last day of last month
            );
            
            // Store in audit log
            $audit_table = $wpdb->prefix . 'chatbot_audit_log';
            $wpdb->insert($audit_table, [
                'action_type' => 'audit_report',
                'resource_type' => 'compliance',
                'resource_id' => null,
                'performed_by' => 0, // System
                'ip_address' => '127.0.0.1',
                'user_agent' => 'WP Cron',
                'after_state' => wp_json_encode($report),
                'compliance_flag' => 'Monthly Audit',
                'created_at' => current_time('mysql')
            ]);
            
            $elapsed = round(microtime(true) - $start_time, 2);
            
            error_log(sprintf(
                'DCB Monthly Audit: Compliance Score %d%%, Issues %d (%.2fs)',
                $report['compliance_score'],
                count($report['issues']),
                $elapsed
            ));
            
            // Store audit result
            update_option('dcb_last_monthly_audit', [
                'timestamp' => current_time('mysql'),
                'compliance_score' => $report['compliance_score'],
                'issues' => $report['issues'],
                'duration' => $elapsed
            ]);
            
        } catch (Exception $e) {
            error_log('DCB Monthly Audit ERROR: ' . $e->getMessage());
        }
    }
    
    /**
     * Generate HTML email for compliance report
     *
     * @param array $report Compliance report data
     * @return string HTML email content
     */
    private static function generate_email_html($report) {
        $site_name = get_bloginfo('name');
        $site_url = get_site_url();
        
        $html = '
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; line-height: 1.6; color: #333; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
        .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; text-align: center; border-radius: 8px 8px 0 0; }
        .content { background: #f9fafb; padding: 30px; border-radius: 0 0 8px 8px; }
        .metric-box { background: white; border-left: 4px solid #667eea; padding: 15px; margin: 15px 0; border-radius: 4px; }
        .metric-label { font-size: 12px; color: #6b7280; text-transform: uppercase; font-weight: 600; }
        .metric-value { font-size: 24px; font-weight: bold; color: #111827; }
        .score { font-size: 48px; font-weight: bold; }
        .score.good { color: #10b981; }
        .score.warning { color: #f59e0b; }
        .score.critical { color: #ef4444; }
        table { width: 100%; border-collapse: collapse; background: white; margin: 20px 0; }
        th { background: #f3f4f6; padding: 12px; text-align: left; font-size: 12px; text-transform: uppercase; color: #6b7280; }
        td { padding: 12px; border-bottom: 1px solid #e5e7eb; }
        .footer { text-align: center; padding: 20px; color: #6b7280; font-size: 12px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1 style="margin: 0;">🔒 Compliance-Report</h1>
            <p style="margin: 10px 0 0 0; opacity: 0.9;">' . esc_html($site_name) . '</p>
        </div>
        
        <div class="content">
            <h2>Wöchentlicher Compliance-Bericht</h2>
            <p><strong>Zeitraum:</strong> ' . esc_html($report['date_range']['start']) . ' bis ' . esc_html($report['date_range']['end']) . '</p>
            
            <div style="text-align: center; margin: 30px 0;">
                <div class="metric-label">Compliance-Score</div>
                <div class="score ' . ($report['compliance_score'] >= 90 ? 'good' : ($report['compliance_score'] >= 70 ? 'warning' : 'critical')) . '">' . $report['compliance_score'] . '%</div>
            </div>
            
            <h3>Zusammenfassung</h3>
            <div class="metric-box">
                <div class="metric-label">Datensätze gesamt</div>
                <div class="metric-value">' . number_format($report['summary']['total_records']) . '</div>
            </div>
            
            <div class="metric-box">
                <div class="metric-label">Aktive Policies</div>
                <div class="metric-value">' . number_format($report['summary']['active_records']) . '</div>
            </div>
            
            <div class="metric-box">
                <div class="metric-label">Legal Holds</div>
                <div class="metric-value">' . number_format($report['summary']['legal_holds']) . '</div>
            </div>
            
            <div class="metric-box">
                <div class="metric-label">Geplante Löschungen</div>
                <div class="metric-value">' . number_format($report['summary']['scheduled_deletions']) . '</div>
            </div>
            
            <div class="metric-box">
                <div class="metric-label">Durchgeführte Löschungen</div>
                <div class="metric-value">' . number_format($report['summary']['executed_deletions']) . '</div>
            </div>
            
            <h3>Aufbewahrung nach Kategorie</h3>
            <table>
                <thead>
                    <tr>
                        <th>Kategorie</th>
                        <th>Gesamt</th>
                        <th>Aktiv</th>
                        <th>Abgelaufen</th>
                    </tr>
                </thead>
                <tbody>';
        
        foreach ($report['breakdown'] as $cat) {
            $html .= '<tr>
                        <td>' . esc_html($cat['retention_category']) . '</td>
                        <td>' . number_format($cat['count']) . '</td>
                        <td>' . number_format($cat['active']) . '</td>
                        <td>' . number_format($cat['expired']) . '</td>
                    </tr>';
        }
        
        $html .= '
                </tbody>
            </table>';
        
        if (!empty($report['issues'])) {
            $html .= '
            <h3 style="color: #ef4444;">⚠️ Erkannte Probleme</h3>
            <ul style="background: #fee2e2; padding: 15px 15px 15px 35px; border-radius: 4px; color: #991b1b;">';
            
            foreach ($report['issues'] as $issue) {
                $html .= '<li>' . esc_html($issue) . '</li>';
            }
            
            $html .= '
            </ul>';
        } else {
            $html .= '
            <div style="background: #d1fae5; padding: 15px; border-radius: 4px; color: #065f46;">
                ✅ <strong>Keine Compliance-Probleme erkannt!</strong>
            </div>';
        }
        
        $html .= '
        </div>
        
        <div class="footer">
            <p>Dieser Report wurde automatisch generiert von <strong>Dual Chatbot Plugin</strong></p>
            <p><a href="' . esc_url(admin_url('admin.php?page=dual-chatbot-settings&tab=privacy')) . '">Admin-Dashboard öffnen</a></p>
            <p style="margin-top: 20px;">' . esc_html($site_name) . ' • ' . date('d.m.Y H:i') . '</p>
        </div>
    </div>
</body>
</html>';
        
        return $html;
    }
    
    /**
     * Get next run time for a cron job
     *
     * @param string $time Time in H:i format (e.g., '02:00')
     * @param string $day Optional day string (e.g., 'Sunday', 'first day of next month')
     * @return int Unix timestamp
     */
    private static function get_next_run_time($time, $day = 'tomorrow') {
        $datetime = new DateTime($day, wp_timezone());
        list($hour, $minute) = explode(':', $time);
        $datetime->setTime((int)$hour, (int)$minute, 0);
        
        // If time has passed today, move to next occurrence
        if ($datetime->getTimestamp() < current_time('timestamp')) {
            if ($day === 'tomorrow') {
                $datetime->modify('+1 day');
            } elseif (strpos($day, 'Sunday') !== false) {
                $datetime->modify('next Sunday');
            } elseif (strpos($day, 'month') !== false) {
                $datetime->modify('first day of next month');
            }
        }
        
        return $datetime->getTimestamp();
    }
    
    /**
     * Get status of all cron jobs
     *
     * @return array Status information
     */
    public static function get_status() {
        $jobs = [
            'dcb_daily_retention_check' => 'Daily Retention Check (02:00)',
            'dcb_daily_content_sync' => 'Daily Content Sync (03:00)',
            'dcb_weekly_full_sync' => 'Weekly Full Sync (Sunday 04:00)',
            'dcb_weekly_compliance_report' => 'Weekly Compliance Report (Sunday 03:00)',
            'dcb_monthly_audit' => 'Monthly Audit (1st day 04:00)'
        ];
        
        $status = [];
        
        foreach ($jobs as $hook => $name) {
            $next_run = wp_next_scheduled($hook);
            
            $status[] = [
                'hook' => $hook,
                'name' => $name,
                'scheduled' => $next_run !== false,
                'next_run' => $next_run ? date('Y-m-d H:i:s', $next_run) : 'Not scheduled',
                'next_run_relative' => $next_run ? human_time_diff($next_run) : 'N/A'
            ];
        }
        
        return $status;
    }
}

// Initialize cron hooks
DCB_Cron_Manager::init();
