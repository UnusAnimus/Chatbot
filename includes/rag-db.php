<?php
/**
 * RAG Database Schema for Dual Chatbot Plugin.
 *
 * @package DualChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Create RAG-related database tables.
 *
 * @return void
 */
function dcb_create_rag_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset_collate = $wpdb->get_charset_collate();

	// Documents table.
	$docs_table = $wpdb->prefix . 'dcb_docs';
	$sql_docs   = "CREATE TABLE {$docs_table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		bot ENUM('faq','members') NOT NULL,
		subscope VARCHAR(64) NULL,
		title VARCHAR(255) NOT NULL,
		mime VARCHAR(64) NOT NULL,
		source_path TEXT NOT NULL,
		hash CHAR(64) NOT NULL,
		status ENUM('queued','processed','failed') NOT NULL DEFAULT 'queued',
		visibility VARCHAR(20) NOT NULL DEFAULT 'public',
		uploaded_by BIGINT UNSIGNED NOT NULL,
		created_at DATETIME NOT NULL,
		updated_at DATETIME NOT NULL,
		PRIMARY KEY (id),
		UNIQUE KEY hash (hash),
		KEY bot (bot),
		KEY subscope (subscope),
		KEY status (status),
		KEY visibility (visibility),
		KEY uploaded_by (uploaded_by)
	) {$charset_collate};";
	dbDelta( $sql_docs );
	
	// Migration: Add visibility column if it doesn't exist (backward compatibility).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$col_exists = $wpdb->get_results( "SHOW COLUMNS FROM {$docs_table} LIKE 'visibility'" );
	if ( empty( $col_exists ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( "ALTER TABLE {$docs_table} ADD COLUMN visibility VARCHAR(20) NOT NULL DEFAULT 'public' AFTER status" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( "ALTER TABLE {$docs_table} ADD KEY visibility (visibility)" );
	}

	// Chunks table.
	$chunks_table = $wpdb->prefix . 'dcb_chunks';
	$sql_chunks   = "CREATE TABLE {$chunks_table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		doc_id BIGINT UNSIGNED NOT NULL,
		seq INT NOT NULL,
		text LONGTEXT NOT NULL,
		meta_json LONGTEXT NULL,
		visibility VARCHAR(20) NOT NULL DEFAULT 'public',
		token_count INT NOT NULL DEFAULT 0,
		created_at DATETIME NOT NULL,
		PRIMARY KEY (id),
		KEY doc_id (doc_id),
		KEY doc_seq (doc_id, seq),
		KEY visibility (visibility)
	) {$charset_collate};";
	dbDelta( $sql_chunks );
	
	// Migration: Add visibility column to chunks if it doesn't exist (backward compatibility).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$chunk_col_exists = $wpdb->get_results( "SHOW COLUMNS FROM {$chunks_table} LIKE 'visibility'" );
	if ( empty( $chunk_col_exists ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( "ALTER TABLE {$chunks_table} ADD COLUMN visibility VARCHAR(20) NOT NULL DEFAULT 'public' AFTER meta_json" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( "ALTER TABLE {$chunks_table} ADD KEY visibility (visibility)" );
	}

	// Embeddings table.
	$embeddings_table = $wpdb->prefix . 'dcb_embeddings';
	$sql_embeddings   = "CREATE TABLE {$embeddings_table} (
		chunk_id BIGINT UNSIGNED NOT NULL,
		provider VARCHAR(32) NOT NULL,
		dims INT NOT NULL,
		vector_ref VARCHAR(255) NULL,
		vector_blob LONGBLOB NULL,
		created_at DATETIME NOT NULL,
		PRIMARY KEY (chunk_id),
		KEY provider (provider),
		KEY vector_ref (vector_ref)
	) {$charset_collate};";
	dbDelta( $sql_embeddings );

	// Queue table.
	$queue_table = $wpdb->prefix . 'dcb_queue';
	$sql_queue   = "CREATE TABLE {$queue_table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		job_type VARCHAR(50) NOT NULL,
		payload_json LONGTEXT NOT NULL,
		status ENUM('pending','running','failed','done') NOT NULL DEFAULT 'pending',
		attempts INT NOT NULL DEFAULT 0,
		last_error TEXT NULL,
		created_at DATETIME NOT NULL,
		updated_at DATETIME NULL,
		PRIMARY KEY (id),
		KEY status (status),
		KEY job_type (job_type),
		KEY created_at (created_at)
	) {$charset_collate};";
	dbDelta( $sql_queue );
}

