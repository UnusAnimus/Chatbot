<?php
/**
 * Export Worker for Chat Data Exports
 * 
 * Handles asynchronous export generation (PDF, JSON, CSV) and ZIP packaging.
 * Exports are stored temporarily in wp-content/uploads/chatbot-exports/ 
 * and automatically deleted after 24 hours.
 * 
 * @package Dual_Chatbot_Plugin
 */

if (!defined('ABSPATH')) {
    exit;
}

class DCB_Export_Worker {
    
    /**
     * Export storage directory (relative to uploads)
     */
    const EXPORT_DIR = 'chatbot-exports';
    
    /**
     * Maximum export TTL (24 hours)
     */
    const EXPORT_TTL = 86400; // 24h in seconds
    
    /**
     * Start an async export job
     * 
     * @param int $user_id Target user ID
     * @param string $format Export format (pdf|json|csv)
     * @param string|null $date_from Optional start date (Y-m-d)
     * @param string|null $date_to Optional end date (Y-m-d)
     * @param bool $mark_as_legal Mark data as legally relevant (7y retention, BAO §132)
     * @return array Job info ['job_id' => string, 'status' => string]
     */
    public static function start_export(int $user_id, string $format, ?string $date_from = null, ?string $date_to = null, bool $mark_as_legal = false): array {
        $job_id = wp_generate_uuid4();
        
        // Store job meta in transient (expires in 48h)
        $job_data = [
            'job_id' => $job_id,
            'user_id' => $user_id,
            'format' => $format,
            'date_from' => $date_from,
            'date_to' => $date_to,
            'mark_as_legal' => $mark_as_legal,
            'status' => 'queued',
            'progress' => 0,
            'created_at' => current_time('mysql'),
            'file_path' => null,
            'file_url' => null,
            'expires_at' => null,
        ];
        
        set_transient('dcb_export_job_' . $job_id, $job_data, 48 * HOUR_IN_SECONDS);
        
        // Schedule immediate action (via wp_schedule_single_event or Action Scheduler if available)
        if (function_exists('as_schedule_single_action')) {
            as_schedule_single_action(time(), 'dcb_process_export', [$job_id]);
        } else {
            wp_schedule_single_event(time(), 'dcb_process_export', [$job_id]);
        }
        
        return $job_data;
    }
    
    /**
     * Process export job (called by cron/action scheduler)
     * 
     * @param string $job_id
     */
    public static function process_export(string $job_id): void {
        $job_data = get_transient('dcb_export_job_' . $job_id);
        
        if (!$job_data || !is_array($job_data)) {
            error_log("[DCB Export] Job {$job_id} not found");
            return;
        }
        
        // Update status to processing
        $job_data['status'] = 'processing';
        $job_data['progress'] = 10;
        set_transient('dcb_export_job_' . $job_id, $job_data, 48 * HOUR_IN_SECONDS);
        
        try {
            $user_id = intval($job_data['user_id']);
            $format = sanitize_text_field($job_data['format']);
            $date_from = $job_data['date_from'];
            $date_to = $job_data['date_to'];
            $mark_as_legal = !empty($job_data['mark_as_legal']);
            
            // If mark_as_legal flag is set, mark all affected data as legally relevant
            if ($mark_as_legal) {
                self::mark_data_as_legal($user_id, $date_from, $date_to);
            }
            
            // Fetch data
            $job_data['progress'] = 30;
            set_transient('dcb_export_job_' . $job_id, $job_data, 48 * HOUR_IN_SECONDS);
            
            $data = self::fetch_user_chat_data($user_id, $date_from, $date_to);
            
            // Generate file
            $job_data['progress'] = 60;
            set_transient('dcb_export_job_' . $job_id, $job_data, 48 * HOUR_IN_SECONDS);
            
            $file_path = self::generate_export_file($user_id, $format, $data, $job_id);
            
            // Create ZIP
            $job_data['progress'] = 80;
            set_transient('dcb_export_job_' . $job_id, $job_data, 48 * HOUR_IN_SECONDS);
            
            $zip_path = self::create_zip($file_path, $user_id, $job_id);
            
            // Generate download URL
            $upload_dir = wp_upload_dir();
            $relative_path = str_replace($upload_dir['basedir'], '', $zip_path);
            $file_url = $upload_dir['baseurl'] . $relative_path;
            
            // Update job: completed
            $job_data['status'] = 'completed';
            $job_data['progress'] = 100;
            $job_data['file_path'] = $zip_path;
            $job_data['file_url'] = $file_url;
            $job_data['expires_at'] = gmdate('Y-m-d H:i:s', time() + self::EXPORT_TTL);
            $job_data['completed_at'] = current_time('mysql');
            
            set_transient('dcb_export_job_' . $job_id, $job_data, 48 * HOUR_IN_SECONDS);
            
        } catch (\Throwable $e) {
            error_log("[DCB Export] Job {$job_id} failed: " . $e->getMessage());
            $job_data['status'] = 'failed';
            $job_data['error'] = $e->getMessage();
            set_transient('dcb_export_job_' . $job_id, $job_data, 48 * HOUR_IN_SECONDS);
        }
    }
    
