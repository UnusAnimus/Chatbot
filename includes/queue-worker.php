<?php
/**
 * Queue Worker for Dual Chatbot Plugin.
 *
 * @package DualChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queue worker class.
 * 
 * Processes background jobs for document chunking and embedding creation.
 */
class DCB_Queue_Worker {
	/**
	 * Process pending queue jobs.
	 *
	 * @param int $limit Maximum number of jobs to process.
	 * @return int Number of jobs processed.
	 */
	public static function process_queue( int $limit = 5 ): int {
		global $wpdb;
		$table = $wpdb->prefix . 'dcb_queue';

		// Get pending jobs.
		$jobs = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE status = %s ORDER BY created_at ASC LIMIT %d",
				'pending',
				$limit
			)
		);

		$processed = 0;

		foreach ( $jobs as $job ) {
			try {
				// Mark as running.
				$wpdb->update(
					$table,
					array(
						'status'     => 'running',
						'updated_at' => current_time( 'mysql', true ),
					),
					array( 'id' => $job->id ),
					array( '%s', '%s' ),
					array( '%d' )
				);

				$payload = json_decode( $job->payload_json, true );

				if ( 'process_upload' === $job->job_type ) {
					self::process_upload_job( $payload );
				} elseif ( 'reindex_doc' === $job->job_type ) {
					self::reindex_doc_job( $payload );
				} elseif ( 'create_chunks' === $job->job_type ) {
					// New job type for immediate chunk creation
					self::create_chunks_job( $payload );
				} elseif ( 'regenerate_embeddings' === $job->job_type ) {
					// Regenerate embeddings for existing chunks
					self::regenerate_embeddings_job( $payload );
				}
				
				// Mark as done.
				$wpdb->update(
					$table,
					array(
						'status'     => 'done',
						'updated_at' => current_time( 'mysql', true ),
					),
					array( 'id' => $job->id ),
					array( '%s', '%s' ),
					array( '%d' )
				);

				$processed++;
			} catch ( Exception $e ) {
				// Mark as failed with retry logic.
				$attempts = (int) $job->attempts + 1;
				$status   = ( $attempts >= 3 ) ? 'failed' : 'pending';

				$wpdb->update(
					$table,
					array(
						'status'     => $status,
						'attempts'   => $attempts,
						'last_error' => $e->getMessage(),
						'updated_at' => current_time( 'mysql', true ),
					),
					array( 'id' => $job->id ),
					array( '%s', '%d', '%s', '%s' ),
					array( '%d' )
				);

				// Log error.
				if ( function_exists( 'dual_chatbot_log' ) ) {
					dual_chatbot_log( 'Queue job failed: ' . $e->getMessage() );
				}
			}
		}

		return $processed;
	}

	/**
	 * Create chunks for a document (new simplified job type).
	 *
	 * @param array $payload Job payload with document_id, filename, bot_type, content.
	 * @return void
	 * @throws Exception On processing errors.
	 */
	private static function create_chunks_job( array $payload ): void {
		global $wpdb;

		$doc_id   = absint( $payload['document_id'] ?? 0 );
		$filename = $payload['filename'] ?? '';
		$bot_type = $payload['bot_type'] ?? '';
		$content  = $payload['content'] ?? '';

		if ( ! $doc_id || empty( $content ) ) {
			throw new Exception( 'Invalid payload: missing document_id or content' );
		}

		dual_chatbot_log( "[QUEUE] Processing document {$doc_id} ({$filename})" );

		// Load chunking class
		if ( ! class_exists( 'DCB_Chunking' ) ) {
			require_once plugin_dir_path( __FILE__ ) . 'chunking.php';
		}

		// Create chunks
		$chunks = DCB_Chunking::chunk_text( $content, 1000, 200 );

		if ( empty( $chunks ) ) {
			throw new Exception( 'Failed to create chunks - text may be too short' );
		}

		dual_chatbot_log( "[QUEUE] Created " . count( $chunks ) . " chunks for document {$doc_id}" );

		// Get OpenAI API key
		$api_key = get_option( 'dual_chatbot_openai_api_key', '' );

		if ( empty( $api_key ) ) {
			// No API key - save chunks without embeddings
			dual_chatbot_log( "[QUEUE] No API key - saving chunks without embeddings" );

			foreach ( $chunks as $chunk ) {
				$wpdb->insert(
					$wpdb->prefix . 'rag_chunks',
					array(
						'document_id' => $doc_id,
						'chunk_text'  => $chunk['text'],
						'embedding'   => null,
						'bot_type'    => $bot_type,
						'created_at'  => current_time( 'mysql' ),
					),
					array( '%d', '%s', '%s', '%s', '%s' )
				);
			}

			dual_chatbot_log( "[QUEUE] Saved " . count( $chunks ) . " chunks WITHOUT embeddings" );
			return;
		}

		// OPTIMIZED: Use Batch Embeddings API (up to 2048 chunks in ONE call!)
		$total_chunks = count( $chunks );
		dual_chatbot_log( "[QUEUE] Creating embeddings for {$total_chunks} chunks using BATCH API" );

		// Extract texts for batch processing
		$texts = array_column( $chunks, 'text' );

		try {
			// Call OpenAI Batch Embeddings API - ONE request for ALL chunks!
			$response = wp_remote_post(
				'https://api.openai.com/v1/embeddings',
				array(
					'timeout' => 120, // Longer timeout for large batches
					'headers' => array(
						'Content-Type'  => 'application/json',
						'Authorization' => 'Bearer ' . $api_key,
					),
					'body'    => wp_json_encode(
						array(
							'model' => 'text-embedding-3-small',
							'input' => $texts, // Array of all texts!
						)
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				throw new Exception( 'Batch API error: ' . $response->get_error_message() );
			}

			$body = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( ! isset( $body['data'] ) || ! is_array( $body['data'] ) ) {
				throw new Exception( 'Invalid batch API response structure' );
			}

			$embeddings = $body['data'];

			if ( count( $embeddings ) !== $total_chunks ) {
				throw new Exception( 'Embedding count mismatch: expected ' . $total_chunks . ', got ' . count( $embeddings ) );
			}

			dual_chatbot_log( "[QUEUE] Batch API returned {$total_chunks} embeddings in ONE call!" );

			// Insert all chunks with embeddings
			$processed = 0;
			$failed    = 0;

			foreach ( $embeddings as $item ) {
				$index          = $item['index'];
				$embedding      = $item['embedding'];
				$embedding_json = wp_json_encode( $embedding );

				$insert_result = $wpdb->insert(
					$wpdb->prefix . 'rag_chunks',
					array(
						'document_id' => $doc_id,
						'chunk_text'  => $chunks[ $index ]['text'],
						'embedding'   => $embedding_json,
						'bot_type'    => $bot_type,
						'created_at'  => current_time( 'mysql' ),
					),
					array( '%d', '%s', '%s', '%s', '%s' )
				);

				if ( $insert_result ) {
					$processed++;
				} else {
					$failed++;
					dual_chatbot_log( "[QUEUE] DB insert failed for chunk " . ( $index + 1 ) . ": " . $wpdb->last_error );
				}

				// Log progress every 50 chunks
				if ( ( $processed + $failed ) % 50 === 0 ) {
					dual_chatbot_log( "[QUEUE] Saved: " . ( $processed + $failed ) . "/{$total_chunks} chunks" );
				}
			}

			dual_chatbot_log( "[QUEUE] Completed: {$processed} chunks saved, {$failed} DB errors (doc {$doc_id})" );

			if ( $failed > $total_chunks * 0.5 ) {
				throw new Exception( "More than 50% of chunks failed to save for document {$doc_id}" );
			}

		} catch ( Exception $e ) {
			// Fallback: Save chunks without embeddings
			dual_chatbot_log( "[QUEUE] Batch API failed: " . $e->getMessage() . " - Saving chunks without embeddings" );

			foreach ( $chunks as $chunk ) {
				$wpdb->insert(
					$wpdb->prefix . 'rag_chunks',
					array(
						'document_id' => $doc_id,
						'chunk_text'  => $chunk['text'],
						'embedding'   => null,
						'bot_type'    => $bot_type,
						'created_at'  => current_time( 'mysql' ),
					),
					array( '%d', '%s', '%s', '%s', '%s' )
				);
			}

			throw new Exception( "Batch embedding failed for document {$doc_id}: " . $e->getMessage() );
		}
	}

	/**
	 * Process an upload job.
	 *
	 * @param array $payload Job payload.
	 * @return void
	 * @throws Exception On processing errors.
	 */
	private static function process_upload_job( array $payload ): void {
		global $wpdb;

		$doc_id = absint( $payload['doc_id'] ?? 0 );

		if ( ! $doc_id ) {
			throw new Exception( 'Invalid doc_id in payload' );
		}

		// Get document.
		$doc = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}dcb_docs WHERE id = %d",
				$doc_id
			)
		);

		if ( ! $doc ) {
			throw new Exception( 'Document not found: ' . $doc_id );
		}

		// Get extractors.
		$extractors = self::get_extractors();
		$extractor  = null;

		foreach ( $extractors as $ext ) {
			if ( $ext->supports( $doc->mime ) ) {
				$extractor = $ext;
				break;
			}
		}

		if ( ! $extractor ) {
			throw new Exception( 'No extractor available for MIME type: ' . $doc->mime );
		}

		// Extract text.
		$extracted = $extractor->extract( $doc->source_path );

		if ( empty( $extracted ) ) {
			throw new Exception( 'No text extracted from document' );
		}

		$full_text = '';
		foreach ( $extracted as $item ) {
			$full_text .= $item['text'] . "\n";
		}

		// Normalize.
		$full_text = DCB_Text_Chunker::normalize( $full_text );

		// Chunk.
		$chunk_size    = (int) get_option( 'dcb_chunk_size', DCB_Config::DEFAULT_CHUNK_SIZE );
		$chunk_overlap = (int) get_option( 'dcb_chunk_overlap', DCB_Config::DEFAULT_CHUNK_OVERLAP );
		$chunks        = DCB_Text_Chunker::chunk( $full_text, $chunk_size, $chunk_overlap );

		// Store chunks.
		$chunk_ids = array();
		foreach ( $chunks as $seq => $chunk_text ) {
			$meta = DCB_Text_Chunker::create_meta(
				$doc->bot,
				$doc->subscope ?? '',
				$doc->title,
				$seq
			);

			$wpdb->insert(
				$wpdb->prefix . 'dcb_chunks',
				array(
					'doc_id'      => $doc_id,
					'seq'         => $seq,
					'text'        => $chunk_text,
					'meta_json'   => wp_json_encode( $meta ),
					'visibility'  => $doc->visibility ?? 'public',
					'token_count' => DCB_Text_Chunker::estimate_tokens( $chunk_text ),
					'created_at'  => current_time( 'mysql', true ),
				),
				array( '%d', '%d', '%s', '%s', '%s', '%d', '%s' )
			);

			$chunk_ids[] = $wpdb->insert_id;
		}

		// Generate embeddings.
		$provider = self::get_embeddings_provider();
		$texts    = array_values( $chunks );

		$embeddings = $provider->embed( $texts );

		// Store embeddings.
		$namespace = self::build_namespace( $doc->bot, $doc->subscope ?? '' );
		$store     = self::get_index_store();

		$vectors = array();
		foreach ( $embeddings as $i => $embedding ) {
			$vectors[] = array(
				'chunk_id' => $chunk_ids[ $i ],
				'vector'   => $embedding,
			);
		}

		$store->upsert( $vectors, $namespace );

		// Update document status.
		$wpdb->update(
			$wpdb->prefix . 'dcb_docs',
			array(
				'status'     => 'processed',
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $doc_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Reindex a document.
	 *
	 * @param array $payload Job payload.
	 * @return void
	 * @throws Exception On processing errors.
	 */
	private static function reindex_doc_job( array $payload ): void {
		global $wpdb;

		$doc_id = absint( $payload['doc_id'] ?? 0 );

		if ( ! $doc_id ) {
			throw new Exception( 'Invalid doc_id in payload' );
		}

		// Get document.
		$doc = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}dcb_docs WHERE id = %d",
				$doc_id
			)
		);

		if ( ! $doc ) {
			throw new Exception( 'Document not found: ' . $doc_id );
		}

		// Delete existing chunks and embeddings.
		$namespace = self::build_namespace( $doc->bot, $doc->subscope ?? '' );
		$store     = self::get_index_store();
		$store->delete_by_doc( $doc_id, $namespace );

		$wpdb->delete(
			$wpdb->prefix . 'dcb_chunks',
			array( 'doc_id' => $doc_id ),
			array( '%d' )
		);

		// Mark as queued.
		$wpdb->update(
			$wpdb->prefix . 'dcb_docs',
			array(
				'status'     => 'queued',
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $doc_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		// Process as new upload.
		self::process_upload_job( array( 'doc_id' => $doc_id ) );
	}

	/**
	 * Build namespace string.
	 *
	 * @param string $bot      Bot type.
	 * @param string $subscope Subscope.
	 * @return string Namespace string.
	 */
	private static function build_namespace( string $bot, string $subscope ): string {
		$prefix = get_option( 'dcb_index_namespace_prefix', 'site_1_' );

		if ( 'members' === $bot && ! empty( $subscope ) ) {
			return $prefix . 'members:' . $subscope;
		}

		return $prefix . $bot;
	}

	/**
	 * Get embeddings provider.
	 *
	 * @return \DualChatbot\Embeddings\ProviderInterface Provider instance.
	 */
	private static function get_embeddings_provider() {
		$api_key = get_option( 'dcb_provider_key', '' );

		if ( empty( $api_key ) ) {
			// Fall back to existing OpenAI key.
			$api_key = get_option( 'dual_chatbot_openai_api_key', '' );
		}

		$provider = new \DualChatbot\Embeddings\OpenAIEmbeddingsProvider( $api_key );

		return apply_filters( 'dcb_embeddings_provider', $provider );
	}

	/**
	 * Get index store.
	 *
	 * @return \DualChatbot\Index\StoreInterface Store instance.
	 */
	private static function get_index_store() {
		$store = new \DualChatbot\Index\LocalSqlIndexStore();
		return apply_filters( 'dcb_index_store', $store );
	}

	/**
	 * Get extractors.
	 *
	 * @return array Array of ExtractorInterface instances.
	 */
	private static function get_extractors(): array {
		$extractors = array(
			new \DualChatbot\Extract\SimplePDFExtractor(),
			new \DualChatbot\Extract\BasicTextExtractor(),
		);

		return apply_filters( 'dcb_extractors', $extractors );
	}

	/**
	 * Regenerate embeddings for a batch of chunks.
	 * OPTIMIZED: Uses OpenAI batch API - ONE request for ALL chunks!
	 *
	 * @param array $payload Job payload containing chunk_ids.
	 * @throws Exception If embedding generation fails.
	 */
	private static function regenerate_embeddings_job( array $payload ): void {
		if ( empty( $payload['chunk_ids'] ) || ! is_array( $payload['chunk_ids'] ) ) {
			throw new Exception( 'Missing or invalid chunk_ids in payload' );
		}

		global $wpdb;
		$chunks_table = $wpdb->prefix . 'rag_chunks';
		$chunk_ids = $payload['chunk_ids'];

		error_log( '[DCB Queue] Regenerating embeddings for ' . count( $chunk_ids ) . ' chunks (BATCH MODE)' );

		// Get OpenAI API key
		$api_key = get_option( 'dual_chatbot_openai_api_key' );
		if ( empty( $api_key ) ) {
			throw new Exception( 'OpenAI API key not configured' );
		}

		// Fetch all chunk texts in ONE query
		$placeholders = implode( ',', array_fill( 0, count( $chunk_ids ), '%d' ) );
		$chunks_data = $wpdb->get_results( 
			$wpdb->prepare(
				"SELECT id, chunk_text FROM {$chunks_table} WHERE id IN ({$placeholders})",
				...$chunk_ids
			),
			ARRAY_A
		);

		if ( empty( $chunks_data ) ) {
			error_log( '[DCB Queue] No chunks found' );
			return;
		}

		// Prepare texts array for batch embedding
		$texts = [];
		$id_map = [];
		foreach ( $chunks_data as $chunk ) {
			if ( !empty( $chunk['chunk_text'] ) ) {
				$texts[] = $chunk['chunk_text'];
				$id_map[] = $chunk['id'];
			}
		}

		if ( empty( $texts ) ) {
			return;
		}

		// BATCH API CALL: ALL texts in ONE request! (up to 2048 chunks)
		$response = wp_remote_post( 'https://api.openai.com/v1/embeddings', [
			'timeout' => 60,
			'headers' => [
				'Content-Type' => 'application/json',
				'Authorization' => 'Bearer ' . $api_key,
			],
			'body' => json_encode( [
				'model' => 'text-embedding-3-small',
				'input' => $texts, // Array instead of single string!
			] ),
		] );

		if ( is_wp_error( $response ) ) {
			throw new Exception( 'Batch API error: ' . $response->get_error_message() );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! isset( $body['data'] ) || ! is_array( $body['data'] ) ) {
			throw new Exception( 'Invalid batch response' );
		}

		// Update all chunks
		$success = 0;
		$failed = 0;

		foreach ( $body['data'] as $item ) {
			$index = $item['index'];
			$embedding = $item['embedding'];
			$chunk_id = $id_map[$index];

			$updated = $wpdb->update(
				$chunks_table,
				[ 'embedding' => json_encode( $embedding ) ],
				[ 'id' => $chunk_id ],
				[ '%s' ],
				[ '%d' ]
			);

			if ( $updated === false ) {
				$failed++;
			} else {
				$success++;
			}
		}

		error_log( "[DCB Queue] Batch done: {$success}/{$failed} - ONE API CALL for " . count($texts) . " chunks!" );

		if ( $failed > 0 && $success === 0 ) {
			throw new Exception( "All {$failed} chunks failed" );
		}
	}
}

/**
 * Register CRON hook.
 */
add_action(
	'dcb_process_queue',
	function () {
		DCB_Queue_Worker::process_queue( 5 );
	}
);

/**
 * Schedule CRON event.
 */
function dcb_schedule_queue_processing() {
	if ( ! wp_next_scheduled( 'dcb_process_queue' ) ) {
		// Schedule every 5 minutes for faster processing
		wp_schedule_event( time(), 'dcb_5min', 'dcb_process_queue' );
	}
}
add_action( 'init', 'dcb_schedule_queue_processing' );

/**
 * Add custom 5-minute cron schedule.
 *
 * @param array $schedules Existing schedules.
 * @return array Modified schedules.
 */
function dcb_add_cron_schedules( $schedules ) {
	$schedules['dcb_5min'] = array(
		'interval' => 300, // 5 minutes in seconds
		'display'  => __( 'Alle 5 Minuten (DCB Queue)', 'dual-chatbot' ),
	);
	return $schedules;
}
add_filter( 'cron_schedules', 'dcb_add_cron_schedules' );