/**
 * Assign capabilities to roles.
 *
 * @return void
 */
function dcb_assign_capabilities() {
	$admin = get_role( 'administrator' );
	if ( $admin ) {
		$admin->add_cap( 'dcb_manage_faq' );
		$admin->add_cap( 'dcb_manage_members' );
		$admin->add_cap( 'dcb_members_access' );
	}

	$editor = get_role( 'editor' );
	if ( $editor ) {
		$editor->add_cap( 'dcb_manage_faq' );
	}

	// Optionally grant dcb_members_access to subscribers if configured.
	$grant_subscriber = get_option( 'dcb_grant_subscriber_access', 0 );
	if ( $grant_subscriber ) {
		$subscriber = get_role( 'subscriber' );
		if ( $subscriber ) {
			$subscriber->add_cap( 'dcb_members_access' );
		}
	}
}

/**
 * Idempotently assign capabilities on admin_init.
 * This ensures capabilities are assigned even if activation hook was missed.
 */
function dcb_ensure_capabilities_on_init() {
	// Only run once per request
	static $ran = false;
	if ( $ran ) {
		return;
	}
	$ran = true;
	
	// Check if capabilities were already assigned
	$admin = get_role( 'administrator' );
	if ( $admin && ! $admin->has_cap( 'dcb_manage_faq' ) ) {
		dcb_assign_capabilities();
	}
}
add_action( 'admin_init', 'dcb_ensure_capabilities_on_init', 5 );

/**
 * Initialize RAG options with defaults.
 *
 * @return void
 */
function dcb_initialize_rag_options() {
	$defaults = array(
		// phpcs:ignore Generic.Files.LineLength.TooLong
		'dcb_prompt_global'            => __( 'Du bist ein verlässlicher, präziser Assistent. Nutze nur die bereitgestellten Informationen aus der Wissensdatenbank. Antworte kurz und präzise auf Deutsch. Wenn die Antwort nicht in den Quellen steht, sage das klar.', 'dual-chatbot' ),
		// phpcs:ignore Generic.Files.LineLength.TooLong
		'dcb_prompt_faq'               => __( 'Du bist ein öffentlicher FAQ-Bot. Nutze ausschließlich den Namespace "faq". Schlage 3-5 verwandte Fragen vor, die der Nutzer stellen könnte.', 'dual-chatbot' ),
		// phpcs:ignore Generic.Files.LineLength.TooLong
		'dcb_prompt_members'           => __( 'Du bist ein geschützter Mitglieder-Bot. Nutze nur den Namespace "members" und den zugewiesenen Sub-Namespace. Keine Informationen aus anderen Bereichen preisgeben. Quellen knapp nennen.', 'dual-chatbot' ),
		'dcb_chunk_size'               => DCB_Config::DEFAULT_CHUNK_SIZE,
		'dcb_chunk_overlap'            => DCB_Config::DEFAULT_CHUNK_OVERLAP,
		'dcb_allowed_mimes'            => 'text/plain,text/markdown,text/csv',
		'dcb_max_upload_mb'            => 10,
		'dcb_provider'                 => 'openai',
		'dcb_provider_key'             => '',
		'dcb_index_namespace_prefix'   => 'site_' . get_current_blog_id() . '_',
		'dcb_top_k'                    => DCB_Config::DEFAULT_RAG_RESULTS,
		'dcb_score_threshold'          => 0.7,
		'dcb_rate_limit_faq'           => 20,
		'dcb_members_access_map'       => wp_json_encode( array() ),
		'dcb_delete_on_uninstall'      => 0,
		'dcb_grant_subscriber_access'  => 0,
	);

	foreach ( $defaults as $key => $value ) {
		if ( false === get_option( $key ) ) {
			add_option( $key, $value );
		}
	}
}

