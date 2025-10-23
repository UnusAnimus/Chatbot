<?php
/**
 * FAQ Matcher with 5-Strategy Cascading System
 *
 * Implements intelligent FAQ matching before making expensive API calls:
 * 1. Exact Match (100%) - Hash-based instant lookup
 * 2. Semantic Match (80-100%) - OpenAI embeddings similarity
 * 3. Fuzzy Match (55-70%) - Levenshtein distance for typos
 * 4. Context Match (50-65%) - Chat history analysis
 * 5. RAG Fallback (40%+) - Knowledge base search
 *
 * @package DualChatbot
 * @since 1.1.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class DCB_FAQ_Matcher {
    
    /**
     * @var int Embedding cache duration in seconds
     */
    const EMBEDDING_CACHE_DURATION = 3600; // 1 hour
    
    /**
     * @var array Confidence thresholds for each strategy
     */
    const THRESHOLDS = [
        'exact' => 1.0,        // 100%
        'semantic' => 0.80,    // 80%
        'fuzzy' => 0.55,       // 55%
        'context' => 0.50,     // 50%
        'rag' => 0.40          // 40%
    ];
    
    /**
     * @var wpdb
     */
    private $wpdb;
    
    /**
     * @var string OpenAI API key
     */
    private $openai_key;
    
    /**
     * Constructor
     */
    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->openai_key = get_option('dcb_openai_key', '');
    }
    
    /**
     * Find best matching FAQ for user question
     *
     * @param string $question User's question
     * @param array  $context  Optional chat history for context matching
     * @return array|null Match result with answer, confidence, strategy
     */
    public function find_match($question, $context = []) {
        // Strategy 1: Exact Match
        $exact_match = $this->exact_match($question);
        if ($exact_match && $exact_match['confidence'] >= self::THRESHOLDS['exact']) {
            $this->track_usage($exact_match['faq_id'], 'exact');
            return $exact_match;
        }
        
        // Strategy 2: Semantic Match
        $semantic_match = $this->semantic_match($question);
        if ($semantic_match && $semantic_match['confidence'] >= self::THRESHOLDS['semantic']) {
            $this->track_usage($semantic_match['faq_id'], 'semantic');
            return $semantic_match;
        }
        
        // Strategy 3: Fuzzy Match
        $fuzzy_match = $this->fuzzy_match($question);
        if ($fuzzy_match && $fuzzy_match['confidence'] >= self::THRESHOLDS['fuzzy']) {
            $this->track_usage($fuzzy_match['faq_id'], 'fuzzy');
            return $fuzzy_match;
        }
        
        // Strategy 4: Context Match
        if (!empty($context)) {
            $context_match = $this->context_match($question, $context);
            if ($context_match && $context_match['confidence'] >= self::THRESHOLDS['context']) {
                $this->track_usage($context_match['faq_id'], 'context');
                return $context_match;
            }
        }
        
        // Strategy 5: RAG Fallback (uses existing knowledge base)
        $rag_match = $this->rag_fallback($question);
        if ($rag_match && $rag_match['confidence'] >= self::THRESHOLDS['rag']) {
            return $rag_match; // No FAQ tracking for RAG
        }
        
        return null; // No match found
    }
    
    /**
     * Strategy 1: Exact Match via SHA-256 hash
     *
     * @param string $question User question
     * @return array|null
     */
    private function exact_match($question) {
        $normalized = $this->normalize_question($question);
        $hash = hash('sha256', $normalized);
        
        $table = $this->wpdb->prefix . 'chatbot_faq_index';
        $result = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT id, question_text, answer_text, confidence_score 
            FROM $table 
            WHERE question_hash = %s 
            LIMIT 1",
            $hash
        ), ARRAY_A);
        
        if (!$result) {
            return null;
        }
        
        return [
            'faq_id' => $result['id'],
            'question' => $result['question_text'],
            'answer' => $result['answer_text'],
            'confidence' => 1.0, // Exact match is 100%
            'strategy' => 'exact',
            'match_time_ms' => 5
        ];
    }
    
    /**
     * Strategy 2: Semantic Match via OpenAI embeddings
     *
     * @param string $question User question
     * @return array|null
     */
    private function semantic_match($question) {
        if (empty($this->openai_key)) {
            return null;
        }
        
        $start_time = microtime(true);
        
        // Get or generate embedding for user question
        $user_embedding = $this->get_embedding($question);
        if (!$user_embedding) {
            return null;
        }
        
        // Find most similar FAQ by cosine similarity
        $table = $this->wpdb->prefix . 'chatbot_faq_index';
        $faqs = $this->wpdb->get_results(
            "SELECT id, question_text, answer_text, embedding_vector, confidence_score 
            FROM $table 
            WHERE embedding_vector IS NOT NULL 
            ORDER BY usage_count DESC 
            LIMIT 100", // Limit for performance
            ARRAY_A
        );
        
        $best_match = null;
        $best_similarity = 0;
        
        foreach ($faqs as $faq) {
            $faq_embedding = json_decode($faq['embedding_vector'], true);
            if (!$faq_embedding) {
                continue;
            }
            
            $similarity = $this->cosine_similarity($user_embedding, $faq_embedding);
            
            if ($similarity > $best_similarity) {
                $best_similarity = $similarity;
                $best_match = $faq;
            }
        }
        
        $elapsed_ms = round((microtime(true) - $start_time) * 1000);
        
        if (!$best_match || $best_similarity < self::THRESHOLDS['semantic']) {
            return null;
        }
        
        return [
            'faq_id' => $best_match['id'],
            'question' => $best_match['question_text'],
            'answer' => $best_match['answer_text'],
            'confidence' => $best_similarity,
            'strategy' => 'semantic',
            'match_time_ms' => $elapsed_ms
        ];
    }
    
    /**
     * Strategy 3: Fuzzy Match via Levenshtein distance
     *
     * @param string $question User question
     * @return array|null
     */
    private function fuzzy_match($question) {
        $start_time = microtime(true);
        $normalized = $this->normalize_question($question);
        
        $table = $this->wpdb->prefix . 'chatbot_faq_index';
        $faqs = $this->wpdb->get_results(
            "SELECT id, question_text, answer_text, confidence_score 
            FROM $table 
            ORDER BY usage_count DESC 
            LIMIT " . DCB_Config::EXPORT_BATCH_SIZE, // Smaller limit for Levenshtein performance
            ARRAY_A
        );
        
        $best_match = null;
        $best_score = 0;
        
        foreach ($faqs as $faq) {
            $faq_normalized = $this->normalize_question($faq['question_text']);
            $similarity = $this->levenshtein_similarity($normalized, $faq_normalized);
            
            if ($similarity > $best_score) {
                $best_score = $similarity;
                $best_match = $faq;
            }
        }
        
        $elapsed_ms = round((microtime(true) - $start_time) * 1000);
        
        if (!$best_match || $best_score < self::THRESHOLDS['fuzzy']) {
            return null;
        }
        
        return [
            'faq_id' => $best_match['id'],
            'question' => $best_match['question_text'],
            'answer' => $best_match['answer_text'],
            'confidence' => $best_score,
            'strategy' => 'fuzzy',
            'match_time_ms' => $elapsed_ms
        ];
    }
    
    /**
     * Strategy 4: Context Match using chat history
     *
     * @param string $question User question
     * @param array  $context  Recent chat messages
     * @return array|null
     */
    private function context_match($question, $context) {
        $start_time = microtime(true);
        
        // Type safety: ensure context is an array
        if (!is_array($context)) {
            $context = [];
        }
        
        // Extract keywords from context
        $context_text = implode(' ', array_map(function($msg) {
            return $msg['message'] ?? '';
        }, array_slice($context, -5))); // Last 5 messages
        
        $context_keywords = $this->extract_keywords($context_text);
        $question_keywords = $this->extract_keywords($question);
        
        // Find FAQs matching context keywords
        $table = $this->wpdb->prefix . 'chatbot_faq_index';
        
        // Build MATCH AGAINST query for fulltext search
        $search_terms = array_merge($context_keywords, $question_keywords);
        $search_query = implode(' ', array_slice($search_terms, 0, 10)); // Limit to 10 keywords
        
        $results = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT id, question_text, answer_text, 
                    MATCH(question_text) AGAINST(%s IN NATURAL LANGUAGE MODE) as relevance
            FROM $table 
            WHERE MATCH(question_text) AGAINST(%s IN NATURAL LANGUAGE MODE)
            ORDER BY relevance DESC 
            LIMIT 5",
            $search_query,
            $search_query
        ), ARRAY_A);
        
        if (empty($results)) {
            return null;
        }
        
        // Score based on relevance + keyword overlap
        $best_match = null;
        $best_score = 0;
        
        foreach ($results as $result) {
            $score = ($result['relevance'] / 10) * 0.65; // Normalize to 0-0.65 range
            
            if ($score > $best_score) {
                $best_score = $score;
                $best_match = $result;
            }
        }
        
        $elapsed_ms = round((microtime(true) - $start_time) * 1000);
        
        if (!$best_match || $best_score < self::THRESHOLDS['context']) {
            return null;
        }
        
        return [
            'faq_id' => $best_match['id'],
            'question' => $best_match['question_text'],
            'answer' => $best_match['answer_text'],
            'confidence' => $best_score,
            'strategy' => 'context',
            'match_time_ms' => $elapsed_ms
        ];
    }
    
    /**
     * Strategy 5: RAG Fallback using existing knowledge base
     *
     * @param string $question User question
     * @return array|null
     */
    private function rag_fallback($question) {
        // This integrates with the existing RAG system
        // We'll call the knowledge indexer for semantic search
        
        if (!class_exists('DCB_Knowledge_Indexer')) {
            return null;
        }
        
        $start_time = microtime(true);
        $indexer = new DCB_Knowledge_Indexer();
        
        // Use existing retrieve_chunks method
        $chunks = $indexer->retrieve_chunks($question, 3);
        
        if (empty($chunks)) {
            return null;
        }
        
        $elapsed_ms = round((microtime(true) - $start_time) * 1000);
        
        // Combine top chunks into answer
        $answer = implode("\n\n", array_map(function($chunk) {
            return $chunk['content'] ?? '';
        }, $chunks));
        
        // Average similarity score
        $avg_score = array_sum(array_map(function($chunk) {
            return $chunk['similarity'] ?? 0;
        }, $chunks)) / count($chunks);
        
        return [
            'faq_id' => null, // RAG doesn't have FAQ ID
            'question' => $question,
            'answer' => $answer,
            'confidence' => $avg_score,
            'strategy' => 'rag',
            'match_time_ms' => $elapsed_ms,
            'chunks_used' => count($chunks)
        ];
    }
    
    /**
     * Get or generate embedding for text
     *
     * @param string $text Input text
     * @return array|null 1536-dimensional vector
     */
    private function get_embedding($text) {
        $cache_key = 'dcb_embedding_' . md5($text);
        $cached = get_transient($cache_key);
        
        if ($cached !== false) {
            return json_decode($cached, true);
        }
        
        // Call OpenAI API for embedding
        $response = wp_remote_post('https://api.openai.com/v1/embeddings', [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->openai_key,
                'Content-Type' => 'application/json'
            ],
            'body' => json_encode([
                'input' => substr($text, 0, 8000), // Limit to 8k chars
                'model' => 'text-embedding-ada-002'
            ]),
            'timeout' => 15
        ]);
        
        if (is_wp_error($response)) {
            error_log('DCB FAQ Matcher: OpenAI API error - ' . $response->get_error_message());
            return null;
        }
        
        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        if (!isset($body['data'][0]['embedding'])) {
            return null;
        }
        
        $embedding = $body['data'][0]['embedding'];
        
        // Cache for 1 hour
        set_transient($cache_key, json_encode($embedding), self::EMBEDDING_CACHE_DURATION);
        
        return $embedding;
    }
    
    /**
     * Calculate cosine similarity between two vectors
     *
     * @param array $vec1 First vector
     * @param array $vec2 Second vector
     * @return float Similarity score 0-1
     */
    private function cosine_similarity($vec1, $vec2) {
        if (count($vec1) !== count($vec2)) {
            return 0;
        }
        
        $dot_product = 0;
        $magnitude1 = 0;
        $magnitude2 = 0;
        
        for ($i = 0; $i < count($vec1); $i++) {
            $dot_product += $vec1[$i] * $vec2[$i];
            $magnitude1 += $vec1[$i] * $vec1[$i];
            $magnitude2 += $vec2[$i] * $vec2[$i];
        }
        
        $magnitude1 = sqrt($magnitude1);
        $magnitude2 = sqrt($magnitude2);
        
        if ($magnitude1 == 0 || $magnitude2 == 0) {
            return 0;
        }
        
        return $dot_product / ($magnitude1 * $magnitude2);
    }
    
    /**
     * Calculate similarity using Levenshtein distance
     *
     * @param string $str1 First string
     * @param string $str2 Second string
     * @return float Similarity score 0-1
     */
    private function levenshtein_similarity($str1, $str2) {
        $max_len = max(strlen($str1), strlen($str2));
        
        if ($max_len == 0) {
            return 1.0;
        }
        
        $distance = levenshtein($str1, $str2);
        return 1 - ($distance / $max_len);
    }
    
    /**
     * Normalize question for matching
     *
     * @param string $question Input question
     * @return string Normalized question
     */
    private function normalize_question($question) {
        // Convert to lowercase
        $normalized = mb_strtolower($question, 'UTF-8');
        
        // Remove punctuation except ? and !
        $normalized = preg_replace('/[^\p{L}\p{N}\s?!]/u', '', $normalized);
        
        // Normalize whitespace
        $normalized = preg_replace('/\s+/', ' ', trim($normalized));
        
        return $normalized;
    }
    
    /**
     * Extract keywords from text
     *
     * @param string $text Input text
     * @return array Keywords
     */
    private function extract_keywords($text) {
        // Simple keyword extraction (can be improved with NLP)
        $stopwords = ['der', 'die', 'das', 'ein', 'eine', 'und', 'oder', 'aber', 'wenn', 'wie', 'was', 'wo', 'wann'];
        
        $words = preg_split('/\s+/', mb_strtolower($text, 'UTF-8'));
        $words = array_filter($words, function($word) use ($stopwords) {
            return strlen($word) > 3 && !in_array($word, $stopwords);
        });
        
        // Get word frequencies
        $frequencies = array_count_values($words);
        arsort($frequencies);
        
        return array_slice(array_keys($frequencies), 0, 10);
    }
    
    /**
     * Track FAQ usage for analytics
     *
     * @param int    $faq_id  FAQ ID
     * @param string $strategy Matching strategy used
     */
    private function track_usage($faq_id, $strategy) {
        $table = $this->wpdb->prefix . 'chatbot_faq_index';
        
        $this->wpdb->query($this->wpdb->prepare(
            "UPDATE $table 
            SET usage_count = usage_count + 1 
            WHERE id = %d",
            $faq_id
        ));
        
        // Log to analytics (if exists)
        if (function_exists('dcb_track_event')) {
            dcb_track_event('faq_match', [
                'faq_id' => $faq_id,
                'strategy' => $strategy
            ]);
        }
    }
    
    /**
     * Store user feedback for FAQ
     *
     * @param int    $faq_id       FAQ ID
     * @param string $feedback_type positive|negative|report
     * @param string $user_question Original question
     * @param string $comment       Optional comment
     * @return bool Success
     */
    public function store_feedback($faq_id, $feedback_type, $user_question = '', $comment = '') {
        $table = $this->wpdb->prefix . 'chatbot_faq_feedback';
        
        $data = [
            'faq_id' => $faq_id,
            'user_id' => get_current_user_id(),
            'session_id' => $this->get_session_id(),
            'feedback_type' => $feedback_type,
            'user_question' => $user_question,
            'comment' => $comment,
            'ip_address' => $this->get_client_ip(),
            'created_at' => current_time('mysql')
        ];
        
        $result = $this->wpdb->insert($table, $data);
        
        // Trigger success rate recalculation
        if ($result) {
            $this->recalculate_success_rate($faq_id);
        }
        
        return $result !== false;
    }
    
    /**
     * Recalculate success rate for FAQ
     *
     * @param int $faq_id FAQ ID
     */
    private function recalculate_success_rate($faq_id) {
        // Try stored procedure first
        $result = $this->wpdb->query($this->wpdb->prepare(
            "CALL dcb_calculate_faq_success_rate(%d)",
            $faq_id
        ));
        
        // Fallback to manual calculation if procedure doesn't exist
        if ($result === false) {
            $feedback_table = $this->wpdb->prefix . 'chatbot_faq_feedback';
            $faq_table = $this->wpdb->prefix . 'chatbot_faq_index';
            
            $stats = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT 
                    SUM(CASE WHEN feedback_type = 'positive' THEN 1 ELSE 0 END) as positive,
                    COUNT(*) as total
                FROM $feedback_table 
                WHERE faq_id = %d 
                    AND feedback_type IN ('positive', 'negative')
                    AND created_at >= DATE_SUB(NOW(), INTERVAL 90 DAY)",
                $faq_id
            ));
            
            if ($stats && $stats->total > 0) {
                $success_rate = ($stats->positive / $stats->total) * 100;
                
                $this->wpdb->update(
                    $faq_table,
                    ['success_rate' => $success_rate],
                    ['id' => $faq_id]
                );
            }
        }
    }
    
    /**
     * Get current session ID
     *
     * @return string Session ID
     */
    private function get_session_id() {
        if (!session_id()) {
            session_start();
        }
        return session_id();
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
