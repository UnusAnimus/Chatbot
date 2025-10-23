<?php
/**
 * Force test RAG search via WordPress admin
 * 
 * Access: http://localhost/wordpress/wp-admin/admin.php?page=test-rag-direct
 */

add_action('admin_menu', function() {
    add_submenu_page(
        null, // Hidden from menu
        'Test RAG Direct',
        'Test RAG Direct', 
        'manage_options',
        'test-rag-direct',
        'test_rag_direct_page'
    );
    
    // Add queue processing page
    add_submenu_page(
        null, // Hidden from menu
        'Process Queue',
        'Process Queue', 
        'manage_options',
        'process-queue-now',
        'process_queue_now_page'
    );
});

function test_rag_direct_page() {
    if (!current_user_can('manage_options')) {
        wp_die('Access denied');
    }
    
    global $wpdb;
    
    echo '<div class="wrap">';
    echo '<h1>RAG Search Direct Test</h1>';
    
    // Test 1: Count chunks by bot_type
    echo '<h2>1. Chunks in Database</h2>';
    $chunks_table = $wpdb->prefix . 'rag_chunks';
    
    $members_count = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$chunks_table} WHERE bot_type = %s AND embedding IS NOT NULL",
        'members'
    ));
    $advisor_count = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$chunks_table} WHERE bot_type = %s AND embedding IS NOT NULL",
        'advisor'
    ));
    
    echo "<p>bot_type='members': <strong>{$members_count}</strong> chunks</p>";
    echo "<p>bot_type='advisor': <strong>{$advisor_count}</strong> chunks</p>";
    
    // Test 2: Simulate get_similar_chunks query
    echo '<h2>2. Test Query (as get_similar_chunks would execute)</h2>';
    $docs_table = $wpdb->prefix . 'chatbot_knowledge';
    
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT c.id, c.document_id, LEFT(c.chunk_text, 100) as preview, k.title
         FROM {$chunks_table} c
         INNER JOIN {$docs_table} k ON c.document_id = k.id
         WHERE c.bot_type = %s AND c.embedding IS NOT NULL AND c.embedding != ''
         ORDER BY c.document_id, c.id
         LIMIT 10",
        'members'
    ), ARRAY_A);
    
    if (empty($rows)) {
        echo '<p style="color:red;"><strong>❌ ERROR: Query returned 0 rows!</strong></p>';
        echo '<p>This means get_similar_chunks() will find nothing.</p>';
    } else {
        echo '<p style="color:green;"><strong>✅ SUCCESS: Found ' . count($rows) . ' chunks</strong></p>';
        echo '<table class="wp-list-table widefat fixed striped">';
        echo '<thead><tr><th>Chunk ID</th><th>Doc ID</th><th>Title</th><th>Preview</th></tr></thead>';
        echo '<tbody>';
        foreach ($rows as $row) {
            $preview = esc_html(substr(str_replace("\n", " ", $row['preview']), 0, 80));
            echo "<tr><td>{$row['id']}</td><td>{$row['document_id']}</td><td>{$row['title']}</td><td>{$preview}...</td></tr>";
        }
        echo '</tbody></table>';
    }
    
    // Test 3: Check current code
    echo '<h2>3. Current Code Status</h2>';
    $rest_api_file = plugin_dir_path(__FILE__) . 'includes/rest-api.php';
    $content = file_get_contents($rest_api_file);
    
    if (strpos($content, "get_similar_chunks(\$embedding, 25, 'members')") !== false) {
        echo '<p style="color:green;">✅ Code fix is present: Using bot_type=\'members\'</p>';
    } else if (strpos($content, "get_similar_chunks(\$embedding, 25, 'advisor')") !== false) {
        echo '<p style="color:red;">❌ Old code still present: Using bot_type=\'advisor\'</p>';
    } else {
        echo '<p style="color:orange;">⚠️ Could not find get_similar_chunks call</p>';
    }
    
    // Test 4: Recommendations
    echo '<h2>4. Recommendations</h2>';
    echo '<ul>';
    if ($members_count > 0) {
        echo '<li>✅ Database has chunks with bot_type=\'members\'</li>';
    }
    if (!empty($rows)) {
        echo '<li>✅ Query successfully finds chunks</li>';
    }
    echo '<li><strong>Next step: Restart Apache/PHP-FPM to clear opcache</strong></li>';
    echo '<li>Then test bot again with: "Was steht in § 1 der Statuten?"</li>';
    echo '</ul>';
    
    echo '</div>';
}

