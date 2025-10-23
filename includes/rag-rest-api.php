<?php
/**
 * RAG REST API endpoints for Dual Chatbot Plugin.
 *
 * @package DualChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/queue-worker.php';

/**
 * RAG REST API class.
 */
class DCB_RAG_Rest_API {
	/**
	 * REST namespace.
	 */
	const NAMESPACE = 'dual-chatbot/v1';

	/**
	 * Get singleton instance.
	 *
	 * @return self
	 */
	public static function get_instance() {
		static $instance = null;
		if ( null === $instance ) {
			$instance = new self();
		}
		return $instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		// Upload endpoint.
		register_rest_route(
			self::NAMESPACE,
			'/upload',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_upload' ),
				'permission_callback' => array( $this, 'check_upload_permission' ),
			)
		);

		// Get documents.
		register_rest_route(
			self::NAMESPACE,
			'/docs',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'handle_get_docs' ),
				'permission_callback' => array( $this, 'check_upload_permission' ),
			)
		);

		// Delete document.
		register_rest_route(
			self::NAMESPACE,
			'/doc/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'handle_delete_doc' ),
				'permission_callback' => array( $this, 'check_upload_permission' ),
			)
		);

		// Reindex.
		register_rest_route(
			self::NAMESPACE,
			'/reindex',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_reindex' ),
				'permission_callback' => array( $this, 'check_upload_permission' ),
			)
		);

		// Query.
		register_rest_route(
			self::NAMESPACE,
			'/query',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_query' ),
				'permission_callback' => array( $this, 'check_query_permission' ),
			)
		);

		// Suggestions (FAQ only).
		register_rest_route(
			self::NAMESPACE,
			'/suggestions',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'handle_suggestions' ),
				'permission_callback' => '__return_true',
			)
		);

		// Process queue manually.
		register_rest_route(
			self::NAMESPACE,
			'/process-queue',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_process_queue' ),
				'permission_callback' => array( $this, 'check_upload_permission' ),
			)
		);
	}

	/**
	 * Check upload permission.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool|WP_Error
	 */
	public function check_upload_permission( $request ) {
		// Admins have full access
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		$bot = $request->get_param( 'bot' );

		if ( 'faq' === $bot && current_user_can( 'dcb_manage_faq' ) ) {
			return true;
		}

		if ( 'members' === $bot && current_user_can( 'dcb_manage_members' ) ) {
			return true;
		}

		return new WP_Error(
			'dcb_forbidden',
			__( 'Unzureichende Berechtigungen.', 'dual-chatbot' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Check query permission.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool|WP_Error
	 */
	public function check_query_permission( $request ) {
		$bot = $request->get_param( 'bot' );

		// FAQ is public but requires nonce and rate limit.
		if ( 'faq' === $bot ) {
			$nonce = $request->get_header( 'X-WP-Nonce' );
			if ( ! $nonce || ! wp_verify_nonce( $nonce, 'dcb_faq_query' ) ) {
				return new WP_Error(
					'dcb_invalid_nonce',
					__( 'Ungültiger Nonce.', 'dual-chatbot' ),
					array( 'status' => 403 )
				);
			}

			// Rate limit check.
			$ip    = $this->get_client_ip();
			$limit = (int) get_option( 'dcb_rate_limit_faq', 20 );

			if ( ! $this->rate_limit_check( $ip, $limit ) ) {
				return new WP_Error(
					'dcb_rate_limited',
					__( 'Zu viele Anfragen. Bitte versuchen Sie es später erneut.', 'dual-chatbot' ),
					array( 'status' => 429 )
				);
			}

			return true;
		}

		// Members requires authentication and capability.
		if ( 'members' === $bot ) {
			if ( ! is_user_logged_in() ) {
				return new WP_Error(
					'dcb_not_logged_in',
					__( 'Anmeldung erforderlich.', 'dual-chatbot' ),
					array( 'status' => 401 )
				);
			}

			if ( ! current_user_can( 'dcb_members_access' ) ) {
				return new WP_Error(
					'dcb_forbidden',
					__( 'Unzureichende Berechtigungen.', 'dual-chatbot' ),
					array( 'status' => 403 )
				);
			}

			// Check subscope access.
			$subscope = $request->get_param( 'subscope' );
			if ( $subscope && ! $this->check_subscope_access( $subscope ) ) {
				return new WP_Error(
					'dcb_subscope_denied',
					__( 'Dieser Inhalt ist nur für Mitglieder der Stufe verfügbar.', 'dual-chatbot' ),
					array( 'status' => 403 )
				);
			}

			return true;
		}

		return new WP_Error(
			'dcb_invalid_bot',
			__( 'Ungültiger Bot-Typ.', 'dual-chatbot' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * Handle file upload.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_upload( $request ) {
		global $wpdb;

		$bot        = sanitize_text_field( $request->get_param( 'bot' ) );
		
		// Map frontend bot names to internal bot_type values
		// Frontend uses 'advisor' but database uses 'members'
		$bot_type_map = array(
			'advisor' => 'members',
			'faq'     => 'faq',
		);
		$bot_type = isset( $bot_type_map[ $bot ] ) ? $bot_type_map[ $bot ] : $bot;
		
		$subscope   = sanitize_text_field( $request->get_param( 'subscope' ) );
	$visibility = sanitize_text_field( $request->get_param( 'visibility' ) );
	$files      = $request->get_file_params();
	
	// Validate visibility parameter.
	if ( ! in_array( $visibility, array( 'public', 'members' ), true ) ) {
		// Default visibility based on bot type
		$visibility = ( $bot_type === 'members' ) ? 'members' : 'public';
	}		// Check for both 'file' and 'file[]' (array notation from FormData)
		$file_key = null;
		if ( ! empty( $files['file'] ) ) {
			$file_key = 'file';
		} elseif ( ! empty( $files['file_0'] ) ) {
			// FormData with file[] creates file_0, file_1, etc.
			$file_key = 'file_array';
		}

		if ( ! $file_key ) {
			return new WP_Error(
				'dcb_no_file',
				__( 'Keine Datei hochgeladen.', 'dual-chatbot' ),
				array( 'status' => 400 )
			);
		}

		// Support multiple files: Check if 'file' is an array (multiple) or single file.
		$uploaded_files = array();
		
		if ( $file_key === 'file_array' ) {
			// FormData with file[] creates file_0, file_1, file_2, etc.
			$i = 0;
			while ( isset( $files[ 'file_' . $i ] ) ) {
				$uploaded_files[] = $files[ 'file_' . $i ];
				$i++;
			}
		} elseif ( isset( $files['file']['name'] ) && is_array( $files['file']['name'] ) ) {
			// Multiple files: Restructure array.
			$file_count = count( $files['file']['name'] );
			for ( $i = 0; $i < $file_count; $i++ ) {
				$uploaded_files[] = array(
					'name'     => $files['file']['name'][ $i ],
					'type'     => $files['file']['type'][ $i ],
					'tmp_name' => $files['file']['tmp_name'][ $i ],
					'error'    => $files['file']['error'][ $i ],
					'size'     => $files['file']['size'][ $i ],
				);
			}
		} else {
			// Single file.
			$uploaded_files[] = $files['file'];
		}

		$uploaded_docs = array();
		$errors        = array();
		
		// CRITICAL: Process only first file to avoid timeout/memory issues
		// Multiple files should be uploaded one by one
		if ( count( $uploaded_files ) > 1 ) {
			dual_chatbot_log( "[UPLOAD] Multiple files detected (" . count( $uploaded_files ) . "), processing only first file to avoid timeout" );
			$uploaded_files = array( $uploaded_files[0] );
		}

		foreach ( $uploaded_files as $file ) {
			$filename = sanitize_file_name( $file['name'] );

			// Validate MIME type - Allow PDF, DOCX, TXT, MD, CSV
			$allowed_mimes = array(
				'application/pdf',
				'application/vnd.openxmlformats-officedocument.wordprocessingml.document', // .docx
				'application/msword', // .doc
				'text/plain',
				'text/markdown',
				'text/csv',
			);
			
			$file_type = wp_check_filetype( $file['name'] );
			
			// Additional check for PDF extension if MIME detection fails
			$file_ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
			if ( $file_ext === 'pdf' ) {
				$file_type['type'] = 'application/pdf';
			}

			if ( ! in_array( $file_type['type'], $allowed_mimes, true ) ) {
				$errors[] = sprintf(
					/* translators: 1: filename, 2: detected file type */
					__( '%1$s: Dateityp nicht erlaubt (%2$s)', 'dual-chatbot' ),
					$filename,
					$file_type['type'] ?: $file_ext
				);
				continue;
			}

			// Validate file size (default 10 MB, can be increased for PDFs)
			$max_size_mb = 10; // 10 MB default
			$max_size    = $max_size_mb * 1024 * 1024;
			
			if ( $file['size'] > $max_size ) {
				$errors[] = sprintf(
					/* translators: 1: filename, 2: file size in MB, 3: max allowed size in MB */
					__( '%1$s: Datei zu groß (%2$.2f MB, max. %3$d MB)', 'dual-chatbot' ),
					$filename,
					$file['size'] / 1024 / 1024,
					$max_size_mb
				);
				continue;
			}

			// Save file.
			$upload_dir = wp_upload_dir();
			$target_dir = trailingslashit( $upload_dir['basedir'] ) . 'dual-chatbot/';

			if ( ! file_exists( $target_dir ) ) {
				wp_mkdir_p( $target_dir );
			}

			$target_path = $target_dir . $filename;

			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! @move_uploaded_file( $file['tmp_name'], $target_path ) ) {
				$errors[] = sprintf(
					/* translators: %s: filename */
					__( '%s: Fehler beim Speichern', 'dual-chatbot' ),
					$filename
				);
				continue;
			}

			// Calculate hash.
			$hash = hash_file( 'sha256', $target_path );

			// Check for duplicate.
			$existing = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$wpdb->prefix}chatbot_knowledge WHERE title = %s",
					$filename
				)
			);

			if ( $existing ) {
				wp_delete_file( $target_path );
				$errors[] = sprintf(
					/* translators: %s: filename */
					__( '%s: Duplikat (bereits hochgeladen)', 'dual-chatbot' ),
					$filename
				);
				continue;
			}

			// Extract text content based on file type.
			$content = '';
			$file_ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
			
			if ( $file_ext === 'pdf' ) {
				// Try multiple methods to extract PDF text
				$content = $this->extract_pdf_text( $target_path );
				
				if ( empty( $content ) || trim( $content ) === '' ) {
					wp_delete_file( $target_path );
					$errors[] = sprintf(
						/* translators: %s: filename */
						__( '%s: PDF-Text konnte nicht extrahiert werden (geschützt oder gescannt?)', 'dual-chatbot' ),
						$filename
					);
					continue;
				}
			} else {
				// For text files, read directly
				$content = file_get_contents( $target_path );
			}
			
			// Insert document record into chatbot_knowledge.
			$insert_result = $wpdb->insert(
				$wpdb->prefix . 'chatbot_knowledge',
				array(
					'title'       => $filename,
					'content'     => $content,
					'bot_type'    => $bot_type,
					'visibility'  => $visibility,
					'uploaded_at' => current_time( 'mysql' ),
				),
				array( '%s', '%s', '%s', '%s', '%s' )
			);

			if ( ! $insert_result ) {
				wp_delete_file( $target_path );
				$errors[] = sprintf(
					/* translators: %s: filename */
					__( '%s: Datenbankfehler (%s)', 'dual-chatbot' ),
					$filename,
					$wpdb->last_error
				);
				dual_chatbot_log( "[UPLOAD ERROR] DB insert failed for {$filename}: " . $wpdb->last_error );
				continue;
			}

			$doc_id = $wpdb->insert_id;
			
			if ( ! $doc_id || $doc_id === 0 ) {
				wp_delete_file( $target_path );
				$errors[] = sprintf(
					/* translators: %s: filename */
					__( '%s: Dokument-ID konnte nicht abgerufen werden', 'dual-chatbot' ),
					$filename
				);
				dual_chatbot_log( "[UPLOAD ERROR] Invalid doc_id for {$filename}" );
				continue;
			}
			
			dual_chatbot_log( "[UPLOAD] Document {$doc_id} created: {$filename}" );
			
			// CRITICAL FIX: Queue document for BACKGROUND processing to prevent browser timeout
			// Upload returns immediately, chunks are created asynchronously
			try {
				// Create background job for chunk processing
				$job_data = array(
					'document_id' => $doc_id,
					'filename'    => $filename,
					'bot_type'    => $bot_type,
					'content'     => $content, // Pass content to avoid re-reading
				);
				
				$queue_result = $wpdb->insert(
					$wpdb->prefix . 'dcb_queue',
					array(
						'job_type'     => 'create_chunks',
						'payload_json' => wp_json_encode( $job_data ),
						'status'       => 'pending',
						'created_at'   => current_time( 'mysql' ),
					),
					array( '%s', '%s', '%s', '%s' )
				);
				
				if ( $queue_result ) {
					$job_id = $wpdb->insert_id;
					dual_chatbot_log( "[UPLOAD] Document {$doc_id} queued for processing (job {$job_id})" );
					
					// Trigger immediate background processing
					$this->trigger_background_processing();
				} else {
					dual_chatbot_log( "[UPLOAD ERROR] Failed to create queue job for {$doc_id}: " . $wpdb->last_error );
				}
				
				// Clean up temp file immediately to free space
				if ( file_exists( $target_path ) ) {
					wp_delete_file( $target_path );
				}
				
			} catch ( Exception $e ) {
				dual_chatbot_log( "[UPLOAD ERROR] Failed to queue document {$doc_id} ({$filename}): " . $e->getMessage() );
				$errors[] = sprintf(
					/* translators: 1: filename, 2: error message */
					__( '%1$s: Konnte nicht verarbeitet werden (%2$s)', 'dual-chatbot' ),
					$filename,
					$e->getMessage()
				);
			}

			$uploaded_docs[] = array(
				'doc_id'   => $doc_id,
				'filename' => $filename,
			);
		} // End foreach.

		// Return summary.
		if ( empty( $uploaded_docs ) && ! empty( $errors ) ) {
			return new WP_Error(
				'dcb_upload_failed',
				implode( ' ', $errors ),
				array( 'status' => 400 )
			);
		}

		$message = sprintf(
			/* translators: %d: number of files */
			__( '%d Datei(en) erfolgreich hochgeladen und zur Verarbeitung eingereiht.', 'dual-chatbot' ),
			count( $uploaded_docs )
		);

		if ( ! empty( $errors ) ) {
			$message .= ' ' . __( 'Einige Dateien wurden übersprungen: ', 'dual-chatbot' ) . implode( ' ', $errors );
		}
		
		// Add processing info
		$message .= ' ' . __( 'Die Chunks werden im Hintergrund erstellt. Bitte aktualisieren Sie die Seite in 30-60 Sekunden.', 'dual-chatbot' );

		return new WP_REST_Response(
			array(
				'success'      => true,
				'uploaded'     => $uploaded_docs,
				'count'        => count( $uploaded_docs ),
				'errors'       => $errors,
				'message'      => $message,
				'processing'   => true, // Flag für Frontend
				'status'       => 'queued', // Status
			),
			201
		);
	}

	/**
	 * Get documents.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function handle_get_docs( $request ) {
		global $wpdb;

		$bot      = sanitize_text_field( $request->get_param( 'bot' ) );
		
		// Map frontend bot names to internal bot_type values
		// Frontend uses 'advisor' but database uses 'members'
		$bot_type_map = array(
			'advisor' => 'members',
			'faq'     => 'faq',
		);
		$bot_type = isset( $bot_type_map[ $bot ] ) ? $bot_type_map[ $bot ] : $bot;
		
		$subscope = sanitize_text_field( $request->get_param( 'subscope' ) );
		$page     = max( 1, (int) $request->get_param( 'paged' ) );
		$per_page = 20;
		$offset   = ( $page - 1 ) * $per_page;
		$search   = sanitize_text_field( $request->get_param( 's' ) );

		$where = array();
		$args  = array();

		// Filter by bot_type if specified
		if ( $bot_type ) {
			$where[] = 'bot_type = %s';
			$args[]  = $bot_type;
		}

		if ( $search ) {
			$where[] = 'title LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( $search ) . '%';
		}

		$where_sql = ! empty( $where ) ? 'WHERE ' . implode( ' AND ', $where ) : '';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$docs = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT k.*, 
					(SELECT COUNT(*) FROM {$wpdb->prefix}rag_chunks WHERE document_id = k.id) as chunks_count
				FROM {$wpdb->prefix}chatbot_knowledge k
				{$where_sql}
				ORDER BY k.uploaded_at DESC
				LIMIT %d OFFSET %d",
				array_merge( $args, array( $per_page, $offset ) )
			)
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}chatbot_knowledge {$where_sql}",
				$args
			)
		);

		return new WP_REST_Response(
			array(
				'docs'       => $docs,
				'total'      => (int) $total,
				'page'       => $page,
				'per_page'   => $per_page,
				'total_pages' => ceil( $total / $per_page ),
			)
		);
	}

	/**
	 * Delete a document.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_delete_doc( $request ) {
		global $wpdb;

		$doc_id = absint( $request->get_param( 'id' ) );

		// Get document from chatbot_knowledge table.
		$doc = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}chatbot_knowledge WHERE id = %d",
				$doc_id
			)
		);

		if ( ! $doc ) {
			return new WP_Error(
				'dcb_doc_not_found',
				__( 'Dokument nicht gefunden.', 'dual-chatbot' ),
				array( 'status' => 404 )
			);
		}

		// Delete pending queue jobs for this document.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}chatbot_queue 
				 WHERE job_type IN ('process_upload', 'reindex_doc') 
				 AND payload LIKE %s",
				'%"document_id":' . $doc_id . '%'
			)
		);

		// Delete chunks from rag_chunks table.
		$wpdb->delete(
			$wpdb->prefix . 'rag_chunks',
			array( 'document_id' => $doc_id ),
			array( '%d' )
		);

		// Delete document from chatbot_knowledge table.
		$wpdb->delete(
			$wpdb->prefix . 'chatbot_knowledge',
			array( 'id' => $doc_id ),
			array( '%d' )
		);

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Dokument erfolgreich gelöscht.', 'dual-chatbot' ),
			)
		);
	}

	/**
	 * Reindex documents.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function handle_reindex( $request ) {
		global $wpdb;

		$doc_id   = absint( $request->get_param( 'doc_id' ) );
		$bot      = sanitize_text_field( $request->get_param( 'bot' ) );
		$subscope = sanitize_text_field( $request->get_param( 'subscope' ) );

		$jobs_added = 0;

		if ( $doc_id ) {
			// Reindex single document.
			$wpdb->insert(
				$wpdb->prefix . 'dcb_queue',
				array(
					'job_type'     => 'reindex_doc',
					'payload_json' => wp_json_encode( array( 'doc_id' => $doc_id ) ),
					'status'       => 'pending',
					'scheduled_at' => current_time( 'mysql', true ),
					'updated_at'   => current_time( 'mysql', true ),
				),
				array( '%s', '%s', '%s', '%s', '%s' )
			);

			$jobs_added = 1;
		} elseif ( $bot ) {
			// Reindex all documents for bot/subscope.
			$where = array( 'bot = %s' );
			$args  = array( $bot );

			if ( $subscope ) {
				$where[] = 'subscope = %s';
				$args[]  = $subscope;
			}

			$where_sql = implode( ' AND ', $where );

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$docs = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id FROM {$wpdb->prefix}dcb_docs WHERE {$where_sql}",
					$args
				)
			);

			foreach ( $docs as $doc ) {
				$wpdb->insert(
					$wpdb->prefix . 'dcb_queue',
					array(
						'job_type'     => 'reindex_doc',
						'payload_json' => wp_json_encode( array( 'doc_id' => $doc->id ) ),
						'status'       => 'pending',
						'scheduled_at' => current_time( 'mysql', true ),
						'updated_at'   => current_time( 'mysql', true ),
					),
					array( '%s', '%s', '%s', '%s', '%s' )
				);

				$jobs_added++;
			}
		}

		return new WP_REST_Response(
			array(
				'success'    => true,
				'jobs_added' => $jobs_added,
				'message'    => sprintf(
					// translators: %d is the number of reindex jobs.
					__( '%d Reindex-Jobs hinzugefügt.', 'dual-chatbot' ),
					$jobs_added
				),
			)
		);
	}

	/**
	 * Handle query (RAG retrieval + generation).
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_query( $request ) {
		// This is a placeholder - full implementation would integrate with chat model.
		return new WP_REST_Response(
			array(
				'answer'      => __( 'RAG-Antwort wird hier generiert.', 'dual-chatbot' ),
				'sources'     => array(),
				'suggestions' => array(),
			)
		);
	}

	/**
	 * Get FAQ suggestions.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function handle_suggestions( $request ) {
		// Placeholder implementation.
		return new WP_REST_Response(
			array(
				'suggestions' => array(
					__( 'Wie funktioniert die Mitgliedschaft?', 'dual-chatbot' ),
					__( 'Welche Leistungen sind enthalten?', 'dual-chatbot' ),
					__( 'Wie kann ich mein Passwort zurücksetzen?', 'dual-chatbot' ),
				),
			)
		);
	}

	/**
	 * Process queue manually.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function handle_process_queue( $request ) {
		$limit = absint( $request->get_param( 'limit' ) ) ?: 10;

		// Process queue jobs.
		$processed = DCB_Queue_Worker::process_queue( $limit );

		return new WP_REST_Response(
			array(
				'success'   => true,
				'processed' => $processed,
				'message'   => sprintf(
					/* translators: %d: number of processed jobs */
					__( '%d Queue-Jobs verarbeitet.', 'dual-chatbot' ),
					$processed
				),
			)
		);
	}

	/**
	 * Extract text from PDF file using multiple fallback methods.
	 *
	 * @param string $file_path Path to PDF file.
	 * @return string Extracted text.
	 */
	private function extract_pdf_text( string $file_path ): string {
		// Method 1: Try PHP PDF library first (most reliable)
		if ( file_exists( __DIR__ . '/../vendor/autoload.php' ) ) {
			$text = $this->extract_pdf_text_library( $file_path );
			if ( ! empty( $text ) && $this->is_valid_text( $text ) ) {
				dual_chatbot_log( '[PDF] Extracted via library: ' . strlen( $text ) . ' chars' );
				return $text;
			}
		}
		
		// Method 2: Try pdftotext command line tool
		if ( function_exists( 'shell_exec' ) ) {
			$which_result = @shell_exec( 'which pdftotext 2>&1' );
			if ( ! empty( $which_result ) && strpos( $which_result, 'pdftotext' ) !== false ) {
				$text = @shell_exec( 'pdftotext -layout ' . escapeshellarg( $file_path ) . ' - 2>&1' );
				if ( ! empty( $text ) && $this->is_valid_text( $text ) ) {
					dual_chatbot_log( '[PDF] Extracted via pdftotext: ' . strlen( $text ) . ' chars' );
					return $text;
				}
			}
		}
		
		// Method 3: Try simple text extraction from PDF binary (last resort)
		$text = $this->extract_pdf_text_simple( $file_path );
		if ( ! empty( $text ) && $this->is_valid_text( $text ) ) {
			dual_chatbot_log( '[PDF] Extracted via simple method: ' . strlen( $text ) . ' chars' );
			return $text;
		}
		
		dual_chatbot_log( '[PDF] All extraction methods failed for: ' . basename( $file_path ) );
		return '';
	}

	/**
	 * Check if extracted text is valid (not binary garbage).
	 *
	 * @param string $text Text to validate.
	 * @return bool True if valid text.
	 */
	private function is_valid_text( string $text ): bool {
		if ( empty( $text ) || strlen( trim( $text ) ) < 50 ) {
			return false;
		}
		
		// Count printable ASCII characters vs total
		$printable = 0;
		$total = strlen( $text );
		
		for ( $i = 0; $i < min( $total, 1000 ); $i++ ) {
			$char = ord( $text[ $i ] );
			// Printable ASCII (32-126), newline (10), carriage return (13), tab (9)
			// Plus common UTF-8 high bytes (128-255)
			if ( ( $char >= 32 && $char <= 126 ) || $char === 10 || $char === 13 || $char === 9 || $char >= 128 ) {
				$printable++;
			}
		}
		
		// At least 80% should be printable
		$ratio = $printable / min( $total, 1000 );
		
		if ( $ratio < 0.8 ) {
			dual_chatbot_log( "[PDF] Invalid text detected: only {$ratio}% printable characters" );
			return false;
		}
		
		return true;
	}

	/**
	 * Simple PDF text extraction by reading binary and finding text objects.
	 * This is a basic fallback that works for simple PDFs.
	 *
	 * @param string $file_path Path to PDF file.
	 * @return string Extracted text.
	 */
	private function extract_pdf_text_simple( string $file_path ): string {
		$content = file_get_contents( $file_path );
		if ( empty( $content ) ) {
			return '';
		}
		
		// Basic PDF text extraction via regex
		// Look for text between BT (BeginText) and ET (EndText) operators
		$text = '';
		
		// Method 1: Extract from text objects
		if ( preg_match_all( '/BT\s+(.*?)\s+ET/s', $content, $matches ) ) {
			foreach ( $matches[1] as $match ) {
				// Extract text from Tj, TJ operators
				if ( preg_match_all( '/\((.*?)\)/s', $match, $text_matches ) ) {
					foreach ( $text_matches[1] as $text_match ) {
						$decoded = $this->decode_pdf_string( $text_match );
						if ( ! empty( $decoded ) ) {
							$text .= $decoded . ' ';
						}
					}
				}
			}
		}
		
		// Method 2: Look for strings in parentheses (alternative approach)
		if ( empty( $text ) || strlen( $text ) < 100 ) {
			if ( preg_match_all( '/\(([^)]+)\)/s', $content, $matches ) ) {
				foreach ( $matches[1] as $match ) {
					$decoded = $this->decode_pdf_string( $match );
					if ( strlen( $decoded ) > 2 ) {
						$text .= $decoded . ' ';
					}
				}
			}
		}
		
		// Clean up
		$text = preg_replace( '/\s+/', ' ', $text );
		$text = trim( $text );
		
		return $text;
	}

	/**
	 * Decode PDF string encoding.
	 *
	 * @param string $str PDF string.
	 * @return string Decoded string.
	 */
	private function decode_pdf_string( string $str ): string {
		// Handle octal escape sequences
		$str = preg_replace_callback(
			'/\\\\(\d{3})/',
			function( $matches ) {
				return chr( octdec( $matches[1] ) );
			},
			$str
		);
		
		// Handle common escape sequences
		$str = str_replace(
			array( '\\n', '\\r', '\\t', '\\(', '\\)', '\\\\' ),
			array( "\n", "\r", "\t", '(', ')', '\\' ),
			$str
		);
		
		// Remove non-printable characters but keep German umlauts
		$str = preg_replace( '/[^\x20-\x7E\xC0-\xFF]/', '', $str );
		
		return $str;
	}

	/**
	 * Extract text using PDF library (if available).
	 *
	 * @param string $file_path Path to PDF file.
	 * @return string Extracted text.
	 */
	private function extract_pdf_text_library( string $file_path ): string {
		try {
			// Try Smalot PDF Parser (composer require smalot/pdfparser)
			if ( file_exists( __DIR__ . '/../vendor/autoload.php' ) ) {
				require_once __DIR__ . '/../vendor/autoload.php';
				
				if ( class_exists( '\Smalot\PdfParser\Parser' ) ) {
					$parser = new \Smalot\PdfParser\Parser();
					$pdf = $parser->parseFile( $file_path );
					$text = $pdf->getText();
					
					// Clean up extra whitespace
					$text = preg_replace( '/\s+/', ' ', $text );
					$text = trim( $text );
					
					dual_chatbot_log( '[PDF] Smalot parser extracted: ' . strlen( $text ) . ' chars' );
					return $text;
				}
			}
		} catch ( \Exception $e ) {
			dual_chatbot_log( '[PDF] Library extraction failed: ' . $e->getMessage() );
		}
		
		return '';
	}

	/**
	 * Create an embedding for a text using OpenAI API.
	 *
	 * @param string $text Text to create embedding for.
	 * @param string $api_key OpenAI API key.
	 * @return array The embedding vector.
	 * @throws Exception On API errors.
	 */
	private function create_embedding_simple( string $text, string $api_key ): array {
		$endpoint = 'https://api.openai.com/v1/embeddings';
		$body = array(
			'model' => 'text-embedding-3-small',
			'input' => mb_substr( $text, 0, 8000 ), // Max 8000 chars
		);
		
		$response = wp_remote_post(
			$endpoint,
			array(
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $api_key,
				),
				'body'    => wp_json_encode( $body ),
				'timeout' => 60,
			)
		);
		
		if ( is_wp_error( $response ) ) {
			throw new Exception( 'Embedding API error: ' . $response->get_error_message() );
		}
		
		$status = wp_remote_retrieve_response_code( $response );
		$body_raw = wp_remote_retrieve_body( $response );
		$json = json_decode( $body_raw, true );
		
		if ( $status !== 200 || empty( $json['data'][0]['embedding'] ) ) {
			$err = isset( $json['error']['message'] ) ? $json['error']['message'] : 'Failed to create embedding';
			throw new Exception( $err );
		}
		
		return $json['data'][0]['embedding'];
	}

	/**
	 * Check subscope access for current user.
	 *
	 * @param string $subscope Subscope to check.
	 * @return bool True if user has access.
	 */
	private function check_subscope_access( string $subscope ): bool {
		$access_map = json_decode( get_option( 'dcb_members_access_map', '{}' ), true );

		if ( ! isset( $access_map[ $subscope ] ) ) {
			return false;
		}

		$allowed      = $access_map[ $subscope ];
		$current_user = wp_get_current_user();

		// Check roles.
		if ( isset( $allowed['roles'] ) && is_array( $allowed['roles'] ) ) {
			foreach ( $allowed['roles'] as $role ) {
				if ( in_array( $role, $current_user->roles, true ) ) {
					return true;
				}
			}
		}

		// Check user IDs.
		if ( isset( $allowed['user_ids'] ) && is_array( $allowed['user_ids'] ) ) {
			if ( in_array( $current_user->ID, $allowed['user_ids'], true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Rate limit check.
	 *
	 * @param string $key   Rate limit key.
	 * @param int    $limit Requests per minute.
	 * @return bool True if under limit.
	 */
	private function rate_limit_check( string $key, int $limit ): bool {
		$transient_key = 'dcb_rl_' . md5( $key ) . '_' . gmdate( 'YmdHi' );
		$count         = (int) get_transient( $transient_key );

		if ( $count >= $limit ) {
			return false;
		}

		set_transient( $transient_key, $count + 1, MINUTE_IN_SECONDS + 5 );
		return true;
	}

	/**
	 * Get client IP.
	 *
	 * @return string IP address.
	 */
	private function get_client_ip(): string {
		$ip = '';

		if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$ips = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			$ip  = trim( $ips[0] );
		} elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		return $ip;
	}

	/**
	 * Build namespace string.
	 *
	 * @param string $bot      Bot type.
	 * @param string $subscope Subscope.
	 * @return string Namespace.
	 */
	private function build_namespace( string $bot, string $subscope ): string {
		$prefix = get_option( 'dcb_index_namespace_prefix', 'site_1_' );

		if ( 'members' === $bot && ! empty( $subscope ) ) {
			return $prefix . 'members:' . $subscope;
		}

		return $prefix . $bot;
	}
	
	/**
	 * Trigger background processing of queued jobs.
	 * Spawns a non-blocking background request to process the queue.
	 */
	private function trigger_background_processing() {
		// Use WordPress cron to process queue in background
		if ( ! wp_next_scheduled( 'dcb_process_queue' ) ) {
			wp_schedule_single_event( time(), 'dcb_process_queue' );
		}
		
		// Also spawn immediate background request
		$this->spawn_background_worker();
	}
	
	/**
	 * Spawn a non-blocking background HTTP request to process queue.
	 */
	private function spawn_background_worker() {
		$url = rest_url( 'dualchatbot/v1/process-queue' );
		
		wp_remote_post( $url, array(
			'blocking'  => false,
			'timeout'   => 0.01,
			'sslverify' => false,
			'headers'   => array(
				'X-WP-Nonce' => wp_create_nonce( 'wp_rest' ),
			),
		) );
	}
}

// Note: Initialization happens in dual-chatbot-plugin.php main file
