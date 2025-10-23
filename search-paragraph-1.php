<!DOCTYPE html>
<html>
<head>
    <title>Search § 1 in Chunks</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        table { border-collapse: collapse; width: 100%; margin-top: 20px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; }
        .preview { font-size: 12px; max-width: 600px; }
        .error { color: red; font-weight: bold; }
        .success { color: green; font-weight: bold; }
    </style>
</head>
<body>
    <h1>Search for § 1 in RAG Chunks</h1>
    
    <?php
    // Load WordPress
    require_once(__DIR__ . '/../../../wp-load.php');
    
    global $wpdb;
    $chunks_table = $wpdb->prefix . 'rag_chunks';
    $docs_table = $wpdb->prefix . 'chatbot_knowledge';
    
    echo '<h2>Total Chunks</h2>';
    $total = $wpdb->get_var("SELECT COUNT(*) FROM {$chunks_table}");
    echo "<p>Total chunks in database: <strong>{$total}</strong></p>";
    
    $members = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$chunks_table} WHERE bot_type = %s",
        'members'
    ));
    echo "<p>Chunks with bot_type='members': <strong>{$members}</strong></p>";
    
    echo '<h2>Search Results for § 1</h2>';
    
    // Search for § 1 in chunks
    $search_patterns = ['%§ 1%', '%§1%', '%Sitz, Name%', '%Tätigkeitsbereich%'];
    
    foreach ($search_patterns as $pattern) {
        echo "<h3>Pattern: " . htmlspecialchars($pattern) . "</h3>";
        
        $results = $wpdb->get_results($wpdb->prepare("
            SELECT c.id, c.document_id, c.bot_type, d.title,
                   SUBSTRING(c.chunk_text, 1, 600) as preview,
                   LENGTH(c.chunk_text) as chunk_length
            FROM {$chunks_table} c
            LEFT JOIN {$docs_table} d ON c.document_id = d.id
            WHERE c.chunk_text LIKE %s
            ORDER BY c.id
            LIMIT 10
        ", $pattern), ARRAY_A);
        
        if ($results) {
            echo '<p class="success">✅ Found ' . count($results) . ' chunks</p>';
            echo '<table>';
            echo '<thead><tr>';
            echo '<th>ID</th><th>Doc ID</th><th>Title</th><th>Bot Type</th><th>Length</th><th>Preview</th>';
            echo '</tr></thead><tbody>';
            
            foreach ($results as $row) {
                echo '<tr>';
                echo '<td>' . esc_html($row['id']) . '</td>';
                echo '<td>' . esc_html($row['document_id']) . '</td>';
                echo '<td>' . esc_html($row['title']) . '</td>';
                echo '<td>' . esc_html($row['bot_type']) . '</td>';
                echo '<td>' . esc_html($row['chunk_length']) . '</td>';
                echo '<td class="preview">' . nl2br(esc_html($row['preview'])) . '</td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        } else {
            echo '<p class="error">❌ NO chunks found</p>';
        }
    }
    
    // Also show first 5 chunks from members
    echo '<h2>First 5 Chunks (bot_type=members)</h2>';
    $first_chunks = $wpdb->get_results($wpdb->prepare("
        SELECT c.id, c.document_id, d.title,
               SUBSTRING(c.chunk_text, 1, 400) as preview
        FROM {$chunks_table} c
        LEFT JOIN {$docs_table} d ON c.document_id = d.id
        WHERE c.bot_type = %s
        ORDER BY c.id
        LIMIT 5
    ", 'members'), ARRAY_A);
    
    if ($first_chunks) {
        echo '<table>';
        echo '<thead><tr><th>ID</th><th>Doc ID</th><th>Title</th><th>Preview</th></tr></thead>';
        echo '<tbody>';
        foreach ($first_chunks as $row) {
            echo '<tr>';
            echo '<td>' . esc_html($row['id']) . '</td>';
            echo '<td>' . esc_html($row['document_id']) . '</td>';
            echo '<td>' . esc_html($row['title']) . '</td>';
            echo '<td class="preview">' . nl2br(esc_html($row['preview'])) . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    }
    ?>
    
</body>
</html>
