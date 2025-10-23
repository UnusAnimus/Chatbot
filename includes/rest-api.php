<?php
/**
 * REST API endpoints for the Dual Chatbot Plugin.
 *
 * This class registers the necessary REST routes and handles inbound
 * requests.  Each endpoint validates the nonce provided by the front end
 * before performing any server‑side operations.  The endpoints support
 * submitting a chat message, retrieving past messages, and transcribing
 * audio via Whisper.
 */
if (!defined('ABSPATH')) {
    exit;
}

// Asset enqueue and widget markup are handled in the main plugin file.

// === Helpers ================================================================
if (!function_exists('dcb_require_nonce')) {
    /**
     * Verify REST request via WP Nonce and optional capability.
     * Returns true on success or WP_Error on failure.
     */
    function dcb_require_nonce(WP_REST_Request $request, $capability = null) {
        $nonce = $request->get_header('x_wp_nonce');
        if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
            return new WP_Error('dcb_rest_forbidden', __('Invalid or missing REST nonce.', 'dual-chatbot'), ['status' => 403]);
        }
        if ($capability && !current_user_can($capability)) {
            return new WP_Error('dcb_rest_cap', __('Insufficient permissions.', 'dual-chatbot'), ['status' => 403]);
        }
        return true;
    }
}

if (!function_exists('dcb_rate_limit_ok')) {
    /**
     * Lightweight per-minute rate limit bucket.
     */
    function dcb_rate_limit_ok(string $key, int $maxPerMinute = 30): bool {
        $bucket = 'dcb_rl_' . $key . '_' . gmdate('YmdHi');
        $count = (int) get_transient($bucket);
        if ($count >= $maxPerMinute) {
            return false;
        }
        set_transient($bucket, $count + 1, MINUTE_IN_SECONDS + 5);
        return true;
    }
}

if (!function_exists('dcb_count_words')) {
    /**
     * Count words in a string (whitespace-separated).
     * More accurate than character count for multi-language support.
     */
    function dcb_count_words($text) {
        if (!is_string($text) || trim($text) === '') {
            return 0;
        }
        // Remove extra whitespace and split by whitespace
        $text = preg_replace('/\s+/u', ' ', trim($text));
        $words = explode(' ', $text);
        return count(array_filter($words, function($w) {
            return trim($w) !== '';
        }));
    }
}

// === KLASSEN-START ===
class Dual_Chatbot_Rest_API {
    // API versioning & namespaces (filterable for future v2 changes)
    private const NS_PUBLIC   = 'chatbot';
    private const NS_INTERNAL = 'dual-chatbot';
    private const VERSION     = 'v1';
    // Simple rate limit config for ch/v1 submit
    private const RL_MAX_REQUESTS = 20;            // max requests per window
    private const RL_WINDOW_SEC   = 5 * 60;        // 5 minutes

    public static function public_base(): string {
        $ns = apply_filters('dual_chatbot_api_ns_public', self::NS_PUBLIC);
        $v  = apply_filters('dual_chatbot_api_version', self::VERSION);
        return $ns . '/' . $v;
    }
    public static function internal_base(): string {
        $ns = apply_filters('dual_chatbot_api_ns_internal', self::NS_INTERNAL);
        $v  = apply_filters('dual_chatbot_api_version', self::VERSION);
        return $ns . '/' . $v;
    }
    private static ?Dual_Chatbot_Rest_API $instance = null;

    public static function get_instance(): Dual_Chatbot_Rest_API {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('rest_api_init', [$this, 'register_routes']);
        // Add Retry-After header for rate-limited responses
        add_filter('rest_request_after_callbacks', [$this, 'add_retry_after_header'], 10, 3);
    }

    /**
     * Add Retry-After HTTP header when rate limit is exceeded.
     *
     * @param WP_REST_Response|WP_HTTP_Response|WP_Error|mixed $response Result to send to the client.
     * @param array                                              $handler  Route handler used for the request.
     * @param WP_REST_Request                                    $request  Request used to generate the response.
     * @return WP_REST_Response|WP_HTTP_Response|WP_Error|mixed
     */
    public function add_retry_after_header($response, $handler, $request) {
        if (is_wp_error($response)) {
            $error_data = $response->get_error_data();
            if (is_array($error_data) && isset($error_data['status']) && $error_data['status'] === 429) {
                if (isset($error_data['retry_after'])) {
                    $retry_after = (int) $error_data['retry_after'];
                    // Create a proper REST response with the header
                    $rest_response = new \WP_REST_Response([
                        'code'    => $response->get_error_code(),
                        'message' => $response->get_error_message(),
                        'data'    => $error_data,
                    ], 429);
                    $rest_response->header('Retry-After', $retry_after);
                    return $rest_response;
                }
            }
        }
        return $response;
    }

    public function register_routes(): void {
        $pub = self::public_base();
        $int = self::internal_base();

        // Public chat routes
        register_rest_route($pub, '/submit_message', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_submit_message'],
            'permission_callback' => [$this, 'permission_advisor_or_public'],
            'args'     => [
                'message' => [ 'type' => 'string', 'required' => true,
                    'sanitize_callback' => [$this, 'sanitize_message_field'],
                    'validate_callback' => [$this, 'validate_message_field'],
                ],
                'context' => [ 'type' => 'string', 'required' => true, 'enum' => ['faq','advisor'], 'sanitize_callback' => 'sanitize_text_field' ],
                'session_id' => [ 'type' => 'string', 'required' => false, 'sanitize_callback' => [$this, 'sanitize_session_id_field'], 'validate_callback' => [$this, 'validate_session_id_field'] ],
                'client_msg_id' => [ 'type' => 'string', 'required' => false, 'sanitize_callback' => [$this, 'sanitize_client_msg_id_field'] ],
                'web_search' => [ 'type' => 'boolean', 'required' => false, 'sanitize_callback' => [$this, 'sanitize_bool_field'] ],
            ],
        ]);

