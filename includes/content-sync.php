<?php
/**
 * Content Synchronization for FAQ Intelligence
 *
 * Automatically scans WordPress posts/pages for FAQ-like content
 * and extracts them into the FAQ index.
 *
 * Recognition patterns:
 * 1. Explicit: "Frage: ... Antwort: ..." format
 * 2. Implicit: Heading + Paragraph structure
 *
 * Triggers:
 * - Real-time: On post save/delete
 * - Daily 03:00: Changed posts sync
 * - Weekly Sunday 04:00: Full sync
 *
 * @package DualChatbot
 * @since 1.1.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class DCB_Content_Sync {
    
    /**
     * @var wpdb
     */
    private $wpdb;
    
    /**
     * @var array Supported post types
     */
    private $post_types = ['post', 'page'];
    
    /**
     * Constructor
     */
    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        
        // Real-time hooks
        add_action('save_post', [$this, 'on_post_save'], 10, 3);
        add_action('delete_post', [$this, 'on_post_delete'], 10, 1);
    }
    
    /**
     * Hook: When post is saved
     *
     * @param int     $post_id Post ID
     * @param WP_Post $post    Post object
     * @param bool    $update  Whether this is an update
     */
    public function on_post_save($post_id, $post, $update) {
        // Skip autosaves and revisions
        if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
            return;
        }
        
        // Only process supported post types
        if (!in_array($post->post_type, $this->post_types)) {
            return;
        }
        
        // Only process published posts
        if ($post->post_status !== 'publish') {
            return;
        }
        
        // Extract and sync FAQs
        $this->sync_post($post_id);
    }
    
    /**
     * Hook: When post is deleted
     *
     * @param int $post_id Post ID
     */
    public function on_post_delete($post_id) {
        // Remove FAQs from this post
        $this->remove_post_faqs($post_id);
    }
    
    /**
     * Sync a single post
     *
     * @param int $post_id Post ID
     * @return int Number of FAQs extracted
     */
    public function sync_post($post_id) {
        $post = get_post($post_id);
        
        if (!$post) {
            return 0;
        }
        
        // Remove existing FAQs from this post
        $this->remove_post_faqs($post_id);
        
        // Extract FAQs
        $faqs = $this->extract_faqs($post->post_content);
        
        if (empty($faqs)) {
            return 0;
        }
        
        // Detect language
        $language = $this->detect_language($post->post_content);
        
        // Determine category based on post content/category
        $category_id = $this->determine_category($post);
        
        // Insert FAQs
        $table = $this->wpdb->prefix . 'chatbot_faq_index';
        $inserted = 0;
        
        foreach ($faqs as $faq) {
            $hash = hash('sha256', $this->normalize_question($faq['question']));
            
            // Check if already exists
            $exists = $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT id FROM $table WHERE question_hash = %s",
                $hash
            ));
            
            if ($exists) {
                // Update existing
                $this->wpdb->update(
                    $table,
                    [
                        'answer_text' => $faq['answer'],
                        'source_type' => 'wordpress_' . $post->post_type,
                        'source_id' => $post_id,
                        'language' => $language,
                        'category_id' => $category_id,
                        'confidence_score' => $faq['confidence'],
                        'updated_at' => current_time('mysql')
                    ],
                    ['id' => $exists]
                );
            } else {
                // Insert new
                $result = $this->wpdb->insert($table, [
                    'question_hash' => $hash,
                    'question_text' => $faq['question'],
                    'answer_text' => $faq['answer'],
                    'source_type' => 'wordpress_' . $post->post_type,
                    'source_id' => $post_id,
                    'language' => $language,
                    'category_id' => $category_id,
                    'confidence_score' => $faq['confidence'],
                    'created_at' => current_time('mysql')
                ]);
                
                if ($result) {
                    $inserted++;
                }
            }
        }
        
        return $inserted;
    }
    
    /**
     * Extract FAQs from content
     *
     * @param string $content Post content (HTML)
     * @return array Array of ['question' => ..., 'answer' => ..., 'confidence' => ...]
     */
    private function extract_faqs($content) {
        $faqs = [];
        
        // Pattern 1: Explicit "Frage: ... Antwort: ..." format
        $explicit_faqs = $this->extract_explicit_faqs($content);
        $faqs = array_merge($faqs, $explicit_faqs);
        
        // Pattern 2: Implicit heading + paragraph structure
        $implicit_faqs = $this->extract_implicit_faqs($content);
        $faqs = array_merge($faqs, $implicit_faqs);
        
        return $faqs;
    }
    
    /**
     * Pattern 1: Extract explicit FAQ format
     *
     * Matches:
     * - Frage: ... Antwort: ...
     * - Question: ... Answer: ...
     * - F: ... A: ...
     *
     * @param string $content HTML content
     * @return array FAQs
     */
    private function extract_explicit_faqs($content) {
        $faqs = [];
        
        // Strip HTML for easier parsing
        $text = wp_strip_all_tags($content);
        
        // German patterns
        $patterns = [
            '/Frage:\s*([^\n]+)\s+Antwort:\s*([^\n]+)/iu',
            '/F:\s*([^\n]+)\s+A:\s*([^\n]+)/iu',
            '/Question:\s*([^\n]+)\s+Answer:\s*([^\n]+)/iu',
            '/Q:\s*([^\n]+)\s+A:\s*([^\n]+)/iu'
        ];
        
        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $faqs[] = [
                        'question' => trim($match[1]),
                        'answer' => trim($match[2]),
                        'confidence' => 0.95 // High confidence for explicit format
                    ];
                }
            }
        }
        
        return $faqs;
    }
    
    /**
     * Pattern 2: Extract implicit FAQ structure
     *
     * Matches:
     * - ## Heading (question-like)
     * - Paragraph (answer)
     *
     * @param string $content HTML content
     * @return array FAQs
     */
    private function extract_implicit_faqs($content) {
        $faqs = [];
        
        // Parse HTML into DOM
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $content, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        
        $xpath = new DOMXPath($dom);
        
        // Find all headings (h2, h3, h4)
        $headings = $xpath->query('//h2 | //h3 | //h4');
        
        foreach ($headings as $heading) {
            $question = trim($heading->textContent);
            
            // Check if heading looks like a question
            if (!$this->is_question_like($question)) {
                continue;
            }
            
            // Get following paragraph(s)
            $answer = '';
            $next = $heading->nextSibling;
            
            while ($next) {
                if ($next->nodeType === XML_ELEMENT_NODE) {
                    if (in_array($next->nodeName, ['p', 'div'])) {
                        $answer .= trim($next->textContent) . "\n\n";
                    } elseif (in_array($next->nodeName, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'])) {
                        break; // Stop at next heading
                    }
                }
                $next = $next->nextSibling;
            }
            
            $answer = trim($answer);
            
            if (!empty($answer) && strlen($answer) > 20) {
                $faqs[] = [
                    'question' => $question,
                    'answer' => $answer,
                    'confidence' => 0.80 // Medium confidence for implicit format
                ];
            }
        }
        
        return $faqs;
    }
    
    /**
     * Check if text looks like a question
     *
     * @param string $text Text to check
     * @return bool True if question-like
     */
    private function is_question_like($text) {
        // Ends with ?
        if (substr(trim($text), -1) === '?') {
            return true;
        }
        
        // Starts with question words
        $question_words = [
            // German
            'wie', 'was', 'wann', 'wo', 'warum', 'weshalb', 'wer', 'welche', 'welcher', 'welches',
            'kann', 'könnte', 'darf', 'soll', 'muss', 'gibt es', 'haben sie', 'haben wir',
            // English
            'how', 'what', 'when', 'where', 'why', 'who', 'which', 'can', 'could', 'should',
            'do', 'does', 'is', 'are', 'will'
        ];
        
        $lower_text = mb_strtolower($text, 'UTF-8');
        
        foreach ($question_words as $word) {
            if (strpos($lower_text, $word) === 0) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Detect language of content
     *
     * @param string $content Content text
     * @return string Language code (de_DE or en_US)
     */
    private function detect_language($content) {
        $text = wp_strip_all_tags(substr($content, 0, 1000)); // First 1000 chars
        $text = mb_strtolower($text, 'UTF-8');
        
        // Common German words
        $german_words = ['der', 'die', 'das', 'und', 'ist', 'für', 'auf', 'mit', 'von', 'zu'];
        $german_count = 0;
        
        foreach ($german_words as $word) {
            $german_count += substr_count($text, ' ' . $word . ' ');
        }
        
        // Common English words
        $english_words = ['the', 'and', 'is', 'for', 'on', 'with', 'from', 'to', 'at', 'by'];
        $english_count = 0;
        
        foreach ($english_words as $word) {
            $english_count += substr_count($text, ' ' . $word . ' ');
        }
        
        return $german_count > $english_count ? 'de_DE' : 'en_US';
    }
    
    /**
     * Determine FAQ category based on post
     *
     * @param WP_Post $post Post object
     * @return int|null Category ID
     */
    private function determine_category($post) {
        $categories_table = $this->wpdb->prefix . 'chatbot_faq_categories';
        
        // Get post categories/tags
        $post_categories = wp_get_post_categories($post->ID);
        $post_tags = wp_get_post_tags($post->ID, ['fields' => 'names']);
        
        // Map WordPress categories to FAQ categories
        $category_map = [
            'mitgliedschaft' => 'membership',
            'membership' => 'membership',
            'beitrag' => 'payments',
            'zahlung' => 'payments',
            'payment' => 'payments',
            'veranstaltung' => 'events',
            'event' => 'events',
            'datenschutz' => 'privacy',
            'privacy' => 'privacy',
            'support' => 'support',
            'hilfe' => 'support'
        ];
        
        // Check post content for keywords
        $content_lower = mb_strtolower($post->post_content, 'UTF-8');
        
        foreach ($category_map as $keyword => $slug) {
            if (strpos($content_lower, $keyword) !== false) {
                $cat_id = $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT id FROM $categories_table WHERE slug = %s",
                    $slug
                ));
                
                if ($cat_id) {
                    return $cat_id;
                }
            }
        }
        
        // Default: general
        return $this->wpdb->get_var(
            "SELECT id FROM $categories_table WHERE slug = 'general'"
        );
    }
    
    /**
     * Remove all FAQs from a post
     *
     * @param int $post_id Post ID
     * @return int Number of FAQs removed
     */
    private function remove_post_faqs($post_id) {
        $table = $this->wpdb->prefix . 'chatbot_faq_index';
        
        $deleted = $this->wpdb->delete($table, [
            'source_type' => ['wordpress_post', 'wordpress_page'],
            'source_id' => $post_id
        ]);
        
        return $deleted !== false ? $deleted : 0;
    }
    
    /**
     * Sync all posts (for cron job)
     *
     * @param string $type 'changed' or 'full'
     * @return array Stats
     */
    public function sync_all_posts($type = 'changed') {
        $stats = [
            'processed' => 0,
            'faqs_extracted' => 0,
            'errors' => 0
        ];
        
        $query_args = [
            'post_type' => $this->post_types,
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids'
        ];
        
        // For 'changed', only sync posts modified in last 24h
        if ($type === 'changed') {
            $query_args['date_query'] = [
                [
                    'column' => 'post_modified',
                    'after' => '24 hours ago'
                ]
            ];
        }
        
        $query = new WP_Query($query_args);
        $post_ids = $query->posts;
        
        foreach ($post_ids as $post_id) {
            try {
                $extracted = $this->sync_post($post_id);
                $stats['faqs_extracted'] += $extracted;
                $stats['processed']++;
            } catch (Exception $e) {
                $stats['errors']++;
                error_log('DCB Content Sync Error for post ' . $post_id . ': ' . $e->getMessage());
            }
        }
        
        return $stats;
    }
    
    /**
     * Get sync status
     *
     * @return array Status info
     */
    public function get_sync_status() {
        $table = $this->wpdb->prefix . 'chatbot_faq_index';
        
        // Total FAQs from WordPress
        $wp_faqs = $this->wpdb->get_var("
            SELECT COUNT(*) FROM $table 
            WHERE source_type IN ('wordpress_post', 'wordpress_page')
        ");
        
        // Last sync time (from most recent FAQ)
        $last_sync = $this->wpdb->get_var("
            SELECT MAX(updated_at) FROM $table 
            WHERE source_type IN ('wordpress_post', 'wordpress_page')
        ");
        
        // Total published posts/pages
        $total_posts = $this->wpdb->get_var("
            SELECT COUNT(*) FROM {$this->wpdb->posts}
            WHERE post_type IN ('post', 'page')
                AND post_status = 'publish'
        ");
        
        return [
            'total_faqs_from_wordpress' => (int)$wp_faqs,
            'last_sync' => $last_sync,
            'total_posts_pages' => (int)$total_posts,
            'sync_coverage' => $total_posts > 0 ? round(($wp_faqs / $total_posts) * 100, 1) : 0
        ];
    }
    
    /**
     * Normalize question for hashing
     *
     * @param string $question Question text
     * @return string Normalized question
     */
    private function normalize_question($question) {
        $normalized = mb_strtolower($question, 'UTF-8');
        $normalized = preg_replace('/[^\p{L}\p{N}\s?!]/u', '', $normalized);
        $normalized = preg_replace('/\s+/', ' ', trim($normalized));
        return $normalized;
    }
}

// Initialize
if (get_option('dcb_faq_content_sync_enabled', 1)) {
    new DCB_Content_Sync();
}
