<?php
/**
 * DCB Configuration Constants
 *
 * Centralizes all magic numbers and configuration values used throughout the plugin.
 * This eliminates hardcoded values and makes the codebase more maintainable.
 *
 * @package Dual_Chatbot
 * @since 1.0.6
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Configuration constants for the Dual Chatbot Plugin
 *
 * @since 1.0.6
 */
class DCB_Config {
    
    // ==========================================
    // MESSAGE LIMITS
    // ==========================================
    
    /**
     * Maximum length of a chat message (OpenAI limit consideration)
     *
     * @var int
     */
    const MAX_MESSAGE_LENGTH = 4000;
    
    /**
     * Maximum length of user input before truncation
     *
     * @var int
     */
    const MAX_USER_INPUT_LENGTH = 2000;
    
    /**
     * Minimum message length to be considered valid
     *
     * @var int
     */
    const MIN_MESSAGE_LENGTH = 1;
    
    // ==========================================
    // RAG CONFIGURATION
    // ==========================================
    
    /**
     * Default number of RAG results to retrieve
     *
     * @var int
     */
    const DEFAULT_RAG_RESULTS = 5;
    
    /**
     * Maximum number of RAG results allowed
     *
     * @var int
     */
    const MAX_RAG_RESULTS = 10;
    
    /**
     * Minimum similarity threshold for RAG results (0.0 - 1.0)
     *
     * @var float
     */
    const RAG_SIMILARITY_THRESHOLD = 0.7;
    
    /**
     * Default size of text chunks for RAG indexing (characters)
     * Used when no custom value is set
     *
     * @var int
     */
    const DEFAULT_CHUNK_SIZE = 800;
    
    /**
     * Size of text chunks for RAG indexing (characters)
     * Maximum recommended size
     *
     * @var int
     */
    const CHUNK_SIZE = 1000;
    
    /**
     * Default overlap between chunks to maintain context (characters)
     *
     * @var int
     */
    const DEFAULT_CHUNK_OVERLAP = 100;
    
    /**
     * Overlap between chunks to maintain context (characters)
     *
     * @var int
     */
    const CHUNK_OVERLAP = 200;
    
    // ==========================================
    // RATE LIMITING
    // ==========================================
    
    /**
     * Maximum requests allowed per time window
     *
     * @var int
     */
    const RATE_LIMIT_REQUESTS = 20;
    
    /**
     * Time window for rate limiting (minutes)
     *
     * @var int
     */
    const RATE_LIMIT_WINDOW_MINUTES = 1;
    
    /**
     * Burst allowance for rate limiting
     *
     * @var int
     */
    const RATE_LIMIT_BURST = 5;
    
    // ==========================================
    // CRON & BACKGROUND TASKS
    // ==========================================
    
    /**
     * Batch size for data export operations
     *
     * @var int
     */
    const EXPORT_BATCH_SIZE = 50;
    
    /**
     * Batch size for RAG indexer operations
     *
     * @var int
     */
    const INDEXER_BATCH_SIZE = 10;
    
    /**
     * Batch size for cleanup operations
     *
     * @var int
     */
    const CLEANUP_BATCH_SIZE = 100;
    
    // ==========================================
    // DATA RETENTION
    // ==========================================
    
    /**
     * Default data retention period (days)
     *
     * @var int
     */
    const DEFAULT_RETENTION_DAYS = 180;
    
    /**
     * Minimum retention period (days)
     *
     * @var int
     */
    const MIN_RETENTION_DAYS = 30;
    
    /**
     * Maximum retention period (days)
     *
     * @var int
     */
    const MAX_RETENTION_DAYS = 3650; // 10 years
    
    // ==========================================
    // CACHE DURATIONS
    // ==========================================
    
    /**
     * Short cache TTL (seconds) - 5 minutes
     *
     * @var int
     */
    const CACHE_TTL_SHORT = 300;
    
    /**
     * Medium cache TTL (seconds) - 1 hour
     *
     * @var int
     */
    const CACHE_TTL_MEDIUM = 3600;
    
    /**
     * Long cache TTL (seconds) - 24 hours
     *
     * @var int
     */
    const CACHE_TTL_LONG = 86400;
    
    // ==========================================
    // PAGINATION
    // ==========================================
    
    /**
     * Default number of items per page
     *
     * @var int
     */
    const DEFAULT_PAGE_SIZE = 20;
    
    /**
     * Maximum items per page
     *
     * @var int
     */
    const MAX_PAGE_SIZE = 100;
    
    // ==========================================
    // FILE UPLOAD
    // ==========================================
    
    /**
     * Maximum upload file size (MB)
     *
     * @var int
     */
    const MAX_UPLOAD_SIZE_MB = 10;
    
    /**
     * Allowed file types for knowledge base uploads
     *
     * @var array<string>
     */
    const ALLOWED_FILE_TYPES = ['pdf', 'txt', 'doc', 'docx'];
    