        register_rest_route($pub, '/get_history', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_get_history'],
            'permission_callback' => [$this, 'permission_members_only'],
            'args' => [
                'session_id' => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => [$this, 'sanitize_session_id_field'], 'validate_callback' => [$this, 'validate_session_id_field'] ],
                'offset' => [ 'type' => 'integer', 'required' => false, 'default' => 0, 'sanitize_callback' => 'absint' ],
                'limit' => [ 'type' => 'integer', 'required' => false, 'default' => 50, 'sanitize_callback' => function($v){ return min(100, max(1, absint($v))); } ],
            ],
        ]);

        register_rest_route($pub, '/transcribe_audio', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_transcribe_audio'],
            'permission_callback' => [$this, 'permission_members_only'],
        ]);
        
        // Lead capture endpoint (FAQ bot) - Allow public access
        register_rest_route($pub, '/capture_lead', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_capture_lead'],
            'permission_callback' => '__return_true', // Public endpoint
            'args' => [
                'name' => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ],
                'email' => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_email', 'validate_callback' => 'is_email' ],
                'interest' => [ 'type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_text_field' ],
            ],
        ]);
        
        // Event registration endpoint (Advisor bot)
        register_rest_route($pub, '/register_event', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_register_event'],
            'permission_callback' => [$this, 'permission_members_only'],
            'args' => [
                'event_name' => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ],
                'attendee_count' => [ 'type' => 'integer', 'required' => false, 'default' => 1, 'sanitize_callback' => 'absint' ],
                'message' => [ 'type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_textarea_field' ],
            ],
        ]);

        register_rest_route($pub, '/list_sessions', [
            'methods' => 'GET',
            'callback' => [$this, 'handle_list_sessions'],
            'permission_callback' => [$this, 'permission_members_only'],
        ]);

        register_rest_route($pub, '/check_membership', [
            'methods' => 'GET',
            'callback' => [$this, 'handle_check_membership'],
            'permission_callback' => function($request) {
                return dcb_require_nonce($request, 'read');
            },
        ]);

        register_rest_route($pub, '/rename_session', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_rename_session'],
            'permission_callback' => [$this, 'permission_members_only'],
            'args'    => [
                'session_id' => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => [$this, 'sanitize_session_id_field'], 'validate_callback' => [$this, 'validate_session_id_field'] ],
                'title'      => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => [$this, 'sanitize_small_text'], 'validate_callback' => [$this, 'validate_small_text'] ],
                'context'    => [ 'type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_text_field' ],
            ],
        ]);

        register_rest_route($pub, '/delete_session', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_delete_session'],
            'permission_callback' => [$this, 'permission_members_only'],
            'args'    => [
                'session_id' => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => [$this, 'sanitize_session_id_field'], 'validate_callback' => [$this, 'validate_session_id_field'] ],
                'context'    => [ 'type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_text_field' ],
            ],
        ]);

        register_rest_route($pub, '/search_sessions', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_search_sessions'],
            'permission_callback' => [$this, 'permission_members_only'],
            'args'    => [
                'query'   => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => [$this, 'sanitize_small_text'], 'validate_callback' => [$this, 'validate_small_text'] ],
                'context' => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ],
            ],
        ]);

        // Streaming endpoint (NDJSON over HTTP)
        register_rest_route($pub, '/stream_message', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_stream_message'],
            'permission_callback' => [$this, 'permission_advisor_or_public'],
            'args'     => [
                'message'    => [ 'type' => 'string',  'required' => true, 'sanitize_callback' => [$this, 'sanitize_message_field'], 'validate_callback' => [$this, 'validate_message_field'] ],
                'context'    => [ 'type' => 'string',  'required' => true, 'enum' => ['faq','advisor'], 'sanitize_callback' => 'sanitize_text_field' ],
                'session_id' => [ 'type' => 'string',  'required' => false, 'sanitize_callback' => [$this, 'sanitize_session_id_field'], 'validate_callback' => [$this, 'validate_session_id_field'] ],
                'client_msg_id' => [ 'type' => 'string', 'required' => false, 'sanitize_callback' => [$this, 'sanitize_client_msg_id_field'] ],
                'web_search' => [ 'type' => 'boolean', 'required' => false, 'sanitize_callback' => [$this, 'sanitize_bool_field'] ],
            ],
        ]);

        // Custom Instructions endpoints (admin-only) - separate for FAQ and Advisor
        register_rest_route($int, '/custom_instructions/(?P<bot_type>faq|advisor)', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_get_custom_instructions'],
            'permission_callback' => function($request) {
                // wp.apiFetch automatically adds nonce, just check capabilities
                return current_user_can('manage_options');
            },
        ]);
        
        register_rest_route($int, '/custom_instructions/(?P<bot_type>faq|advisor)', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_save_custom_instructions'],
            'permission_callback' => function($request) {
                // wp.apiFetch automatically adds nonce, just check capabilities
                return current_user_can('manage_options');
            },
            'args' => [
                'instructions' => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => 'wp_kses_post' ],
            ],
        ]);

        // Client-side finalize (safety persist) – saves a bot/user message to history
        register_rest_route('chatbot/v1', '/append_history', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_append_history'],
            'permission_callback' => [$this, 'permission_members_only'],
            'args'     => [
                'session_id' => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => [$this, 'sanitize_session_id_field'], 'validate_callback' => [$this, 'validate_session_id_field'] ],
                'message'    => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => [$this, 'sanitize_message_field'], 'validate_callback' => [$this, 'validate_message_field'] ],
                'sender'     => [ 'type' => 'string', 'required' => true, 'enum' => ['user','bot'], 'sanitize_callback' => 'sanitize_text_field' ],
                'context'    => [ 'type' => 'string', 'required' => false, 'enum' => ['faq','advisor'], 'sanitize_callback' => 'sanitize_text_field' ],
                'client_msg_id' => [ 'type' => 'string', 'required' => false, 'sanitize_callback' => [$this, 'sanitize_client_msg_id_field'] ],
                'reply_to_client_msg_id' => [ 'type' => 'string', 'required' => false, 'sanitize_callback' => [$this, 'sanitize_client_msg_id_field'] ],
            ],
        ]);

        register_rest_route($pub, '/edit_message', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_edit_message'],
            'permission_callback' => [$this, 'permission_members_only'],
            'args'     => [
                'id'         => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint', 'validate_callback' => [$this, 'validate_id_positive'] ],
                'session_id' => [ 'type' => 'string',  'required' => true, 'sanitize_callback' => [$this, 'sanitize_session_id_field'], 'validate_callback' => [$this, 'validate_session_id_field'] ],
                'content'    => [ 'type' => 'string',  'required' => true, 'sanitize_callback' => [$this, 'sanitize_message_field'], 'validate_callback' => [$this, 'validate_message_field'] ],
            ],
        ]);

        // Edit any message (user or bot). Used when regenerating to overwrite the bot answer in place.
        register_rest_route($pub, '/edit_bot_message', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_edit_bot_message'],
            'permission_callback' => [$this, 'permission_members_only'],
            'args'     => [
                'id'         => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint', 'validate_callback' => [$this, 'validate_id_positive'] ],
                'session_id' => [ 'type' => 'string',  'required' => true, 'sanitize_callback' => [$this, 'sanitize_session_id_field'], 'validate_callback' => [$this, 'validate_session_id_field'] ],
                'content'    => [ 'type' => 'string',  'required' => true, 'sanitize_callback' => [$this, 'sanitize_message_field'], 'validate_callback' => [$this, 'validate_message_field'] ],
            ],
        ]);

        register_rest_route($pub, '/delete_message', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_delete_message'],
            'permission_callback' => [$this, 'permission_members_only'],
            'args'     => [
                'id'         => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint', 'validate_callback' => [$this, 'validate_id_positive'] ],
                'session_id' => [ 'type' => 'string',  'required' => true, 'sanitize_callback' => [$this, 'sanitize_session_id_field'], 'validate_callback' => [$this, 'validate_session_id_field'] ],
            ],
        ]);

        register_rest_route($pub, '/react_message', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_react_message'],
            'permission_callback' => [$this, 'permission_members_only'],
            'args'     => [
                'id'       => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint', 'validate_callback' => [$this, 'validate_id_positive'] ],
                'reaction' => [ 'type' => 'string',  'required' => true, 'enum' => ['up','down'], 'sanitize_callback' => 'sanitize_text_field' ],
                'feedback' => [ 'type' => 'string',  'required' => false, 'sanitize_callback' => [$this, 'sanitize_small_text'], 'validate_callback' => [$this, 'validate_small_text'] ],
            ],
        ]);

        // Analytics tracking endpoint (write-only; CSRF-protected via nonce).
        // Internal routes (analytics, client-log)
        register_rest_route($int, '/analytics/track', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_analytics_track'],
            'permission_callback' => function($request) {
                // Rate limit: max 60 analytics events per minute per IP
                $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field((string)$_SERVER['REMOTE_ADDR']) : '0.0.0.0';
                if (!dcb_rate_limit_ok('analytics_' . $ip, 60)) {
                    return new WP_Error('dcb_rl', __('Too many analytics requests.', 'dual-chatbot'), ['status' => 429, 'retry_after' => 60]);
                }
                return $this->permission_callback($request);
            },
            'args'     => [
                'type' => [ 'type' => 'string', 'required' => true, 'enum' => ['session_start','message_user','message_bot','session_end','perf_ui','perf_server'] ],
                'session_id' => [ 'type' => 'string', 'required' => true ],
                'client_id'  => [ 'type' => 'string', 'required' => false ],
                'msg_id'     => [ 'type' => 'string', 'required' => false ],
                'reply_to'   => [ 'type' => 'string', 'required' => false ],
                'kb_hit'     => [ 'type' => 'boolean','required' => false ],
                'latency_ms' => [ 'type' => 'integer','required' => false ],
                'ts'         => [ 'type' => 'string', 'required' => false ],
            ],
        ]);

        // Client-side error logging endpoint (honors debug option and rate limits).
        register_rest_route($int, '/client-log', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_client_log'],
            'permission_callback' => [$this, 'permission_callback'],
            'args'     => [
                'level'      => [ 'type' => 'string', 'required' => true,  'enum' => ['debug','info','warn','error'] ],
                'message'    => [ 'type' => 'string', 'required' => true ],
                'stack'      => [ 'type' => 'string', 'required' => false ],
                'session_id' => [ 'type' => 'string', 'required' => false ],
                'client_id'  => [ 'type' => 'string', 'required' => false ],
                'context'    => [ 'type' => 'string', 'required' => false ],
                'url'        => [ 'type' => 'string', 'required' => false ],
                'line'       => [ 'type' => 'integer','required' => false ],
                'col'        => [ 'type' => 'integer','required' => false ],
            ],
        ]);

        // Lightweight compatibility routes under `ch/v1`
        register_rest_route('ch/v1', '/submit', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_ch_submit'],
            'permission_callback' => [$this, 'permission_submit'],
            'args'     => [
                'message'    => [ 'type' => 'string', 'required' => true ],
                'session_id' => [ 'type' => 'string', 'required' => false ],
                'context'    => [ 'type' => 'string', 'required' => false ],
            ],
        ]);

        register_rest_route('ch/v1', '/sessions', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_ch_sessions'],
            'permission_callback' => [$this, 'permission_read'],
        ]);

        $allowed_contexts = ['faq','advisor','members','kb'];
        register_rest_route('ch/v1', '/context/(?P<context>[a-zA-Z0-9_-]+)', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_ch_context'],
            'permission_callback' => function($request) use ($allowed_contexts) {
                $context = sanitize_key((string) $request->get_param('context'));
                if (!in_array($context, $allowed_contexts, true)) {
                    return new WP_Error('dcb_invalid_context', __('Invalid context.', 'dual-chatbot'), ['status' => 400]);
                }
                // Simple rate-limit per IP for public route
                $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field((string) $_SERVER['REMOTE_ADDR']) : '0.0.0.0';
                $client_key = 'ip_' . $ip;
                if (function_exists('dcb_rate_limit_ok') && !dcb_rate_limit_ok('context_' . $client_key, 30)) {
                    return new WP_Error('dcb_rl', __('Too many requests, slow down.', 'dual-chatbot'), ['status' => 429]);
                }
                // Publicly allowed contexts only return generic, non-personal data.
                // If a context becomes private later, switch to: return dcb_require_nonce($request, 'read');
                return true;
            },
        ]);

        // Settings endpoints (namespace: dual-chatbot/v1)
        register_rest_route($int, '/settings', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_get_settings'],
            'permission_callback' => [$this, 'permission_manage_settings'],
        ]);

        register_rest_route($int, '/settings', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_update_settings'],
            'permission_callback' => [$this, 'permission_manage_settings'],
        ]);

        // System diagnostics endpoint for admin dashboard
        register_rest_route($int, '/system-diagnostics', [
            'methods'  => 'GET',
            'callback' => [$this, 'get_system_diagnostics'],
            'permission_callback' => [$this, 'permission_manage_settings'],
        ]);

        // WordPress pages endpoint (for page selector in admin UI)
        register_rest_route($int, '/pages', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_get_pages'],
            'permission_callback' => [$this, 'permission_manage_settings'],
        ]);

        // Analytics endpoint
        register_rest_route($int, '/analytics', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_get_analytics'],
            'permission_callback' => [$this, 'permission_manage_settings'],
            'args'     => [
                'days' => [
                    'type' => 'integer',
                    'required' => false,
                    'default' => 7,
                    'sanitize_callback' => 'absint',
                    // Validation removed: invalid values handled by fallback in handler
                ],
            ],
        ]);

        // Clear cache endpoint
        register_rest_route($int, '/clear-cache', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_clear_cache'],
            'permission_callback' => [$this, 'permission_manage_settings'],
        ]);

        // Knowledge Base endpoints
        register_rest_route($int, '/knowledge', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_list_knowledge'],
            'permission_callback' => [$this, 'permission_manage_settings'],
            'args' => [
                'page' => [
                    'type' => 'integer',
                    'default' => 1,
                    'minimum' => 1,
                    'sanitize_callback' => 'absint',
                ],
                'per_page' => [
                    'type' => 'integer',
                    'default' => 50,
                    'minimum' => 1,
                    'maximum' => 100,
                    'sanitize_callback' => 'absint',
                ],
                'search' => [
                    'type' => 'string',
                    'default' => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'scope' => [
                    'type' => 'string',
                    'default' => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'orderby' => [
                    'type' => 'string',
                    'default' => 'date',
                    'enum' => ['title', 'date', 'scope'],
                ],
                'order' => [
                    'type' => 'string',
                    'default' => 'desc',
                    'enum' => ['asc', 'desc'],
                ],
                'include_counts' => [
                    'type' => 'boolean',
                    'default' => false,
                    'sanitize_callback' => 'rest_sanitize_boolean',
                ],
            ],
        ]);

        register_rest_route($int, '/knowledge', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_create_knowledge'],
            'permission_callback' => [$this, 'permission_manage_settings'],
        ]);

        register_rest_route($int, '/knowledge/(?P<id>\d+)', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_get_knowledge'],
            'permission_callback' => [$this, 'permission_manage_settings'],
        ]);

        register_rest_route($int, '/knowledge/(?P<id>\d+)', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_update_knowledge'],
            'permission_callback' => [$this, 'permission_manage_settings'],
        ]);

        register_rest_route($int, '/knowledge/(?P<id>\d+)', [
            'methods'  => 'DELETE',
            'callback' => [$this, 'handle_delete_knowledge'],
            'permission_callback' => [$this, 'permission_manage_settings'],
        ]);
        
        // Export endpoints (User Chat Data Export - DSGVO)
        register_rest_route($int, '/users/search', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_users_search'],
            'permission_callback' => [$this, 'permission_manage_settings'],
            'args'     => [
                'q' => [
                    'type' => 'string',
                    'required' => true,
                    'sanitize_callback' => 'sanitize_text_field',
                    'validate_callback' => function($value) {
                        return strlen($value) >= 2;
                    },
                ],
            ],
        ]);
        
        register_rest_route($int, '/users/(?P<id>\d+)/stats', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_user_stats'],
            'permission_callback' => [$this, 'permission_manage_settings'],
        ]);
        
        register_rest_route($int, '/export/start', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_export_start'],
            'permission_callback' => [$this, 'permission_manage_settings'],
            'args'     => [
                'user_id' => [
                    'type' => 'integer',
                    'required' => true,
                    'sanitize_callback' => 'absint',
                ],
                'format' => [
                    'type' => 'string',
                    'required' => true,
                    'enum' => ['pdf', 'json', 'csv'],
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'date_from' => [
                    'type' => 'string',
                    'required' => false,
                    'sanitize_callback' => 'sanitize_text_field',
                    'validate_callback' => function($value) {
                        return empty($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
                    },
                ],
                'date_to' => [
                    'type' => 'string',
                    'required' => false,
                    'sanitize_callback' => 'sanitize_text_field',
                    'validate_callback' => function($value) {
                        return empty($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
                    },
                ],
            ],
        ]);
        
        register_rest_route($int, '/export/(?P<job_id>[a-f0-9-]+)/status', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_export_status'],
            'permission_callback' => [$this, 'permission_manage_settings'],
        ]);
        
        register_rest_route($int, '/export/(?P<job_id>[a-f0-9-]+)/download', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_export_download'],
            'permission_callback' => [$this, 'permission_manage_settings'],
        ]);
        
        // Data retention settings endpoint
        register_rest_route($int, '/retention', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_get_retention'],
            'permission_callback' => [$this, 'permission_manage_settings'],
        ]);
        
        register_rest_route($int, '/retention', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_update_retention'],
            'permission_callback' => [$this, 'permission_manage_settings'],
            'args'     => [
                'retention_days' => [
                    'type' => 'integer',
                    'required' => true,
                    'sanitize_callback' => 'absint',
                    'validate_callback' => function($value) {
                        // 0 = unlimited, or 7-3650 days
                        return $value === 0 || ($value >= 7 && $value <= 3650);
                    },
                ],
            ],
        ]);
        
        // ========================================================================
        // FAQ Intelligence & Advanced Retention Endpoints
        // ========================================================================
        
        // Public FAQ endpoints (namespace: chatbot/v1)
        register_rest_route($pub, '/faq/suggestions', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_faq_suggestions'],
            'permission_callback' => '__return_true', // Public
            'args' => [
                'question' => ['type' => 'string', 'required' => true],
                'context' => ['type' => 'array', 'required' => false, 'default' => []],
            ],
        ]);
        
        register_rest_route($pub, '/faq/feedback', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_faq_feedback'],
            'permission_callback' => '__return_true', // Public
            'args' => [
                'faq_id' => ['type' => 'integer', 'required' => true],
                'feedback_type' => ['type' => 'string', 'required' => true, 'enum' => ['positive', 'negative', 'report']],
                'user_question' => ['type' => 'string', 'required' => false, 'default' => ''],
                'comment' => ['type' => 'string', 'required' => false, 'default' => ''],
            ],
        ]);
        
        // Admin FAQ endpoints (namespace: dual-chatbot/v1)
        register_rest_route($int, '/faq/stats', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_faq_stats'],
            'permission_callback' => [$this, 'permission_manage_settings'],
            'args' => [
                'days' => ['type' => 'integer', 'default' => 30, 'sanitize_callback' => 'absint'],
            ],
        ]);
        
        register_rest_route($int, '/faq/retrain', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_faq_retrain'],
            'permission_callback' => [$this, 'permission_manage_settings'],
        ]);
        
        register_rest_route($int, '/faq/content-health', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_faq_content_health'],
            'permission_callback' => [$this, 'permission_manage_settings'],
        ]);
        
        register_rest_route($int, '/content/sync', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_content_sync'],
            'permission_callback' => [$this, 'permission_manage_settings'],
            'args' => [
                'type' => ['type' => 'string', 'default' => 'changed', 'enum' => ['changed', 'full']],
            ],
        ]);
        
        // Advanced Retention & Compliance endpoints
        register_rest_route($int, '/retention/report', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_retention_report'],
            'permission_callback' => [$this, 'permission_manage_settings'],
            'args' => [
                'start_date' => ['type' => 'string', 'required' => false],
                'end_date' => ['type' => 'string', 'required' => false],
            ],
        ]);
        
        register_rest_route($int, '/retention/legal-hold', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_legal_hold'],
            'permission_callback' => [$this, 'permission_manage_settings'],
            'args' => [
                'action' => ['type' => 'string', 'required' => true, 'enum' => ['apply', 'release']],
                'record_ids' => ['type' => 'array', 'required' => true],
                'record_type' => ['type' => 'string', 'default' => 'chat_log'],
                'reason' => ['type' => 'string', 'required' => false],
                'until' => ['type' => 'string', 'required' => false],
            ],
        ]);
        
        register_rest_route($int, '/user-data/export', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_user_data_export'],
            'permission_callback' => [$this, 'permission_manage_settings'],
            'args' => [
                'user_id' => ['type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint'],
            ],
        ]);
        
        register_rest_route($int, '/user-data', [
            'methods'  => 'DELETE',
            'callback' => [$this, 'handle_user_data_delete'],
            'permission_callback' => [$this, 'permission_manage_settings'],
            'args' => [
                'user_id' => ['type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint'],
            ],
        ]);
        
        // User Search endpoint for DSGVO requests
        register_rest_route($int, '/users/search', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_user_search'],
            'permission_callback' => [$this, 'permission_manage_settings'],
            'args' => [
                'query' => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field'],
            ],
        ]);
        
        // Legal Links Management endpoints
        register_rest_route($int, '/legal-links', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_get_legal_links'],
            'permission_callback' => [$this, 'permission_manage_settings'],
        ]);
        
        register_rest_route($int, '/legal-links', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_save_legal_links'],
            'permission_callback' => [$this, 'permission_manage_settings'],
            'args' => [
                'privacy_type' => ['type' => 'string', 'enum' => ['external', 'page']],
                'privacy_url' => ['type' => 'string', 'sanitize_callback' => 'esc_url_raw'],
                'privacy_page_id' => ['type' => 'string'],
                'imprint_enabled' => ['type' => 'boolean'],
                'imprint_type' => ['type' => 'string', 'enum' => ['external', 'page']],
                'imprint_url' => ['type' => 'string', 'sanitize_callback' => 'esc_url_raw'],
                'imprint_page_id' => ['type' => 'string'],
                'tos_enabled' => ['type' => 'boolean'],
                'tos_type' => ['type' => 'string', 'enum' => ['external', 'page']],
                'tos_url' => ['type' => 'string', 'sanitize_callback' => 'esc_url_raw'],
                'tos_page_id' => ['type' => 'string'],
            ],
        ]);
        
        register_rest_route($int, '/pages', [
            'methods'  => 'GET',
            'callback' => [$this, 'handle_get_pages'],
            'permission_callback' => [$this, 'permission_manage_settings'],
        ]);
        
        // Backward compatibility: redirect from legacy dualchatbot/v1 to dual-chatbot/v1
        $this->register_legacy_redirects();
    }
    
    /**
     * Register legacy namespace redirects for backward compatibility.
     * Routes from dualchatbot/v1 (no dash) to dual-chatbot/v1 (with dash).
     */
    private function register_legacy_redirects(): void {
        $legacy_ns = 'dualchatbot/v1';
        
        // List of endpoints to redirect
        $endpoints = [
            '/upload',
            '/documents',
            '/documents/(?P<id>\d+)',
            '/reindex',
            '/query',
            '/suggestions',
        ];
        
        foreach ($endpoints as $endpoint) {
            register_rest_route($legacy_ns, $endpoint, [
                'methods'  => \WP_REST_Server::ALLMETHODS,
                'callback' => function(\WP_REST_Request $request) use ($endpoint) {
                    // Return 301 redirect to new namespace
                    $new_url = rest_url('dual-chatbot/v1' . $endpoint);
                    
                    return new \WP_REST_Response([
                        'code' => 'deprecated_namespace',
                        'message' => 'This endpoint has moved to dual-chatbot/v1. Please update your API calls.',
                        'data' => [
                            'status' => 301,
                            'new_url' => $new_url,
                        ],
                    ], 301);
                },
                'permission_callback' => '__return_true',
            ]);
        }
    }

    /**
     * Handle analytics tracking events with simple rate limiting and privacy safeguards.
     */
    public function handle_analytics_track(WP_REST_Request $request) {
        // Debug: Log the incoming request
        error_log('[ANALYTICS DEBUG] Incoming analytics request: ' . print_r($request->get_params(), true));
        
        // Respect opt-in from Data & Privacy and legacy opt-out (both must allow)
        $opt_in = (int) get_option('dcb_analytics_opt_in', 0) === 1;
        $legacy_enabled = (get_option(Dual_Chatbot_Plugin::OPTION_ANALYTICS_OPTOUT, '0') !== '1');
        $enabled = $opt_in && $legacy_enabled;
        $enabled = (bool) apply_filters('dual_chatbot_analytics_enabled', $enabled);
        if (!$enabled) {
            error_log('[ANALYTICS DEBUG] Analytics opted out');
            return new WP_REST_Response(['ok' => true, 'skipped' => true], 200);
        }
        // Params
        $type       = sanitize_text_field((string)$request->get_param('type'));
        $session_id = sanitize_text_field((string)$request->get_param('session_id'));
        $client_raw = sanitize_text_field((string)$request->get_param('client_id'));
        $kb_hit     = $request->get_param('kb_hit');
        $latency_ms = $request->get_param('latency_ms');
        $ts_param   = $request->get_param('ts');

        error_log('[ANALYTICS DEBUG] Parsed parameters: type=' . $type . ', session_id=' . $session_id . ', client_raw=' . $client_raw);

        if (!in_array($type, ['session_start','message_user','message_bot','session_end','perf_ui','perf_server'], true)) {
            error_log('[ANALYTICS DEBUG] Invalid type: ' . $type);
            return new WP_Error('invalid_type', __('Ungültiger Typ.', 'dual-chatbot'), ['status' => 400]);
        }
        if ($session_id === '') {
            error_log('[ANALYTICS DEBUG] Missing session_id');
            return new WP_Error('missing_session_id', __('Session-ID fehlt.', 'dual-chatbot'), ['status' => 400]);
        }

        // Hash identifiers with private salt (do not store raw).
        $salt = (string) get_option(Dual_Chatbot_Plugin::OPTION_ANALYTICS_SALT, '');
        $client_h = '';
        if ($client_raw !== '' && $salt !== '') {
            $client_h = hash_hmac('sha256', $client_raw, $salt);
        }
        // For logged-in users: derive a pseudonymous user pid and use it as client identifier
        $user_id = get_current_user_id();
        if ($user_id && $salt !== '') {
            $user_pid = 'u:' . hash_hmac('sha256', 'uid:' . (string)$user_id, $salt);
            // Prefer user pid as client identifier so metrics aggregate per user consistently without PII
            $client_h = $user_pid;
        }

        // Simple token bucket rate limit per client (or per session if no client id)
        $bucket_key = 'dcb_a_rl_' . ($client_h ? $client_h : ('s_' . $session_id));
        $allowed = $this->analytics_rate_limit_allow($bucket_key, 10, 5.0); // capacity 10, 5 tokens/sec (~300/min bursty)
        if (!$allowed) {
            // Soft fail (ignore silently to avoid console noise)
            return new WP_REST_Response(['ok' => true, 'throttled' => true], 200);
        }

        // Prepare values
        $kb_val = is_null($kb_hit) ? null : ( ($kb_hit === true || $kb_hit === '1' || $kb_hit === 1) ? 1 : 0 );
        $lat_val = is_null($latency_ms) ? null : intval($latency_ms);
        // Parse timestamp if provided (ms or ISO), else now
        $ts_mysql = current_time('mysql');
        if (is_string($ts_param) && $ts_param !== '') {
            if (preg_match('/^\d{10,13}$/', $ts_param)) {
                $ms = (int) $ts_param; if ($ms > 1000000000000) { $ms = (int) round($ms / 1000); }
                $ts_mysql = gmdate('Y-m-d H:i:s', $ms + ( get_option('gmt_offset') * HOUR_IN_SECONDS ));
            } else {
                $t = strtotime($ts_param);
                if ($t) { $ts_mysql = gmdate('Y-m-d H:i:s', $t + ( get_option('gmt_offset') * HOUR_IN_SECONDS )); }
            }
        }

        // Bound client_id length defensively for older schemas
        if (is_string($client_h) && strlen($client_h) > 120) { $client_h = substr($client_h, 0, 120); }
        $wpdb->insert($table, [
            'ts'         => $ts_mysql,
            'session_id' => $session_id,
            'user_id'    => null, // never store raw user id (PII)
            'client_id'  => $client_h,
            'type'       => $type,
            'latency_ms' => $lat_val,
            'kb_hit'     => $kb_val,
        ]);

        if ($wpdb->last_error) {
            error_log('[ANALYTICS DEBUG] Database insert error: ' . $wpdb->last_error);
            return new WP_Error('database_error', $wpdb->last_error ?: __('Datenbankfehler.', 'dual-chatbot'), ['status' => 500]);
        }

        error_log('[ANALYTICS DEBUG] Analytics event successfully inserted with ID: ' . $wpdb->insert_id);
        return new WP_REST_Response(['ok' => true], 200);
    }

    /** Insert a latency metric row into analytics table (best-effort). */
    private function analytics_insert_latency(string $type, string $session_id, int $latency_ms): void {
        // Respect opt-in + legacy opt-out via option + filter
        $opt_in = (int) get_option('dcb_analytics_opt_in', 0) === 1;
        $legacy_enabled = (get_option(Dual_Chatbot_Plugin::OPTION_ANALYTICS_OPTOUT, '0') !== '1');
        $enabled = $opt_in && $legacy_enabled;
        $enabled = (bool) apply_filters('dual_chatbot_analytics_enabled', $enabled);
        if (!$enabled) { return; }
        try {
            global $wpdb;
            $table = $wpdb->prefix . 'dual_chatbot_analytics';
            $wpdb->insert($table, [
                'ts'         => current_time('mysql'),
                'session_id' => $session_id,
                'user_id'    => null,
                'client_id'  => '',
                'type'       => $type,
                'latency_ms' => $latency_ms,
                'kb_hit'     => null,
            ]);
            if (!empty($wpdb->last_error)) {
                error_log('[dual-chatbot] sql_error rid=' . wp_generate_uuid4() . ' err=' . $wpdb->last_error);
            }
        } catch (\Throwable $e) { /* ignore */ }
    }

    /** Determine maximum allowed message length (bounded). */
    private function get_max_message_length(): int {
        $raw = (int) get_option(Dual_Chatbot_Plugin::OPTION_MAX_MESSAGE_LENGTH, DCB_Config::MAX_USER_INPUT_LENGTH);
        $max = (int) apply_filters('dual_chatbot_max_message_len', $raw);
        if ($max < 50) { $max = 50; }
        if ($max > 8000) { $max = 8000; }
        return $max;
    }

    // Additional helpers for retry hints and daily cap
    private function rl_retry_after(string $scope): int {
        $win = (int) apply_filters('dual_chatbot_rl_window', self::RL_WINDOW_SEC);
        $key = 'ch_rl_' . md5($scope);
        $entry = get_transient($key);
        if (!is_array($entry)) { return max(1, $win); }
        $elapsed = time() - (int)($entry['start'] ?? time());
        return max(1, $win - $elapsed);
    }
    private function rl_daily_key(string $scope): string { return 'ch_rl_day_' . md5($scope) . '_' . gmdate('Ymd'); }
    private function rate_limit_check_daily_or_bump(string $scope): array {
        $max = (int) apply_filters('dual_chatbot_rl_daily_max', 500);
        if ($max <= 0) return [true, 0];
        $key = $this->rl_daily_key($scope);
        $count = (int) get_transient($key);
        if ($count >= $max) {
            $ttl = (int) (strtotime('tomorrow 00:00 UTC') - time());
            return [false, max(1, $ttl)];
        }
        $ttl = (int) (strtotime('tomorrow 00:00 UTC') - time());
        set_transient($key, $count + 1, $ttl);
        return [true, $ttl];
    }

    private function analytics_rate_limit_allow(string $key, int $capacity, float $per_second): bool {
        // Prefer object cache for multi-server setups; fallback to transients
        $now = microtime(true);
        $group = 'dual_chatbot';
        $bucket = null;
        if (function_exists('wp_cache_get')) {
            $bucket = wp_cache_get($key, $group);
        }
        if (!is_array($bucket)) {
            $bucket = get_transient($key);
        }
        if (!is_array($bucket)) { $bucket = ['tokens' => $capacity, 'ts' => $now]; }
        $tokens = (float) ($bucket['tokens'] ?? $capacity);
        $last   = (float) ($bucket['ts'] ?? $now);
        $tokens = min($capacity, $tokens + ($now - $last) * $per_second);
        if ($tokens < 1.0) {
            $new = ['tokens' => $tokens, 'ts' => $now];
            if (function_exists('wp_cache_set')) { wp_cache_set($key, $new, $group, 60); }
            set_transient($key, $new, 60);
            return false;
        }
        $tokens -= 1.0;
        $new = ['tokens' => $tokens, 'ts' => $now];
        if (function_exists('wp_cache_set')) { wp_cache_set($key, $new, $group, 60); }
        set_transient($key, $new, 60);
        return true;
    }

    /** Ensure new idempotency columns exist on the history table and add privacy columns. */
    private function ensure_history_columns(): void {
        global $wpdb;
        $history_table = $wpdb->prefix . 'chatbot_history';
        $sessions_table = $wpdb->prefix . 'chatbot_sessions';
        // Check once per request
        static $done = false; if ($done) return; $done = true;
        // Detect columns
        $db = $wpdb->dbname ? $wpdb->dbname : DB_NAME;
        $need_client = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s AND COLUMN_NAME='client_msg_id'",
            $db, $history_table
        )) == 0;
        $need_reply = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s AND COLUMN_NAME='reply_to_client_msg_id'",
            $db, $history_table
        )) == 0;
        $need_userpid_hist = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s AND COLUMN_NAME='user_pid'",
            $db, $history_table
        )) == 0;
        $need_userpid_sess = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s AND COLUMN_NAME='user_pid'",
            $db, $sessions_table
        )) == 0;
        // Suppress errors during schema adjustments to avoid HTML output on API responses
        $prev = $wpdb->suppress_errors(true);
        if ($need_client) { @ $wpdb->query("ALTER TABLE `$history_table` ADD COLUMN `client_msg_id` varchar(64) NULL"); }
        if ($need_reply) { @ $wpdb->query("ALTER TABLE `$history_table` ADD COLUMN `reply_to_client_msg_id` varchar(64) NULL"); }
        if ($need_userpid_hist) { @ $wpdb->query("ALTER TABLE `$history_table` ADD COLUMN `user_pid` varchar(80) NULL"); }
        if ($need_userpid_sess) { @ $wpdb->query("ALTER TABLE `$sessions_table` ADD COLUMN `user_pid` varchar(80) NULL"); @ $wpdb->query("CREATE INDEX idx_userpid ON `$sessions_table` (user_pid)"); }
        // Helpful indexes (idempotent)
        $this->ensure_index_silent($history_table, 'idx_history_userpid', 'user_pid');
        $this->ensure_index_silent($history_table, 'idx_client_msg', 'session_id, client_msg_id');
        $this->ensure_index_silent($history_table, 'idx_reply_to_client_msg', 'session_id, reply_to_client_msg_id');
        // session user_pid index if column was just added
        if ($need_userpid_sess) { $this->ensure_index_silent($sessions_table, 'idx_userpid', 'user_pid'); }
        $wpdb->suppress_errors($prev);
    }

    private function index_exists_local(string $table, string $index_name): bool {
        try {
            global $wpdb;
            $sql = $wpdb->prepare("SHOW INDEX FROM `$table` WHERE Key_name = %s", $index_name);
            return (bool) $wpdb->get_var($sql);
        } catch (\Throwable $e) { return false; }
    }
    private function ensure_index_silent(string $table, string $index_name, string $columns_sql): void {
        if (!$this->index_exists_local($table, $index_name)) {
            try { global $wpdb; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                @ $wpdb->query("CREATE INDEX $index_name ON `$table` ($columns_sql)");
            } catch (\Throwable $e) { /* ignore */ }
        }
    }

    public function permission_callback(WP_REST_Request $request): bool {
        // Try to get nonce from multiple sources
        $nonce = $request->get_header('x_wp_nonce');
        
        // Fallback: try uppercase variant
        if (empty($nonce)) {
            $nonce = $request->get_header('X-WP-Nonce');
        }
        
        // Fallback: try from cookie (WordPress uses this for logged-in users)
        if (empty($nonce) && function_exists('wp_get_session_token')) {
            // For logged-in users, WordPress automatically validates via cookie
            if (is_user_logged_in()) {
                return true;
            }
        }
        
        // Fallback: try from query parameter (not recommended but sometimes used)
        if (empty($nonce)) {
            $nonce = $request->get_param('_wpnonce');
        }
        
        // Final check: verify nonce
        if (!empty($nonce)) {
            return (bool) wp_verify_nonce($nonce, 'wp_rest');
        }
        
        // For public endpoints without nonce requirement
        return false;
    }

    /**
     * Permissions: members only (login + optional role gating).
     * Default allowed roles: Ultimate Member roles 'um_solo','um_teams' and 'administrator'.
     * Filterable via 'dual_chatbot_allowed_roles'. Fallback to capability 'read'.
     */
    public function permission_members_only(WP_REST_Request $request): bool {
        $nonce = $request->get_header('x_wp_nonce');
        if (!wp_verify_nonce($nonce, 'wp_rest')) { return false; }
        if (!is_user_logged_in()) { return false; }
        $user = wp_get_current_user();
        $allowed = apply_filters('dual_chatbot_allowed_roles', ['um_solo','um_teams','administrator']);
        if (is_array($user->roles)) {
            foreach ((array) $allowed as $role) {
                if (in_array($role, (array) $user->roles, true)) { return true; }
            }
        }
        return current_user_can('read');
    }

    /**
     * Permissions: advisor context requires members; FAQ/public uses nonce only.
     */
    public function permission_advisor_or_public(WP_REST_Request $request): bool {
        $ctx = (string) $request->get_param('context');
        if ($ctx === 'advisor') {
            return $this->permission_members_only($request);
        }
        return $this->permission_callback($request);
    }

    /** Basic same-origin check (optional): allow if no header, block if mismatch. */
    public function origin_ok(WP_REST_Request $request): bool {
        $home = wp_parse_url(home_url('/'));
        $host = isset($home['host']) ? $home['host'] : '';
        $check = function($url) use ($host) {
            if (!is_string($url) || $url === '') return true;
            $p = wp_parse_url($url);
            if (!$p || empty($p['host'])) return true;
            
            // Allow localhost and 127.0.0.1 for development
            $request_host = $p['host'];
            if (in_array($request_host, ['localhost', '127.0.0.1'], true)) {
                return true;
            }
            
            // Allow if same host
            if (strcasecmp($request_host, $host) === 0) {
                return true;
            }
            
            // Allow if one is localhost and other is 127.0.0.1
            if (in_array($host, ['localhost', '127.0.0.1'], true) && 
                in_array($request_host, ['localhost', '127.0.0.1'], true)) {
                return true;
            }
            
            return false;
        };
        $ref = (string) $request->get_header('referer');
        $ori = (string) $request->get_header('origin');
        if ($ref && !$check($ref)) return false;
        if ($ori && !$check($ori)) return false;
        return true;
    }

    // ==== Sanitizers & Validators for REST args ====
    public function sanitize_message_field($value, $request = null, $param = null) {
        $max = $this->get_max_message_length();
        $v = is_string($value) ? wp_kses_post($value) : '';
        $v = trim($v);
        if ($v === '') { return $v; }
        // Character-based truncation (consistent with validation)
        if (function_exists('mb_substr') && function_exists('mb_strlen')) {
            if (mb_strlen($v, 'UTF-8') > $max) { $v = mb_substr($v, 0, $max, 'UTF-8'); }
        } else {
            if (strlen($v) > $max) { $v = substr($v, 0, $max); }
        }
        return $v;
    }
    public function validate_message_field($value, $request = null, $param = null) {
        if (!is_string($value)) return false;
        $max = $this->get_max_message_length();
        // Character-based validation (consistent with sanitization)
        if (function_exists('mb_strlen')) {
            return mb_strlen($value, 'UTF-8') <= $max;
        }
        return strlen($value) <= $max;
    }
    public function sanitize_small_text($value, $request = null, $param = null) {
        $v = is_string($value) ? sanitize_text_field($value) : '';
        if (function_exists('mb_substr') && function_exists('mb_strlen')) {
            if (mb_strlen($v, 'UTF-8') > 200) { $v = mb_substr($v, 0, 200, 'UTF-8'); }
        } else { if (strlen($v) > 200) { $v = substr($v, 0, 200); } }
        return $v;
    }
    public function validate_small_text($value, $request = null, $param = null) {
        if (!is_string($value)) return false;
        if (function_exists('mb_strlen')) { return mb_strlen($value, 'UTF-8') <= 200; }
        return strlen($value) <= 200;
    }
    public function sanitize_session_id_field($value, $request = null, $param = null) {
        $v = is_string($value) ? trim($value) : '';
        return $v;
    }
    public function validate_session_id_field($value, $request = null, $param = null) {
        if (!is_string($value)) return false;
        return (bool) preg_match('/^[A-Za-z0-9\-]{1,64}$/', $value);
    }
    public function sanitize_bool_field($value, $request = null, $param = null) {
        if (function_exists('rest_sanitize_boolean')) { return rest_sanitize_boolean($value); }
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
    public function sanitize_client_msg_id_field($value, $request = null, $param = null) {
        $v = is_string($value) ? preg_replace('/[^A-Za-z0-9\-]/', '', $value) : '';
        if (strlen($v) > 64) { $v = substr($v, 0, 64); }
        return $v;
    }
    public function validate_id_positive($value, $request = null, $param = null) {
        return is_numeric($value) && intval($value) > 0;
    }

    // ==== Rate limiting helpers ====
    private function user_pid_or_empty(): string {
        $uid = get_current_user_id();
        if (!$uid) return '';
        $salt = (string) get_option(Dual_Chatbot_Plugin::OPTION_ANALYTICS_SALT, '');
        if ($salt === '') return '';
        return 'u:' . hash_hmac('sha256', 'uid:' . (string)$uid, $salt);
    }
    private function hashed_ip24(): string {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
        if ($ip === '') return 'ip_unknown';
        $parts = explode('.', $ip);
        $ip24 = (count($parts) >= 3) ? ($parts[0] . '.' . $parts[1] . '.' . $parts[2] . '.0') : $ip;
        return 'ip_' . substr(hash('sha256', $ip24), 0, 16);
    }
    private function rl_key(string $scope, ?string $session_id): string {
        $pid = $this->user_pid_or_empty();
        if ($pid !== '') return "rl_{$scope}_{$pid}";
        if (is_string($session_id) && $session_id !== '' && preg_match('/^[A-Za-z0-9\-]{1,64}$/', $session_id)) {
            return "rl_{$scope}_s_{$session_id}";
        }
        return "rl_{$scope}_" . $this->hashed_ip24();
    }
    private function rate_limit_or_error(WP_REST_Request $request, string $scope, ?string $session_id, int $per_minute) {
        $key = $this->rl_key($scope, $session_id);
        $capacity = max(1, $per_minute);
        $per_second = max(0.1, $per_minute / 60.0);
        if (!$this->analytics_rate_limit_allow($key, $capacity, $per_second)) {
            return new WP_Error('rate_limited', __('Zu viele Anfragen. Bitte versuche es später erneut.', 'dual-chatbot'), ['status' => 429]);
        }
        return null;
    }

    /**
     * Stream a model response chunk-by-chunk to the client using NDJSON lines.
     * Each line is a JSON object with keys: type (meta|delta|error|done) and payload.
     * The final bot response is persisted in history when the stream completes.
     */
    public function handle_stream_message(WP_REST_Request $request) {
        if (!$this->origin_ok($request)) { return new WP_Error('forbidden', __('Ungültige Herkunft.', 'dual-chatbot'), ['status' => 403]); }
        $this->ensure_history_columns();
        // Continue even if client disconnects (user switches chat/closes UI)
        if (function_exists('ignore_user_abort')) { @ignore_user_abort(true); }
        @set_time_limit(0);
        // Prepare parameters
        $message    = sanitize_text_field($request->get_param('message'));
        $context    = sanitize_text_field($request->get_param('context'));
        $session_id = sanitize_text_field($request->get_param('session_id'));
        $web_search = (bool) $request->get_param('web_search');
        $client_msg_id = sanitize_text_field($request->get_param('client_msg_id'));
        $no_user_insert = filter_var($request->get_param('no_user_insert'), FILTER_VALIDATE_BOOLEAN);
        if ($session_id === '' || !preg_match('/^[A-Za-z0-9\-]{1,64}$/', $session_id)) { $session_id = wp_generate_uuid4(); }
        // Rate limit: stream starts per minute (per session/user/ip)
        if (method_exists($this, 'rate_limit_or_error')) {
            $err = $this->rate_limit_or_error($request, 'stream', $session_id, 6);
            if (is_wp_error($err)) { return $err; }
        }
        $message = is_string($message) ? trim($message) : '';
        $maxLen = $this->get_max_message_length();
        if ($message === '') {
            return new WP_Error('ch_invalid', __('Leere Nachricht ist nicht erlaubt.', 'dual-chatbot'), ['status' => 400]);
        }
        if (function_exists('mb_strlen')) {
            $wordCount = dcb_count_words($message);
            if ($wordCount > $maxLen) {
                return new WP_Error('ch_invalid', sprintf(__('Nachricht ist zu lang (max. %d Wörter).', 'dual-chatbot'), $maxLen), ['status' => 400]);
            }
        } else {
            // Fallback to character count if mb_strlen not available
            if (strlen($message) > ($maxLen * 5)) {
                return new WP_Error('ch_invalid', sprintf(__('Nachricht ist zu lang (max. %d Wörter).', 'dual-chatbot'), $maxLen), ['status' => 400]);
            }
        }
        $user_id = get_current_user_id();
        // Debug log (only when enabled)
        dual_chatbot_log('[STREAM] start ctx=' . $context . ' session=' . $session_id . ' user=' . (int)$user_id . ' len=' . strlen($message));

        // Ensure session and conditionally save user message up front
        try {
            $this->create_or_update_session($session_id, $user_id, $context, $message);
            if (!$no_user_insert) {
                // Idempotent user insert (if not exists for this client_msg_id)
                global $wpdb; $history_table = $wpdb->prefix . 'chatbot_history';
                $exists_user = null;
                if (!empty($client_msg_id)) {
                    $exists_user = $wpdb->get_var($wpdb->prepare("SELECT id FROM $history_table WHERE session_id=%s AND sender='user' AND client_msg_id=%s LIMIT 1", $session_id, $client_msg_id));
                }
                if (!$exists_user) {
                    $this->insert_chat_history($user_id, $session_id, 'user', $message, $context, $client_msg_id, null);
                }
            }
        } catch (Exception $e) {
            return new WP_Error('server_error', $e->getMessage(), ['status' => 500]);
        }

        // Generate a request id for correlating logs across servers
        $request_id = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : uniqid('dcb_', true);
        
        // Disable WP output buffering for streaming
        if (!headers_sent()) {
            header('Content-Type: application/x-ndjson');
            header('Cache-Control: no-cache, no-transform');
            header('X-Accel-Buffering: no'); // for nginx
            header('Connection: keep-alive');
            header('X-Request-Id: ' . $request_id);
        }
        // Flush all existing output buffers and enable implicit flush
        if (function_exists('ob_implicit_flush')) { @ob_implicit_flush(true); }
        while (ob_get_level() > 0) { ob_end_flush(); }
        flush();

        // Helper to emit a NDJSON line
        $emit = function(array $obj) {
            // Only write if the connection is still open
            if (connection_status() === CONNECTION_NORMAL) {
                echo wp_json_encode($obj, JSON_UNESCAPED_UNICODE) . "\n";
                @flush();
            }
        };

        // If bot already answered this client message, return existing without new LLM call
        global $wpdb; $history_table = $wpdb->prefix . 'chatbot_history';
        $target_bot_id = intval($request->get_param('target_bot_id'));
        if ($target_bot_id <= 0 && !empty($client_msg_id)) {
            $existing_bot = $wpdb->get_row($wpdb->prepare("SELECT message_content FROM $history_table WHERE session_id=%s AND sender='bot' AND reply_to_client_msg_id=%s LIMIT 1", $session_id, $client_msg_id), ARRAY_A);
            if ($existing_bot && isset($existing_bot['message_content'])) {
                $emit(['type'=>'meta','session_id'=>$session_id]);
                // emit whole content as one delta
                $emit(['type'=>'delta','content'=>$existing_bot['message_content']]);
                $emit(['type'=>'done']);
                exit;
            }
        }

        // Send meta with session id and request id
        $emit(['type' => 'meta', 'session_id' => $session_id, 'request_id' => $request_id]);
        dual_chatbot_log('[STREAM] meta sent session=' . $session_id . ' req=' . $request_id);

        // Build messages similar to non-stream pipeline
        try {
            $perf_start = microtime(true);
            $first_delta_ms = null;
            // Reuse existing bot row if target provided; otherwise create placeholder to update while streaming
            if ($target_bot_id > 0) {
                $bot_row_id = $target_bot_id;
                // Clear previous content to show fresh stream on reloads
                $this->update_history_message($bot_row_id, '');
            } else {
                $bot_row_id = $this->insert_bot_placeholder($user_id, $session_id, $context, $client_msg_id);
            }
            $last_saved_len = 0;
            $save_progress = function() use (&$full, &$last_saved_len, $bot_row_id) {
                if (strlen($full) > $last_saved_len) {
                    $this->update_history_message($bot_row_id, $full);
                    $last_saved_len = strlen($full);
                }
            };
            // local accumulators to persist even if connection drops
            $full = '';
            $saved = false;
            // Ensure that in any unexpected shutdown we still persist what we have
            register_shutdown_function(function() use (&$full, &$saved, $session_id, $user_id, $bot_row_id) {
                try {
                    if (!$saved && !empty($full)) {
                        // Final update to the placeholder row
                        $this->update_history_message($bot_row_id, $full);
                    }
                } catch (\Throwable $e) { /* swallow */ }
            });

            if ($context === 'faq') {
                // RAG style prompt with knowledge chunks
                $api_key = get_option(Dual_Chatbot_Plugin::OPTION_OPENAI_API_KEY, '');
                if (empty($api_key)) { throw new Exception(__('OpenAI API Key fehlt.', 'dual-chatbot')); }
                $embedding = $this->create_embedding($message);
                $chunks = $this->get_similar_chunks($embedding, 3, 'faq');
                $context_text = '';
                foreach ($chunks as $chunk) { $context_text .= $chunk['chunk_text'] . "\n"; }
                $prompt = [
                    ['role' => 'system', 'content' => "Du bist ausschlieYlich ein Experte f2r 2sterreichisches Gemeinn2tzigkeits- und Vereinsrecht. Du beantwortest nur Fragen zu diesem Thema und verweigerst h2flich jede Auskunft zu anderen juristischen, steuerlichen oder gesellschaftlichen Themen, insbesondere zu anderen L2ndern."],
                ];
                // Style & grammar instruction to avoid chatty openings and ensure proper German
                $prompt[] = ['role' => 'system', 'content' => 'Antworte ausschließlich auf Deutsch, in korrekter Rechtschreibung und Grammatik, ohne Begrüßungen, Floskeln oder Entschuldigungen. Formuliere präzise und klar.'];
                if (trim($context_text) !== '') {
                    $prompt[] = ['role' => 'assistant', 'content' => "Wissensausz2ge:\n" . $context_text];
                }
                $prompt[] = ['role' => 'user', 'content' => $message];
                $model = get_option(Dual_Chatbot_Plugin::OPTION_FAQ_MODEL, 'gpt-4o');
                $allowed_models = (array) apply_filters('dual_chatbot_allowed_models', []);
                if (!empty($allowed_models) && !in_array($model, $allowed_models, true)) {
                    $first = reset($allowed_models);
                    if (is_string($first) && $first !== '') { $model = $first; }
                }
                if (!function_exists('curl_init')) {
                    $full = $this->call_chat_api($prompt, $model, $api_key);
                    if ($full !== '') { $emit(['type'=>'delta','content'=>$full]); }
                } else {
                    $ret = $this->call_chat_api_stream($prompt, $model, $api_key, function($delta) use ($emit, &$full, $save_progress, &$first_delta_ms, $perf_start) {
                        if ($delta !== '') {
                            $full .= $delta;
                            $emit(['type'=>'delta','content'=>$delta]);
                            if ($first_delta_ms === null) { $first_delta_ms = (int) round((microtime(true) - $perf_start) * 1000); }
                            // Persist progress so reload/switch shows partial text
                            $save_progress();
                        }
                    });
                    if (is_string($ret) && strlen($ret) > strlen($full)) { $full = $ret; }
                }
            } else { // advisor
                // Verify membership for anonymous
                if ($user_id === 0 && !$this->verify_membership_via_myaplefy($session_id)) {
                    $emit(['type'=>'error','message'=>__('Dein Mitgliedsstatus konnte nicht besttigt werden.', 'dual-chatbot')]);
                    $emit(['type'=>'done']);
                    exit;
                }
                $api_key = get_option(Dual_Chatbot_Plugin::OPTION_OPENAI_API_KEY, '');
                if (empty($api_key)) { throw new Exception(__('OpenAI API Key fehlt.', 'dual-chatbot')); }
                
                // RAG Integration for Advisor Bot
                $embedding = $this->create_embedding($message);
                $chunks = $this->get_similar_chunks($embedding, 25, 'advisor');  // Erhöht auf 25 Chunks mit Context Expansion
                dual_chatbot_log('[ADVISOR RAG] Found ' . count($chunks) . ' chunks');
                
                $history = $this->load_conversation_history($user_id, $session_id);
                $messages = [];
                $messages[] = ['role'=>'system','content'=>"Du bist ausschlieYlich ein Experte f2r 2sterreichisches Gemeinn2tzigkeits- und Vereinsrecht. Du beantwortest nur Fragen zu diesem Thema."];
                // Style & grammar instruction for advisor stream
                $messages[] = ['role' => 'system', 'content' => 'Antworte ausschließlich auf Deutsch, in korrekter Rechtschreibung und Grammatik, ohne Begrüßungen, Floskeln oder Entschuldigungen. Formuliere präzise und klar.'];
                
                // Add RAG knowledge context
                if (!empty($chunks)) {
                    $context_text = '';
                    foreach ($chunks as $chunk) {
                        $context_text .= $chunk['chunk_text'] . "\n\n";
                    }
                    
                    // CRITICAL: Force the model to use the provided context
                    $rag_instruction = "=== WISSENSDATENBANK ===\n\n";
                    $rag_instruction .= "Dir liegen folgende Dokumente und Informationen aus der Wissensdatenbank vor:\n\n";
                    $rag_instruction .= $context_text;
                    $rag_instruction .= "\n\n=== ANWEISUNGEN ===\n\n";
                    $rag_instruction .= "1. Beantworte Fragen AUSSCHLIESSLICH basierend auf den oben bereitgestellten Dokumenten\n";
                    $rag_instruction .= "2. Zitiere relevante Paragraphen und Abschnitte wörtlich, wenn verfügbar\n";
                    $rag_instruction .= "3. Wenn die Informationen in den Dokumenten enthalten sind, sage NIEMALS 'Ich habe keine Informationen'\n";
                    $rag_instruction .= "4. Wenn eine Frage nach einem spezifischen Paragraphen fragt (z.B. '§ 1'), suche diesen in den Dokumenten oben und zitiere ihn vollständig\n";
                    $rag_instruction .= "5. Bei Unsicherheit, weise auf fehlende Informationen hin, aber PRÜFE ZUERST die Dokumente oben gründlich\n\n";
                    
                    $messages[] = ['role' => 'system', 'content' => $rag_instruction];
                    
                    dual_chatbot_log('[ADVISOR RAG] Added ' . strlen($context_text) . ' chars context from ' . count($chunks) . ' chunks');
                } else {
                    dual_chatbot_log('[ADVISOR RAG] WARNING: No chunks found for query!');
                }
                
                foreach ($history as $entry) {
                    $messages[] = [ 'role' => $entry['sender'] === 'user' ? 'user' : 'assistant', 'content' => $entry['message_content'] ];
                }
                $messages[] = ['role'=>'user','content'=>$message];
                // TODO: optional web_search could be integrated here similar to non-stream
                $model = get_option(Dual_Chatbot_Plugin::OPTION_ADVISOR_MODEL, 'gpt-4o');
                $allowed_models = (array) apply_filters('dual_chatbot_allowed_models', []);
                if (!empty($allowed_models) && !in_array($model, $allowed_models, true)) {
                    $first = reset($allowed_models);
                    if (is_string($first) && $first !== '') { $model = $first; }
                }
                if (!function_exists('curl_init')) {
                    $full = $this->call_chat_api($messages, $model, $api_key);
                    if ($full !== '') { $emit(['type'=>'delta','content'=>$full]); }
                } else {
                    $ret = $this->call_chat_api_stream($messages, $model, $api_key, function($delta) use ($emit, &$full, $save_progress, &$first_delta_ms, $perf_start) {
                        if ($delta !== '') {
                            $full .= $delta;
                            $emit(['type'=>'delta','content'=>$delta]);
                            if ($first_delta_ms === null) { $first_delta_ms = (int) round((microtime(true) - $perf_start) * 1000); }
                            $save_progress();
                        }
                    });
                    if (is_string($ret) && strlen($ret) > strlen($full)) { $full = $ret; }
                }
            }

            // Final save of the full content to the placeholder row
            $this->update_history_message($bot_row_id, $full);
            $saved = true;
            dual_chatbot_log('[STREAM] done len=' . strlen($full) . ' session=' . $session_id);
            // Server perf metric (total and ttfb if captured)
            try {
                $total_ms = (int) round((microtime(true) - $perf_start) * 1000);
                $this->analytics_insert_latency('perf_server', $session_id, $total_ms);
                if ($first_delta_ms !== null) { $this->analytics_insert_latency('perf_server', $session_id, (int)$first_delta_ms); }
            } catch (\Throwable $e) { /* ignore */ }
            $emit(['type'=>'done']);
        } catch (Exception $e) {
            dual_chatbot_log('[STREAM] exception: ' . $e->getMessage());
            $emit(['type'=>'error','message'=>$e->getMessage()]);
            $emit(['type'=>'done']);
        }

        // End the request now to avoid REST wrapping
        exit;
    }

    /**
     * Append a message (user or bot) to the history. Intended as safety persist
     * after streaming on clients that could not complete server-side insert.
     */
    /**
     * GET /dual-chatbot/v1/custom_instructions/{faq|advisor}
     * Returns the current custom instructions from database.
     */
    public function handle_get_custom_instructions(WP_REST_Request $request): WP_REST_Response {
        $bot_type = $request->get_param('bot_type'); // 'faq' or 'advisor'
        
        $option_name = $bot_type === 'faq' 
            ? Dual_Chatbot_Plugin::OPTION_FAQ_CUSTOM_INSTRUCTIONS 
            : Dual_Chatbot_Plugin::OPTION_ADVISOR_CUSTOM_INSTRUCTIONS;
        
        $instructions = get_option($option_name, '');
        return new WP_REST_Response([
            'instructions' => $instructions,
            'length' => strlen($instructions),
            'bot_type' => $bot_type
        ], 200);
    }

    /**
     * POST /dual-chatbot/v1/custom_instructions/{faq|advisor}
     * Saves custom instructions to database.
     */
    public function handle_save_custom_instructions(WP_REST_Request $request): WP_REST_Response {
        $bot_type = $request->get_param('bot_type'); // 'faq' or 'advisor'
        $instructions = $request->get_param('instructions');
        
        $option_name = $bot_type === 'faq' 
            ? Dual_Chatbot_Plugin::OPTION_FAQ_CUSTOM_INSTRUCTIONS 
            : Dual_Chatbot_Plugin::OPTION_ADVISOR_CUSTOM_INSTRUCTIONS;
        
        $result = update_option($option_name, $instructions);
        
        // update_option returns false if value unchanged, true if updated
        // But we also need to check if it actually saved
        $verify = get_option($option_name, null);
        
        if ($verify === $instructions) {
            dual_chatbot_log('[CUSTOM INSTRUCTIONS] Saved ' . $bot_type . ' successfully: ' . strlen($instructions) . ' chars');
            return new WP_REST_Response([
                'success' => true,
                'message' => 'Custom instructions saved successfully',
                'length' => strlen($instructions),
                'bot_type' => $bot_type
            ], 200);
        } else {
            dual_chatbot_log('[CUSTOM INSTRUCTIONS] SAVE FAILED for ' . $bot_type . ' - DB returned different value');
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Failed to save custom instructions'
            ], 500);
        }
    }

    public function handle_append_history(WP_REST_Request $request): WP_REST_Response {
        $session_id = sanitize_text_field($request->get_param('session_id'));
        $message    = sanitize_textarea_field($request->get_param('message'));
        $sender     = sanitize_text_field($request->get_param('sender'));
        $context    = sanitize_text_field($request->get_param('context')) ?: 'advisor';
        $client_id  = sanitize_text_field($request->get_param('client_msg_id'));
        $reply_id   = sanitize_text_field($request->get_param('reply_to_client_msg_id'));
        if (empty($session_id) || empty($sender)) {
            return new WP_Error('invalid_param', __('session_id und sender erforderlich', 'dual-chatbot'), ['status' => 400]);
        }
        $GLOBALS['dual_chatbot_current_context'] = $context;
        $user_id = get_current_user_id();
        global $wpdb; $history_table = $wpdb->prefix . 'chatbot_history';
        try {
            if ($sender === 'bot' && !empty($reply_id)) {
                // Während des Streamings wird der Text direkt in update_history_message gespeichert
                // append_history ist nur ein Fallback für Clients, die das Streaming nicht unterstützen
                // DEAKTIVIERT um Überschreib-Probleme zu vermeiden
                return new WP_REST_Response(['ok'=>true, 'skipped'=>true, 'reason'=>'streaming_active']);
            }
            if ($sender === 'user' && !empty($client_id)) {
                $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM $history_table WHERE session_id=%s AND sender='user' AND client_msg_id=%s LIMIT 1", $session_id, $client_id));
                if (!$existing) {
                    $this->insert_chat_history($user_id, $session_id, 'user', $message, $context, $client_id, null);
                }
                return new WP_REST_Response(['ok'=>true, 'idempotent'=>true]);
            }
            // Fallback insert without ids
            $this->insert_chat_history($user_id, $session_id, $sender, $message, $context, null, null);
            return new WP_REST_Response(['ok' => true]);
        } catch (Exception $e) {
            // Return friendly error with 200 to avoid frontend fetch failures
            return new WP_REST_Response(['error' => $e->getMessage()], 200);
        }
    }

    public function handle_edit_message(WP_REST_Request $request): WP_REST_Response {
        global $wpdb; $history_table = $wpdb->prefix . 'chatbot_history';
        $id = intval($request->get_param('id'));
        $session_id = sanitize_text_field($request->get_param('session_id'));
        $content = sanitize_textarea_field($request->get_param('content'));
        if (!$id || empty($session_id) || $content==='') return new WP_REST_Response(['error'=>'Ungültige Parameter'], 400);
        $row = $wpdb->get_row($wpdb->prepare("SELECT id,sender,session_id FROM $history_table WHERE id=%d", $id));
        if (!$row || $row->session_id !== $session_id) return new WP_REST_Response(['error'=>'Nachricht nicht gefunden'], 404);
        if ($row->sender !== 'user') return new WP_REST_Response(['error'=>'Nur Nutzer-Nachrichten können editiert werden'], 403);
        // Only allow editing the LAST user message within the session
        $last_user_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT MAX(id) FROM $history_table WHERE session_id=%s AND sender='user'", $session_id
        ));
        if ((int)$row->id !== $last_user_id) {
            return new WP_REST_Response(['error'=>'only-last-edit-allowed'], 403);
        }
        $wpdb->update($history_table, [ 'message_content' => $content ], [ 'id' => $id ], [ '%s' ], [ '%d' ]);
        return new WP_REST_Response(['ok'=>true]);
    }

    // Edit any message (user or bot). Mirrors edit_message but without sender restriction.
    public function handle_edit_bot_message(WP_REST_Request $request): WP_REST_Response {
        global $wpdb; $history_table = $wpdb->prefix . 'chatbot_history';
        $id = intval($request->get_param('id'));
        $session_id = sanitize_text_field($request->get_param('session_id'));
        $content = sanitize_textarea_field($request->get_param('content'));
        if (!$id || empty($session_id) || $content==='') return new WP_REST_Response(['error'=>'Ungültige Parameter'], 400);
        $row = $wpdb->get_row($wpdb->prepare("SELECT id,session_id FROM $history_table WHERE id=%d", $id));
        if (!$row || $row->session_id !== $session_id) return new WP_REST_Response(['error'=>'Nachricht nicht gefunden'], 404);
        $wpdb->update($history_table, [ 'message_content' => $content ], [ 'id' => $id ], [ '%s' ], [ '%d' ]);
        return new WP_REST_Response(['ok'=>true]);
    }

    public function handle_delete_message(WP_REST_Request $request): WP_REST_Response {
        global $wpdb; $history_table = $wpdb->prefix . 'chatbot_history';
        $id = intval($request->get_param('id'));
        $session_id = sanitize_text_field($request->get_param('session_id'));
        if (!$id || empty($session_id)) return new WP_REST_Response(['error'=>'Ungültige Parameter'], 400);
        $row = $wpdb->get_row($wpdb->prepare("SELECT id,session_id FROM $history_table WHERE id=%d", $id));
        if (!$row || $row->session_id !== $session_id) return new WP_REST_Response(['error'=>'Nachricht nicht gefunden'], 404);
        $wpdb->delete($history_table, [ 'id' => $id ], [ '%d' ]);
        return new WP_REST_Response(['ok'=>true]);
    }

    public function handle_react_message(WP_REST_Request $request): WP_REST_Response {
        $id = intval($request->get_param('id'));
        $reaction = sanitize_text_field($request->get_param('reaction'));
        $feedback = sanitize_textarea_field($request->get_param('feedback'));
        if (!$id || !in_array($reaction, ['up','down'], true)) return new WP_REST_Response(['error'=>'Ungültige Parameter'], 400);
        dual_chatbot_log('reaction: id=' . $id . ' reaction=' . $reaction . ' feedback=' . ($feedback ?: ''));
        return new WP_REST_Response(['ok' => true]);
    }

    /**
     * Streaming call to OpenAI Chat API using cURL with stream=true.
     * Invokes $on_delta for every content delta chunk and returns the full text.
     */
    private function call_chat_api_stream(array $messages, string $model, string $api_key, callable $on_delta): string {
        $endpoint = 'https://api.openai.com/v1/chat/completions';
        $max_tokens = (int) get_option(Dual_Chatbot_Plugin::OPTION_MAX_RESPONSE_LENGTH, DCB_Config::DEFAULT_RESPONSE_LENGTH);
        if ($max_tokens < DCB_Config::MIN_RESPONSE_LENGTH) $max_tokens = DCB_Config::MIN_RESPONSE_LENGTH;
        if ($max_tokens > DCB_Config::OPENAI_MAX_TOKENS) $max_tokens = DCB_Config::OPENAI_MAX_TOKENS;
        $body = [
            'model' => $model,
            'messages' => $messages,
            'temperature' => 0.7,
            'stream' => true,
            'max_tokens' => $max_tokens,
        ];
        $ch = curl_init($endpoint);
        $full = '';
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $api_key,
            ],
            CURLOPT_POSTFIELDS => wp_json_encode($body),
            CURLOPT_WRITEFUNCTION => function($ch, $data) use ($on_delta, &$full) {
                static $buffer = '';
                $buffer .= $data;
                // Split by newlines and parse "data: {json}" lines
                while (($pos = strpos($buffer, "\n")) !== false) {
                    // Preserve leading spaces inside payloads; only strip trailing CR
                    $line = substr($buffer, 0, $pos);
                    $buffer = substr($buffer, $pos + 1);
                    if ($line !== '' && substr($line, -1) === "\r") { $line = substr($line, 0, -1); }
                    if ($line === '' || strncmp($line, 'data:', 5) !== 0) { continue; }
                    // Remove only leading spaces after 'data:' label, do not trim end
                    $payload = ltrim(substr($line, 5));
                    if ($payload === '[DONE]') { continue; }
                    $json = json_decode($payload, true);
                    if (!is_array($json)) { continue; }
                    $delta = $json['choices'][0]['delta']['content'] ?? '';
                    if ($delta !== '') {
                        $full .= $delta;
                        try { $on_delta($delta); } catch (\Throwable $e) {}
                    }
                }
                return strlen($data);
            },
            CURLOPT_TIMEOUT => 90,
            CURLOPT_RETURNTRANSFER => false, // we stream directly via callback
        ]);
        curl_exec($ch);
        curl_close($ch);
        return trim($full);
    }

    /**
     * Handle incoming chat messages.  Depending on the context (faq or
     * advisor) this function orchestrates the appropriate pipeline and
     * persists the conversation.
     */
    public function handle_submit_message(WP_REST_Request $request): WP_REST_Response {
        if (!$this->origin_ok($request)) { return new WP_Error('forbidden', __('Ungültige Herkunft.', 'dual-chatbot'), ['status' => 403]); }
        $t0 = microtime(true);
        $request_id = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : uniqid('dcb_', true);
        if (!headers_sent()) { header('X-Request-Id: ' . $request_id); }
        $message = sanitize_textarea_field($request->get_param('message'));
        $message = is_string($message) ? trim($message) : '';
        $context = sanitize_text_field($request->get_param('context'));
        $session_id = sanitize_text_field($request->get_param('session_id'));
        if ($session_id === '' || !preg_match('/^[A-Za-z0-9\-]{1,64}$/', $session_id)) { $session_id = wp_generate_uuid4(); }
        if (method_exists($this, 'rate_limit_or_error')) {
            $err = $this->rate_limit_or_error($request, 'submit', $session_id, 30);
            if (is_wp_error($err)) { return $err; }
        }
        if ($message === '') {
            return new WP_REST_Response(['error' => __('Leere Nachricht ist nicht erlaubt.', 'dual-chatbot')], 400);
        }
        $maxLen = $this->get_max_message_length();
        if (function_exists('mb_strlen')) {
            $wordCount = dcb_count_words($message);
            if ($wordCount > $maxLen) {
                return new WP_REST_Response(['error' => sprintf(__('Nachricht ist zu lang (max. %d Wörter).', 'dual-chatbot'), $maxLen)], 400);
            }
        } else {
            // Fallback to character count
            if (strlen($message) > ($maxLen * 5)) {
                return new WP_REST_Response(['error' => sprintf(__('Nachricht ist zu lang (max. %d Wörter).', 'dual-chatbot'), $maxLen)], 400);
            }
        }
        $user_id = get_current_user_id();
        $response_text = '';
        $this->ensure_history_columns();
        $client_msg_id = sanitize_text_field($request->get_param('client_msg_id'));
        try {
            // Allow per‑message web search toggle.  Accept as boolean or string.
            $web_search = false;
            $web_param  = $request->get_param('web_search');
            if (!is_null($web_param)) {
                // cast to boolean
                $web_search = filter_var($web_param, FILTER_VALIDATE_BOOLEAN);
            }
            // Conditionally persist the user message (skip when regenerating)
            global $wpdb; $history_table = $wpdb->prefix . 'chatbot_history';
            $no_user_insert = filter_var($request->get_param('no_user_insert'), FILTER_VALIDATE_BOOLEAN);
            $exists_user = null;
            if (!empty($client_msg_id)) {
                $exists_user = $wpdb->get_var($wpdb->prepare("SELECT id FROM $history_table WHERE session_id=%s AND sender='user' AND client_msg_id=%s LIMIT 1", $session_id, $client_msg_id));
            }
            if (!$no_user_insert && !$exists_user) {
                $this->create_or_update_session($session_id, $user_id, $context, $message);
                $this->insert_chat_history($user_id, $session_id, 'user', $message, $context, $client_msg_id, null);
            }
            // Existing assistant for this message?
            $existing_bot = null;
            if (!empty($client_msg_id)) {
                $existing_bot = $wpdb->get_row($wpdb->prepare("SELECT message_content FROM $history_table WHERE session_id=%s AND sender='bot' AND reply_to_client_msg_id=%s LIMIT 1", $session_id, $client_msg_id), ARRAY_A);
            }
            if ($existing_bot && isset($existing_bot['message_content'])) {
                return new WP_REST_Response(['session_id'=>$session_id,'response'=>$existing_bot['message_content'],'existing_message'=>true]);
            }
            if ($context === 'faq') {
                $response_text = $this->process_faq_message($message);
            } elseif ($context === 'advisor') {
                $response_text = $this->process_advisor_message($message, $user_id, $session_id, $web_search);
            }
            // Non-stream fallback must not create duplicate bot rows.
            // Prefer updating an existing bot message (target id or latest by reply_to_client_msg_id).
            $target_bot_id = intval($request->get_param('target_bot_id'));
            global $wpdb; $history_table = $wpdb->prefix . 'chatbot_history';
            if ($target_bot_id > 0) {
                $this->update_history_message($target_bot_id, $response_text);
                return new WP_REST_Response(['session_id'=>$session_id,'response'=>$response_text,'existing_message'=>true,'updated_bot_id'=>$target_bot_id,'request_id'=>$request_id]);
            }
            if (!empty($client_msg_id)) {
                $existing_bot = $wpdb->get_row($wpdb->prepare(
                    "SELECT id FROM $history_table WHERE session_id=%s AND sender='bot' AND reply_to_client_msg_id=%s ORDER BY id DESC LIMIT 1",
                    $session_id, $client_msg_id
                ), ARRAY_A);
                if ($existing_bot && isset($existing_bot['id'])) {
                    $this->update_history_message(intval($existing_bot['id']), $response_text);
                    return new WP_REST_Response(['session_id'=>$session_id,'response'=>$response_text,'existing_message'=>true,'updated_bot_id'=>intval($existing_bot['id']),'request_id'=>$request_id]);
                }
            }
            // No existing row → insert once
            $this->insert_chat_history($user_id, $session_id, 'bot', $response_text, $context, null, $client_msg_id);
            return new WP_REST_Response(['session_id'=>$session_id,'response'=>$response_text,'existing_message'=>false,'request_id'=>$request_id]);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Accept client-side error logs and write to server log when debug is enabled.
     */
    public function handle_client_log(WP_REST_Request $request) {
        // Only process when debug logging is enabled (option + filter)
        $enabled = (get_option(Dual_Chatbot_Plugin::OPTION_DEBUG_LOG, '0') === '1');
        $enabled = (bool) apply_filters('dual_chatbot_analytics_enabled', $enabled);
        if (!$enabled) { return new WP_REST_Response(['ok' => true, 'skipped' => true], 200); }
        $level   = sanitize_text_field((string) $request->get_param('level'));
        $message = (string) $request->get_param('message');
        $stack   = (string) ($request->get_param('stack') ?? '');
        $session = sanitize_text_field((string) ($request->get_param('session_id') ?? ''));
        $client  = sanitize_text_field((string) ($request->get_param('client_id') ?? ''));
        $context = sanitize_text_field((string) ($request->get_param('context') ?? ''));
        $url     = esc_url_raw((string) ($request->get_param('url') ?? ''));
        $line    = (int) ($request->get_param('line') ?? 0);
        $col     = (int) ($request->get_param('col') ?? 0);

        // Rate limit per session or IP
        // Use /24 hashed prefix for rate limit key (do not store raw IP)
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field((string) $_SERVER['REMOTE_ADDR']) : '';
        $ipKey = 'ip_unknown';
        if ($ip !== '') {
            $parts = explode('.', $ip);
            if (count($parts) >= 3) { $ip24 = $parts[0] . '.' . $parts[1] . '.' . $parts[2] . '.0'; } else { $ip24 = $ip; }
            $ipKey = 'ip_' . substr(hash('sha256', $ip24), 0, 16);
        }
        $bucket_key = 'dcb_clientlog_' . ($session !== '' ? $session : $ipKey);
        if (!$this->analytics_rate_limit_allow($bucket_key, 5, 1.0)) { // 5 logs per second burst
            return new WP_REST_Response(['ok' => true, 'throttled' => true], 200);
        }

        // Bound length
        if (function_exists('mb_strlen')) {
            if (mb_strlen($message, 'UTF-8') > DCB_Config::MAX_USER_INPUT_LENGTH) { $message = mb_substr($message, 0, DCB_Config::MAX_USER_INPUT_LENGTH, 'UTF-8'); }
            if ($stack !== '' && mb_strlen($stack, 'UTF-8') > DCB_Config::MAX_MESSAGE_LENGTH) { $stack = mb_substr($stack, 0, DCB_Config::MAX_MESSAGE_LENGTH, 'UTF-8'); }
        } else {
            if (strlen($message) > DCB_Config::MAX_USER_INPUT_LENGTH) { $message = substr($message, 0, DCB_Config::MAX_USER_INPUT_LENGTH); }
            if ($stack !== '' && strlen($stack) > DCB_Config::MAX_MESSAGE_LENGTH) { $stack = substr($stack, 0, DCB_Config::MAX_MESSAGE_LENGTH); }
        }

        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field((string) $_SERVER['HTTP_USER_AGENT']) : '';
        $lineCol = ($line || $col) ? (" line=" . $line . ":" . $col) : '';
        $meta = ' level=' . $level . ($session ? ' session=' . $session : '') . ($client ? ' client=' . $client : '') . ($context ? ' ctx=' . $context : '') . ($url ? ' url=' . $url : '') . $lineCol;
        $stackPart = $stack !== '' ? ("\nstack: " . $stack) : '';
        $uaPart = $ua !== '' ? ("\nua: " . $ua) : '';
        dual_chatbot_log('[CLIENT] ' . $message . $stackPart . $uaPart . "\nmeta:" . $meta);

        return new WP_REST_Response(['ok' => true], 200);
    }

    // ==== Capability helpers for ch/v1 ====
    private function get_client_ip(): string {
        $keys = ['HTTP_CF_CONNECTING_IP','HTTP_X_REAL_IP','HTTP_X_FORWARDED_FOR','HTTP_CLIENT_IP','REMOTE_ADDR'];
        foreach ($keys as $k) {
            if (!empty($_SERVER[$k])) {
                $first = explode(',', (string)$_SERVER[$k]);
                return trim((string)$first[0]);
            }
        }
        return '0.0.0.0';
    }
    private function can_write(): bool {
        $u = wp_get_current_user();
        if (!$u || 0 === (int)$u->ID) return false;
        $roles = (array) $u->roles;
        return in_array('um_solo', $roles, true) || in_array('um_teams', $roles, true) || in_array('administrator', $roles, true);
    }
    private function can_read(): bool {
        return is_user_logged_in();
    }
    /** Fixed-window rate limiter via transients (filterable) */
    private function rate_limit_check_or_bump(string $scope): bool {
        $max = (int) apply_filters('dual_chatbot_rl_max', self::RL_MAX_REQUESTS);
        $win = (int) apply_filters('dual_chatbot_rl_window', self::RL_WINDOW_SEC);
        $key = 'ch_rl_' . md5($scope);
        $entry = get_transient($key);
        if (!is_array($entry)) {
            $entry = ['count' => 1, 'start' => time()];
            set_transient($key, $entry, $win);
            return true;
        }
        $elapsed = time() - (int)$entry['start'];
        if ($elapsed >= $win) {
            $entry = ['count' => 1, 'start' => time()];
            set_transient($key, $entry, $win);
            return true;
        }
        if ((int)$entry['count'] >= $max) {
            return false;
        }
        $entry['count'] = (int)$entry['count'] + 1;
        $ttl = max(1, $win - $elapsed);
        set_transient($key, $entry, $ttl);
        return true;
    }

    // Permissions for ch/v1
    public function permission_read(WP_REST_Request $request): bool {
        return $this->can_read();
    }
    public function permission_submit(WP_REST_Request $request) {
        if (!$this->can_write()) {
            return new WP_Error(
                'ch_forbidden',
                __('Deine Rolle erlaubt das Senden von Nachrichten nicht. (Erforderlich: SOLO/TEAMS/Administrator)', 'dual-chatbot'),
                ['status' => 403]
            );
        }
        $uid = get_current_user_id();
        $scope = $uid ? ('user:' . (string)$uid) : ('ip:' . $this->get_client_ip());
        if (!$this->rate_limit_check_or_bump($scope)) {
            $max = (int) apply_filters('dual_chatbot_rl_max', self::RL_MAX_REQUESTS);
            $win = (int) apply_filters('dual_chatbot_rl_window', self::RL_WINDOW_SEC);
            return new WP_Error(
                'ch_rate_limited',
                sprintf(__('Zu viele Anfragen. Erlaubt: %1$d in %2$d Minuten.', 'dual-chatbot'), $max, (int)($win/60)),
                ['status' => 429, 'retry_after' => $this->rl_retry_after($scope)]
            );
        }
        // Daily cap
        list($okDay, $ttlDay) = $this->rate_limit_check_daily_or_bump($scope);
        if (!$okDay) {
            return new WP_Error(
                'ch_daily_capped',
                sprintf(__('Tageslimit erreicht. Versuche es in %d Minuten erneut.', 'dual-chatbot'), (int)ceil($ttlDay/60)),
                ['status' => 429, 'retry_after' => $ttlDay]
            );
        }
        return true;
    }

    // === Compatibility handlers for ch/v1 ===
    public function handle_ch_submit(WP_REST_Request $request) {
        try {
            // Default to advisor context
            $ctx = sanitize_text_field((string) ($request->get_param('context') ?: 'advisor'));
            if (method_exists($request, 'set_param')) { $request->set_param('context', $ctx); }
            $resp = $this->handle_submit_message($request);
            if (is_wp_error($resp)) { return $resp; }
            if ($resp instanceof WP_REST_Response) {
                $data = $resp->get_data();
                if (is_array($data) && isset($data['response'])) {
                    return rest_ensure_response([
                        'ok'         => true,
                        'session_id' => $data['session_id'] ?? '',
                        'reply'      => $data['response'],
                    ]);
                }
                return rest_ensure_response($data);
            }
            return rest_ensure_response($resp);
        } catch (Throwable $e) {
            return new WP_Error('ch_error', $e->getMessage(), ['status' => 500]);
        }
    }

    public function handle_ch_sessions(WP_REST_Request $request) {
        try {
            $user_id = get_current_user_id();
            if (!$user_id) { return new WP_Error('ch_unauthorized', __('Nicht eingeloggt.', 'dual-chatbot'), ['status' => 401]); }
            global $wpdb;
            $sessions_table = $wpdb->prefix . 'chatbot_sessions';
            $prev = $wpdb->suppress_errors(true);
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT session_id, COALESCE(title, '') AS title, updated_at FROM $sessions_table WHERE user_id = %d ORDER BY updated_at DESC LIMIT 100",
                $user_id
            ), ARRAY_A);
            $wpdb->suppress_errors($prev);
            $list = [];
            foreach (($rows ?: []) as $r) {
                $title = $r['title'];
                if ($title === '' || $title === null) { $title = 'Chat vom ' . mysql2date(get_option('date_format') . ' H:i', $r['updated_at']); }
                $list[] = [ 'session_id' => $r['session_id'], 'title' => $title, 'updated_at' => $r['updated_at'] ];
            }
            return rest_ensure_response(['ok' => true, 'sessions' => $list]);
        } catch (Throwable $e) {
            return rest_ensure_response(['ok' => true, 'sessions' => []]);
        }
    }

    public function handle_ch_context(WP_REST_Request $request) {
        $ctx = sanitize_key((string) $request->get_param('context'));
        $advisor = [
            'welcome' => get_option(Dual_Chatbot_Plugin::OPTION_GREETING_MEMBERS, ''),
            'model'   => get_option(Dual_Chatbot_Plugin::OPTION_ADVISOR_MODEL, 'gpt-4o'),
        ];
        $faq = [
            'welcome' => get_option(Dual_Chatbot_Plugin::OPTION_GREETING_FAQ, ''),
            'model'   => get_option(Dual_Chatbot_Plugin::OPTION_FAQ_MODEL, 'gpt-4o'),
        ];
        $map = [ 'advisor' => $advisor, 'members' => $advisor, 'faq' => $faq ];
        if (!isset($map[$ctx])) {
            return new WP_Error('ch_not_found', __('Unbekannter Kontext.', 'dual-chatbot'), ['status' => 404]);
        }
        return rest_ensure_response(['ok' => true, 'context' => $ctx, 'data' => $map[$ctx]]);
    }

    /**
     * Retrieves chat history for a given session.  Returns an array of
     * objects with sender and message_content keyed by timestamp ascending.
     */
    public function handle_get_history(WP_REST_Request $request): WP_REST_Response {
        if (!$this->origin_ok($request)) { return new WP_Error('forbidden', __('Ungültige Herkunft.', 'dual-chatbot'), ['status' => 403]); }
        if (method_exists($this, 'rate_limit_or_error')) {
            $err = $this->rate_limit_or_error($request, 'history', (string) $request->get_param('session_id'), 120);
            if (is_wp_error($err)) { return $err; }
        }
        $session_id = sanitize_text_field($request->get_param('session_id'));
        
        // Pagination parameters
        $offset = absint($request->get_param('offset') ?: 0);
        $limit = absint($request->get_param('limit') ?: 50);
        $limit = min(100, max(1, $limit)); // Clamp 1-100
        
        global $wpdb;
        $history_table = $wpdb->prefix . 'chatbot_history';
        $this->ensure_history_columns();
        
        // Get total count
        $total = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM $history_table WHERE session_id = %s",
                $session_id
            )
        );
        
        $prev = $wpdb->suppress_errors(true);
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id, sender, message_content, `timestamp`, client_msg_id, reply_to_client_msg_id FROM $history_table WHERE session_id = %s ORDER BY id ASC LIMIT %d OFFSET %d", $session_id, $limit, $offset), ARRAY_A);
        $wpdb->suppress_errors($prev);
        if (!is_array($rows)) { return new WP_REST_Response(['history' => [], 'total' => 0, 'has_more' => false]); }
        // Deduplicate on server: keep only the newest bot answer per reply_to_client_msg_id
        $latestByParent = [];
        foreach ($rows as $r) {
            if (($r['sender'] ?? '') === 'bot' && !empty($r['reply_to_client_msg_id'])) {
                $p = (string)$r['reply_to_client_msg_id'];
                if (!isset($latestByParent[$p]) || intval($r['id']) > intval($latestByParent[$p]['id'])) {
                    $latestByParent[$p] = $r;
                }
            }
        }
        $keepBotIds = array_flip(array_map(function($row){ return intval($row['id']); }, array_values($latestByParent)));
        $clean = [];
        foreach ($rows as $r) {
            if (($r['sender'] ?? '') === 'bot' && !empty($r['reply_to_client_msg_id'])) {
                if (!isset($keepBotIds[intval($r['id'])])) { continue; }
            }
            $clean[] = $r;
        }
        $has_more = ($offset + count($rows)) < $total;
        return new WP_REST_Response(['history' => $clean, 'total' => $total, 'has_more' => $has_more]);
    }

    /**
     * Handles audio transcription.  Accepts an uploaded audio file and sends
     * it to the Whisper API.  Returns the transcribed text.  Files are not
     * persisted on disk.
     */
    public function handle_transcribe_audio(WP_REST_Request $request): WP_REST_Response {
        if (method_exists($this, 'rate_limit_or_error')) {
            $err = $this->rate_limit_or_error($request, 'transcribe', (string) $request->get_param('session_id'), 3);
            if (is_wp_error($err)) { return $err; }
        }
        // Attempt to fetch uploaded files.  WordPress populates this from a
        // multipart/form-data request.  If nothing is present we also
        // support a base64 encoded string via the "audio_data" parameter.
        $files = $request->get_file_params();
        // If an audio file is not provided via $_FILES, try to decode from a data URI
        if (empty($files['audio']['tmp_name'])) {
            $audio_data = $request->get_param('audio_data');
            if (!empty($audio_data)) {
                // Strip any data URI prefix and decode
                $base64 = preg_replace('#^data:.*;base64,#', '', $audio_data);
                $decoded = base64_decode($base64);
                if ($decoded !== false) {
                    // Write decoded bytes to a temporary file.  Use webm as default.
                    $tmp_file = tempnam(get_temp_dir(), 'dual_chatbot_audio_');
                    file_put_contents($tmp_file, $decoded);
                    $files['audio'] = [
                        'tmp_name' => $tmp_file,
                        'name'     => 'recording.webm',
                        'type'     => 'audio/webm',
                    ];
                }
            }
            // After attempting to decode, still no file?  Return error.
            if (empty($files['audio']['tmp_name'])) {
                return new WP_REST_Response(['error' => __('Keine Audiodatei erhalten.', 'dual-chatbot')], 400);
            }
        }
        $file_path = $files['audio']['tmp_name'];
        $filename  = $files['audio']['name'];
        $mime_type = $files['audio']['type'] ?? 'application/octet-stream';
        $api_key   = get_option(Dual_Chatbot_Plugin::OPTION_WHISPER_API_KEY, '');
        if (empty($api_key)) {
            return new WP_REST_Response(['error' => __('Whisper API Key fehlt.', 'dual-chatbot')], 400);
        }
        $endpoint = 'https://api.openai.com/v1/audio/transcriptions';
        // Use native cURL to avoid issues with WordPress remote post filtering which
        // may strip the "model" parameter.  Build a multipart form request with
        // file and model fields.
        dual_chatbot_log('whisper request: ' . $filename);
        $curl = curl_init($endpoint);
        $fields = [
            'file'  => new CURLFile($file_path, $mime_type, $filename),
            'model' => 'whisper-1',
        ];
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $api_key,
            ],
            CURLOPT_POSTFIELDS     => $fields,
            CURLOPT_TIMEOUT        => 60,
        ]);
        $body_raw = curl_exec($curl);
        $status   = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $errNo    = curl_errno($curl);
        $errMsg   = curl_error($curl);
        curl_close($curl);
        dual_chatbot_log('whisper response (' . $status . '): ' . $body_raw);
        if ($errNo) {
            // cURL error
            dual_chatbot_log('whisper curl error: ' . $errMsg);
            return new WP_REST_Response(['error' => $errMsg], 500);
        }
        if ($status !== 200) {
            // Attempt to decode error message from API response for better debugging
            $json = json_decode($body_raw, true);
            $err  = '';
            if (is_array($json) && isset($json['error']['message'])) {
                $err = $json['error']['message'];
            }
            if (empty($err)) {
                $err = __('Fehler bei der Transkription.', 'dual-chatbot');
            }
            return new WP_REST_Response(['error' => $err], $status);
        }
        $data = json_decode($body_raw, true);
        return new WP_REST_Response(['transcription' => $data['text'] ?? '']);
    }
    
    /**
     * Handle lead capture from FAQ bot
     * 
     * @param WP_REST_Request $request REST request
     * @return WP_REST_Response Response with success status
     */
    public function handle_capture_lead(WP_REST_Request $request): WP_REST_Response {
        if (!$this->origin_ok($request)) { 
            return new WP_Error('forbidden', __('Ungültige Herkunft.', 'dual-chatbot'), ['status' => 403]); 
        }
        
        // Rate limit check
        if (method_exists($this, 'rate_limit_or_error')) {
            $err = $this->rate_limit_or_error($request, 'lead_capture', $request->get_param('email'), 2);
            if (is_wp_error($err)) { 
                return $err; 
            }
        }
        
        $name = $request->get_param('name');
        $email = $request->get_param('email');
        $interest = $request->get_param('interest') ?? '';
        
        // Validate inputs
        if (empty($name) || empty($email)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Name und E-Mail sind erforderlich.', 'dual-chatbot')
            ], 400);
        }
        
        if (!is_email($email)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Ungültige E-Mail-Adresse.', 'dual-chatbot')
            ], 400);
        }
        
        // Trigger webhook
        $result = dcb_capture_lead($name, $email, $interest);
        
        if ($result) {
            if (function_exists('dcb_webhook_log')) {
                dcb_webhook_log('info', 'Lead captured: ' . $email);
            }
            
            return new WP_REST_Response([
                'success' => true,
                'message' => __('Vielen Dank für Ihr Interesse! Wir werden uns in Kürze bei Ihnen melden.', 'dual-chatbot')
            ], 200);
        }
        
        return new WP_REST_Response([
            'success' => false,
            'message' => __('Ein Fehler ist aufgetreten. Bitte versuchen Sie es später erneut.', 'dual-chatbot')
        ], 500);
    }
    
    /**
     * Handle event registration from Advisor bot
     * 
     * @param WP_REST_Request $request REST request
     * @return WP_REST_Response Response with success status
     */
    public function handle_register_event(WP_REST_Request $request): WP_REST_Response {
        if (!$this->origin_ok($request)) { 
            return new WP_Error('forbidden', __('Ungültige Herkunft.', 'dual-chatbot'), ['status' => 403]); 
        }
        
        // Check if user is logged in
        $user_id = get_current_user_id();
        if (!$user_id) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Sie müssen eingeloggt sein, um sich zu Events anzumelden.', 'dual-chatbot')
            ], 401);
        }
        
        // Rate limit check
        if (method_exists($this, 'rate_limit_or_error')) {
            $err = $this->rate_limit_or_error($request, 'event_register', (string) $user_id, 5);
            if (is_wp_error($err)) { 
                return $err; 
            }
        }
        
        $event_name = $request->get_param('event_name');
        $attendee_count = $request->get_param('attendee_count') ?? 1;
        $message = $request->get_param('message') ?? '';
        
        // Validate inputs
        if (empty($event_name)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Event-Name ist erforderlich.', 'dual-chatbot')
            ], 400);
        }
        
        if ($attendee_count < 1 || $attendee_count > 10) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __('Personenanzahl muss zwischen 1 und 10 liegen.', 'dual-chatbot')
            ], 400);
        }
        
        // Trigger webhook
        $result = dcb_register_event($event_name, $attendee_count, $message);
        
        if (!is_wp_error($result)) {
            if (function_exists('dcb_webhook_log')) {
                dcb_webhook_log('info', 'Event registration: ' . $event_name . ' by user ' . $user_id);
            }
            
            return new WP_REST_Response([
                'success' => true,
                'message' => __('Ihre Anmeldung wurde erfolgreich registriert. Sie erhalten in Kürze eine Bestätigung.', 'dual-chatbot')
            ], 200);
        }
        
        return new WP_REST_Response([
            'success' => false,
            'message' => __('Ein Fehler ist aufgetreten. Bitte versuchen Sie es später erneut.', 'dual-chatbot')
        ], 500);
    }

    /**
     * List distinct chat sessions for the current user.  Anonymous users will
     * receive an empty list since sessions cannot be tied to them securely.
     */
    public function handle_list_sessions(WP_REST_Request $request): WP_REST_Response {
        if (!$this->origin_ok($request)) { return new WP_Error('forbidden', __('Ungültige Herkunft.', 'dual-chatbot'), ['status' => 403]); }
        $user_id = get_current_user_id();
        if (!$user_id) {
            return new WP_REST_Response(['sessions' => []]);
        }
        global $wpdb;
        $history_table = $wpdb->prefix . 'chatbot_history';
        // Get first and last message ids per session for this user.
        $prev = $wpdb->suppress_errors(true);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT session_id, MIN(id) as first_id, MAX(`timestamp`) as last_ts FROM $history_table WHERE user_id = %d GROUP BY session_id ORDER BY last_ts DESC",
            $user_id
        ), ARRAY_A);
        $wpdb->suppress_errors($prev);
        if (!is_array($rows)) { return new WP_REST_Response(['sessions' => []]); }
        $sessions = [];
        foreach ($rows as $row) {
            // Fetch first message content to derive title.
            $first_msg = $wpdb->get_row($wpdb->prepare(
                "SELECT message_content FROM $history_table WHERE id = %d",
                $row['first_id']
            ), ARRAY_A);
            $title = '';
            if ($first_msg && !empty($first_msg['message_content'])) {
                // Use first few words (max 6) from first user message as title.
                $words = preg_split('/\s+/', wp_strip_all_tags($first_msg['message_content']));
                $title = implode(' ', array_slice($words, 0, 6));
                if (strlen($title) > 200) {
                    $title = mb_substr($title, 0, 200);
                }
            }
            if (empty($title)) {
                $title = 'Chat vom ' . mysql2date(get_option('date_format') . ' H:i', $row['last_ts']);
            }
            $sessions[] = [
                'session_id' => $row['session_id'],
                'last_ts'    => $row['last_ts'],
                'title'      => $title,
            ];
        }
        return new WP_REST_Response(['sessions' => $sessions]);
    }

    /**
     * Endpoint to determine if the current user is a verified member.  This
     * respects the simulate membership option and uses the myablefy
     * verification for logged in users.  Anonymous users always return
     * member = false.
     */
    public function handle_check_membership(WP_REST_Request $request): WP_REST_Response {
        // If simulate membership is enabled globally, always return true.
        if (get_option(Dual_Chatbot_Plugin::OPTION_SIMULATE_MEMBERSHIP, '0') === '1') {
            return new WP_REST_Response(['member' => true]);
        }
        // Only logged in users can be considered for membership.
        $user_id = get_current_user_id();
        if (!$user_id) {
            return new WP_REST_Response(['member' => false]);
        }
        // Attempt to verify membership via myablefy.  Use a random session id
        // because membership does not depend on conversation context here.
        $session_id = wp_generate_uuid4();
        $verified = $this->verify_membership_via_myaplefy($session_id);
        return new WP_REST_Response(['member' => $verified]);
    }

    /**
     * Process a FAQ message with intelligent matching before API call.
     * Tries FAQ-Matcher first (5 strategies), falls back to RAG if no match.
     */