/**
 * Get mapping from deprecated dcb_* keys to canonical dual_chatbot_* keys.
 *
 * @return array Mapping of old_key => new_key
 */
function dcb_get_settings_key_mapping() {
	return array(
		'dcb_provider_key'             => 'dual_chatbot_openai_api_key',
		'dcb_chunk_size'               => 'dual_chatbot_chunk_size',
		'dcb_chunk_overlap'            => 'dual_chatbot_chunk_overlap',
		'dcb_allowed_mimes'            => 'dual_chatbot_allowed_mimes',
		'dcb_max_upload_mb'            => 'dual_chatbot_max_upload_mb',
		'dcb_top_k'                    => 'dual_chatbot_top_k',
		'dcb_score_threshold'          => 'dual_chatbot_score_threshold',
		'dcb_rate_limit_faq'           => 'dual_chatbot_rate_limit_faq',
		'dcb_prompt_global'            => 'dual_chatbot_prompt_global',
		'dcb_prompt_faq'               => 'dual_chatbot_prompt_faq',
		'dcb_prompt_members'           => 'dual_chatbot_prompt_members',
		'dcb_members_access_map'       => 'dual_chatbot_members_access_map',
	);
}

/**
 * Migrate settings from deprecated dcb_* keys to canonical dual_chatbot_* keys.
 * This is a one-time migration that runs on admin_init.
 *
 * @return void
 */
function dcb_migrate_settings_keys() {
	// Check if migration has already been done
	if ( get_option( 'dcb_settings_migrated', false ) ) {
		return;
	}

	$mapping = dcb_get_settings_key_mapping();
	$migrated = false;

	foreach ( $mapping as $old_key => $new_key ) {
		$old_value = get_option( $old_key );
		
		// Only migrate if old key exists and new key doesn't have a value yet
		if ( false !== $old_value ) {
			$new_value = get_option( $new_key );
			
			// Migrate if new key is empty or doesn't exist
			if ( false === $new_value || '' === $new_value ) {
				update_option( $new_key, $old_value );
				$migrated = true;
			}
		}
	}

	// Mark migration as complete
	update_option( 'dcb_settings_migrated', true, false );
	
	if ( $migrated ) {
		// Log migration for admin notice (optional)
		set_transient( 'dcb_settings_migration_notice', true, 300 );
	}
}
add_action( 'admin_init', 'dcb_migrate_settings_keys', 10 );

/**
 * Get an option value, checking both canonical and deprecated keys.
 * Provides backward compatibility for code still using old keys.
 *
 * @param string $key Option key (can be dcb_* or dual_chatbot_*).
 * @param mixed  $default Default value if option doesn't exist.
 * @return mixed Option value
 */
function dcb_get_option( $key, $default = false ) {
	$mapping = dcb_get_settings_key_mapping();
	
	// If key is in mapping, check canonical key first
	if ( isset( $mapping[ $key ] ) ) {
		$canonical_key = $mapping[ $key ];
		$value = get_option( $canonical_key );
		
		// If canonical doesn't exist, fall back to deprecated key
		if ( false === $value ) {
			$value = get_option( $key, $default );
		}
		
		return $value;
	}
	
	// For reverse mapping (canonical to deprecated)
	$reverse_mapping = array_flip( $mapping );
	if ( isset( $reverse_mapping[ $key ] ) ) {
		$value = get_option( $key );
		
		// If canonical doesn't exist, fall back to deprecated key
		if ( false === $value ) {
			$deprecated_key = $reverse_mapping[ $key ];
			$value = get_option( $deprecated_key, $default );
		}
		
		return $value;
	}
	
	// Not in mapping, just return regular option
	return get_option( $key, $default );
}