    // ==========================================
    // OPENAI CONFIGURATION
    // ==========================================
    
    /**
     * Default response length (tokens)
     *
     * @var int
     */
    const DEFAULT_RESPONSE_LENGTH = 800;
    
    /**
     * Minimum response length (tokens)
     *
     * @var int
     */
    const MIN_RESPONSE_LENGTH = 100;
    
    /**
     * Maximum tokens for OpenAI requests
     *
     * @var int
     */
    const OPENAI_MAX_TOKENS = 4000;
    
    /**
     * Temperature setting for OpenAI (0.0 - 2.0)
     *
     * @var float
     */
    const OPENAI_TEMPERATURE = 0.7;
    
    /**
     * Default OpenAI model
     *
     * @var string
     */
    const OPENAI_DEFAULT_MODEL = 'gpt-4';
    
    /**
     * Embeddings model for RAG
     *
     * @var string
     */
    const OPENAI_EMBEDDINGS_MODEL = 'text-embedding-ada-002';
    
    /**
     * Embeddings dimensions
     *
     * @var int
     */
    const EMBEDDINGS_DIMENSIONS = 1536;
    
    // ==========================================
    // HELPER METHODS
    // ==========================================
    
    /**
     * Get retention days with filter support
     *
     * Allows runtime configuration override via WordPress filter.
     *
     * @since 1.0.6
     * @return int Number of retention days
     */
    public static function get_retention_days(): int {
        /**
         * Filter the data retention period
         *
         * @since 1.0.6
         * @param int $days Default retention days
         */
        return (int) apply_filters('dcb_retention_days', self::DEFAULT_RETENTION_DAYS);
    }
    
    /**
     * Get RAG results count with filter support
     *
     * @since 1.0.6
     * @return int Number of RAG results to retrieve
     */
    public static function get_rag_results_count(): int {
        /**
         * Filter the number of RAG results
         *
         * @since 1.0.6
         * @param int $count Default RAG results count
         */
        return (int) apply_filters('dcb_rag_results_count', self::DEFAULT_RAG_RESULTS);
    }
    
    /**
     * Get export batch size with filter support
     *
     * @since 1.0.6
     * @return int Batch size for exports
     */
    public static function get_export_batch_size(): int {
        /**
         * Filter the export batch size
         *
         * @since 1.0.6
         * @param int $size Default batch size
         */
        return (int) apply_filters('dcb_export_batch_size', self::EXPORT_BATCH_SIZE);
    }
    
    /**
     * Validate message length
     *
     * @since 1.0.6
     * @param string $message Message to validate
     * @return bool True if valid length
     */
    public static function is_valid_message_length(string $message): bool {
        $length = strlen($message);
        return $length >= self::MIN_MESSAGE_LENGTH && $length <= self::MAX_MESSAGE_LENGTH;
    }
    
    /**
     * Get all configuration as array (for debugging/admin display)
     *
     * @since 1.0.6
     * @return array<string, mixed> Configuration values
     */
    public static function get_all_config(): array {
        $reflection = new ReflectionClass(__CLASS__);
        $constants = $reflection->getConstants();
        
        return [
            'message_limits' => [
                'max' => $constants['MAX_MESSAGE_LENGTH'],
                'min' => $constants['MIN_MESSAGE_LENGTH'],
                'user_input_max' => $constants['MAX_USER_INPUT_LENGTH'],
            ],
            'rag' => [
                'default_results' => $constants['DEFAULT_RAG_RESULTS'],
                'max_results' => $constants['MAX_RAG_RESULTS'],
                'similarity_threshold' => $constants['RAG_SIMILARITY_THRESHOLD'],
                'chunk_size' => $constants['CHUNK_SIZE'],
                'chunk_overlap' => $constants['CHUNK_OVERLAP'],
            ],
            'rate_limiting' => [
                'requests' => $constants['RATE_LIMIT_REQUESTS'],
                'window_minutes' => $constants['RATE_LIMIT_WINDOW_MINUTES'],
                'burst' => $constants['RATE_LIMIT_BURST'],
            ],
            'retention' => [
                'default_days' => self::get_retention_days(),
                'min_days' => $constants['MIN_RETENTION_DAYS'],
                'max_days' => $constants['MAX_RETENTION_DAYS'],
            ],
            'cache' => [
                'short' => $constants['CACHE_TTL_SHORT'],
                'medium' => $constants['CACHE_TTL_MEDIUM'],
                'long' => $constants['CACHE_TTL_LONG'],
            ],
            'openai' => [
                'max_tokens' => $constants['OPENAI_MAX_TOKENS'],
                'temperature' => $constants['OPENAI_TEMPERATURE'],
                'model' => $constants['OPENAI_DEFAULT_MODEL'],
                'embeddings_model' => $constants['OPENAI_EMBEDDINGS_MODEL'],
            ],
        ];
    }
}
