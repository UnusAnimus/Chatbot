<?php
/**
 * Delete document without chunks (Alina Tutzer)
 * URL: http://localhost/wordpress/wp-content/plugins/dual-chatbot-plugin-main/delete-empty-doc.php
 */

require_once __DIR__ . '/../../../wp-load.php';

if (!current_user_can('manage_options')) {
    wp_die('Access denied');
}

global $wpdb;
$docs_table = $wpdb->prefix . 'rag_documents';
$chunks_table = $wpdb->prefix . 'rag_chunks';

// Find Alina Tutzer document
$doc = $wpdb->get_row("SELECT * FROM {$docs_table} WHERE filename LIKE '%Alina%Tutzer%' OR title LIKE '%Alina%Tutzer%' ORDER BY id DESC LIMIT 1", ARRAY_A);

if (!$doc) {
    echo "<h1>❌ Document not found</h1>";
    echo "<p>No document matching 'Alina Tutzer' found.</p>";
    exit;
}

$doc_id = $doc['id'];
$chunk_count = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$chunks_table} WHERE document_id = %d", $doc_id));

echo "<!DOCTYPE html><html><head><meta charset='utf-8'><title>Delete Empty Doc</title>";
echo "<style>body{font-family:Arial,sans-serif;padding:20px;max-width:800px;margin:0 auto}</style></head><body>";

echo "<h1>🗑️ Delete Empty Document</h1>";
echo "<p><strong>Document ID:</strong> {$doc_id}</p>";
echo "<p><strong>Filename:</strong> " . esc_html($doc['filename']) . "</p>";
echo "<p><strong>Title:</strong> " . esc_html($doc['title']) . "</p>";
echo "<p><strong>Chunks:</strong> {$chunk_count}</p>";

if ($chunk_count > 0) {
    echo "<div style='background:#fff3cd;border:1px solid #ffc107;padding:15px;margin:20px 0'>";
    echo "<strong>⚠️ Warning:</strong> This document has {$chunk_count} chunks. Delete anyway?";
    echo "</div>";
}

if (isset($_GET['confirm'])) {
    // Delete chunks first
    $deleted_chunks = $wpdb->delete($chunks_table, ['document_id' => $doc_id], ['%d']);
    
    // Delete document
    $deleted_doc = $wpdb->delete($docs_table, ['id' => $doc_id], ['%d']);
    
    if ($deleted_doc) {
        echo "<div style='background:#d1fae5;border:2px solid #10b981;padding:20px;margin:20px 0'>";
        echo "<h2 style='color:#065f46;margin:0'>✅ Deleted!</h2>";
        echo "<p>Document #{$doc_id} and {$deleted_chunks} chunks removed.</p>";
        echo "<p><strong>→ You can now re-upload the file with BATCH API optimization!</strong></p>";
        echo "</div>";
    } else {
        echo "<div style='background:#fee;border:1px solid red;padding:15px'>";
        echo "❌ Delete failed: " . $wpdb->last_error;
        echo "</div>";
    }
    
    echo "<p><a href='admin.php?page=dual-chatbot-settings&tab=knowledge'>← Back to Knowledge Base</a></p>";
    
} else {
    echo "<form method='get' style='margin:20px 0'>";
    echo "<input type='hidden' name='confirm' value='1'>";
    echo "<button type='submit' style='background:#ef4444;color:white;padding:10px 20px;border:none;border-radius:4px;cursor:pointer;font-size:16px'>";
    echo "🗑️ Yes, Delete This Document";
    echo "</button>";
    echo "</form>";
    echo "<p><a href='admin.php?page=dual-chatbot-settings&tab=knowledge'>← Cancel</a></p>";
}

echo "</body></html>";