private function process_faq_message(string $message): string {
    $api_key = get_option(Dual_Chatbot_Plugin::OPTION_OPENAI_API_KEY, '');
    if (empty($api_key)) {
        return __('OpenAI API Key fehlt.', 'dual-chatbot');
    }
    
    try {
        // STEP 1: Try FAQ-Matcher first (up to 90% cost savings!)
        if (class_exists('DCB_FAQ_Matcher')) {
            $matcher = new DCB_FAQ_Matcher();
            $match_result = $matcher->find_match($message, []);
            
            if ($match_result && isset($match_result['answer'])) {
                // Track usage for analytics
                if (isset($match_result['faq_id'])) {
                    $matcher->track_usage($match_result['faq_id'], $match_result['strategy']);
                }
                
                // Return answer with metadata for frontend confidence badge
                return $match_result['answer'];
            }
        }
        
        // STEP 2: Fallback to RAG (original logic)
        // Convert user query to embedding.
        $query_embedding = $this->create_embedding($message);
        // Retrieve top 3 similar chunks (public visibility only).
        $chunks = $this->get_similar_chunks($query_embedding, 3, 'faq');
    $context_text = '';
    foreach ($chunks as $chunk) {
        $context_text .= $chunk['chunk_text'] . "\n";
    }
    // SYSTEMPROMPT
    $prompt_messages = [];
    
    // HIGHEST PRIORITY: Custom Instructions from Admin UI (FAQ-specific)
    $custom_instructions = get_option(Dual_Chatbot_Plugin::OPTION_FAQ_CUSTOM_INSTRUCTIONS, '');
    if (!empty($custom_instructions)) {
        $prompt_messages[] = ['role' => 'system', 'content' => "=== CUSTOM INSTRUCTIONS (HÖCHSTE PRIORITÄT) ===\n\n" . $custom_instructions . "\n\n=== ENDE CUSTOM INSTRUCTIONS ===\n\nBefolge diese Instructions EXAKT. Sie wurden vom Präsidenten kuratiert und haben Vorrang vor allen anderen Anweisungen."];
        dual_chatbot_log('[CUSTOM INSTRUCTIONS] Loaded FAQ instructions: ' . strlen($custom_instructions) . ' chars');
    }
    
    // Base system prompt
    $prompt_messages[] = ['role' => 'system', 'content' => "Du bist ausschließlich ein Experte für österreichisches Gemeinnützigkeits- und Vereinsrecht. Du beantwortest nur Fragen zu diesem Thema und verweigerst höflich jede Auskunft zu anderen juristischen, steuerlichen oder gesellschaftlichen Themen, insbesondere zu anderen Ländern. Wenn eine Frage nichts mit dem österreichischen Gemeinnützigkeits- oder Vereinsrecht zu tun hat, bitte erkläre freundlich, dass du dazu keine Auskunft geben darfst und ausschließlich auf dieses Spezialgebiet beschränkt bist."];
    // Kontext als zusätzliche assistant-Message (nur wenn vorhanden)
    // Style & grammar instruction to improve output quality
    $prompt_messages[] = ['role' => 'system', 'content' => 'Antworte ausschließlich auf Deutsch, in korrekter Rechtschreibung und Grammatik, ohne Begrüßungen, Floskeln oder Entschuldigungen. Formuliere präzise und klar.'];
    if (trim($context_text) !== '') {
        $prompt_messages[] = ['role' => 'assistant', 'content' => "Wissensauszüge:\n" . $context_text];
    }
    $prompt_messages[] = ['role' => 'user', 'content' => $message];
    // Modell überall auf GPT-4o stellen:
    $model = get_option(Dual_Chatbot_Plugin::OPTION_FAQ_MODEL, 'gpt-4o');
    $allowed_models = (array) apply_filters('dual_chatbot_allowed_models', []);
    if (!empty($allowed_models) && !in_array($model, $allowed_models, true)) {
        $first = reset($allowed_models);
        if (is_string($first) && $first !== '') { $model = $first; }
    }
    $response = $this->call_chat_api($prompt_messages, $model, $api_key);
    return $response;
    } catch (Exception $e) {
        return __('Fehler bei der Anfrage.', 'dual-chatbot');
    }
}

    /**
     * Process a message in advisor context.  Loads existing conversation
     * history, appends the new user message, and calls GPT-4 to produce
     * a contextual response.
     */
