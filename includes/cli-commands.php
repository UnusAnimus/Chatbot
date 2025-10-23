<?php
/**
 * WP-CLI Commands for Dual Chatbot Plugin.
 *
 * @package DualChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Only load if WP-CLI is available
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * Custom WP-CLI commands for Dual Chatbot Plugin.
 */
class Dual_Chatbot_CLI_Commands {

	/**
	 * Migrate data from RAG-v2 tables (dcb_*) to primary tables (chatbot_knowledge).
	 *
	 * This command migrates documents and chunks from the deprecated RAG-v2 implementation
	 * to the primary knowledge base table. It's safe to run multiple times (idempotent).
	 *
	 * ## EXAMPLES
	 *
	 *     # Migrate all RAG-v2 data to primary tables
	 *     wp dcb migrate-rag
	 *
	 *     # Dry run (show what would be migrated without actually doing it)
	 *     wp dcb migrate-rag --dry-run
	 *
	 * @synopsis [--dry-run]
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function migrate_rag( $args, $assoc_args ) {
		global $wpdb;

		$dry_run = isset( $assoc_args['dry-run'] );

		if ( $dry_run ) {
			WP_CLI::log( 'DRY RUN MODE - No changes will be made' );
		}

		WP_CLI::log( 'Starting RAG data migration...' );

		// Check if RAG-v2 tables exist.
		$docs_table   = $wpdb->prefix . 'dcb_docs';
		$chunks_table = $wpdb->prefix . 'dcb_chunks';
		$kb_table     = $wpdb->prefix . 'chatbot_knowledge';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$docs_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $docs_table ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$chunks_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $chunks_table ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$kb_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $kb_table ) );

		if ( ! $docs_exists || ! $chunks_exists ) {
			WP_CLI::error( 'RAG-v2 tables (dcb_docs, dcb_chunks) do not exist. Nothing to migrate.' );
			return;
		}

		if ( ! $kb_exists ) {
			WP_CLI::error( 'Target table (chatbot_knowledge) does not exist. Please activate the plugin first.' );
			return;
		}

		// Get count of documents to migrate.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$doc_count = $wpdb->get_var( "SELECT COUNT(*) FROM {$docs_table}" );

		if ( ! $doc_count ) {
			WP_CLI::success( 'No documents found in RAG-v2 tables. Nothing to migrate.' );
			return;
		}

		WP_CLI::log( sprintf( 'Found %d documents to migrate', $doc_count ) );

		// Get all documents.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$docs = $wpdb->get_results( "SELECT * FROM {$docs_table} WHERE status = 'processed' ORDER BY id ASC" );

		$migrated     = 0;
		$skipped      = 0;
		$errors       = 0;
		$total_chunks = 0;

		foreach ( $docs as $doc ) {
			// Get chunks for this document.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$chunks = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT * FROM {$chunks_table} WHERE doc_id = %d ORDER BY seq ASC",
					$doc->id
				)
			);

			if ( ! $chunks ) {
				WP_CLI::log( sprintf( 'Skipping document #%d (%s) - no chunks found', $doc->id, $doc->title ) );
				$skipped++;
				continue;
			}

			WP_CLI::log( sprintf( 'Migrating document #%d: %s (%d chunks)', $doc->id, $doc->title, count( $chunks ) ) );

			if ( ! $dry_run ) {
				// Insert each chunk into chatbot_knowledge.
				foreach ( $chunks as $chunk ) {
					// Build namespace from bot + subscope.
					$namespace = $doc->bot;
					if ( ! empty( $doc->subscope ) && 'members' === $doc->bot ) {
						$namespace = 'members:' . $doc->subscope;
					}

					// Check if this chunk already exists (based on file_name and chunk text).
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$exists = $wpdb->get_var(
						$wpdb->prepare(
							// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
							"SELECT id FROM {$kb_table} WHERE file_name = %s AND chunk_text = %s LIMIT 1",
							$doc->title . '_chunk_' . $chunk->seq,
							$chunk->text
						)
					);

					if ( $exists ) {
						continue; // Skip duplicate.
					}

					// Insert into chatbot_knowledge.
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$result = $wpdb->insert(
						$kb_table,
						array(
							'file_name'   => $doc->title . '_chunk_' . $chunk->seq,
							'chunk_index' => $chunk->seq,
							'chunk_text'  => $chunk->text,
							'embedding'   => null, // Embeddings will need to be regenerated.
						),
						array( '%s', '%d', '%s', '%s' )
					);

					if ( false === $result ) {
						WP_CLI::warning( sprintf( 'Failed to insert chunk #%d for document #%d', $chunk->id, $doc->id ) );
						$errors++;
					} else {
						$total_chunks++;
					}
				}

				$migrated++;
			}
		}

		if ( $dry_run ) {
			WP_CLI::success(
				sprintf(
					'DRY RUN: Would migrate %d documents with approximately %d chunks',
					count( $docs ),
					$total_chunks
				)
			);
		} else {
			WP_CLI::success(
				sprintf(
					'Migration complete! Migrated %d documents, %d chunks. Skipped: %d, Errors: %d',
					$migrated,
					$total_chunks,
					$skipped,
					$errors
				)
			);

			WP_CLI::log( '' );
			WP_CLI::log( 'IMPORTANT: Embeddings have NOT been migrated and will need to be regenerated.' );
			WP_CLI::log( 'Please use the admin interface to reindex the knowledge base.' );
		}
	}

	/**
	 * Show statistics about RAG tables.
	 *
	 * ## EXAMPLES
	 *
	 *     wp dcb rag-stats
	 */
	public function rag_stats() {
		global $wpdb;

		WP_CLI::log( 'RAG Implementation Statistics' );
		WP_CLI::log( '=============================' );
		WP_CLI::log( '' );

		// Primary system.
		$kb_table = $wpdb->prefix . 'chatbot_knowledge';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$kb_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $kb_table ) );

		if ( $kb_exists ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$kb_count = $wpdb->get_var( "SELECT COUNT(*) FROM {$kb_table}" );
			WP_CLI::log( sprintf( 'Primary System (chatbot_knowledge): %d chunks', $kb_count ) );
		} else {
			WP_CLI::log( 'Primary System (chatbot_knowledge): Table not found' );
		}

		// RAG-v2 system.
		$docs_table   = $wpdb->prefix . 'dcb_docs';
		$chunks_table = $wpdb->prefix . 'dcb_chunks';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$docs_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $docs_table ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$chunks_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $chunks_table ) );

		if ( $docs_exists && $chunks_exists ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$docs_count = $wpdb->get_var( "SELECT COUNT(*) FROM {$docs_table}" );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$chunks_count = $wpdb->get_var( "SELECT COUNT(*) FROM {$chunks_table}" );
			WP_CLI::log( sprintf( 'RAG-v2 System: %d documents, %d chunks', $docs_count, $chunks_count ) );
		} else {
			WP_CLI::log( 'RAG-v2 System: Tables not found' );
		}

		WP_CLI::log( '' );

		// Feature flag status.
		$rag_v2_enabled = (int) get_option( 'dcb_feature_rag_v2', 0 );
		WP_CLI::log( sprintf( 'Feature Flag (dcb_feature_rag_v2): %s', $rag_v2_enabled ? 'ENABLED' : 'DISABLED' ) );
	}
}

// Register CLI commands.
WP_CLI::add_command( 'dcb migrate-rag', array( 'Dual_Chatbot_CLI_Commands', 'migrate_rag' ) );
WP_CLI::add_command( 'dcb rag-stats', array( 'Dual_Chatbot_CLI_Commands', 'rag_stats' ) );
