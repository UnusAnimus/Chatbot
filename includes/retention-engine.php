<?php
/**
 * Retention & Compliance Engine
 *
 * Implements Austrian law & DSGVO compliance for data retention:
 * - §132 BAO: 7 years for accounting records
 * - §1486 ABGB: 3 years for legal records
 * - DSGVO Art. 17: Operational data (30-210 days)
 *
 * Features:
 * - Automatic categorization of chat logs
 * - Legal hold management for litigation
 * - Compliance reporting for authorities
 * - Scheduled batch deletions
 *
 * @package DualChatbot
 * @since 1.1.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class DCB_Retention_Engine {
    
    /**
     * @var array Retention categories with days
     */
    const RETENTION_CATEGORIES = [
        'accounting' => [
            'days' => 2555, // 7 years
            'legal_basis' => '§132 BAO',
            'description' => 'Buchhaltungsunterlagen',
            'keywords' => ['rechnung', 'zahlung', 'beitrag', 'spende', 'überweisung', 'betrag', 'euro', 'bezahlt']
        ],
        'legal' => [
            'days' => 1095, // 3 years
            'legal_basis' => '§1486 ABGB',
            'description' => 'Rechtsunterlagen',
            'keywords' => ['beschwerde', 'kündigung', 'anwalt', 'gericht', 'klage', 'rechtlich', 'vertrag', 'vereinbarung']
        ],
        'operational_member' => [
            'days' => 210, // 7 months
            'legal_basis' => 'DSGVO Art. 17',
            'description' => 'Mitglieder-Chats',
            'keywords' => []
        ],
        'operational_guest' => [
            'days' => 30, // 30 days
            'legal_basis' => 'DSGVO Art. 17',
            'description' => 'Gäste-Chats',
            'keywords' => []
        ],
        'operational_general' => [
            'days' => 90, // 90 days
            'legal_basis' => 'DSGVO Art. 17',
            'description' => 'Allgemeine Anfragen',
            'keywords' => []
        ],
        'temporary' => [
            'days' => 7, // 7 days
            'legal_basis' => 'Internes Datenmanagement',
            'description' => 'Test-Daten',
            'keywords' => ['test', 'demo', 'beispiel']
        ]
    ];
    
    /**
     * @var wpdb
     */
    private $wpdb;
    
    /**
     * Constructor
     */
    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
    }
    
    /**
     * Automatically categorize and create retention policy for a chat log
     *
     * @param int $chat_id Chat log ID
     * @return bool Success
     */
    public function create_policy_for_chat($chat_id) {
        // Get chat log
        $history_table = $this->wpdb->prefix . 'chatbot_history';
        $chat = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM $history_table WHERE id = %d",
            $chat_id
        ), ARRAY_A);
        
        if (!$chat) {
            return false;
        }
        
        // Determine category
        $category = $this->categorize_chat($chat);
        
        // Calculate retention date
        $retention_days = self::RETENTION_CATEGORIES[$category]['days'];
        $retention_until = date('Y-m-d', strtotime("+$retention_days days", strtotime($chat['created_at'])));
        
        // Create policy
        $policy_table = $this->wpdb->prefix . 'chatbot_retention_policies';
        $result = $this->wpdb->insert($policy_table, [
            'record_type' => 'chat_log',
            'record_id' => $chat_id,
            'retention_category' => $category,
            'retention_days' => $retention_days,
            'retention_until' => $retention_until,
            'user_id' => $chat['user_id'] ?? null,
            'created_at' => current_time('mysql')
        ]);
        
        // Create audit log entry
        if ($result) {
            $this->log_audit('create', 'retention_policy', $this->wpdb->insert_id, [
                'record_type' => 'chat_log',
                'record_id' => $chat_id,
                'category' => $category,
                'retention_until' => $retention_until
            ]);
        }
        
        return $result !== false;
    }
    
    /**
     * Categorize chat based on content analysis
     *
     * @param array $chat Chat log record
     * @return string Category key
     */
    private function categorize_chat($chat) {
        $message = mb_strtolower($chat['message'] ?? '', 'UTF-8');
        $response = mb_strtolower($chat['response'] ?? '', 'UTF-8');
        $full_text = $message . ' ' . $response;
        
        // Check for accounting keywords
        $accounting_matches = 0;
        foreach (self::RETENTION_CATEGORIES['accounting']['keywords'] as $keyword) {
            if (strpos($full_text, $keyword) !== false) {
                $accounting_matches++;
            }
        }
        
        if ($accounting_matches >= 2) {
            return 'accounting';
        }
        
        // Check for legal keywords
        $legal_matches = 0;
        foreach (self::RETENTION_CATEGORIES['legal']['keywords'] as $keyword) {
            if (strpos($full_text, $keyword) !== false) {
                $legal_matches++;
            }
        }
        
        if ($legal_matches >= 2) {
            return 'legal';
        }
        
        // Check for temporary/test data
        foreach (self::RETENTION_CATEGORIES['temporary']['keywords'] as $keyword) {
            if (strpos($full_text, $keyword) !== false) {
                return 'temporary';
            }
        }
        
        // Default: based on user status
        $user_id = $chat['user_id'] ?? 0;
        
        if ($user_id > 0) {
            // Check if user has active membership (you may need to adjust this)
            $user = get_userdata($user_id);
            if ($user && in_array('subscriber', $user->roles)) {
                return 'operational_member';
            }
        }
        
        return 'operational_guest';
    }
    
    /**
     * Apply legal hold to records
     *
     * @param array  $record_ids Array of record IDs
     * @param string $record_type Record type (chat_log, etc.)
     * @param string $reason Reason for hold
     * @param string $until Optional expiry date (Y-m-d)
     * @return int Number of records affected
     */
    public function apply_legal_hold($record_ids, $record_type, $reason, $until = null) {
        $policy_table = $this->wpdb->prefix . 'chatbot_retention_policies';
        $user_id = get_current_user_id();
        
        $updated = 0;
        
        foreach ($record_ids as $record_id) {
            $result = $this->wpdb->update(
                $policy_table,
                [
                    'legal_hold' => 1,
                    'legal_hold_reason' => $reason,
                    'legal_hold_by' => $user_id,
                    'legal_hold_until' => $until,
                    'updated_at' => current_time('mysql')
                ],
                [
                    'record_type' => $record_type,
                    'record_id' => $record_id
                ]
            );
            
            if ($result !== false) {
                $updated++;
                
                // Audit log
                $this->log_audit('legal_hold_apply', 'retention_policy', $record_id, [
                    'reason' => $reason,
                    'until' => $until
                ], 'VereinsG');
            }
        }
        
        return $updated;
    }
    
    /**
     * Release legal hold from records
     *
     * @param array  $record_ids Array of record IDs
     * @param string $record_type Record type
     * @return int Number of records affected
     */
    public function release_legal_hold($record_ids, $record_type) {
        $policy_table = $this->wpdb->prefix . 'chatbot_retention_policies';
        
        $updated = 0;
        
        foreach ($record_ids as $record_id) {
            $result = $this->wpdb->update(
                $policy_table,
                [
                    'legal_hold' => 0,
                    'legal_hold_reason' => null,
                    'legal_hold_by' => null,
                    'legal_hold_until' => null,
                    'updated_at' => current_time('mysql')
                ],
                [
                    'record_type' => $record_type,
                    'record_id' => $record_id
                ]
            );
            
            if ($result !== false) {
                $updated++;
                
                // Audit log
                $this->log_audit('legal_hold_release', 'retention_policy', $record_id, [
                    'released_by' => get_current_user_id()
                ], 'VereinsG');
            }
        }
        
        return $updated;
    }
    
    /**
     * Schedule deletions for expired records
     *
     * @return int Number of records scheduled
     */
    public function schedule_deletions() {
        $policy_table = $this->wpdb->prefix . 'chatbot_retention_policies';
        
        // Try stored procedure first
        $result = $this->wpdb->get_row("CALL dcb_schedule_retention_deletions()", ARRAY_A);
        
        if ($result && isset($result['scheduled_count'])) {
            return (int)$result['scheduled_count'];
        }
        
        // Fallback to manual query
        $scheduled = $this->wpdb->query("
            UPDATE $policy_table
            SET deletion_scheduled = DATE_ADD(NOW(), INTERVAL 1 HOUR)
            WHERE retention_until <= CURDATE()
                AND legal_hold = 0
                AND deletion_scheduled IS NULL
                AND deletion_executed IS NULL
            LIMIT 100
        ");
        
        return $scheduled !== false ? $scheduled : 0;
    }
    
    /**
     * Execute scheduled deletions
     *
     * @return array Stats with deleted counts per type
     */
    public function execute_deletions() {
        $policy_table = $this->wpdb->prefix . 'chatbot_retention_policies';
        
        // Get records scheduled for deletion
        $policies = $this->wpdb->get_results("
            SELECT * FROM $policy_table
            WHERE deletion_scheduled IS NOT NULL
                AND deletion_scheduled <= NOW()
                AND deletion_executed IS NULL
                AND legal_hold = 0
            LIMIT 100
        ", ARRAY_A);
        
        $stats = [
            'chat_log' => 0,
            'analytics_event' => 0,
            'session' => 0,
            'other' => 0
        ];
        
        foreach ($policies as $policy) {
            $deleted = $this->delete_record($policy['record_type'], $policy['record_id']);
            
            if ($deleted) {
                // Mark as executed
                $this->wpdb->update(
                    $policy_table,
                    ['deletion_executed' => current_time('mysql')],
                    ['id' => $policy['id']]
                );
                
                // Update stats
                $type_key = isset($stats[$policy['record_type']]) ? $policy['record_type'] : 'other';
                $stats[$type_key]++;
                
                // Audit log
                $this->log_audit('delete', $policy['record_type'], $policy['record_id'], [
                    'category' => $policy['retention_category'],
                    'legal_basis' => self::RETENTION_CATEGORIES[$policy['retention_category']]['legal_basis'] ?? 'Unknown'
                ], $this->get_compliance_flag($policy['retention_category']));
            }
        }
        
        return $stats;
    }
    
    /**
     * Delete a specific record
     *
     * @param string $record_type Type of record
     * @param int    $record_id   Record ID
     * @return bool Success
     */
    private function delete_record($record_type, $record_id) {
        switch ($record_type) {
            case 'chat_log':
                $table = $this->wpdb->prefix . 'chatbot_history';
                break;
            case 'analytics_event':
                $table = $this->wpdb->prefix . 'chatbot_analytics';
                break;
            case 'session':
                $table = $this->wpdb->prefix . 'chatbot_sessions';
                break;
            default:
                return false;
        }
        
        $result = $this->wpdb->delete($table, ['id' => $record_id]);
        return $result !== false;
    }
    
    /**
     * Generate compliance report
     *
     * @param string $start_date Start date (Y-m-d)
     * @param string $end_date   End date (Y-m-d)
     * @return array Report data
     */
    public function generate_compliance_report($start_date = null, $end_date = null) {
        $policy_table = $this->wpdb->prefix . 'chatbot_retention_policies';
        
        if (!$start_date) {
            $start_date = date('Y-m-d', strtotime('-30 days'));
        }
        if (!$end_date) {
            $end_date = date('Y-m-d');
        }
        
        // Summary
        $summary = $this->wpdb->get_row("
            SELECT 
                COUNT(*) as total_records,
                SUM(CASE WHEN retention_until >= CURDATE() THEN 1 ELSE 0 END) as active_records,
                SUM(CASE WHEN retention_until < CURDATE() AND deletion_executed IS NULL THEN 1 ELSE 0 END) as expired_records,
                SUM(CASE WHEN legal_hold = 1 THEN 1 ELSE 0 END) as legal_holds,
                SUM(CASE WHEN deletion_scheduled IS NOT NULL AND deletion_executed IS NULL THEN 1 ELSE 0 END) as scheduled_deletions,
                SUM(CASE WHEN deletion_executed BETWEEN '$start_date' AND '$end_date' THEN 1 ELSE 0 END) as executed_deletions
            FROM $policy_table
        ", ARRAY_A);
        
        // Breakdown by category
        $breakdown = $this->wpdb->get_results("
            SELECT 
                retention_category,
                COUNT(*) as count,
                SUM(CASE WHEN retention_until >= CURDATE() THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN retention_until < CURDATE() AND deletion_executed IS NULL THEN 1 ELSE 0 END) as expired
            FROM $policy_table
            GROUP BY retention_category
        ", ARRAY_A);
        
        // Upcoming deletions (next 30 days)
        $upcoming = $this->wpdb->get_results("
            SELECT 
                retention_until,
                retention_category,
                COUNT(*) as count
            FROM $policy_table
            WHERE retention_until BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                AND legal_hold = 0
                AND deletion_executed IS NULL
            GROUP BY retention_until, retention_category
            ORDER BY retention_until
        ", ARRAY_A);
        
        // Legal holds
        $legal_holds = $this->wpdb->get_results("
            SELECT 
                id,
                record_type,
                record_id,
                retention_category,
                legal_hold_reason,
                legal_hold_by,
                legal_hold_until,
                created_at
            FROM $policy_table
            WHERE legal_hold = 1
            ORDER BY created_at DESC
        ", ARRAY_A);
        
        // Audit checks
        $compliance_score = 100;
        $issues = [];
        
        // Check 1: Legal holds without reason
        $holds_no_reason = $this->wpdb->get_var("
            SELECT COUNT(*) FROM $policy_table
            WHERE legal_hold = 1 AND (legal_hold_reason IS NULL OR legal_hold_reason = '')
        ");
        if ($holds_no_reason > 0) {
            $compliance_score -= 10;
            $issues[] = "$holds_no_reason Legal Holds ohne Begründung";
        }
        
        // Check 2: Expired records not scheduled
        $expired_not_scheduled = $this->wpdb->get_var("
            SELECT COUNT(*) FROM $policy_table
            WHERE retention_until < CURDATE()
                AND legal_hold = 0
                AND deletion_scheduled IS NULL
                AND deletion_executed IS NULL
        ");
        if ($expired_not_scheduled > 0) {
            $compliance_score -= 15;
            $issues[] = "$expired_not_scheduled abgelaufene Datensätze nicht geplant";
        }
        
        // Check 3: Very old records (>10 years)
        $very_old = $this->wpdb->get_var("
            SELECT COUNT(*) FROM $policy_table
            WHERE created_at < DATE_SUB(CURDATE(), INTERVAL 10 YEAR)
                AND deletion_executed IS NULL
        ");
        if ($very_old > 0) {
            $compliance_score -= 20;
            $issues[] = "$very_old Datensätze älter als 10 Jahre nicht gelöscht";
        }
        
        return [
            'summary' => $summary,
            'breakdown' => $breakdown,
            'upcoming_deletions' => $upcoming,
            'legal_holds' => $legal_holds,
            'compliance_score' => max(0, $compliance_score),
            'issues' => $issues,
            'date_range' => [
                'start' => $start_date,
                'end' => $end_date
            ]
        ];
    }
    
    /**
     * Get compliance flag for category
     *
     * @param string $category Category key
     * @return string Compliance flag
     */
    private function get_compliance_flag($category) {
        $map = [
            'accounting' => 'BAO',
            'legal' => 'ABGB',
            'operational_member' => 'DSGVO',
            'operational_guest' => 'DSGVO',
            'operational_general' => 'DSGVO',
            'temporary' => 'Internal'
        ];
        
        return $map[$category] ?? 'Unknown';
    }
    
    /**
     * Export user data for DSGVO request (Art. 15)
     *
     * @param int $user_id User ID
     * @return array User data export
     */
    public function export_user_data($user_id) {
        $history_table = $this->wpdb->prefix . 'chatbot_history';
        $policy_table = $this->wpdb->prefix . 'chatbot_retention_policies';
        
        // Get all chat logs
        $chats = $this->wpdb->get_results($this->wpdb->prepare("
            SELECT h.*, r.retention_category, r.retention_until, r.legal_hold
            FROM $history_table h
            LEFT JOIN $policy_table r ON r.record_type = 'chat_log' AND r.record_id = h.id
            WHERE h.user_id = %d
            ORDER BY h.created_at DESC
        ", $user_id), ARRAY_A);
        
        // Get user info
        $user = get_userdata($user_id);
        
        $export = [
            'user' => [
                'id' => $user_id,
                'email' => $user->user_email ?? '',
                'username' => $user->user_login ?? '',
                'registered' => $user->user_registered ?? ''
            ],
            'chat_logs' => $chats,
            'retention_info' => [
                'total_records' => count($chats),
                'categories' => array_count_values(array_column($chats, 'retention_category')),
                'legal_holds' => count(array_filter($chats, function($c) {
                    return $c['legal_hold'] == 1;
                }))
            ],
            'export_date' => current_time('mysql'),
            'legal_notice' => 'Diese Daten werden gemäß DSGVO Art. 15 bereitgestellt. Die Aufbewahrungsfristen richten sich nach §132 BAO, §1486 ABGB und DSGVO Art. 17.'
        ];
        
        // Audit log
        $this->log_audit('export', 'user_data', $user_id, [
            'records_count' => count($chats)
        ], 'DSGVO');
        
        return $export;
    }
    
    /**
     * Delete all user data for DSGVO request (Art. 17)
     *
     * @param int $user_id User ID
     * @return array Deletion stats
     */
    public function delete_user_data($user_id) {
        $history_table = $this->wpdb->prefix . 'chatbot_history';
        $policy_table = $this->wpdb->prefix . 'chatbot_retention_policies';
        
        // Check for legal holds
        $legal_holds = $this->wpdb->get_var($this->wpdb->prepare("
            SELECT COUNT(*)
            FROM $policy_table
            WHERE user_id = %d AND legal_hold = 1
        ", $user_id));
        
        if ($legal_holds > 0) {
            return [
                'success' => false,
                'error' => 'Cannot delete user data: ' . $legal_holds . ' records under legal hold'
            ];
        }
        
        // Delete chat logs
        $chats_deleted = $this->wpdb->delete($history_table, ['user_id' => $user_id]);
        
        // Delete retention policies
        $policies_deleted = $this->wpdb->delete($policy_table, ['user_id' => $user_id]);
        
        // Audit log
        $this->log_audit('delete', 'user_data', $user_id, [
            'chats_deleted' => $chats_deleted,
            'policies_deleted' => $policies_deleted,
            'reason' => 'DSGVO Art. 17 request'
        ], 'DSGVO');
        
        return [
            'success' => true,
            'chats_deleted' => $chats_deleted,
            'policies_deleted' => $policies_deleted
        ];
    }
    
    /**
     * Log audit event
     *
     * @param string $action_type Action type
     * @param string $resource_type Resource type
     * @param int    $resource_id Resource ID
     * @param array  $changes Changes data
     * @param string $compliance_flag Compliance flag
     */
    private function log_audit($action_type, $resource_type, $resource_id, $changes = [], $compliance_flag = null) {
        $audit_table = $this->wpdb->prefix . 'chatbot_audit_log';
        
        $this->wpdb->insert($audit_table, [
            'action_type' => $action_type,
            'resource_type' => $resource_type,
            'resource_id' => $resource_id,
            'performed_by' => get_current_user_id(),
            'ip_address' => $this->get_client_ip(),
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            'after_state' => json_encode($changes),
            'compliance_flag' => $compliance_flag,
            'created_at' => current_time('mysql')
        ]);
    }
    
    /**
     * Get client IP address
     *
     * @return string IP address
     */
    private function get_client_ip() {
        $ip = '';
        
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            $ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_CLIENT_IP']));
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR']));
        } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
            $ip = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']));
        }
        
        return $ip;
    }
}