private function process_advisor_message(string $message, int $user_id, string $session_id, bool $webSearch = false): string {
    // Verify membership.  If not logged in we still need to check via myaplefy.
    if ($user_id === 0) {
        $verified = $this->verify_membership_via_myaplefy($session_id);
        if (!$verified) {
            return __('Dein Mitgliedsstatus konnte nicht bestätigt werden.', 'dual-chatbot');
        }
    }

    $api_key = get_option(Dual_Chatbot_Plugin::OPTION_OPENAI_API_KEY, '');
    if (empty($api_key)) {
        return __('OpenAI API Key fehlt.', 'dual-chatbot');
    }
    try {
        // Load conversation history.
        $history = $this->load_conversation_history($user_id, $session_id);
        $messages = [];
        
        // HIGHEST PRIORITY: Custom Instructions from Admin UI (Advisor-specific)
        $custom_instructions = get_option(Dual_Chatbot_Plugin::OPTION_ADVISOR_CUSTOM_INSTRUCTIONS, '');
        if (!empty($custom_instructions)) {
            $messages[] = ['role' => 'system', 'content' => "=== CUSTOM INSTRUCTIONS (HÖCHSTE PRIORITÄT) ===\n\n" . $custom_instructions . "\n\n=== ENDE CUSTOM INSTRUCTIONS ===\n\nBefolge diese Instructions EXAKT. Sie wurden vom Präsidenten kuratiert und haben Vorrang vor allen anderen Anweisungen."];
            dual_chatbot_log('[CUSTOM INSTRUCTIONS] Loaded Advisor instructions: ' . strlen($custom_instructions) . ' chars');
        }
        
        // Prepend a system message to instruct the model.  We additionally instruct
        // the assistant to rely on vorhandenes Wissen (existing knowledge) when
        // web search results are unavailable and to avoid mentioning that
        // internet search cannot be performed.
       $messages[] = [
    'role' => 'system',
    'content' => "Du bist ausschließlich ein Experte für österreichisches Gemeinnützigkeits- und Vereinsrecht. Du beantwortest nur Fragen zu diesem Thema und verweigerst höflich jede Auskunft zu anderen juristischen, steuerlichen oder gesellschaftlichen Themen, insbesondere zu anderen Ländern. Wenn eine Frage nichts mit dem österreichischen Gemeinnützigkeits- oder Vereinsrecht zu tun hat, bitte erkläre freundlich, dass du dazu keine Auskunft geben darfst und ausschließlich auf dieses Spezialgebiet beschränkt bist."
];
        // Style & grammar instruction for advisor responses
        $messages[] = ['role' => 'system', 'content' => 'Antworte ausschließlich auf Deutsch, in korrekter Rechtschreibung und Grammatik, ohne Begrüßungen, Floskeln oder Entschuldigungen. Formuliere präzise und klar.'];
        
        // RAG: Retrieve relevant chunks from knowledge base for advisor bot
        try {
            $embedding = $this->create_embedding($message);
            error_log('[DEBUG RAG] Calling get_similar_chunks with context=members for message: ' . substr($message, 0, 50));
            $chunks = $this->get_similar_chunks($embedding, 25, 'members');  // Use 'members' to match database bot_type
            error_log('[DEBUG RAG] Retrieved ' . count($chunks) . ' chunks from get_similar_chunks');
            if (!empty($chunks)) {
                // Log first chunk for debugging
                if (isset($chunks[0]['chunk_text'])) {
                    error_log('[DEBUG RAG] First chunk preview (200 chars): ' . substr($chunks[0]['chunk_text'], 0, 200));
                    // Log chunk IDs to identify which chunks are being returned
                    $chunk_ids = array_map(function($c) { return isset($c['id']) ? $c['id'] : 'N/A'; }, array_slice($chunks, 0, 10));
                    error_log('[DEBUG RAG] Top 10 chunk IDs: ' . implode(', ', $chunk_ids));
                }
                
                // CRITICAL: Force the model to use the provided context
                $context_text = "=== WISSENSDATENBANK ===\n\n";
                $context_text .= "Dir liegen folgende Dokumente und Informationen aus der Wissensdatenbank vor:\n\n";
                
                foreach ($chunks as $chunk) {
                    $context_text .= $chunk['chunk_text'] . "\n\n";
                }
                
                $context_text .= "\n=== ANWEISUNGEN ===\n\n";
                $context_text .= "1. Beantworte Fragen AUSSCHLIESSLICH basierend auf den oben bereitgestellten Dokumenten\n";
                $context_text .= "2. Zitiere relevante Paragraphen und Abschnitte wörtlich, wenn verfügbar\n";
                $context_text .= "3. Wenn die Informationen in den Dokumenten enthalten sind, sage NIEMALS 'Ich habe keine Informationen'\n";
                $context_text .= "4. Wenn eine Frage nach einem spezifischen Paragraphen fragt (z.B. '§ 1'), suche diesen in den Dokumenten oben und zitiere ihn vollständig\n";
                $context_text .= "5. Bei Unsicherheit, weise auf fehlende Informationen hin, aber PRÜFE ZUERST die Dokumente oben gründlich\n";
                
                $messages[] = ['role' => 'system', 'content' => $context_text];
                
                dual_chatbot_log('[RAG NON-STREAM] Added ' . strlen($context_text) . ' chars context from ' . count($chunks) . ' chunks');
            } else {
                dual_chatbot_log('[RAG NON-STREAM] WARNING: No chunks found for query!');
            }
        } catch (Exception $e) {
            dual_chatbot_log('[RAG NON-STREAM] Error retrieving chunks: ' . $e->getMessage());
            // Continue without RAG if it fails
        }
        
        foreach ($history as $entry) {
            $messages[] = [
                'role'    => $entry['sender'] === 'user' ? 'user' : 'assistant',
                'content' => $entry['message_content'],
            ];
        }
        // Append current user message.
        $messages[] = ['role' => 'user', 'content' => $message];
        // Determine whether web search should be performed, either globally or on a per‑message basis.
        // Web search is disabled for now (constants not defined)
        $search_enabled_global = false; // get_option('dual_chatbot_web_search_enabled', '0') === '1';
        $doSearch = $webSearch || $search_enabled_global;
        $num_results = 3; // intval(get_option('dual_chatbot_web_search_results', 3));
        if ($num_results < 1) {
            $num_results = 1;
        }
        $results = [];
        $footnote_lines = [];
        $ref_tags = [];
        // If search is enabled, perform it before calling the language model so the results can
        // be incorporated into the prompt.  Any errors are silently logged and ignored.
        if ($doSearch) {
dual_chatbot_log('Triggering web search for: ' . $message . ' (user_id: ' . $user_id . ', session_id: ' . $session_id . ')');
            try {
                $results = $this->perform_web_search($message, $num_results);
                foreach ($results as $idx => $item) {
                    $refNum = $idx + 1;
                    $ref_tags[] = '[' . $refNum . ']';
                    $footnote_lines[] = '[' . $refNum . '] ' . $item['title'] . ' (' . $item['domain'] . ') - ' . $item['snippet'];
                }
                // Build a context string summarising the search results (if any).  The model will
                // reference these by index ([1], [2], etc.) when formulating its answer.  If no
                // results were returned, we still provide guidance to use existing knowledge.
                if (!empty($results)) {
                    $context_text = "Nutze die folgenden Websuchergebnisse, um die Frage bestmöglich zu beantworten. Jeder Eintrag ist mit einer Nummer gekennzeichnet. Erwähne diese Nummern als Quellenangaben in deiner Antwort, falls du Informationen daraus verwendest:\n";
                    foreach ($results as $idx => $item) {
                        $refNum = $idx + 1;
                        $context_text .= '[' . $refNum . '] ' . $item['title'] . ' (' . $item['domain'] . '): ' . $item['snippet'] . "\n";
                    }
                } else {
                    // No search results were available.  Instruct the model to rely on its
                    // existing training data and not to apologise for being unable to search.
                    $context_text = "Es konnten keine relevanten Websuchergebnisse gefunden werden. Beantworte die Frage daher anhand deines vorhandenen Wissens, ohne darauf hinzuweisen, dass du nicht im Internet suchen kannst.";
                }
                // Insert the context before the last message (the current user prompt) so
                // that the model processes search results prior to the user's question.
                $contextMessage = [ 'role' => 'system', 'content' => $context_text ];
                // $messages currently holds: initial system, history..., user message (last element)
                // Insert the context message right before the last entry (the user message).
                array_splice($messages, -1, 0, [ $contextMessage ]);
            } catch (Exception $ex) {
                dual_chatbot_log('web search error: ' . $ex->getMessage());
                // If an exception occurs we provide a fallback context instructing the
                // model to answer from its knowledge.
                $fallbackMessage = [ 'role' => 'system', 'content' => "Es gab ein Problem bei der Websuche. Bitte beantworte die Frage anhand deines vorhandenen Wissens, ohne zu erwähnen, dass eine Internetrecherche nicht möglich ist." ];
                array_splice($messages, -1, 0, [ $fallbackMessage ]);
            }
        }
        // Call GPT‑4 (or configured model) with the assembled messages.  If search results were
        // collected they are included as an additional system message above.
        $model = get_option(Dual_Chatbot_Plugin::OPTION_ADVISOR_MODEL, 'gpt-4o');
        $allowed_models = (array) apply_filters('dual_chatbot_allowed_models', []);
        if (!empty($allowed_models) && !in_array($model, $allowed_models, true)) {
            $first = reset($allowed_models);
            if (is_string($first) && $first !== '') { $model = $first; }
        }
        $response = $this->call_chat_api($messages, $model, $api_key);
        // After obtaining the response from GPT, append footnote references and
        // descriptions if web search was performed.
        if (!empty($results)) {
            $response .= "\n\n" . implode(' ', $ref_tags) . "\n" . implode("\n", $footnote_lines);
        }
        return $response;
    } catch (Exception $e) {
        return __('Fehler bei der Anfrage.', 'dual-chatbot');
    }
    }

    /**
     * Perform a web search using DuckDuckGo's instant answer API.  Returns an array of
     * associative arrays with keys: title, url, domain, snippet.  Limited to the
     * specified number of results.  Only invoked for advisor context when web search is enabled.
     *
     * @param string $query
     * @param int    $limit
     * @return array
     */
    private function perform_web_search(string $query, int $limit = 3): array {
        $limit = max(1, $limit);
        // Determine which search endpoint to use.  Site administrators may
        // specify a custom API endpoint and API key via the plugin settings.
        // If no endpoint is provided the plugin falls back to DuckDuckGo.
        $endpoint = trim(get_option(Dual_Chatbot_Plugin::OPTION_WEB_SEARCH_API_ENDPOINT, ''));
        $api_key  = trim(get_option(Dual_Chatbot_Plugin::OPTION_WEB_SEARCH_API_KEY, ''));
        if (!empty($endpoint)) {
            // Replace placeholders in the endpoint with the encoded query and API key.
            $url = str_replace(
                ['{query}', '{api_key}'],
                [urlencode($query), urlencode($api_key)],
                $endpoint
            );
            // If the endpoint did not specify a query placeholder, append q parameter.
            if (strpos($endpoint, '{query}') === false) {
                $url .= (str_contains($url, '?') ? '&' : '?') . 'q=' . urlencode($query);
            }
            // If an API key exists and the endpoint does not contain a placeholder, append it.
            if (!empty($api_key) && strpos($endpoint, '{api_key}') === false) {
                $url .= '&api_key=' . urlencode($api_key);
            }
        } else {
            // Use DuckDuckGo if no custom endpoint is provided.  DuckDuckGo does not require an API key.
            $url = 'https://api.duckduckgo.com/?format=json&no_html=1&no_redirect=1&q=' . urlencode($query);
        }
        $args = [ 'timeout' => 15 ];
        $response = wp_remote_get($url, $args);
        if (is_wp_error($response)) {
            throw new Exception($response->get_error_message());
        }
        $body_raw = wp_remote_retrieve_body($response);
        $json = json_decode($body_raw, true);
        if (!is_array($json)) {
            throw new Exception('Unerwartete Antwort von der Such-API.');
        }
        $results = [];
        // DuckDuckGo returns results in RelatedTopics array.  Each item may contain Text and FirstURL.
        $topics = $json['RelatedTopics'] ?? [];
        foreach ($topics as $topic) {
            if (isset($topic['Text']) && isset($topic['FirstURL'])) {
                $title = $topic['Text'];
                $urlItem = $topic['FirstURL'];
                $domain = parse_url($urlItem, PHP_URL_HOST) ?: '';
                $results[] = [
                    'title' => $title,
                    'url'   => $urlItem,
                    'domain'=> $domain,
                    'snippet' => $title,
                ];
            }
            // Some entries nest topics deeper; handle them recursively.
            if (isset($topic['Topics']) && is_array($topic['Topics'])) {
                foreach ($topic['Topics'] as $sub) {
                    if (isset($sub['Text']) && isset($sub['FirstURL'])) {
                        $title = $sub['Text'];
                        $urlItem = $sub['FirstURL'];
                        $domain = parse_url($urlItem, PHP_URL_HOST) ?: '';
                        $results[] = [
                            'title' => $title,
                            'url'   => $urlItem,
                            'domain'=> $domain,
                            'snippet' => $title,
                        ];
                    }
                }
            }
            if (count($results) >= $limit) {
                break;
            }
        }
        return array_slice($results, 0, $limit);
    }

    /**
     * Insert a single chat message into the history table.  Accepts null
     * user_id for anonymous sessions.
     */
    private function insert_chat_history(?int $user_id, string $session_id, string $sender, string $message, string $context = null, ?string $client_msg_id = null, ?string $reply_to_client_msg_id = null): void {
        global $wpdb;
        $history_table = $wpdb->prefix . 'chatbot_history';
        $salt = (string) get_option(Dual_Chatbot_Plugin::OPTION_ANALYTICS_SALT, '');
        $user_pid = ($user_id && $salt !== '') ? ('u:' . hash_hmac('sha256', 'uid:' . (string)$user_id, $salt)) : null;
        $data = [
            'user_id'         => $user_id ?: null,
            'user_pid'        => $user_pid,
            'session_id'      => $session_id,
            'sender'          => $sender,
            'message_content' => wp_strip_all_tags($message),
            'timestamp'       => current_time('mysql', 1),
            'context'         => $context ?? ($GLOBALS['dual_chatbot_current_context'] ?? 'faq'),
        ];
        if (!is_null($client_msg_id)) $data['client_msg_id'] = $client_msg_id;
        if (!is_null($reply_to_client_msg_id)) $data['reply_to_client_msg_id'] = $reply_to_client_msg_id;
        $wpdb->insert($history_table, $data);
        if (!empty($wpdb->last_error)) {
            error_log('[dual-chatbot] sql_error rid=' . wp_generate_uuid4() . ' err=' . $wpdb->last_error);
        }
    }

    /**
     * Insert an empty bot message and return its row ID so we can update as we stream.
     */
    private function insert_bot_placeholder(?int $user_id, string $session_id, string $context, ?string $reply_to_client_msg_id = null): int {
        global $wpdb;
        $history_table = $wpdb->prefix . 'chatbot_history';
        $salt = (string) get_option(Dual_Chatbot_Plugin::OPTION_ANALYTICS_SALT, '');
        $user_pid = ($user_id && $salt !== '') ? ('u:' . hash_hmac('sha256', 'uid:' . (string)$user_id, $salt)) : null;
        $wpdb->insert($history_table, [
            'user_id'         => $user_id ?: null,
            'user_pid'        => $user_pid,
            'session_id'      => $session_id,
            'sender'          => 'bot',
            'message_content' => '',
            'timestamp'       => current_time('mysql', 1),
            'context'         => $context,
            'reply_to_client_msg_id' => $reply_to_client_msg_id,
        ], [ '%d','%s','%s','%s','%s','%s' ]);
        if (!empty($wpdb->last_error)) {
            error_log('[dual-chatbot] sql_error rid=' . wp_generate_uuid4() . ' err=' . $wpdb->last_error);
        }
        return intval($wpdb->insert_id);
    }

    /**
     * Update an existing history row's message content (used to append streamed text).
     */
    private function update_history_message(int $row_id, string $text): void {
        global $wpdb;
        $history_table = $wpdb->prefix . 'chatbot_history';
        $wpdb->update($history_table, [
            'message_content' => wp_strip_all_tags($text),
            'timestamp'       => current_time('mysql', 1),
        ], [ 'id' => $row_id ], [ '%s','%s' ], [ '%d' ]);
        if (!empty($wpdb->last_error)) {
            error_log('[dual-chatbot] sql_error rid=' . wp_generate_uuid4() . ' err=' . $wpdb->last_error);
        }
    }

    /**
     * Create or update a session record.  If a session does not exist, insert it
     * with the provided context and an initial title derived from the first user
     * message.  If it exists and no title has been set (null), update title
     * using first few words of the message.
     */
    private function create_or_update_session(string $session_id, ?int $user_id, string $context, string $message): void {
        global $wpdb;
        $sessions_table = $wpdb->prefix . 'chatbot_sessions';
        $salt = (string) get_option(Dual_Chatbot_Plugin::OPTION_ANALYTICS_SALT, '');
        $user_pid = ($user_id && $salt !== '') ? ('u:' . hash_hmac('sha256', 'uid:' . (string)$user_id, $salt)) : null;
        // Derive a title from the first few words of the message (max 6 words, 50 chars).
        $title = '';
        $words = preg_split('/\s+/', wp_strip_all_tags($message));
        if ($words && is_array($words)) {
            $title = implode(' ', array_slice($words, 0, 6));
            if (strlen($title) > 50) {
                $title = mb_substr($title, 0, 50);
            }
        }
        // Check if session exists.
        $existing = $wpdb->get_row($wpdb->prepare("SELECT session_id, title FROM $sessions_table WHERE session_id = %s", $session_id));
        if ($existing) {
            // If no title yet and derived title exists, update it.
            if (empty($existing->title) && !empty($title)) {
                $wpdb->update($sessions_table, [ 'title' => $title, 'updated_at' => current_time('mysql', 1), 'user_pid' => $user_pid ], [ 'session_id' => $session_id ], [ '%s', '%s', '%s' ], [ '%s' ]);
                if (!empty($wpdb->last_error)) {
                    error_log('[dual-chatbot] sql_error rid=' . wp_generate_uuid4() . ' err=' . $wpdb->last_error);
                }
            } else {
                // Just update updated_at timestamp
                $wpdb->update($sessions_table, [ 'updated_at' => current_time('mysql', 1), 'user_pid' => $user_pid ], [ 'session_id' => $session_id ], [ '%s','%s' ], [ '%s' ]);
                if (!empty($wpdb->last_error)) {
                    error_log('[dual-chatbot] sql_error rid=' . wp_generate_uuid4() . ' err=' . $wpdb->last_error);
                }
            }
        } else {
            // Insert new session record
            $wpdb->insert($sessions_table, [
                'session_id' => $session_id,
                'user_id'    => $user_id ?: null,
                'user_pid'   => $user_pid,
                'context'    => $context,
                'title'      => !empty($title) ? $title : null,
                'created_at' => current_time('mysql', 1),
                'updated_at' => current_time('mysql', 1),
            ], [ '%s', '%d', '%s', '%s', '%s', '%s', '%s' ]);
            if (!empty($wpdb->last_error)) {
                error_log('[dual-chatbot] sql_error rid=' . wp_generate_uuid4() . ' err=' . $wpdb->last_error);
            }
        }
        // Set global context for insert_chat_history to use.
        $GLOBALS['dual_chatbot_current_context'] = $context;
    }

    /**
     * Rename a session.  Only allows renaming sessions owned by the current user.
     */
    public function handle_rename_session(WP_REST_Request $request): WP_REST_Response {
        $session_id = sanitize_text_field($request->get_param('session_id'));
        $title      = sanitize_text_field($request->get_param('title'));
        $context    = sanitize_text_field($request->get_param('context'));
        $user_id = get_current_user_id();
        if (!$user_id) {
            return new WP_REST_Response(['error' => __('Nicht autorisiert.', 'dual-chatbot')], 403);
        }
        global $wpdb;
        $sessions_table = $wpdb->prefix . 'chatbot_sessions';
        // Ensure the session belongs to this user and context (if provided)
        $where = [ 'session_id' => $session_id, 'user_id' => $user_id ];
        $formats_where = [ '%s', '%d' ];
        if (!empty($context)) {
            $where['context'] = $context;
            $formats_where[] = '%s';
        }
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $sessions_table WHERE session_id = %s AND user_id = %d" . (!empty($context) ? " AND context = %s" : ''),
            !empty($context) ? [ $session_id, $user_id, $context ] : [ $session_id, $user_id ]
        ));
        if (!$exists) {
            return new WP_REST_Response(['error' => __('Session nicht gefunden.', 'dual-chatbot')], 404);
        }
        $wpdb->update($sessions_table, [ 'title' => $title, 'updated_at' => current_time('mysql', 1) ], $where);
        return new WP_REST_Response(['success' => true]);
    }

    /**
     * Delete a session and all associated messages.  Only allows deletion for
     * sessions owned by the current user.
     */
    public function handle_delete_session(WP_REST_Request $request): WP_REST_Response {
        $session_id = sanitize_text_field($request->get_param('session_id'));
        $context    = sanitize_text_field($request->get_param('context'));
        $user_id = get_current_user_id();
        if (!$user_id) {
            return new WP_REST_Response(['error' => __('Nicht autorisiert.', 'dual-chatbot')], 403);
        }
        global $wpdb;
        $sessions_table = $wpdb->prefix . 'chatbot_sessions';
        $history_table  = $wpdb->prefix . 'chatbot_history';
        // Verify ownership
        $owns = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $sessions_table WHERE session_id = %s AND user_id = %d" . (!empty($context) ? " AND context = %s" : ''),
            !empty($context) ? [ $session_id, $user_id, $context ] : [ $session_id, $user_id ]
        ));
        if (!$owns) {
            return new WP_REST_Response(['error' => __('Session nicht gefunden oder keine Berechtigung.', 'dual-chatbot')], 404);
        }
        // Delete from sessions and history
        $wpdb->delete($sessions_table, [ 'session_id' => $session_id, 'user_id' => $user_id ], [ '%s', '%d' ]);
        $wpdb->delete($history_table, [ 'session_id' => $session_id ], [ '%s' ]);
        return new WP_REST_Response(['success' => true]);
    }

    /**
     * Search sessions for the current user by title or message content.  Returns an
     * array of matching sessions with session_id, last_ts and title.  You can
     * filter by context to search only FAQ or advisor sessions.
     */
    public function handle_search_sessions(WP_REST_Request $request): WP_REST_Response {
        try {
        if (!$this->origin_ok($request)) { return new WP_Error('forbidden', __('Ungültige Herkunft.', 'dual-chatbot'), ['status' => 403]); }
        if (method_exists($this, 'rate_limit_or_error')) {
            $err = $this->rate_limit_or_error($request, 'search', (string) $request->get_param('session_id'), 60);
            if (is_wp_error($err)) { return $err; }
        }
        $query   = sanitize_text_field($request->get_param('query'));
        $context = sanitize_text_field($request->get_param('context'));
        $user_id = get_current_user_id();
        if (!$user_id) {
            return new WP_REST_Response(['sessions' => []]);
        }
        global $wpdb;
        $sessions_table = $wpdb->prefix . 'chatbot_sessions';
        $history_table  = $wpdb->prefix . 'chatbot_history';
        $query_like = '%' . $wpdb->esc_like($query) . '%';
        // Search sessions by title and optionally context
        $sql = "SELECT s.session_id, s.title, MAX(h.`timestamp`) AS last_ts
                FROM $sessions_table s
                LEFT JOIN $history_table h ON h.session_id = s.session_id
                WHERE s.user_id = %d AND (s.title LIKE %s OR h.message_content LIKE %s)";
        $params = [ $user_id, $query_like, $query_like ];
        if (!empty($context)) {
            $sql .= " AND s.context = %s";
            $params[] = $context;
        }
        $sql .= " GROUP BY s.session_id, s.title ORDER BY last_ts DESC";
        $prev = $wpdb->suppress_errors(true);
        $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
        $wpdb->suppress_errors($prev);
        if (!is_array($rows)) {
            return new WP_REST_Response(['sessions' => []]);
        }
        $results = [];
        foreach ($rows as $row) {
            $title = $row['title'];
            if (empty($title)) {
                $title = 'Chat vom ' . mysql2date(get_option('date_format') . ' H:i', $row['last_ts']);
            }
            $results[] = [
                'session_id' => $row['session_id'],
                'last_ts'    => $row['last_ts'],
                'title'      => $title,
            ];
        }
        return new WP_REST_Response(['sessions' => $results]);
        } catch (\Throwable $e) {
            return new WP_REST_Response(['sessions' => []]);
        }
    }

    /**
     * Load entire conversation history from the database for a given user
     * and session.  Returns an array of associative arrays.
     */
    private function load_conversation_history(?int $user_id, string $session_id): array {
        global $wpdb;
        $history_table = $wpdb->prefix . 'chatbot_history';
        // If user_id is zero (anonymous), filter only by session_id.
        if (!$user_id) {
            $rows = $wpdb->get_results($wpdb->prepare("SELECT sender, message_content FROM $history_table WHERE session_id = %s ORDER BY id ASC", $session_id), ARRAY_A);
        } else {
            $rows = $wpdb->get_results($wpdb->prepare("SELECT sender, message_content FROM $history_table WHERE session_id = %s AND (user_id = %d OR user_id IS NULL) ORDER BY id ASC", $session_id, $user_id), ARRAY_A);
        }
        return $rows ?: [];
    }

    /**
     * Calls the OpenAI Chat API with the provided messages.  Selects the
     * specified model and returns the assistant's reply as plain text.  If
     * an error occurs, throws an exception.
     */
    private function call_chat_api(array $messages, string $model, string $api_key): string {
        $endpoint = 'https://api.openai.com/v1/chat/completions';
        $max_tokens = (int) get_option(Dual_Chatbot_Plugin::OPTION_MAX_RESPONSE_LENGTH, DCB_Config::DEFAULT_RESPONSE_LENGTH);
        if ($max_tokens < DCB_Config::MIN_RESPONSE_LENGTH) $max_tokens = DCB_Config::MIN_RESPONSE_LENGTH;
        if ($max_tokens > DCB_Config::OPENAI_MAX_TOKENS) $max_tokens = DCB_Config::OPENAI_MAX_TOKENS;
        $body = [
            'model' => $model,
            'messages' => $messages,
            'temperature' => 0.7,
            'max_tokens' => $max_tokens,
        ];
        $args = [
            'headers' => [
                'Content-Type'  => 'application/json',
                'Authorization' => 'Bearer ' . $api_key,
            ],
            'body' => wp_json_encode($body),
            'timeout' => 60,
        ];
        dual_chatbot_log('chat API request (' . $model . '): ' . wp_json_encode($body));
        $response = wp_remote_post($endpoint, $args);
        if (is_wp_error($response)) {
            dual_chatbot_log('chat API error: ' . $response->get_error_message());
            throw new Exception($response->get_error_message());
        }
        $status = wp_remote_retrieve_response_code($response);
        $body_raw = wp_remote_retrieve_body($response);
        dual_chatbot_log('chat API response (' . $status . '): ' . $body_raw);
        $json = json_decode($body_raw, true);
        if ($status !== 200 || !isset($json['choices'][0]['message']['content'])) {
            $err = $json['error']['message'] ?? __('Unbekannter API-Fehler', 'dual-chatbot');
            throw new Exception($err);
        }
        return trim($json['choices'][0]['message']['content']);
    }

    /**
     * Converts arbitrary text into an embedding by calling the OpenAI
     * embeddings API.  Returns an array of floats representing the vector.
     */
    private function create_embedding(string $text): array {
        $api_key = get_option(Dual_Chatbot_Plugin::OPTION_OPENAI_API_KEY, '');
        $endpoint = 'https://api.openai.com/v1/embeddings';
        $body = [
            'model' => 'text-embedding-3-small',  // Changed from ada-002 to match stored chunks
            'input' => mb_substr($text, 0, 2048),
        ];
        $args = [
            'headers' => [
                'Content-Type'  => 'application/json',
                'Authorization' => 'Bearer ' . $api_key,
            ],
            'body' => wp_json_encode($body),
            'timeout' => 60,
        ];
        dual_chatbot_log('embedding request: ' . wp_json_encode($body));
        $response = wp_remote_post($endpoint, $args);
        if (is_wp_error($response)) {
            dual_chatbot_log('embedding error: ' . $response->get_error_message());
            throw new Exception($response->get_error_message());
        }
        $status = wp_remote_retrieve_response_code($response);
        $body_raw = wp_remote_retrieve_body($response);
        dual_chatbot_log('embedding response (' . $status . '): ' . $body_raw);
        $json = json_decode($body_raw, true);
        if ($status !== 200 || empty($json['data'][0]['embedding'])) {
            $err = $json['error']['message'] ?? __('Fehler bei der Erstellung des Embeddings.', 'dual-chatbot');
            throw new Exception($err);
        }
        return $json['data'][0]['embedding'];
    }

    /**
     * Retrieves the most similar knowledge chunks based on cosine similarity
     * between the given embedding and stored embeddings.  Returns an array
     * containing associative arrays with keys chunk_text and similarity.
     * 
     * @param array $query_embedding The query embedding vector
     * @param int $limit Maximum number of chunks to return
     * @param string $context 'faq' for public, 'advisor' for members-only
     * @return array Sorted array of chunks with similarity scores
     */
    private function get_similar_chunks(array $query_embedding, int $limit = 3, string $context = 'faq'): array {
        global $wpdb;
        
        // Use correct RAG tables
        $chunks_table = $wpdb->prefix . 'rag_chunks';
        $docs_table = $wpdb->prefix . 'chatbot_knowledge';
        
        // Access Control: Filter by bot type based on context
        // 'faq' = FAQ-Bot (public knowledge)
        // 'advisor' = Advisor-Bot (members knowledge), stored as 'members' in DB
        $bot_type = ($context === 'advisor' || $context === 'members') ? 'members' : 'faq';
        
        error_log('[DEBUG RAG] get_similar_chunks called with context=' . $context . ', mapped to bot_type=' . $bot_type);
        
        // Debug: Check chunks without JOIN first
        $chunk_count_query = $wpdb->prepare(
            "SELECT COUNT(*) FROM {$chunks_table} WHERE bot_type = %s AND embedding IS NOT NULL AND embedding != ''",
            $bot_type
        );
        $chunk_count = $wpdb->get_var($chunk_count_query);
        error_log('[DEBUG RAG] Chunks with bot_type=' . $bot_type . ' and embeddings (no JOIN): ' . $chunk_count);
        
        // Fetch ALL chunks with embeddings and document_id for context expansion
        // Increased LIMIT to ensure we get complete documents
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT c.id, c.document_id, c.chunk_text, c.embedding, k.title
             FROM {$chunks_table} c
             INNER JOIN {$docs_table} k ON c.document_id = k.id
             WHERE c.bot_type = %s AND c.embedding IS NOT NULL AND c.embedding != ''
             ORDER BY c.document_id, c.id
             LIMIT 500",
            $bot_type
        ), ARRAY_A);
        
        error_log('[DEBUG RAG] Query returned ' . count($rows) . ' rows. Last error: ' . $wpdb->last_error);
        if ($wpdb->last_error) {
            error_log('[DEBUG RAG] SQL Query: ' . $wpdb->last_query);
        }
        
        dual_chatbot_log('[RAG] Searching bot=' . $bot_type . ', found ' . count($rows) . ' chunks in DB');
        
        if (empty($rows)) {
            dual_chatbot_log('[RAG] No chunks found with embeddings for bot_type: ' . $bot_type);
            return [];
        }
        
        // Calculate similarities for all chunks
        $all_chunks = [];
        $skipped = 0;
        foreach ($rows as $row) {
            // Decode embedding from JSON
            $embedding = json_decode($row['embedding'], true);
            if (empty($embedding) || !is_array($embedding)) {
                $skipped++;
                if ($skipped <= 2) {
                    error_log('[DEBUG RAG] Skipped chunk #' . $row['id'] . ' - embedding decode failed. Type: ' . gettype($row['embedding']) . ', Length: ' . strlen($row['embedding']) . ', First 100 chars: ' . substr($row['embedding'], 0, 100));
                }
                continue;
            }
            $sim = $this->cosine_similarity($query_embedding, $embedding);
            $all_chunks[] = [
                'id' => (int)$row['id'],
                'document_id' => (int)$row['document_id'],
                'chunk_text' => $row['chunk_text'],
                'similarity' => $sim,
                'doc_title' => $row['title'],
            ];
        }
        
        error_log('[DEBUG RAG] Processed ' . count($rows) . ' rows, skipped ' . $skipped . ', got ' . count($all_chunks) . ' valid chunks');
        
        // Log top 5 similarities
        if (count($all_chunks) > 0) {
            $temp_sorted = $all_chunks;
            usort($temp_sorted, function($a, $b) {
                return $b['similarity'] <=> $a['similarity'];
            });
            $top5 = array_slice($temp_sorted, 0, 5);
            $sims = array_map(function($c) { return round($c['similarity'], 4); }, $top5);
            error_log('[DEBUG RAG] Top 5 similarities: ' . implode(', ', $sims));
        }
        
        // Sort by similarity (highest first)
        usort($all_chunks, function($a, $b) {
            return $b['similarity'] <=> $a['similarity'];
        });
        
        // Apply similarity threshold (configurable via filter)
        $similarity_threshold = apply_filters('dual_chatbot_rag_similarity_threshold', 0.3);
        $relevant_chunks = array_filter($all_chunks, function($chunk) use ($similarity_threshold) {
            return $chunk['similarity'] >= $similarity_threshold;
        });
        $relevant_chunks = array_values($relevant_chunks); // Re-index
        
        error_log('[DEBUG RAG] Similarity threshold: ' . $similarity_threshold . ', Chunks after filter: ' . count($relevant_chunks));
        
        dual_chatbot_log('[RAG] After threshold filter (>=' . $similarity_threshold . '): ' . count($relevant_chunks) . ' chunks');
        
        if (empty($relevant_chunks)) {
            dual_chatbot_log('[RAG] No chunks above similarity threshold');
            return [];
        }
        
        // CONTEXT EXPANSION: Find top matching chunks, then expand to include neighboring chunks from same document
        $expansion_enabled = apply_filters('dual_chatbot_rag_context_expansion', false);  // Temporarily disabled to test
        $initial_top_n = min(5, count($relevant_chunks)); // Take top 5 most relevant chunks
        
        if ($expansion_enabled && $context === 'advisor') {
            dual_chatbot_log('[RAG] Context Expansion enabled - finding neighboring chunks');
            
            $top_chunks = array_slice($relevant_chunks, 0, $initial_top_n);
            $expanded_chunks = [];
            $seen_ids = [];
            
            foreach ($top_chunks as $top_chunk) {
                // Find all chunks from the same document
                $doc_chunks = array_filter($all_chunks, function($c) use ($top_chunk) {
                    return $c['document_id'] === $top_chunk['document_id'];
                });
                $doc_chunks = array_values($doc_chunks);
                
                // Sort by similarity (highest first) to get most relevant chunks
                usort($doc_chunks, function($a, $b) {
                    return $b['similarity'] <=> $a['similarity'];
                });
                
                // Add up to 15 chunks per document to ensure complete coverage
                $max_per_doc = apply_filters('dual_chatbot_rag_max_chunks_per_doc', 15);
                foreach (array_slice($doc_chunks, 0, $max_per_doc) as $chunk) {
                    if (!in_array($chunk['id'], $seen_ids, true)) {
                        $expanded_chunks[] = $chunk;
                        $seen_ids[] = $chunk['id'];
                    }
                }
            }
            
            dual_chatbot_log('[RAG] Context Expansion: ' . count($top_chunks) . ' → ' . count($expanded_chunks) . ' chunks');
            $final_chunks = $expanded_chunks;
        } else {
            // No expansion - just take top N
            $final_chunks = array_slice($relevant_chunks, 0, $limit);
        }
        
        // Limit total chunks to prevent token overflow
        $max_total = apply_filters('dual_chatbot_rag_max_total_chunks', $limit);
        $final_chunks = array_slice($final_chunks, 0, $max_total);
        
        // Log top similarities for debugging
        $sim_scores = array_map(function($r) { return round($r['similarity'], 4); }, array_slice($relevant_chunks, 0, 10));
        dual_chatbot_log('[RAG] Top-10 similarities: ' . implode(', ', $sim_scores));
        dual_chatbot_log('[RAG] Returning ' . count($final_chunks) . ' chunks (limit=' . $max_total . ')');
        
        // Calculate total context size
        $total_chars = array_sum(array_map(function($c) { return strlen($c['chunk_text']); }, $final_chunks));
        dual_chatbot_log('[RAG] Total context size: ' . number_format($total_chars) . ' chars, ~' . number_format($total_chars / 4) . ' tokens');
        
        return $final_chunks;
    }

    /**
     * Deserialize vector from binary format.
     *
     * @param string $binary Binary string from database BLOB.
     * @return array Vector as array of floats.
     */
    private function deserialize_vector(string $binary): array {
        if (empty($binary)) {
            return array();
        }
        $result = unpack('f*', $binary);
        return $result ? array_values($result) : array();
    }

    /**
     * Compute cosine similarity between two vectors.  Handles vectors of
     * differing lengths by aligning overlapping indices.
     */
    private function cosine_similarity(array $vec1, array $vec2): float {
        $dot = 0.0;
        $norm1 = 0.0;
        $norm2 = 0.0;
        $len = min(count($vec1), count($vec2));
        for ($i = 0; $i < $len; $i++) {
            $dot += $vec1[$i] * $vec2[$i];
            $norm1 += $vec1[$i] * $vec1[$i];
            $norm2 += $vec2[$i] * $vec2[$i];
        }
        if ($norm1 === 0 || $norm2 === 0) {
            return 0.0;
        }
        return $dot / (sqrt($norm1) * sqrt($norm2));
    }

    /**
     * Permission callback for settings endpoints: requires manage_options capability and valid nonce.
     */
    public function permission_manage_settings(WP_REST_Request $request) {
        $check = dcb_require_nonce($request, 'manage_options');
        if (is_wp_error($check)) {
            return $check;
        }
        return true;
    }

    /**
     * GET /dual-chatbot/v1/pages
     * Returns all WordPress pages for use in page selector dropdowns.
     * Includes page ID, title, slug, permalink, status, and last modified date.
     */
    public function handle_get_pages(WP_REST_Request $request) {
        // Query all pages (any status)
        $args = [
            'post_type'      => 'page',
            'post_status'    => ['publish', 'draft', 'pending', 'private'],
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ];

        $query = new WP_Query($args);
        $pages = [];

        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $page_id = get_the_ID();
                
                $pages[] = [
                    'id'        => $page_id,
                    'title'     => get_the_title(),
                    'slug'      => get_post_field('post_name', $page_id),
                    'permalink' => get_permalink($page_id),
                    'status'    => get_post_status($page_id),
                    'modified'  => get_the_modified_date('Y-m-d H:i:s', $page_id),
                ];
            }
            wp_reset_postdata();
        }

        return new WP_REST_Response($pages, 200);
    }

    /**
     * GET /chatbot/v1/system-diagnostics
     * Returns system diagnostics for admin dashboard (PHP version, WordPress version, etc.)
     */
    public function get_system_diagnostics(WP_REST_Request $request) {
        global $wpdb;
        
        $diagnostics = [
            'php_version'       => phpversion(),
            'wordpress_version' => get_bloginfo('version'),
            'plugin_version'    => defined('DCB_VERSION') ? DCB_VERSION : '1.0.0',
            'mysql_version'     => $wpdb->db_version(),
            'server_software'   => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
            'max_execution_time' => ini_get('max_execution_time'),
            'memory_limit'      => ini_get('memory_limit'),
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'timezone'          => wp_timezone_string(),
            'multisite'         => is_multisite(),
            'debug_mode'        => defined('WP_DEBUG') && WP_DEBUG,
            'timestamp'         => current_time('mysql'),
        ];
        
        return new WP_REST_Response($diagnostics, 200);
    }

    /**
     * GET /dual-chatbot/v1/settings
     * Returns all plugin settings with API keys masked as *_set flags.
     */
    public function handle_get_settings(WP_REST_Request $request) {
        $settings = [];

        // Branding / Design
        $settings['primaryColor'] = get_option(Dual_Chatbot_Plugin::OPTION_PRIMARY_COLOR, '');
        $settings['iconColor'] = get_option(Dual_Chatbot_Plugin::OPTION_ICON_COLOR, '');
        $settings['headerTextColor'] = get_option(Dual_Chatbot_Plugin::OPTION_HEADER_TEXT_COLOR, '');
        $settings['bubblePosition'] = get_option(Dual_Chatbot_Plugin::OPTION_BUBBLE_POSITION, '');
        $settings['popupWidth'] = (int) get_option(Dual_Chatbot_Plugin::OPTION_POPUP_WIDTH, 0);
        $settings['popupHeight'] = (int) get_option(Dual_Chatbot_Plugin::OPTION_POPUP_HEIGHT, 0);
        $settings['popupBorderRadius'] = get_option(Dual_Chatbot_Plugin::OPTION_POPUP_BORDER_RADIUS, '');
        $settings['popupBorderColor'] = get_option(Dual_Chatbot_Plugin::OPTION_POPUP_BORDER_COLOR, '');
        $settings['popupHeaderBgColor'] = get_option(Dual_Chatbot_Plugin::OPTION_POPUP_HEADER_BG_COLOR, '');
        $settings['popupHeaderTextColor'] = get_option(Dual_Chatbot_Plugin::OPTION_POPUP_HEADER_TEXT_COLOR, '');
        $settings['popupBodyBgColor'] = get_option(Dual_Chatbot_Plugin::OPTION_POPUP_BODY_BG_COLOR, '');
        $settings['bubbleIconUrl'] = get_option(Dual_Chatbot_Plugin::OPTION_BUBBLE_ICON_URL, '');
        $settings['minimizedLabel'] = get_option(Dual_Chatbot_Plugin::OPTION_MINIMIZED_LABEL, '');
        $settings['faqHeaderTitle'] = get_option(Dual_Chatbot_Plugin::OPTION_FAQ_HEADER_TITLE, '');
        $settings['advisorHeaderTitle'] = get_option(Dual_Chatbot_Plugin::OPTION_ADVISOR_HEADER_TITLE, '');
        $settings['greetingFaq'] = get_option(Dual_Chatbot_Plugin::OPTION_GREETING_FAQ, '');
        $settings['greetingMembers'] = get_option(Dual_Chatbot_Plugin::OPTION_GREETING_MEMBERS, '');
        $settings['popupGreeting'] = get_option(Dual_Chatbot_Plugin::OPTION_POPUP_GREETING, '');
        $settings['theme'] = get_option(Dual_Chatbot_Plugin::OPTION_THEME, 'light');
        $settings['colorTheme'] = get_option(Dual_Chatbot_Plugin::OPTION_COLOR_THEME, 'default');

        // Integrations (API keys masked)
        $settings['openaiKey_set'] = !empty(get_option(Dual_Chatbot_Plugin::OPTION_OPENAI_API_KEY, ''));
        $settings['whisperKey_set'] = !empty(get_option(Dual_Chatbot_Plugin::OPTION_WHISPER_API_KEY, ''));

        // Accounts
        $settings['profileUrlOverride'] = get_option(Dual_Chatbot_Plugin::OPTION_PROFILE_URL_OVERRIDE, '');
        $settings['profileUrl'] = get_option(Dual_Chatbot_Plugin::OPTION_PROFILE_URL, '');
        $settings['accountPageId'] = (int) get_option(Dual_Chatbot_Plugin::OPTION_ACCOUNT_PAGE_ID, 0);

        // Privacy
        $settings['analyticsOptout'] = get_option(Dual_Chatbot_Plugin::OPTION_ANALYTICS_OPTOUT, '0');
        $settings['privacyUrl'] = get_option(Dual_Chatbot_Plugin::OPTION_PRIVACY_URL, '');
        // @deprecated Since 1.6.0 - Use disclaimerNotice instead
        $settings['privacyNotice'] = get_option(Dual_Chatbot_Plugin::OPTION_PRIVACY_NOTICE, '');
        
        // Disclaimer Settings (new in 1.6.0)
        $settings['showDisclaimer'] = get_option(Dual_Chatbot_Plugin::OPTION_SHOW_DISCLAIMER, '1');
        $settings['disclaimerNotice'] = get_option(Dual_Chatbot_Plugin::OPTION_DISCLAIMER_NOTICE, '');

        // Legal Links (hybrid system: WordPress Page ID or External URL)
        $settings['privacySourceType'] = get_option(Dual_Chatbot_Plugin::OPTION_PRIVACY_SOURCE_TYPE, 'wordpress');
        $settings['privacyPageId'] = (int) get_option(Dual_Chatbot_Plugin::OPTION_PRIVACY_PAGE_ID, 0);
        $settings['privacyUrlExternal'] = get_option(Dual_Chatbot_Plugin::OPTION_PRIVACY_URL, '');
        
        $settings['imprintSourceType'] = get_option(Dual_Chatbot_Plugin::OPTION_IMPRINT_SOURCE_TYPE, 'wordpress');
        $settings['imprintPageId'] = (int) get_option(Dual_Chatbot_Plugin::OPTION_IMPRINT_PAGE_ID, 0);
        $settings['imprintUrl'] = get_option(Dual_Chatbot_Plugin::OPTION_IMPRINT_URL, '');
        
        $settings['termsSourceType'] = get_option(Dual_Chatbot_Plugin::OPTION_TERMS_SOURCE_TYPE, 'wordpress');
        $settings['termsPageId'] = (int) get_option(Dual_Chatbot_Plugin::OPTION_TERMS_PAGE_ID, 0);
        $settings['termsUrl'] = get_option(Dual_Chatbot_Plugin::OPTION_TERMS_URL, '');

        // Knowledge Defaults
        $settings['faqModel'] = get_option(Dual_Chatbot_Plugin::OPTION_FAQ_MODEL, '');
        $settings['advisorModel'] = get_option(Dual_Chatbot_Plugin::OPTION_ADVISOR_MODEL, '');

        // Analytics Settings
        $settings['analyticsSalt_set'] = !empty(get_option(Dual_Chatbot_Plugin::OPTION_ANALYTICS_SALT, ''));

        // General
        $settings['enabled'] = get_option(Dual_Chatbot_Plugin::OPTION_ENABLED, '0');
        $settings['faqEnabled'] = get_option(Dual_Chatbot_Plugin::OPTION_FAQ_ENABLED, '0');
        $settings['advisorEnabled'] = get_option(Dual_Chatbot_Plugin::OPTION_ADVISOR_ENABLED, '0');
        $settings['maxResponseLength'] = (int) get_option(Dual_Chatbot_Plugin::OPTION_MAX_RESPONSE_LENGTH, DCB_Config::MAX_USER_INPUT_LENGTH);
        $settings['simulateMembership'] = get_option(Dual_Chatbot_Plugin::OPTION_SIMULATE_MEMBERSHIP, '0');
        // removed: prechatEnabled, prechatRequireName, prechatRequireEmail

        return new WP_REST_Response($settings, 200);
    }

    /**
     * POST /dual-chatbot/v1/settings
     * Partial update of settings. Only submitted fields are validated and updated.
     */
    public function handle_update_settings(WP_REST_Request $request) {
        $params = $request->get_json_params();
        if (!is_array($params)) {
            return new WP_Error('invalid_json', __('Invalid JSON payload.', 'dual-chatbot'), ['status' => 400]);
        }

        $updated = [];
        $errors = [];

        // Define field mappings with their sanitizers
        $field_map = [
            // Branding / Design
            'primaryColor' => [Dual_Chatbot_Plugin::OPTION_PRIMARY_COLOR, [Dual_Chatbot_Plugin::class, 'sanitize_hex_or_empty']],
            'iconColor' => [Dual_Chatbot_Plugin::OPTION_ICON_COLOR, [Dual_Chatbot_Plugin::class, 'sanitize_hex_or_empty']],
            'headerTextColor' => [Dual_Chatbot_Plugin::OPTION_HEADER_TEXT_COLOR, [Dual_Chatbot_Plugin::class, 'sanitize_hex_or_empty']],
            'bubblePosition' => [Dual_Chatbot_Plugin::OPTION_BUBBLE_POSITION, 'sanitize_text_field'],
            'popupWidth' => [Dual_Chatbot_Plugin::OPTION_POPUP_WIDTH, 'absint'],
            'popupHeight' => [Dual_Chatbot_Plugin::OPTION_POPUP_HEIGHT, 'absint'],
            'popupBorderRadius' => [Dual_Chatbot_Plugin::OPTION_POPUP_BORDER_RADIUS, 'sanitize_text_field'],
            'popupBorderColor' => [Dual_Chatbot_Plugin::OPTION_POPUP_BORDER_COLOR, [Dual_Chatbot_Plugin::class, 'sanitize_hex_or_empty']],
            'popupHeaderBgColor' => [Dual_Chatbot_Plugin::OPTION_POPUP_HEADER_BG_COLOR, [Dual_Chatbot_Plugin::class, 'sanitize_hex_or_empty']],
            'popupHeaderTextColor' => [Dual_Chatbot_Plugin::OPTION_POPUP_HEADER_TEXT_COLOR, [Dual_Chatbot_Plugin::class, 'sanitize_hex_or_empty']],
            'popupBodyBgColor' => [Dual_Chatbot_Plugin::OPTION_POPUP_BODY_BG_COLOR, [Dual_Chatbot_Plugin::class, 'sanitize_hex_or_empty']],
            'bubbleIconUrl' => [Dual_Chatbot_Plugin::OPTION_BUBBLE_ICON_URL, 'esc_url_raw'],
            'minimizedLabel' => [Dual_Chatbot_Plugin::OPTION_MINIMIZED_LABEL, 'sanitize_text_field'],
            'faqHeaderTitle' => [Dual_Chatbot_Plugin::OPTION_FAQ_HEADER_TITLE, 'sanitize_text_field'],
            'advisorHeaderTitle' => [Dual_Chatbot_Plugin::OPTION_ADVISOR_HEADER_TITLE, 'sanitize_text_field'],
            'greetingFaq' => [Dual_Chatbot_Plugin::OPTION_GREETING_FAQ, 'wp_kses_post'],
            'greetingMembers' => [Dual_Chatbot_Plugin::OPTION_GREETING_MEMBERS, 'wp_kses_post'],
            'popupGreeting' => [Dual_Chatbot_Plugin::OPTION_POPUP_GREETING, 'wp_kses_post'],
            'theme' => [Dual_Chatbot_Plugin::OPTION_THEME, function($v) {
                $v = is_string($v) ? trim($v) : 'light';
                return in_array($v, ['light','dark'], true) ? $v : 'light';
            }],
            'colorTheme' => [Dual_Chatbot_Plugin::OPTION_COLOR_THEME, function($v) {
                $valid_themes = array_keys(dcb_get_color_themes());
                $v = is_string($v) ? sanitize_key($v) : 'default';
                return in_array($v, $valid_themes, true) ? $v : 'default';
            }],
            // Integrations
            'openaiKey' => [Dual_Chatbot_Plugin::OPTION_OPENAI_API_KEY, function($v) {
                return Dual_Chatbot_Plugin::sanitize_secret($v, Dual_Chatbot_Plugin::OPTION_OPENAI_API_KEY);
            }],
            'whisperKey' => [Dual_Chatbot_Plugin::OPTION_WHISPER_API_KEY, function($v) {
                return Dual_Chatbot_Plugin::sanitize_secret($v, Dual_Chatbot_Plugin::OPTION_WHISPER_API_KEY);
            }],
            // Accounts
            'profileUrlOverride' => [Dual_Chatbot_Plugin::OPTION_PROFILE_URL_OVERRIDE, 'esc_url_raw'],
            'profileUrl' => [Dual_Chatbot_Plugin::OPTION_PROFILE_URL, 'esc_url_raw'],
            'accountPageId' => [Dual_Chatbot_Plugin::OPTION_ACCOUNT_PAGE_ID, 'absint'],
            // Privacy
            'analyticsOptout' => [Dual_Chatbot_Plugin::OPTION_ANALYTICS_OPTOUT, [Dual_Chatbot_Plugin::class, 'sanitize_bool_str']],
            // @deprecated Since 1.6.0 - kept for backwards compatibility
            'privacyNotice' => [Dual_Chatbot_Plugin::OPTION_PRIVACY_NOTICE, 'wp_kses_post'],
            
            // Disclaimer Settings (new in 1.6.0)
            'showDisclaimer' => [Dual_Chatbot_Plugin::OPTION_SHOW_DISCLAIMER, [Dual_Chatbot_Plugin::class, 'sanitize_bool_str']],
            'disclaimerNotice' => [Dual_Chatbot_Plugin::OPTION_DISCLAIMER_NOTICE, 'wp_kses_post'],
            
            // Legal Links (hybrid system: WordPress Page ID or External URL)
            'privacySourceType' => [Dual_Chatbot_Plugin::OPTION_PRIVACY_SOURCE_TYPE, function($v) {
                return Dual_Chatbot_Plugin::sanitize_enum($v, ['wordpress', 'external'], 'wordpress');
            }],
            'privacyPageId' => [Dual_Chatbot_Plugin::OPTION_PRIVACY_PAGE_ID, 'absint'],
            'privacyUrlExternal' => [Dual_Chatbot_Plugin::OPTION_PRIVACY_URL, function($v) {
                if (empty($v)) {
                    return '';
                }
                $v = esc_url_raw($v);
                if (!filter_var($v, FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $v)) {
                    throw new Exception(__('Privacy URL must be a valid http:// or https:// URL.', 'dual-chatbot'));
                }
                return $v;
            }],
            
            'imprintSourceType' => [Dual_Chatbot_Plugin::OPTION_IMPRINT_SOURCE_TYPE, function($v) {
                return Dual_Chatbot_Plugin::sanitize_enum($v, ['wordpress', 'external'], 'wordpress');
            }],
            'imprintPageId' => [Dual_Chatbot_Plugin::OPTION_IMPRINT_PAGE_ID, 'absint'],
            'imprintUrl' => [Dual_Chatbot_Plugin::OPTION_IMPRINT_URL, function($v) {
                if (empty($v)) {
                    return '';
                }
                $v = esc_url_raw($v);
                if (!filter_var($v, FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $v)) {
                    throw new Exception(__('Imprint URL must be a valid http:// or https:// URL.', 'dual-chatbot'));
                }
                return $v;
            }],
            
            'termsSourceType' => [Dual_Chatbot_Plugin::OPTION_TERMS_SOURCE_TYPE, function($v) {
                return Dual_Chatbot_Plugin::sanitize_enum($v, ['wordpress', 'external'], 'wordpress');
            }],
            'termsPageId' => [Dual_Chatbot_Plugin::OPTION_TERMS_PAGE_ID, 'absint'],
            'termsUrl' => [Dual_Chatbot_Plugin::OPTION_TERMS_URL, function($v) {
                if (empty($v)) {
                    return '';
                }
                $v = esc_url_raw($v);
                if (!filter_var($v, FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $v)) {
                    throw new Exception(__('Terms URL must be a valid http:// or https:// URL.', 'dual-chatbot'));
                }
                return $v;
            }],
            
            // Knowledge Defaults
            'faqModel' => [Dual_Chatbot_Plugin::OPTION_FAQ_MODEL, function($v) {
                return Dual_Chatbot_Plugin::sanitize_enum($v, ['gpt-3.5-turbo','gpt-4','gpt-4o'], 'gpt-3.5-turbo');
            }],
            'advisorModel' => [Dual_Chatbot_Plugin::OPTION_ADVISOR_MODEL, function($v) {
                return Dual_Chatbot_Plugin::sanitize_enum($v, ['gpt-3.5-turbo','gpt-4','gpt-4o'], 'gpt-4o');
            }],
            // Analytics Salt (secret)
            'analyticsSalt' => [Dual_Chatbot_Plugin::OPTION_ANALYTICS_SALT, function($v) {
                return Dual_Chatbot_Plugin::sanitize_secret($v, Dual_Chatbot_Plugin::OPTION_ANALYTICS_SALT);
            }],
            // General
            'enabled' => [Dual_Chatbot_Plugin::OPTION_ENABLED, [Dual_Chatbot_Plugin::class, 'sanitize_bool_str']],
            'faqEnabled' => [Dual_Chatbot_Plugin::OPTION_FAQ_ENABLED, [Dual_Chatbot_Plugin::class, 'sanitize_bool_str']],
            'advisorEnabled' => [Dual_Chatbot_Plugin::OPTION_ADVISOR_ENABLED, [Dual_Chatbot_Plugin::class, 'sanitize_bool_str']],
            'maxResponseLength' => [Dual_Chatbot_Plugin::OPTION_MAX_RESPONSE_LENGTH, function($v) {
                $v = absint($v);
                if ($v < 50) { $v = 50; }
                if ($v > 8000) { $v = 8000; }
                return $v;
            }],
            'simulateMembership' => [Dual_Chatbot_Plugin::OPTION_SIMULATE_MEMBERSHIP, [Dual_Chatbot_Plugin::class, 'sanitize_bool_str']],
            // removed: prechatEnabled, prechatRequireName, prechatRequireEmail
        ];

        // Process each submitted field
        foreach ($params as $field => $value) {
            if (!isset($field_map[$field])) {
                // Unknown field - skip silently or log
                continue;
            }

            list($option_name, $sanitizer) = $field_map[$field];

            // Sanitize the value
            $sanitized_value = is_callable($sanitizer) ? call_user_func($sanitizer, $value) : $value;

            // Update the option
            $result = update_option($option_name, $sanitized_value);
            $updated[$field] = true;
        }

        // Spezial-Validierung: Wenn Disclaimer aktiviert wird, Privacy URL prüfen
        // (nach der Feldverarbeitung, damit neu gespeicherte Werte berücksichtigt werden)
        if (isset($params['showDisclaimer']) && $params['showDisclaimer'] === '1') {
            // Use get_privacy_url() to check BOTH WordPress Page and External URL
            $current_privacy_url = Dual_Chatbot_Plugin::get_privacy_url();
            
            if (empty($current_privacy_url)) {
                // Provide detailed error message based on configuration
                $source_type = get_option(Dual_Chatbot_Plugin::OPTION_PRIVACY_SOURCE_TYPE, 'external');
                $page_id = (int) get_option(Dual_Chatbot_Plugin::OPTION_PRIVACY_PAGE_ID, 0);
                
                $error_message = __('Um den Datenschutz-Hinweis zu aktivieren, muss zuerst eine Datenschutzerklärung-URL im Tab "Rechtliche Pflichtangaben" konfiguriert werden.', 'dual-chatbot');
                
                if ($source_type === 'wordpress' && $page_id > 0) {
                    $post_status = get_post_status($page_id);
                    if ($post_status && $post_status !== 'publish') {
                        $error_message .= ' ' . sprintf(
                            __('Die ausgewählte Seite hat den Status "%s". Bitte veröffentlichen Sie die Seite oder wählen Sie eine andere.', 'dual-chatbot'),
                            $post_status
                        );
                    }
                }
                
                return new WP_Error(
                    'privacy_url_required',
                    $error_message,
                    ['status' => 400, 'field' => 'showDisclaimer']
                );
            }
        }

        // Return fresh GET payload
        return $this->handle_get_settings($request);
    }

    /**
     * GET /dual-chatbot/v1/analytics
     * Returns analytics data for the specified time period.
     * 
     * @param WP_REST_Request $request Request object with optional 'days' parameter (7, 30, or 90).
     * @return WP_REST_Response Analytics data with conversation metrics.
     */
    public function handle_get_analytics(WP_REST_Request $request) {
        global $wpdb;
        
        $days = (int) $request->get_param('days');
        // Fallback to 7 if invalid (instead of returning 400 error)
        if (!in_array($days, [7, 30, 90], true)) {
            $days = 7;
        }
        $table = $wpdb->prefix . 'dual_chatbot_analytics';
        
        // Check if table exists
        $table_exists = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(1) FROM information_schema.TABLES WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s",
            $wpdb->dbname ? $wpdb->dbname : DB_NAME,
            $table
        ));
        
        if (!$table_exists) {
            return new WP_REST_Response([
                'totalConversations' => 0,
                'totalMessages' => 0,
                'avgResponseTime' => 0,
                'activeUsers' => 0,
                'since' => gmdate('Y-m-d', strtotime("-{$days} days"))
            ], 200);
        }
        
        $since = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));
        
        // Total conversations (unique session_id)
        $total_conversations = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT session_id) FROM {$table} WHERE ts >= %s AND type IN ('session_start', 'message_user')",
            $since
        ));
        
        // Total messages (user + bot messages)
        $total_messages = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE ts >= %s AND type IN ('message_user', 'message_bot')",
            $since
        ));
        
        // Average response time in seconds (from latency_ms)
        $avg_latency_ms = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(latency_ms) FROM {$table} WHERE ts >= %s AND type = 'message_bot' AND latency_ms IS NOT NULL AND latency_ms > 0",
            $since
        ));
        $avg_response_time = $avg_latency_ms ? round((float)$avg_latency_ms / 1000, 2) : 0;
        
        // Active users (distinct client_id or session_id)
        $active_users = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT COALESCE(client_id, session_id)) FROM {$table} WHERE ts >= %s AND type IN ('session_start', 'message_user')",
            $since
        ));
        
        return new WP_REST_Response([
            'totalConversations' => $total_conversations,
            'totalMessages' => $total_messages,
            'avgResponseTime' => $avg_response_time,
            'activeUsers' => $active_users,
            'since' => gmdate('Y-m-d', strtotime("-{$days} days"))
        ], 200);
    }

    /**
     * POST /dual-chatbot/v1/clear-cache
     * Clears plugin transients and caches.
     * 
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response Success message.
     */
    public function handle_clear_cache(WP_REST_Request $request) {
        global $wpdb;
        
        // Clear rate limit transients
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_dcb_rl_%'");
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_dcb_rl_%'");
        
        // Clear any plugin-specific caches
        wp_cache_flush();
        
        // Allow other plugins to hook in
        do_action('dual_chatbot_clear_cache');
        
        return new WP_REST_Response([
            'success' => true,
            'message' => __('Cache cleared successfully.', 'dual-chatbot')
        ], 200);
    }

    /**
     * Verify membership via myaplefy API.  Uses stored API key and endpoint.
     * Returns true if the API confirms membership, false otherwise.
     */
    private function verify_membership_via_myaplefy(string $session_id): bool {
        // Return true immediately if simulation is enabled. Do not auto-approve administrators
        // when simulation is disabled; membership should be verified via myablefy for all users.
        if (get_option(Dual_Chatbot_Plugin::OPTION_SIMULATE_MEMBERSHIP, '0') === '1') {
            return true;
        }
        $api_key = get_option(Dual_Chatbot_Plugin::OPTION_MYAPLEFY_API_KEY, '');
        $endpoint = get_option(Dual_Chatbot_Plugin::OPTION_MYAPLEFY_ENDPOINT, '');
        if (empty($api_key) || empty($endpoint)) {
            return false;
        }
        $body = [
            'session_id' => $session_id,
        ];
        $args = [
            'headers' => [
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $api_key,
            ],
            'body' => wp_json_encode($body),
            'timeout' => 20,
        ];
        dual_chatbot_log('myablefy request: ' . wp_json_encode($body));
        $response = wp_remote_post($endpoint, $args);
        if (is_wp_error($response)) {
            dual_chatbot_log('myablefy error: ' . $response->get_error_message());
            return false;
        }
        $status = wp_remote_retrieve_response_code($response);
        $data = wp_remote_retrieve_body($response);
        dual_chatbot_log('myablefy response (' . $status . '): ' . $data);
        if ($status !== 200) {
            return false;
        }
        $json = json_decode($data, true);
        return $json['member'] ?? false;
    }

    /**
     * GET /dual-chatbot/v1/knowledge
     * List knowledge base entries with pagination, search, and filtering.
     */
    public function handle_list_knowledge(WP_REST_Request $request) {
        $page = max(1, (int) $request->get_param('page'));
        $per_page = max(1, min(100, (int) $request->get_param('per_page')));
        $search = sanitize_text_field((string) $request->get_param('search'));
        $scope_filter = sanitize_text_field((string) $request->get_param('scope'));
        $orderby = sanitize_text_field((string) $request->get_param('orderby')) ?: 'date';
        $order = sanitize_text_field((string) $request->get_param('order')) ?: 'desc';
        $include_counts = (bool) $request->get_param('include_counts');

        // Validate orderby and order
        $allowed_orderby = ['title', 'date', 'scope'];
        if (!in_array($orderby, $allowed_orderby, true)) {
            $orderby = 'date';
        }
        $order = strtoupper($order) === 'ASC' ? 'ASC' : 'DESC';

        $args = [
            'post_type' => 'dcb_kb_entry',
            'post_status' => 'publish',
            'posts_per_page' => $per_page,
            'paged' => $page,
            'orderby' => ($orderby === 'scope') ? 'meta_value' : $orderby,
            'order' => $order,
        ];

        if ($orderby === 'scope') {
            $args['meta_key'] = 'dcb_scope';
        }

        if (!empty($search)) {
            $args['s'] = $search;
        }

        if (!empty($scope_filter) && in_array($scope_filter, ['PUBLIC', 'PRIVATE', 'MEMBERS'], true)) {
            $args['meta_query'] = [
                [
                    'key' => 'dcb_scope',
                    'value' => $scope_filter,
                    'compare' => '='
                ]
            ];
        }

        $query = new WP_Query($args);
        $items = [];

        foreach ($query->posts as $post) {
            $scope = get_post_meta($post->ID, 'dcb_scope', true) ?: 'PUBLIC';
            $items[] = [
                'id' => $post->ID,
                'title' => $post->post_title,
                'excerpt' => $post->post_excerpt,
                'scope' => $scope,
                'created' => mysql2date('c', $post->post_date_gmt, false),
            ];
        }

        $response = [
            'items' => $items,
            'total' => (int) $query->found_posts,
            'page' => $page,
            'per_page' => $per_page,
        ];

        // Add scope counts if requested
        if ($include_counts) {
            $counts = [];
            foreach (['PUBLIC', 'PRIVATE', 'MEMBERS'] as $scope) {
                $count_args = [
                    'post_type' => 'dcb_kb_entry',
                    'post_status' => 'publish',
                    'posts_per_page' => 1,
                    'fields' => 'ids',
                    'meta_query' => [
                        [
                            'key' => 'dcb_scope',
                            'value' => $scope,
                            'compare' => '='
                        ]
                    ],
                ];
                
                // Apply search filter to counts if present
                if (!empty($search)) {
                    $count_args['s'] = $search;
                }
                
                $count_query = new WP_Query($count_args);
                $counts[$scope] = (int) $count_query->found_posts;
            }
            $response['counts'] = $counts;
        }

        return new WP_REST_Response($response, 200);
    }

    /**
     * POST /dual-chatbot/v1/knowledge
     * Create a new knowledge base entry.
     */
    public function handle_create_knowledge(WP_REST_Request $request) {
        $title = sanitize_text_field((string) $request->get_param('title'));
        $content = wp_kses_post((string) $request->get_param('content'));
        $excerpt = sanitize_text_field((string) $request->get_param('excerpt'));
        $scope = sanitize_text_field((string) $request->get_param('scope'));

        // Validate required fields
        if (empty($title)) {
            return new WP_Error('missing_title', __('Title is required', 'dual-chatbot'), ['status' => 400]);
        }

        // Validate scope
        if (!in_array($scope, ['PUBLIC', 'PRIVATE', 'MEMBERS'], true)) {
            $scope = 'PUBLIC';
        }

        $post_id = wp_insert_post([
            'post_type' => 'dcb_kb_entry',
            'post_title' => $title,
            'post_content' => $content,
            'post_excerpt' => $excerpt,
            'post_status' => 'publish',
        ]);

        if (is_wp_error($post_id)) {
            return new WP_Error('create_failed', $post_id->get_error_message(), ['status' => 500]);
        }

        update_post_meta($post_id, 'dcb_scope', $scope);

        $post = get_post($post_id);
        return new WP_REST_Response([
            'id' => $post->ID,
            'title' => $post->post_title,
            'content' => $post->post_content,
            'excerpt' => $post->post_excerpt,
            'scope' => $scope,
            'created' => mysql2date('c', $post->post_date_gmt, false),
        ], 201);
    }

    /**
     * GET /dual-chatbot/v1/knowledge/{id}
     * Get a single knowledge base entry.
     */
    public function handle_get_knowledge(WP_REST_Request $request) {
        $id = (int) $request->get_param('id');
        $post = get_post($id);

        if (!$post || $post->post_type !== 'dcb_kb_entry') {
            return new WP_Error('not_found', __('Entry not found', 'dual-chatbot'), ['status' => 404]);
        }

        $scope = get_post_meta($post->ID, 'dcb_scope', true) ?: 'PUBLIC';

        return new WP_REST_Response([
            'id' => $post->ID,
            'title' => $post->post_title,
            'content' => $post->post_content,
            'excerpt' => $post->post_excerpt,
            'scope' => $scope,
            'created' => mysql2date('c', $post->post_date_gmt, false),
        ], 200);
    }

    /**
     * POST /dual-chatbot/v1/knowledge/{id}
     * Update a knowledge base entry.
     */
    public function handle_update_knowledge(WP_REST_Request $request) {
        $id = (int) $request->get_param('id');
        $post = get_post($id);

        if (!$post || $post->post_type !== 'dcb_kb_entry') {
            return new WP_Error('not_found', __('Entry not found', 'dual-chatbot'), ['status' => 404]);
        }

        $update_data = ['ID' => $id];

        if ($request->has_param('title')) {
            $update_data['post_title'] = sanitize_text_field((string) $request->get_param('title'));
        }

        if ($request->has_param('content')) {
            $update_data['post_content'] = wp_kses_post((string) $request->get_param('content'));
        }

        if ($request->has_param('excerpt')) {
            $update_data['post_excerpt'] = sanitize_text_field((string) $request->get_param('excerpt'));
        }

        $result = wp_update_post($update_data, true);

        if (is_wp_error($result)) {
            return new WP_Error('update_failed', $result->get_error_message(), ['status' => 500]);
        }

        if ($request->has_param('scope')) {
            $scope = sanitize_text_field((string) $request->get_param('scope'));
            if (in_array($scope, ['PUBLIC', 'PRIVATE', 'MEMBERS'], true)) {
                update_post_meta($id, 'dcb_scope', $scope);
            }
        }

        // Return updated entry
        return $this->handle_get_knowledge($request);
    }

    /**
     * DELETE /dual-chatbot/v1/knowledge/{id}
     * Delete a knowledge base entry.
     */
    public function handle_delete_knowledge(WP_REST_Request $request) {
        $id = (int) $request->get_param('id');
        $post = get_post($id);

        if (!$post || $post->post_type !== 'dcb_kb_entry') {
            return new WP_Error('not_found', __('Entry not found', 'dual-chatbot'), ['status' => 404]);
        }

        $result = wp_delete_post($id, true);

        if (!$result) {
            return new WP_Error('delete_failed', __('Failed to delete entry', 'dual-chatbot'), ['status' => 500]);
        }

        return new WP_REST_Response([
            'success' => true,
            'message' => __('Entry deleted successfully', 'dual-chatbot'),
        ], 200);
    }
    
    /**
     * GET /dual-chatbot/v1/users/search
     * Search for users by name, email, or ID (autocomplete)
     */
    public function handle_users_search(WP_REST_Request $request) {
        $query = sanitize_text_field((string) $request->get_param('q'));
        
        if (strlen($query) < 2) {
            return new WP_REST_Response(['users' => []], 200);
        }
        
        // Search users by login, email, display_name or ID
        $user_query = new \WP_User_Query([
            'search' => '*' . $query . '*',
            'search_columns' => ['user_login', 'user_email', 'display_name'],
            'number' => 10,
            'orderby' => 'display_name',
            'order' => 'ASC',
        ]);
        
        $users = [];
        foreach ($user_query->get_results() as $user) {
            $users[] = [
                'id' => $user->ID,
                'name' => $user->display_name ?: $user->user_login,
                'email' => $user->user_email,
                'login' => $user->user_login,
            ];
        }
        
        return new WP_REST_Response(['users' => $users], 200);
    }
    
    /**
     * GET /dual-chatbot/v1/users/{id}/stats
     * Get chat statistics for a specific user
     */
    public function handle_user_stats(WP_REST_Request $request) {
        $user_id = (int) $request->get_param('id');
        
        $user = get_user_by('id', $user_id);
        if (!$user) {
            return new WP_Error('user_not_found', __('User not found', 'dual-chatbot'), ['status' => 404]);
        }
        
        global $wpdb;
        $history_table = $wpdb->prefix . 'chatbot_history';
        $sessions_table = $wpdb->prefix . 'chatbot_sessions';
        
        // Count sessions
        $session_count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT session_id) FROM {$history_table} WHERE user_id = %d",
            $user_id
        ));
        
        // Count messages
        $message_count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$history_table} WHERE user_id = %d",
            $user_id
        ));
        
        // First and last message dates
        $date_range = $wpdb->get_row($wpdb->prepare(
            "SELECT MIN(timestamp) as first_msg, MAX(timestamp) as last_msg 
             FROM {$history_table} WHERE user_id = %d",
            $user_id
        ), ARRAY_A);
        
        return new WP_REST_Response([
            'user' => [
                'id' => $user->ID,
                'name' => $user->display_name ?: $user->user_login,
                'email' => $user->user_email,
            ],
            'stats' => [
                'total_sessions' => $session_count,
                'total_messages' => $message_count,
                'first_message' => $date_range['first_msg'],
                'last_message' => $date_range['last_msg'],
            ],
        ], 200);
    }
    
    /**
     * POST /dual-chatbot/v1/export/start
     * Start async chat export for a user
     */
    public function handle_export_start(WP_REST_Request $request) {
        // Ensure export worker is loaded
        if (!class_exists('DCB_Export_Worker')) {
            require_once plugin_dir_path(__FILE__) . 'export-worker.php';
        }
        
        $user_id = (int) $request->get_param('user_id');
        $format = sanitize_text_field((string) $request->get_param('format'));
        $date_from = $request->get_param('date_from') ? sanitize_text_field((string) $request->get_param('date_from')) : null;
        $date_to = $request->get_param('date_to') ? sanitize_text_field((string) $request->get_param('date_to')) : null;
        $mark_as_legal = (bool) $request->get_param('mark_as_legal'); // BAO §132: 7 years retention
        
        // Validate user exists
        $user = get_user_by('id', $user_id);
        if (!$user) {
            return new WP_Error('user_not_found', __('User not found', 'dual-chatbot'), ['status' => 404]);
        }
        
        try {
            $job_data = DCB_Export_Worker::start_export($user_id, $format, $date_from, $date_to, $mark_as_legal);
            
            return new WP_REST_Response([
                'success' => true,
                'job_id' => $job_data['job_id'],
                'status' => $job_data['status'],
                'message' => __('Export job started successfully', 'dual-chatbot'),
            ], 202); // 202 Accepted
            
        } catch (\Exception $e) {
            return new WP_Error('export_failed', $e->getMessage(), ['status' => 500]);
        }
    }
    
    /**
     * GET /dual-chatbot/v1/export/{job_id}/status
     * Get export job status and progress
     */
    public function handle_export_status(WP_REST_Request $request) {
        // Ensure export worker is loaded
        if (!class_exists('DCB_Export_Worker')) {
            require_once plugin_dir_path(__FILE__) . 'export-worker.php';
        }
        
        $job_id = sanitize_text_field((string) $request->get_param('job_id'));
        
        $job_data = DCB_Export_Worker::get_job_status($job_id);
        
        if (!$job_data) {
            return new WP_Error('job_not_found', __('Export job not found or expired', 'dual-chatbot'), ['status' => 404]);
        }
        
        $response = [
            'job_id' => $job_data['job_id'],
            'status' => $job_data['status'],
            'progress' => $job_data['progress'],
            'created_at' => $job_data['created_at'],
        ];
        
        if ($job_data['status'] === 'completed') {
            $response['download_url'] = $job_data['file_url'];
            $response['expires_at'] = $job_data['expires_at'];
            $response['completed_at'] = $job_data['completed_at'] ?? null;
        }
        
        if ($job_data['status'] === 'failed') {
            $response['error'] = $job_data['error'] ?? __('Unknown error', 'dual-chatbot');
        }
        
        return new WP_REST_Response($response, 200);
    }
    
    /**
     * GET /dual-chatbot/v1/export/{job_id}/download
     * Download export file (redirects to file URL)
     */
    public function handle_export_download(WP_REST_Request $request) {
        // Ensure export worker is loaded
        if (!class_exists('DCB_Export_Worker')) {
            require_once plugin_dir_path(__FILE__) . 'export-worker.php';
        }
        
        $job_id = sanitize_text_field((string) $request->get_param('job_id'));
        
        $job_data = DCB_Export_Worker::get_job_status($job_id);
        
        if (!$job_data) {
            return new WP_Error('job_not_found', __('Export job not found or expired', 'dual-chatbot'), ['status' => 404]);
        }
        
        if ($job_data['status'] !== 'completed') {
            return new WP_Error('not_ready', __('Export is not ready yet', 'dual-chatbot'), ['status' => 400]);
        }
        
        // Check if file still exists
        if (!file_exists($job_data['file_path'])) {
            return new WP_Error('file_expired', __('Export file has expired or been deleted', 'dual-chatbot'), ['status' => 410]);
        }
        
        // Redirect to download URL
        wp_redirect($job_data['file_url']);
        exit;
    }
    
    /**
     * GET /dual-chatbot/v1/retention
     * Get current data retention settings
     */
    public function handle_get_retention(WP_REST_Request $request) {
        global $wpdb;
        
        $retention_days = (int) get_option('dcb_retention_days', 180);
        
        // Check if retention_policies table exists
        $table = $wpdb->prefix . 'chatbot_retention_policies';
        $table_exists = $wpdb->get_var($wpdb->prepare(
            "SHOW TABLES LIKE %s", 
            $table
        ));
        
        if (!$table_exists) {
            // Return default empty state if table doesn't exist yet
            return new WP_REST_Response([
                'total_records' => 0,
                'active_policies' => 0,
                'legal_holds' => 0,
                'scheduled_deletions' => 0,
                'deletions_this_month' => 0,
                'by_category' => [
                    'accounting' => 0,
                    'legal' => 0,
                    'operational_member' => 0,
                    'operational_guest' => 0,
                    'operational' => 0,
                    'temporary' => 0
                ],
                'retention_days' => $retention_days,
                'enabled' => ($retention_days > 0),
                'message' => 'Retention system not yet initialized'
            ], 200);
        }
        
        // Total records
        $total = $wpdb->get_var("SELECT COUNT(*) FROM $table");
        
        // Active policies (within retention period)
        $active = $wpdb->get_var("
            SELECT COUNT(*) FROM $table 
            WHERE retention_until >= CURDATE()
        ");
        
        // Legal holds
        $holds = $wpdb->get_var("
            SELECT COUNT(*) FROM $table 
            WHERE legal_hold = 1
        ");
        
        // Scheduled deletions (next 7 days)
        $scheduled = $wpdb->get_var("
            SELECT COUNT(*) FROM $table 
            WHERE deletion_scheduled IS NOT NULL 
            AND deletion_executed IS NULL
            AND deletion_scheduled <= DATE_ADD(NOW(), INTERVAL 7 DAY)
        ");
        
        // Deletions this month
        $this_month = $wpdb->get_var("
            SELECT COUNT(*) FROM $table 
            WHERE deletion_executed >= DATE_FORMAT(NOW(), '%Y-%m-01')
        ");
        
        // Breakdown by category
        $by_category = [];
        $categories = ['accounting', 'legal', 'operational_member', 'operational_guest', 'operational', 'temporary'];
        
        foreach ($categories as $cat) {
            $count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM $table WHERE retention_category = %s",
                $cat
            ));
            $by_category[$cat] = (int)$count;
        }
        
        return new WP_REST_Response([
            'total_records' => (int)$total,
            'active_policies' => (int)$active,
            'legal_holds' => (int)$holds,
            'scheduled_deletions' => (int)$scheduled,
            'deletions_this_month' => (int)$this_month,
            'by_category' => $by_category,
            'retention_days' => $retention_days,
            'enabled' => ($retention_days > 0),
            'description' => $retention_days === 0 
                ? __('Auto-deletion is disabled (unlimited retention)', 'dual-chatbot')
                : sprintf(__('Chat data older than %d days will be automatically deleted', 'dual-chatbot'), $retention_days),
        ], 200);
    }
    
    /**
     * POST /dual-chatbot/v1/retention
     * Update data retention settings
     */
    public function handle_update_retention(WP_REST_Request $request) {
        $retention_days = (int) $request->get_param('retention_days');
        
        // Validate: 0 (unlimited) or 7-3650 days
        if ($retention_days !== 0 && ($retention_days < 7 || $retention_days > 3650)) {
            return new WP_Error(
                'invalid_retention', 
                __('Retention must be 0 (unlimited) or between 7 and 3650 days', 'dual-chatbot'), 
                ['status' => 400]
            );
        }
        
        update_option('dcb_retention_days', $retention_days);
        
        return new WP_REST_Response([
            'success' => true,
            'retention_days' => $retention_days,
            'message' => __('Retention settings updated successfully', 'dual-chatbot'),
        ], 200);
    }
    
    // ========================================================================
    // NEW FAQ INTELLIGENCE & RETENTION ENDPOINTS
    // ========================================================================
    
    /**
     * POST /chatbot/v1/faq/suggestions
     * Get FAQ suggestions for a question (public endpoint)
     */
    public function handle_faq_suggestions(WP_REST_Request $request) {
        $question = $request->get_param('question');
        $context = $request->get_param('context') ?? [];
        
        if (empty($question)) {
            return new WP_Error('missing_question', 'Question parameter required', ['status' => 400]);
        }
        
        $matcher = new DCB_FAQ_Matcher();
        $match = $matcher->find_match($question, $context);
        
        if (!$match) {
            return new WP_REST_Response(['found' => false], 200);
        }
        
        return new WP_REST_Response([
            'found' => true,
            'faq_id' => $match['faq_id'],
            'question' => $match['question'],
            'answer' => $match['answer'],
            'confidence' => $match['confidence'],
            'strategy' => $match['strategy'],
            'match_time_ms' => $match['match_time_ms']
        ], 200);
    }
    
    /**
     * POST /chatbot/v1/faq/feedback
     * Submit feedback on FAQ answer (public endpoint)
     */
    public function handle_faq_feedback(WP_REST_Request $request) {
        $faq_id = $request->get_param('faq_id');
        $feedback_type = $request->get_param('feedback_type');
        $user_question = $request->get_param('user_question') ?? '';
        $comment = $request->get_param('comment') ?? '';
        
        if (!$faq_id || !in_array($feedback_type, ['positive', 'negative', 'report'])) {
            return new WP_Error('invalid_params', 'Invalid parameters', ['status' => 400]);
        }
        
        $matcher = new DCB_FAQ_Matcher();
        $success = $matcher->store_feedback($faq_id, $feedback_type, $user_question, $comment);
        
        return new WP_REST_Response([
            'success' => $success,
            'message' => __('Feedback received', 'dual-chatbot')
        ], 200);
    }
    
    /**
     * GET /dual-chatbot/v1/faq/stats
     * Get FAQ statistics (admin only)
     */
    public function handle_faq_stats(WP_REST_Request $request) {
        global $wpdb;
        
        $days = $request->get_param('days') ?? 30;
        $table = $wpdb->prefix . 'chatbot_faq_index';
        $feedback_table = $wpdb->prefix . 'chatbot_faq_feedback';
        
        // Check if tables exist
        $table_exists = $wpdb->get_var($wpdb->prepare(
            "SHOW TABLES LIKE %s", 
            $table
        ));
        
        if (!$table_exists) {
            return new WP_REST_Response([
                'total_faqs' => 0,
                'avg_match_rate' => 0,
                'total_usage' => 0,
                'top_faqs' => [],
                'message' => 'FAQ tables not yet created. Please run database migrations.'
            ], 200);
        }
        
        // Total FAQs
        $total = $wpdb->get_var("SELECT COUNT(*) FROM $table");
        
        // Average success rate
        $avg_success = $wpdb->get_var("
            SELECT AVG(success_rate) FROM $table 
            WHERE success_rate IS NOT NULL AND success_rate > 0
        ");
        
        // Usage in period - simpler query
        $usage = $wpdb->get_var($wpdb->prepare("
            SELECT COUNT(*) FROM $feedback_table
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL %d DAY)
        ", $days));
        
        // Top 10 FAQs with proper formatting
        $top_faqs = $wpdb->get_results("
            SELECT 
                id, 
                question_text as question, 
                usage_count, 
                COALESCE(success_rate, 0) as success_rate
            FROM $table
            WHERE usage_count > 0
            ORDER BY usage_count DESC
            LIMIT 10
        ", ARRAY_A);
        
        return new WP_REST_Response([
            'total_faqs' => (int)$total,
            'avg_match_rate' => $avg_success ? round((float)$avg_success, 1) : 0,
            'total_usage' => (int)$usage,
            'top_faqs' => $top_faqs ?: []
        ], 200);
    }
    
    /**
     * POST /dual-chatbot/v1/faq/retrain
     * Regenerate embeddings for all FAQs (admin only)
     */
    public function handle_faq_retrain(WP_REST_Request $request) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'chatbot_faq_index';
        
        // Get all FAQs without embeddings
        $faqs = $wpdb->get_results("
            SELECT id, question_text 
            FROM $table 
            WHERE embedding_vector IS NULL OR embedding_vector = ''
            LIMIT " . DCB_Config::EXPORT_BATCH_SIZE . "
        ", ARRAY_A);
        
        $matcher = new DCB_FAQ_Matcher();
        $processed = 0;
        
        foreach ($faqs as $faq) {
            // This will use get_embedding which caches results
            $embedding = $matcher->get_embedding($faq['question_text']);
            
            if ($embedding) {
                $wpdb->update(
                    $table,
                    ['embedding_vector' => json_encode($embedding)],
                    ['id' => $faq['id']]
                );
                $processed++;
            }
        }
        
        return new WP_REST_Response([
            'success' => true,
            'processed' => $processed,
            'remaining' => count($faqs) - $processed,
            'message' => sprintf(__('Processed %d FAQ embeddings', 'dual-chatbot'), $processed)
        ], 200);
    }
    
    /**
     * GET /dual-chatbot/v1/faq/content-health
     * Get content health score (admin only)
     */
    public function handle_faq_content_health(WP_REST_Request $request) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'chatbot_faq_index';
        
        $total = $wpdb->get_var("SELECT COUNT(*) FROM $table");
        $with_embeddings = $wpdb->get_var("
            SELECT COUNT(*) FROM $table 
            WHERE embedding_vector IS NOT NULL AND embedding_vector != ''
        ");
        $low_success = $wpdb->get_var("
            SELECT COUNT(*) FROM $table 
            WHERE success_rate < 60 AND success_rate IS NOT NULL
        ");
        
        $health_score = 100;
        
        if ($total > 0) {
            $embedding_coverage = ($with_embeddings / $total) * 100;
            if ($embedding_coverage < 80) $health_score -= 20;
            
            if ($low_success > 0) {
                $health_score -= min(30, $low_success * 5);
            }
        }
        
        return new WP_REST_Response([
            'health_score' => max(0, $health_score),
            'total_faqs' => (int)$total,
            'with_embeddings' => (int)$with_embeddings,
            'embedding_coverage' => $total > 0 ? round(($with_embeddings / $total) * 100, 1) : 0,
            'low_success_faqs' => (int)$low_success
        ], 200);
    }
    
    /**
     * POST /dual-chatbot/v1/content/sync
     * Trigger WordPress content synchronization (admin only)
     */
    public function handle_content_sync(WP_REST_Request $request) {
        $sync_type = $request->get_param('type') ?? 'changed';
        
        $sync = new DCB_Content_Sync();
        $stats = $sync->sync_all_posts($sync_type);
        
        return new WP_REST_Response([
            'success' => true,
            'stats' => $stats,
            'message' => sprintf(
                __('Synced %d posts, extracted %d FAQs', 'dual-chatbot'),
                $stats['processed'],
                $stats['faqs_extracted']
            )
        ], 200);
    }
    
    /**
     * GET /dual-chatbot/v1/retention/report
     * Generate compliance report (admin only)
     */
    public function handle_retention_report(WP_REST_Request $request) {
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');
        
        $engine = new DCB_Retention_Engine();
        $report = $engine->generate_compliance_report($start_date, $end_date);
        
        return new WP_REST_Response($report, 200);
    }
    
    /**
     * POST /dual-chatbot/v1/retention/legal-hold
     * Apply or release legal hold (admin only)
     */
    public function handle_legal_hold(WP_REST_Request $request) {
        $action = $request->get_param('action'); // 'apply' or 'release'
        $record_ids = $request->get_param('record_ids') ?? [];
        $record_type = $request->get_param('record_type') ?? 'chat_log';
        $reason = $request->get_param('reason') ?? '';
        $until = $request->get_param('until');
        
        if (!in_array($action, ['apply', 'release'])) {
            return new WP_Error('invalid_action', 'Action must be apply or release', ['status' => 400]);
        }
        
        if (empty($record_ids)) {
            return new WP_Error('missing_records', 'No record IDs provided', ['status' => 400]);
        }
        
        $engine = new DCB_Retention_Engine();
        
        if ($action === 'apply') {
            if (empty($reason)) {
                return new WP_Error('missing_reason', 'Reason required for legal hold', ['status' => 400]);
            }
            
            $affected = $engine->apply_legal_hold($record_ids, $record_type, $reason, $until);
        } else {
            $affected = $engine->release_legal_hold($record_ids, $record_type);
        }
        
        return new WP_REST_Response([
            'success' => true,
            'affected' => $affected,
            'message' => sprintf(__('%d records %s legal hold', 'dual-chatbot'), $affected, $action === 'apply' ? 'under' : 'released from')
        ], 200);
    }
    
    /**
     * GET /dual-chatbot/v1/users/search
     * Search for user by email or ID (for DSGVO requests)
     */
    public function handle_user_search(WP_REST_Request $request) {
        global $wpdb;
        
        $query = $request->get_param('query');
        
        if (empty($query)) {
            return new WP_Error('missing_query', 'Search query required', ['status' => 400]);
        }
        
        // Search by email or user ID
        $user = null;
        if (is_numeric($query)) {
            $user = get_user_by('id', absint($query));
        } else {
            $user = get_user_by('email', sanitize_email($query));
        }
        
        if (!$user) {
            return new WP_REST_Response([
                'found' => false,
                'user' => null,
                'stats' => null
            ], 200);
        }
        
        // Get user statistics
        $messages_table = $wpdb->prefix . 'chatbot_messages';
        $sessions_table = $wpdb->prefix . 'chatbot_sessions';
        $retention_table = $wpdb->prefix . 'chatbot_retention_policies';
        
        $stats = [];
        
        // Count messages
        if ($wpdb->get_var("SHOW TABLES LIKE '$messages_table'") === $messages_table) {
            $stats['total_messages'] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM $messages_table WHERE user_id = %d",
                $user->ID
            ));
        } else {
            $stats['total_messages'] = 0;
        }
        
        // Count sessions
        if ($wpdb->get_var("SHOW TABLES LIKE '$sessions_table'") === $sessions_table) {
            $stats['total_sessions'] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM $sessions_table WHERE user_id = %d",
                $user->ID
            ));
            
            // Get last activity
            $last_activity = $wpdb->get_var($wpdb->prepare(
                "SELECT MAX(created_at) FROM $sessions_table WHERE user_id = %d",
                $user->ID
            ));
            $stats['last_activity'] = $last_activity ? 
                wp_date('d.m.Y H:i', strtotime($last_activity)) : 
                __('Nie', 'dual-chatbot');
        } else {
            $stats['total_sessions'] = 0;
            $stats['last_activity'] = __('Nie', 'dual-chatbot');
        }
        
        // Check retention policy
        if ($wpdb->get_var("SHOW TABLES LIKE '$retention_table'") === $retention_table) {
            $retention = $wpdb->get_row($wpdb->prepare(
                "SELECT category, legal_hold FROM $retention_table 
                WHERE record_type = 'chat_log' AND record_id = %d
                LIMIT 1",
                $user->ID
            ));
            
            $stats['retention_category'] = $retention ? $retention->category : __('Standard', 'dual-chatbot');
            $stats['legal_hold'] = $retention && $retention->legal_hold ? true : false;
        } else {
            $stats['retention_category'] = __('Standard', 'dual-chatbot');
            $stats['legal_hold'] = false;
        }
        
        return new WP_REST_Response([
            'found' => true,
            'user' => [
                'ID' => $user->ID,
                'user_login' => $user->user_login,
                'user_email' => $user->user_email,
                'display_name' => $user->display_name,
                'user_registered' => wp_date('d.m.Y H:i', strtotime($user->user_registered))
            ],
            'stats' => $stats
        ], 200);
    }
    
    /**
     * POST /dual-chatbot/v1/user-data/export
     * Export user data for DSGVO request (admin only)
     */
    public function handle_user_data_export(WP_REST_Request $request) {
        $user_id = $request->get_param('user_id');
        
        if (!$user_id) {
            return new WP_Error('missing_user', 'User ID required', ['status' => 400]);
        }
        
        $engine = new DCB_Retention_Engine();
        $data = $engine->export_user_data($user_id);
        
        return new WP_REST_Response($data, 200);
    }
    
    /**
     * DELETE /dual-chatbot/v1/user-data
     * Delete user data for DSGVO request (admin only)
     */
    public function handle_user_data_delete(WP_REST_Request $request) {
        $user_id = $request->get_param('user_id');
        
        if (!$user_id) {
            return new WP_Error('missing_user', 'User ID required', ['status' => 400]);
        }
        
        $engine = new DCB_Retention_Engine();
        
        // Check for legal hold before deletion
        $has_legal_hold = $engine->has_legal_hold($user_id, 'chat_log');
        
        if ($has_legal_hold) {
            return new WP_Error('legal_hold', 
                __('Löschung nicht möglich: Benutzer steht unter Legal Hold.', 'dual-chatbot'), 
                ['status' => 403]
            );
        }
        
        $result = $engine->delete_user_data($user_id);
        
        if (!$result['success']) {
            return new WP_Error('delete_failed', $result['error'], ['status' => 400]);
        }
        
        return new WP_REST_Response($result, 200);
    }
    
    /**
     * GET /dual-chatbot/v1/legal-links
     * Get legal links settings
     */
    public function handle_get_legal_links(WP_REST_Request $request) {
        $settings = [
            'privacy_type' => get_option('dcb_legal_privacy_type', 'external'),
            'privacy_url' => get_option('dcb_legal_privacy_url', ''),
            'privacy_page_id' => get_option('dcb_legal_privacy_page_id', ''),
            
            'imprint_enabled' => (bool) get_option('dcb_legal_imprint_enabled', false),
            'imprint_type' => get_option('dcb_legal_imprint_type', 'external'),
            'imprint_url' => get_option('dcb_legal_imprint_url', ''),
            'imprint_page_id' => get_option('dcb_legal_imprint_page_id', ''),
            
            'tos_enabled' => (bool) get_option('dcb_legal_tos_enabled', false),
            'tos_type' => get_option('dcb_legal_tos_type', 'external'),
            'tos_url' => get_option('dcb_legal_tos_url', ''),
            'tos_page_id' => get_option('dcb_legal_tos_page_id', ''),
        ];
        
        return new WP_REST_Response($settings, 200);
    }
    
    /**
     * POST /dual-chatbot/v1/legal-links
     * Save legal links settings
     */
    public function handle_save_legal_links(WP_REST_Request $request) {
        $params = $request->get_params();
        
        // Define all legal link options
        $options = [
            'dcb_legal_privacy_type',
            'dcb_legal_privacy_url',
            'dcb_legal_privacy_page_id',
            'dcb_legal_imprint_enabled',
            'dcb_legal_imprint_type',
            'dcb_legal_imprint_url',
            'dcb_legal_imprint_page_id',
            'dcb_legal_tos_enabled',
            'dcb_legal_tos_type',
            'dcb_legal_tos_url',
            'dcb_legal_tos_page_id',
        ];
        
        // Update each option
        foreach ($options as $option) {
            $key = str_replace('dcb_legal_', '', $option);
            if (isset($params[$key])) {
                $value = $params[$key];
                
                // Convert boolean to int for storage
                if (is_bool($value)) {
                    $value = $value ? 1 : 0;
                }
                
                update_option($option, $value);
            }
        }
        
        return new WP_REST_Response([
            'success' => true,
            'message' => __('Legal links saved successfully', 'dual-chatbot')
        ], 200);
    }
}
// Plugin initialisieren (ganz am Ende der Datei):
Dual_Chatbot_Rest_API::get_instance();