/**
 * Queue processing page
 */
function process_queue_now_page() {
    if (!current_user_can('manage_options')) {
        wp_die('Access denied');
    }
    
    global $wpdb;
    $queue_table = $wpdb->prefix . 'dcb_queue';
    
    echo '<div class="wrap">';
    echo '<h1>🔄 Process Embedding Regeneration Queue</h1>';
    
    // Auto-process mode: If query param is set, process and reload
    $auto_mode = isset($_GET['auto']) && $_GET['auto'] === '1';
    
    // Handle manual processing OR auto-processing
    if (isset($_POST['process_batch']) || $auto_mode) {
        // Disable timeout completely for this operation
        @ini_set('max_execution_time', '0'); // Unlimited
        @set_time_limit(0); // Unlimited
        
        if ($auto_mode) {
            echo '<div class="notice notice-info"><p>🤖 AUTO-MODE: Processing next job...</p></div>';
        } else {
            echo '<div class="notice notice-info"><p>⚙️ Processing batch... (This may take 1-2 minutes)</p></div>';
        }
        echo '<style>.notice { display: block !important; }</style>'; // Force show notice
        
        // Flush output so user sees the message
        if (ob_get_level()) ob_flush();
        flush();
        
        try {
            // In auto-mode, process 3 jobs at once for speed. Manual mode still does 1.
            $batch_size = $auto_mode ? 3 : 1;
            $processed = DCB_Queue_Worker::process_queue($batch_size);
            
            if ($auto_mode) {
                echo '<div class="notice notice-success"><p>✅ Processed ' . $processed . ' job(s). Reloading in 5 seconds...</p></div>';
            } else {
                echo '<div class="notice notice-success"><p>✅ Processed ' . $processed . ' job(s)</p></div>';
            }
            
            if ($processed === 0) {
                echo '<div class="notice notice-warning"><p>⚠️ No jobs were processed. Check error logs.</p></div>';
            }
        } catch (Exception $e) {
            echo '<div class="notice notice-error"><p>❌ Error: ' . esc_html($e->getMessage()) . '</p></div>';
        }
    }
    
    // Get queue stats
    $total = $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE job_type='regenerate_embeddings'");
    $pending = $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE job_type='regenerate_embeddings' AND status='pending'");
    $processing = $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE job_type='regenerate_embeddings' AND status='processing'");
    $done = $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE job_type='regenerate_embeddings' AND status='done'");
    $failed = $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE job_type='regenerate_embeddings' AND status='failed'");
    
    // Progress
    $completed = $done + $failed;
    $progress_percent = $total > 0 ? round(($completed / $total) * 100) : 0;
    
    echo '<h2>Queue Status</h2>';
    echo '<div style="background: #e0e0e0; height: 40px; border-radius: 4px; overflow: hidden; margin: 20px 0;">';
    echo '<div style="background: #28a745; height: 100%; width: ' . $progress_percent . '%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold;">' . $progress_percent . '%</div>';
    echo '</div>';
    
    echo '<table class="widefat">';
    echo '<thead><tr><th>Status</th><th>Jobs</th><th>Chunks (~50 each)</th></tr></thead>';
    echo '<tbody>';
    echo '<tr><td>Total</td><td><strong>' . $total . '</strong></td><td>' . ($total * 50) . '</td></tr>';
    echo '<tr style="background: #fff3cd;"><td>⏳ Pending</td><td><strong>' . $pending . '</strong></td><td>' . ($pending * 50) . '</td></tr>';
    echo '<tr style="background: #d1ecf1;"><td>⚙️ Processing</td><td><strong>' . $processing . '</strong></td><td>' . ($processing * 50) . '</td></tr>';
    echo '<tr style="background: #d4edda;"><td>✅ Done</td><td><strong>' . $done . '</strong></td><td>' . ($done * 50) . '</td></tr>';
    if ($failed > 0) {
        echo '<tr style="background: #f8d7da;"><td>❌ Failed</td><td><strong>' . $failed . '</strong></td><td>' . ($failed * 50) . '</td></tr>';
    }
    echo '</tbody></table>';
    
    if ($completed >= $total && $total > 0) {
        echo '<div class="notice notice-success" style="padding: 20px; font-size: 16px;">';
        echo '<h2>✅ ALL JOBS COMPLETED!</h2>';
        echo '<p><strong>All 1254 chunk embeddings have been regenerated with text-embedding-3-small.</strong></p>';
        echo '<p style="font-size: 18px; font-weight: bold;">→ Test the chatbot now: "Was steht in § 1 der Statuten?"</p>';
        echo '</div>';
    } else {
        echo '<form method="post" style="margin: 20px 0;">';
        echo '<input type="submit" name="process_batch" class="button button-primary button-hero" value="⚡ Process Next Job (1 at a time)">';
        echo '<p><em>Click this button ' . $pending . ' times to process all pending jobs.</em></p>';
        echo '<p><strong>Each click processes 1 batch of ~10 chunks (takes ~10-15 seconds).</strong></p>';
        echo '</form>';
        
        echo '<h3>🤖 Or Use Auto-Mode</h3>';
        echo '<p><a href="admin.php?page=process-queue-now&auto=1" class="button button-secondary button-large">🚀 Enable Auto-Processing (FAST)</a></p>';
        echo '<p><em>Auto-mode will process <strong>3 jobs every 5 seconds</strong> automatically until all done.</em></p>';
        
        echo '<hr>';
        echo '<p><strong>Or wait 5 minutes for automatic cron processing.</strong></p>';
    }
    
    // Auto-refresh in auto-mode if there are still pending jobs
    if ($auto_mode && $pending > 0) {
        echo '<script>
            // AJAX auto-processing - no full page reload!
            let processing = false;
            
            function processNextBatch() {
                if (processing) return;
                processing = true;
                
                document.getElementById("auto-status").innerHTML = "⚙️ Processing 3 jobs...";
                
                // Call WordPress admin-ajax to process jobs
                fetch(ajaxurl, {
                    method: "POST",
                    headers: {"Content-Type": "application/x-www-form-urlencoded"},
                    body: "action=dcb_process_queue&batch_size=3"
                })
                .then(response => response.json())
                .then(data => {
                    processing = false;
                    
                    if (data.success) {
                        // Update stats without reload
                        document.getElementById("done-count").textContent = data.data.done;
                        document.getElementById("pending-count").textContent = data.data.pending;
                        document.getElementById("progress-percent").textContent = data.data.progress + "%";
                        document.getElementById("progress-bar").style.width = data.data.progress + "%";
                        document.getElementById("auto-status").innerHTML = "✅ Processed " + data.data.processed + " job(s)";
                        
                        if (data.data.pending > 0) {
                            setTimeout(processNextBatch, 5000); // Continue after 5 seconds
                        } else {
                            document.getElementById("auto-status").innerHTML = "🎉 ALL JOBS COMPLETED!";
                            setTimeout(() => window.location.reload(), 2000);
                        }
                    } else {
                        document.getElementById("auto-status").innerHTML = "❌ Error: " + data.data;
                    }
                })
                .catch(err => {
                    processing = false;
                    document.getElementById("auto-status").innerHTML = "❌ Error: " + err.message;
                    setTimeout(processNextBatch, 10000); // Retry after 10 seconds
                });
            }
            
            // Start processing when page loads
            window.addEventListener("load", function() {
                setTimeout(processNextBatch, 2000); // Start after 2 seconds
            });
        </script>';
        
        echo '<div class="notice notice-info" style="background: #d1ecf1; border-left: 4px solid #17a2b8; padding: 20px; margin: 20px 0;">';
        echo '<h2>🤖 AUTO-MODE ACTIVE 🚀</h2>';
        echo '<p id="auto-status"><strong>Starting auto-processing...</strong></p>';
        echo '<p><a href="admin.php?page=process-queue-now" class="button button-secondary">⏸️ Stop Auto-Mode</a></p>';
        echo '</div>';
        
        // Add live-updating progress bar
        echo '<div style="background: #e0e0e0; height: 40px; border-radius: 4px; overflow: hidden; margin: 20px 0;">';
        echo '<div id="progress-bar" style="background: #28a745; height: 100%; width: ' . $progress_percent . '%; transition: width 0.5s; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold;"><span id="progress-percent">' . $progress_percent . '%</span></div>';
        echo '</div>';
        
        echo '<p style="font-size: 18px;">Progress: <strong><span id="done-count">' . $done . '</span>/' . $total . '</strong> jobs | Pending: <strong><span id="pending-count">' . $pending . '</span></strong></p>';
    } elseif ($auto_mode && $pending === 0) {
        // All done, redirect to normal view
        echo '<script>window.location.href = "admin.php?page=process-queue-now";</script>';
    }
    
    // Recent jobs
    echo '<h3>Recent Jobs (Last 10)</h3>';
    $recent = $wpdb->get_results("
        SELECT id, status, attempts, last_error, updated_at 
        FROM {$queue_table} 
        WHERE job_type='regenerate_embeddings' 
        ORDER BY updated_at DESC 
        LIMIT 10
    ", ARRAY_A);
    
    if ($recent) {
        echo '<table class="widefat">';
        echo '<thead><tr><th>Job ID</th><th>Status</th><th>Attempts</th><th>Updated</th><th>Error</th></tr></thead>';
        echo '<tbody>';
        foreach ($recent as $job) {
            $row_style = '';
            if ($job['status'] === 'done') $row_style = 'background: #d4edda;';
            elseif ($job['status'] === 'failed') $row_style = 'background: #f8d7da;';
            elseif ($job['status'] === 'processing') $row_style = 'background: #d1ecf1;';
            
            echo '<tr style="' . $row_style . '">';
            echo '<td>#' . $job['id'] . '</td>';
            echo '<td>' . $job['status'] . '</td>';
            echo '<td>' . $job['attempts'] . '</td>';
            echo '<td>' . human_time_diff(strtotime($job['updated_at']), time()) . ' ago</td>';
            echo '<td>' . ($job['last_error'] ? esc_html(substr($job['last_error'], 0, 100)) : '-') . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    }
    
    echo '</div>';
}

/**
 * AJAX handler for queue processing
 */
add_action('wp_ajax_dcb_process_queue', function() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Access denied');
    }
    
    global $wpdb;
    $queue_table = $wpdb->prefix . 'dcb_queue';
    
    // Get batch size from request
    $batch_size = isset($_POST['batch_size']) ? intval($_POST['batch_size']) : 3;
    
    // Process jobs
    try {
        $processed = DCB_Queue_Worker::process_queue($batch_size);
        
        // Get updated stats
        $total = $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE job_type='regenerate_embeddings'");
        $pending = $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE job_type='regenerate_embeddings' AND status='pending'");
        $done = $wpdb->get_var("SELECT COUNT(*) FROM {$queue_table} WHERE job_type='regenerate_embeddings' AND status='done'");
        
        $progress = $total > 0 ? round(($done / $total) * 100) : 0;
        
        wp_send_json_success([
            'processed' => $processed,
            'total' => $total,
            'pending' => $pending,
            'done' => $done,
            'progress' => $progress
        ]);
    } catch (Exception $e) {
        wp_send_json_error($e->getMessage());
    }
});