    /**
     * Fetch user chat data from database
     * 
     * @param int $user_id
     * @param string|null $date_from
     * @param string|null $date_to
     * @return array
     */
    private static function fetch_user_chat_data(int $user_id, ?string $date_from, ?string $date_to): array {
        global $wpdb;
        $history_table = $wpdb->prefix . 'chatbot_history';
        $sessions_table = $wpdb->prefix . 'chatbot_sessions';
        
        // Build query with optional date filters
        $where = "h.user_id = %d";
        $params = [$user_id];
        
        if ($date_from) {
            $where .= " AND h.timestamp >= %s";
            $params[] = $date_from . ' 00:00:00';
        }
        
        if ($date_to) {
            $where .= " AND h.timestamp <= %s";
            $params[] = $date_to . ' 23:59:59';
        }
        
        $query = "SELECT h.*, s.title as session_title, s.context
                  FROM {$history_table} h
                  LEFT JOIN {$sessions_table} s ON h.session_id = s.session_id
                  WHERE {$where}
                  ORDER BY h.timestamp ASC";
        
        $sql = $wpdb->prepare($query, $params);
        $messages = $wpdb->get_results($sql, ARRAY_A);
        
        // Group by session
        $sessions = [];
        foreach ($messages as $msg) {
            $sid = $msg['session_id'];
            if (!isset($sessions[$sid])) {
                $sessions[$sid] = [
                    'session_id' => $sid,
                    'title' => $msg['session_title'] ?: 'Session ' . $sid,
                    'context' => $msg['context'] ?: 'faq',
                    'messages' => [],
                ];
            }
            $sessions[$sid]['messages'][] = [
                'id' => $msg['id'],
                'sender' => $msg['sender'],
                'content' => $msg['message_content'],
                'timestamp' => $msg['timestamp'],
            ];
        }
        
        return [
            'user_id' => $user_id,
            'export_date' => current_time('mysql'),
            'date_from' => $date_from,
            'date_to' => $date_to,
            'sessions' => array_values($sessions),
            'total_messages' => count($messages),
            'total_sessions' => count($sessions),
        ];
    }
    
    /**
     * Generate export file (PDF, JSON, or CSV)
     * 
     * @param int $user_id
     * @param string $format
     * @param array $data
     * @param string $job_id
     * @return string File path
     */
    private static function generate_export_file(int $user_id, string $format, array $data, string $job_id): string {
        $upload_dir = wp_upload_dir();
        $export_dir = $upload_dir['basedir'] . '/' . self::EXPORT_DIR;
        
        // Create export directory if not exists
        if (!file_exists($export_dir)) {
            wp_mkdir_p($export_dir);
            
            // Create .htaccess for security
            file_put_contents(
                $export_dir . '/.htaccess',
                "# Protect export directory\nOrder deny,allow\nDeny from all\n"
            );
        }
        
        $timestamp = gmdate('Ymd-His');
        
        switch ($format) {
            case 'json':
                return self::generate_json($export_dir, $user_id, $timestamp, $data);
            
            case 'csv':
                return self::generate_csv($export_dir, $user_id, $timestamp, $data);
            
            case 'pdf':
                return self::generate_pdf($export_dir, $user_id, $timestamp, $data);
            
            default:
                throw new \Exception("Unsupported format: {$format}");
        }
    }
    
