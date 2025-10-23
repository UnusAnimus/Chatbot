<?php
/**
 * Reset stuck "running" jobs back to "pending"
 * Access: http://localhost/wordpress/wp-admin/admin.php?page=reset-stuck-jobs
 */

add_action('admin_menu', function() {
    add_submenu_page(
        null,
        'Reset Stuck Jobs',
        'Reset Stuck Jobs',
        'manage_options',
        'reset-stuck-jobs',
        'reset_stuck_jobs_page'
    );
});

function reset_stuck_jobs_page() {
    if (!current_user_can('manage_options')) {
        wp_die('Access denied');
    }
    
    global $wpdb;
    $queue_table = $wpdb->prefix . 'dcb_queue';
    
    echo '<div class="wrap">';
    echo '<h1>Reset Stuck Jobs</h1>';
    
    if (isset($_POST['reset_now'])) {
        // Reset all "running" jobs to "pending"
        $result = $wpdb->query("
            UPDATE {$queue_table} 
            SET status = 'pending', updated_at = NOW() 
            WHERE status = 'running' AND job_type = 'regenerate_embeddings'
        ");
        
        echo '<div class="notice notice-success"><p>✅ Reset ' . $result . ' stuck job(s) from "running" to "pending"</p></div>';
    }
    
    // Show stuck jobs
    $stuck = $wpdb->get_results("
        SELECT * FROM {$queue_table} 
        WHERE status = 'running' AND job_type = 'regenerate_embeddings'
    ", ARRAY_A);
    
    if ($stuck) {
        echo '<div class="notice notice-warning">';
        echo '<p><strong>⚠️ Found ' . count($stuck) . ' job(s) stuck in "running" state:</strong></p>';
        echo '<table class="widefat">';
        echo '<thead><tr><th>Job ID</th><th>Status</th><th>Updated</th></tr></thead>';
        echo '<tbody>';
        foreach ($stuck as $job) {
            echo '<tr>';
            echo '<td>#' . $job['id'] . '</td>';
            echo '<td>' . $job['status'] . '</td>';
            echo '<td>' . $job['updated_at'] . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
        echo '</div>';
        
        echo '<form method="post">';
        echo '<input type="submit" name="reset_now" class="button button-primary" value="🔄 Reset to Pending">';
        echo '</form>';
    } else {
        echo '<div class="notice notice-success"><p>✅ No stuck jobs found!</p></div>';
    }
    
    echo '<p><a href="admin.php?page=process-queue-now" class="button">← Back to Queue Processing</a></p>';
    echo '</div>';
}
