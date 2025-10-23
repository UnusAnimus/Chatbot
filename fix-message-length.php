<?php
/**
 * Direct DB update for message length settings
 * Run this via web browser: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/fix-message-length.php
 */

// Security check - only allow from localhost
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'])) {
    die('Access denied - only localhost allowed');
}

// Optional: Delete this file after running
// unlink(__FILE__);

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Fix Message Length Settings</title>
    <style>
        body { font-family: sans-serif; max-width: 800px; margin: 50px auto; padding: 20px; }
        .success { color: green; }
        .error { color: red; }
        .info { color: blue; }
        pre { background: #f5f5f5; padding: 10px; border-left: 3px solid #ccc; }
        h1 { border-bottom: 2px solid #333; padding-bottom: 10px; }
        .button { background: #0073aa; color: white; border: none; padding: 10px 20px; cursor: pointer; font-size: 14px; border-radius: 3px; }
        .button:hover { background: #005a87; }
    </style>
</head>
<body>
    <h1>🔧 Fix Message Length Settings</h1>
    
<?php

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm'])) {
    
    // Load WordPress
    define('WP_USE_THEMES', false);
    require_once __DIR__ . '/../../../wp-load.php';
    
    echo "<h2>Updating Settings...</h2>\n";
    
    $updates = [
        'dual_chatbot_max_message_length' => ['old' => 400, 'new' => 2000],
        'dual_chatbot_faq_max_message_length' => ['old' => 200, 'new' => 1000],
        'dual_chatbot_advisor_max_message_length' => ['old' => 400, 'new' => 2000],
        'dual_chatbot_max_response_length' => ['old' => 800, 'new' => 4000],
        'dual_chatbot_faq_max_response_length' => ['old' => 800, 'new' => 3000],
        'dual_chatbot_advisor_max_response_length' => ['old' => 2000, 'new' => 8000],
    ];
    
    echo "<pre>";
    
    foreach ($updates as $option_name => $config) {
        $current = get_option($option_name, false);
        
        echo "Option: $option_name\n";
        
        if ($current === false) {
            echo "  Status: NOT SET\n";
            $result = add_option($option_name, $config['new'], '', 'no');
            echo "  Action: Added with value {$config['new']}\n";
        } else {
            $current_int = (int) $current;
            echo "  Current: $current_int\n";
            
            if ($current_int <= $config['old']) {
                $result = update_option($option_name, $config['new']);
                echo "  Action: Updated to {$config['new']}\n";
            } else {
                echo "  Action: Keeping custom value\n";
            }
        }
        echo "\n";
    }
    
    echo "</pre>";
    
    echo '<p class="success">✅ <strong>Settings updated successfully!</strong></p>';
    echo '<p>Messages like "Was muss § 10 enthalten und warum braucht jeder Verein eine Projektbeschreibung?" (80 chars) will NO LONGER be truncated.</p>';
    echo '<p><a href="' . admin_url('admin.php?page=dual-chatbot-settings') . '">Go to Plugin Settings →</a></p>';
    
} else {
    ?>
    
    <h2>Problem Description</h2>
    <p>User messages are being truncated during save to conversation history. Example:</p>
    <pre>Original: "Was muss § 10 enthalten und warum braucht jeder Verein eine Projektbeschreibung?"
Truncated: "Was muss § 10 enthalten und warum braucht jeder V"</pre>
    
    <h2>Cause</h2>
    <p>The plugin's max message length settings were configured for <strong>word count</strong> (e.g., 400 words), 
    but the code validates <strong>character count</strong>. This mismatch causes premature truncation.</p>
    
    <h2>Solution</h2>
    <p>This script will update the settings to character-based defaults:</p>
    <ul>
        <li><strong>Advisor Bot:</strong> 2000 chars input (was: 400 words)</li>
        <li><strong>FAQ Bot:</strong> 1000 chars input (was: 200 words)</li>
        <li><strong>Response:</strong> Up to 8000 chars output</li>
    </ul>
    
    <h2>What will be updated:</h2>
    <pre>dual_chatbot_max_message_length: 400 → 2000
dual_chatbot_faq_max_message_length: 200 → 1000
dual_chatbot_advisor_max_message_length: 400 → 2000
dual_chatbot_max_response_length: 800 → 4000
dual_chatbot_faq_max_response_length: 800 → 3000
dual_chatbot_advisor_max_response_length: 2000 → 8000</pre>
    
    <form method="POST">
        <button type="submit" name="confirm" value="1" class="button">✅ Update Settings Now</button>
    </form>
    
    <p class="info"><strong>Note:</strong> Only settings at or below old defaults will be updated. Custom higher values will be preserved.</p>
    
    <?php
}
?>

</body>
</html>