    /**
     * Generate JSON export
     */
    private static function generate_json(string $dir, int $user_id, string $timestamp, array $data): string {
        $filename = "chat-export-{$user_id}-{$timestamp}.json";
        $filepath = $dir . '/' . $filename;
        
        file_put_contents($filepath, wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        
        return $filepath;
    }
    
    /**
     * Generate CSV export
     */
    private static function generate_csv(string $dir, int $user_id, string $timestamp, array $data): string {
        $filename = "chat-export-{$user_id}-{$timestamp}.csv";
        $filepath = $dir . '/' . $filename;
        
        $fp = fopen($filepath, 'w');
        
        // UTF-8 BOM for Excel compatibility
        fwrite($fp, "\xEF\xBB\xBF");
        
        // Header
        fputcsv($fp, ['Session ID', 'Session Title', 'Context', 'Message ID', 'Sender', 'Content', 'Timestamp']);
        
        // Data rows
        foreach ($data['sessions'] as $session) {
            foreach ($session['messages'] as $msg) {
                fputcsv($fp, [
                    $session['session_id'],
                    $session['title'],
                    $session['context'],
                    $msg['id'],
                    $msg['sender'],
                    $msg['content'],
                    $msg['timestamp'],
                ]);
            }
        }
        
        fclose($fp);
        
        return $filepath;
    }
    
    /**
     * Generate PDF export (simplified HTML-to-PDF via TCPDF if available, fallback to HTML)
     */
    private static function generate_pdf(string $dir, int $user_id, string $timestamp, array $data): string {
        $filename = "chat-export-{$user_id}-{$timestamp}.pdf";
        $filepath = $dir . '/' . $filename;
        
        // Check if TCPDF is available
        if (class_exists('TCPDF')) {
            return self::generate_pdf_tcpdf($filepath, $data);
        }
        
        // Fallback: generate HTML file
        $html_filename = "chat-export-{$user_id}-{$timestamp}.html";
        $html_filepath = $dir . '/' . $html_filename;
        
        $html = self::generate_html_export($data);
        file_put_contents($html_filepath, $html);
        
        return $html_filepath;
    }
    
    /**
     * Generate PDF using TCPDF
     */
    private static function generate_pdf_tcpdf(string $filepath, array $data): string {
        require_once(ABSPATH . 'wp-content/plugins/dual-chatbot-plugin/vendor/autoload.php');
        
        $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->SetCreator('Dual Chatbot Plugin');
        $pdf->SetAuthor('Dual Chatbot');
        $pdf->SetTitle('Chat Export User ' . $data['user_id']);
        
        $pdf->AddPage();
        
        // Title
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, 'Chat Export', 0, 1, 'C');
        
        // Meta
        $pdf->SetFont('helvetica', '', 10);
        $pdf->Cell(0, 5, 'User ID: ' . $data['user_id'], 0, 1);
        $pdf->Cell(0, 5, 'Export Date: ' . $data['export_date'], 0, 1);
        $pdf->Cell(0, 5, 'Total Sessions: ' . $data['total_sessions'], 0, 1);
        $pdf->Cell(0, 5, 'Total Messages: ' . $data['total_messages'], 0, 1);
        $pdf->Ln(5);
        
        // Sessions
        foreach ($data['sessions'] as $session) {
            $pdf->SetFont('helvetica', 'B', 12);
            $pdf->Cell(0, 8, $session['title'], 0, 1);
            
            $pdf->SetFont('helvetica', 'I', 9);
            $pdf->Cell(0, 5, 'Session ID: ' . $session['session_id'] . ' | Context: ' . $session['context'], 0, 1);
            $pdf->Ln(2);
            
            // Messages
            foreach ($session['messages'] as $msg) {
                $pdf->SetFont('helvetica', 'B', 10);
                $label = $msg['sender'] === 'user' ? 'User' : 'Bot';
                $pdf->Cell(30, 5, $label . ':', 0, 0);
                
                $pdf->SetFont('helvetica', '', 9);
                $pdf->MultiCell(0, 5, $msg['content'], 0, 'L');
                
                $pdf->SetFont('helvetica', 'I', 8);
                $pdf->Cell(0, 4, $msg['timestamp'], 0, 1, 'R');
                $pdf->Ln(2);
            }
            
            $pdf->Ln(5);
        }
        
        $pdf->Output($filepath, 'F');
        
        return $filepath;
    }
    
    /**
     * Generate HTML export (fallback for PDF)
     */
    private static function generate_html_export(array $data): string {
        ob_start();
        ?>
        <!DOCTYPE html>
        <html lang="de">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Chat Export - User <?php echo esc_html($data['user_id']); ?></title>
            <style>
                body { font-family: Arial, sans-serif; margin: 20px; line-height: 1.6; }
                h1 { color: #333; }
                .meta { background: #f0f0f0; padding: 10px; margin: 20px 0; border-radius: 5px; }
                .session { margin: 30px 0; padding: 15px; border: 1px solid #ddd; border-radius: 5px; }
                .session-title { font-weight: bold; font-size: 1.2em; margin-bottom: 10px; }
                .message { margin: 10px 0; padding: 10px; border-left: 3px solid #10a37f; }
                .message.user { border-left-color: #3b82f6; }
                .message-sender { font-weight: bold; }
                .message-timestamp { font-size: 0.9em; color: #666; }
            </style>
        </head>
        <body>
            <h1>Chat Export</h1>
            
            <div class="meta">
                <p><strong>User ID:</strong> <?php echo esc_html($data['user_id']); ?></p>
                <p><strong>Export Date:</strong> <?php echo esc_html($data['export_date']); ?></p>
                <p><strong>Date Range:</strong> 
                    <?php 
                    if ($data['date_from'] || $data['date_to']) {
                        echo esc_html($data['date_from'] ?: 'start') . ' bis ' . esc_html($data['date_to'] ?: 'now');
                    } else {
                        echo 'Alle Daten';
                    }
                    ?>
                </p>
                <p><strong>Total Sessions:</strong> <?php echo esc_html($data['total_sessions']); ?></p>
                <p><strong>Total Messages:</strong> <?php echo esc_html($data['total_messages']); ?></p>
            </div>
            
            <?php foreach ($data['sessions'] as $session): ?>
                <div class="session">
                    <div class="session-title"><?php echo esc_html($session['title']); ?></div>
                    <div style="font-size: 0.9em; color: #666;">
                        Session ID: <?php echo esc_html($session['session_id']); ?> | 
                        Context: <?php echo esc_html($session['context']); ?>
                    </div>
                    <hr style="margin: 10px 0;">
                    
                    <?php foreach ($session['messages'] as $msg): ?>
                        <div class="message <?php echo esc_attr($msg['sender']); ?>">
                            <div class="message-sender">
                                <?php echo $msg['sender'] === 'user' ? 'User' : 'Bot'; ?>:
                            </div>
                            <div><?php echo nl2br(esc_html($msg['content'])); ?></div>
                            <div class="message-timestamp"><?php echo esc_html($msg['timestamp']); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </body>
        </html>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Create ZIP archive
     * 
     * @param string $file_path Source file path
     * @param int $user_id
     * @param string $job_id
     * @return string ZIP file path
     */
    private static function create_zip(string $file_path, int $user_id, string $job_id): string {
        $upload_dir = wp_upload_dir();
        $export_dir = $upload_dir['basedir'] . '/' . self::EXPORT_DIR;
        
        $timestamp = gmdate('Ymd');
        $zip_filename = "chat-export-{$user_id}-{$timestamp}.zip";
        $zip_path = $export_dir . '/' . $zip_filename;
        
        $zip = new \ZipArchive();
        
        if ($zip->open($zip_path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \Exception("Failed to create ZIP archive");
        }
        
        $zip->addFile($file_path, basename($file_path));
        
        // Add README
        $readme = "Dual Chatbot Chat Export\n\n";
        $readme .= "User ID: {$user_id}\n";
        $readme .= "Export Date: " . current_time('mysql') . "\n";
        $readme .= "Job ID: {$job_id}\n\n";
        $readme .= "This export expires 24 hours after generation.\n";
        
        $zip->addFromString('README.txt', $readme);
        
        $zip->close();
        
        // Delete source file (keep only ZIP)
        @unlink($file_path);
        
        return $zip_path;
    }
    
    /**
     * Get job status
     * 
     * @param string $job_id
     * @return array|null
     */
    public static function get_job_status(string $job_id): ?array {
        return get_transient('dcb_export_job_' . $job_id) ?: null;
    }
    
    /**
     * Cleanup expired exports (called by daily cron)
     */
    public static function cleanup_expired_exports(): void {
        $upload_dir = wp_upload_dir();
        $export_dir = $upload_dir['basedir'] . '/' . self::EXPORT_DIR;
        
        if (!is_dir($export_dir)) {
            return;
        }
        
        $files = glob($export_dir . '/chat-export-*.zip');
        $now = time();
        $deleted = 0;
        
        foreach ($files as $file) {
            $mtime = filemtime($file);
            
            // Delete if older than 24h
            if ($mtime && ($now - $mtime) > self::EXPORT_TTL) {
                @unlink($file);
                $deleted++;
            }
        }
        
        if ($deleted > 0) {
            error_log("[DCB Export] Cleaned up {$deleted} expired export files");
        }
    }
    
    /**
     * Mark user data as legally relevant (BAO §132: 7 years retention)
     * 
     * Sets retention_category='legal' for all messages and is_legal_relevant=1 for sessions
     * within the specified date range (or all user data if no dates provided).
     * 
     * @param int $user_id User ID
     * @param string|null $date_from Start date (Y-m-d) or null for all
     * @param string|null $date_to End date (Y-m-d) or null for all
     */
    private static function mark_data_as_legal(int $user_id, ?string $date_from, ?string $date_to): void {
        global $wpdb;
        $history = $wpdb->prefix . 'chatbot_history';
        $sessions = $wpdb->prefix . 'chatbot_sessions';
        
        // Build date filter
        $date_from_sql = $date_from ? $date_from . ' 00:00:00' : '1970-01-01 00:00:00';
        $date_to_sql = $date_to ? $date_to . ' 23:59:59' : '2099-12-31 23:59:59';
        
        // Mark messages as legal (7 years retention per §132 BAO)
        $messages_updated = $wpdb->query($wpdb->prepare(
            "UPDATE `$history` 
             SET retention_category = 'legal' 
             WHERE user_id = %d 
               AND `timestamp` BETWEEN %s AND %s",
            $user_id,
            $date_from_sql,
            $date_to_sql
        ));
        
        // Mark all user sessions as legal relevant
        $sessions_updated = $wpdb->query($wpdb->prepare(
            "UPDATE `$sessions` 
             SET is_legal_relevant = 1 
             WHERE user_id = %d",
            $user_id
        ));
        
        error_log(sprintf(
            "[DCB Export] Marked user %d data as legal (BAO §132): %d messages, %d sessions (date range: %s to %s)",
            $user_id,
            $messages_updated ?: 0,
            $sessions_updated ?: 0,
            $date_from ?: 'all',
            $date_to ?: 'now'
        ));
    }
}

// Register cron hooks
add_action('dcb_process_export', ['DCB_Export_Worker', 'process_export']);
add_action('dual_chatbot_daily_maintenance', ['DCB_Export_Worker', 'cleanup_expired_exports']);
