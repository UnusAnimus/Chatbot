<?php
/**
 * RAG Admin Pages for Dual Chatbot Plugin.
 *
 * @package DualChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add RAG admin menu pages.
 * Note: These classic admin pages are deprecated in favor of the SPA.
 * They are only shown when feature flag dcb_feature_rag_v2 is enabled.
 */
function dcb_add_rag_admin_menu() {
	// Check feature flag - default 0 (disabled)
	$rag_v2_enabled = (int) get_option( 'dcb_feature_rag_v2', 0 );
	
	if ( ! $rag_v2_enabled ) {
		// Classic RAG admin pages are disabled - use SPA instead
		return;
	}

	// FAQ Knowledge submenu.
	add_submenu_page(
		'dual-chatbot',
		__( 'FAQ Wissen', 'dual-chatbot' ),
		__( 'FAQ Wissen', 'dual-chatbot' ),
		'dcb_manage_faq',
		'dcb-faq-knowledge',
		'dcb_render_faq_knowledge_page'
	);

	// Members Knowledge submenu.
	add_submenu_page(
		'dual-chatbot',
		__( 'Mitglieder Wissen', 'dual-chatbot' ),
		__( 'Mitglieder Wissen', 'dual-chatbot' ),
		'dcb_manage_members',
		'dcb-members-knowledge',
		'dcb_render_members_knowledge_page'
	);

	// RAG Settings submenu.
	add_submenu_page(
		'dual-chatbot',
		__( 'RAG Einstellungen', 'dual-chatbot' ),
		__( 'RAG Einstellungen', 'dual-chatbot' ),
		'manage_options',
		'dcb-rag-settings',
		'dcb_render_rag_settings_page'
	);
}
add_action( 'admin_menu', 'dcb_add_rag_admin_menu', 20 );

/**
 * Render FAQ Knowledge page.
 */
function dcb_render_faq_knowledge_page() {
	if ( ! current_user_can( 'dcb_manage_faq' ) ) {
		wp_die( esc_html__( 'Unzureichende Berechtigungen.', 'dual-chatbot' ) );
	}

	dcb_render_knowledge_page( 'faq' );
}

/**
 * Render Members Knowledge page.
 */
function dcb_render_members_knowledge_page() {
	if ( ! current_user_can( 'dcb_manage_members' ) ) {
		wp_die( esc_html__( 'Unzureichende Berechtigungen.', 'dual-chatbot' ) );
	}

	dcb_render_knowledge_page( 'members' );
}

/**
 * Render knowledge page for a bot type.
 *
 * @param string $bot Bot type ('faq' or 'members').
 */
function dcb_render_knowledge_page( $bot ) {
	global $wpdb;

	// Handle file upload.
	// phpcs:ignore WordPress.Security.NonceVerification.Missing
	if ( isset( $_POST['dcb_upload_file'] ) && check_admin_referer( 'dcb_upload_' . $bot ) ) {
		dcb_handle_admin_upload( $bot );
	}

	// Handle delete.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET['action'] ) && 'delete' === $_GET['action'] && isset( $_GET['doc_id'] ) && check_admin_referer( 'dcb_delete_doc' ) ) {
		dcb_handle_admin_delete( absint( $_GET['doc_id'] ) );
	}

	// Get documents.
	$docs = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT d.*, 
				(SELECT COUNT(*) FROM {$wpdb->prefix}dcb_chunks WHERE doc_id = d.id) as chunks_count
			FROM {$wpdb->prefix}dcb_docs d
			WHERE d.bot = %s
			ORDER BY d.updated_at DESC
			LIMIT " . DCB_Config::EXPORT_BATCH_SIZE,
			$bot
		)
	);

	?>
	<div class="wrap">
		<h1><?php echo 'faq' === $bot ? esc_html__( 'FAQ Wissen', 'dual-chatbot' ) : esc_html__( 'Mitglieder Wissen', 'dual-chatbot' ); ?></h1>

		<div class="card">
			<h2><?php esc_html_e( 'Dokument hochladen', 'dual-chatbot' ); ?></h2>
			<form method="post" enctype="multipart/form-data">
				<?php wp_nonce_field( 'dcb_upload_' . $bot ); ?>
				
				<?php if ( 'members' === $bot ) : ?>
				<p>
					<label for="dcb_subscope"><?php esc_html_e( 'Subscope:', 'dual-chatbot' ); ?></label>
					<input type="text" id="dcb_subscope" name="dcb_subscope" class="regular-text" placeholder="<?php esc_attr_e( 'z.B. basic, pro, team-xyz', 'dual-chatbot' ); ?>">
					<br><small><?php esc_html_e( 'Definiert, welche Mitgliedergruppe Zugriff hat.', 'dual-chatbot' ); ?></small>
				</p>
				<?php endif; ?>

				<p>
					<label for="dcb_file"><?php esc_html_e( 'Datei:', 'dual-chatbot' ); ?></label>
					<input type="file" id="dcb_file" name="dcb_file" required accept=".txt,.md,.csv">
					<br><small><?php esc_html_e( 'Erlaubte Formate: TXT, MD, CSV', 'dual-chatbot' ); ?></small>
				</p>

				<p>
					<button type="submit" name="dcb_upload_file" class="button button-primary">
						<?php esc_html_e( 'Hochladen', 'dual-chatbot' ); ?>
					</button>
				</p>
			</form>
		</div>

		<h2><?php esc_html_e( 'Dokumente', 'dual-chatbot' ); ?></h2>
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Titel', 'dual-chatbot' ); ?></th>
					<?php if ( 'members' === $bot ) : ?>
					<th><?php esc_html_e( 'Subscope', 'dual-chatbot' ); ?></th>
					<?php endif; ?>
					<th><?php esc_html_e( 'Status', 'dual-chatbot' ); ?></th>
					<th><?php esc_html_e( 'Chunks', 'dual-chatbot' ); ?></th>
					<th><?php esc_html_e( 'Aktualisiert', 'dual-chatbot' ); ?></th>
					<th><?php esc_html_e( 'Aktionen', 'dual-chatbot' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $docs ) ) : ?>
				<tr>
					<td colspan="<?php echo 'members' === $bot ? '6' : '5'; ?>"><?php esc_html_e( 'Keine Dokumente vorhanden.', 'dual-chatbot' ); ?></td>
				</tr>
				<?php else : ?>
				<?php foreach ( $docs as $doc ) : ?>
				<tr>
					<td><strong><?php echo esc_html( $doc->title ); ?></strong></td>
					<?php if ( 'members' === $bot ) : ?>
					<td><?php echo esc_html( $doc->subscope ?: '-' ); ?></td>
					<?php endif; ?>
					<td>
						<?php
						$status_labels = array(
							'queued'    => __( 'In Warteschlange', 'dual-chatbot' ),
							'processed' => __( 'Verarbeitet', 'dual-chatbot' ),
							'failed'    => __( 'Fehlgeschlagen', 'dual-chatbot' ),
						);
						echo esc_html( $status_labels[ $doc->status ] ?? $doc->status );
						?>
					</td>
					<td><?php echo absint( $doc->chunks_count ); ?></td>
					<td><?php echo esc_html( $doc->updated_at ); ?></td>
					<td>
						<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'delete', 'doc_id' => $doc->id ) ), 'dcb_delete_doc' ) ); ?>" 
						   class="button button-small" 
						   onclick="return confirm('<?php esc_attr_e( 'Wirklich löschen?', 'dual-chatbot' ); ?>');">
							<?php esc_html_e( 'Löschen', 'dual-chatbot' ); ?>
						</a>
					</td>
				</tr>
				<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
	</div>
	<?php
}

/**
 * Handle file upload from admin.
 *
 * @param string $bot Bot type.
 */
function dcb_handle_admin_upload( $bot ) {
	global $wpdb;

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( empty( $_FILES['dcb_file'] ) || UPLOAD_ERR_OK !== $_FILES['dcb_file']['error'] ) {
		add_settings_error( 'dcb_upload', 'dcb_upload_error', __( 'Fehler beim Datei-Upload.', 'dual-chatbot' ), 'error' );
		return;
	}

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$file     = $_FILES['dcb_file'];
	$subscope = '';

	if ( 'members' === $bot ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$subscope = isset( $_POST['dcb_subscope'] ) ? sanitize_text_field( wp_unslash( $_POST['dcb_subscope'] ) ) : '';
	}

	// Validate file type - Allow PDF, DOCX, TXT, MD, CSV
	$allowed = array(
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

	if ( ! in_array( $file_type['type'], $allowed, true ) ) {
		add_settings_error( 
			'dcb_upload', 
			'dcb_invalid_type', 
			sprintf(
				/* translators: %s: detected file type */
				__( 'Dateityp nicht erlaubt. Erlaubt: PDF, DOCX, TXT, MD, CSV. Erkannt: %s', 'dual-chatbot' ),
				$file_type['type'] ?: $file_ext
			),
			'error' 
		);
		return;
	}

	// Save file.
	$upload_dir  = wp_upload_dir();
	$target_dir  = trailingslashit( $upload_dir['basedir'] ) . 'dual-chatbot/';
	$filename    = sanitize_file_name( $file['name'] );
	$target_path = $target_dir . $filename;

	if ( ! file_exists( $target_dir ) ) {
		wp_mkdir_p( $target_dir );
	}

	// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	if ( ! @move_uploaded_file( $file['tmp_name'], $target_path ) ) {
		add_settings_error( 'dcb_upload', 'dcb_save_error', __( 'Fehler beim Speichern der Datei.', 'dual-chatbot' ), 'error' );
		return;
	}

	// Calculate hash.
	$hash = hash_file( 'sha256', $target_path );

	// Check for duplicate.
	$existing = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}dcb_docs WHERE hash = %s",
			$hash
		)
	);

	if ( $existing ) {
		wp_delete_file( $target_path );
		add_settings_error( 'dcb_upload', 'dcb_duplicate', __( 'Dieses Dokument wurde bereits hochgeladen.', 'dual-chatbot' ), 'warning' );
		return;
	}

	// Insert document record.
	$wpdb->insert(
		$wpdb->prefix . 'dcb_docs',
		array(
			'bot'         => $bot,
			'subscope'    => $subscope,
			'title'       => $filename,
			'mime'        => $file_type['type'],
			'source_path' => $target_path,
			'hash'        => $hash,
			'status'      => 'queued',
			'uploaded_by' => get_current_user_id(),
			'created_at'  => current_time( 'mysql', true ),
			'updated_at'  => current_time( 'mysql', true ),
		),
		array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
	);

	$doc_id = $wpdb->insert_id;

	// Add to queue.
	$wpdb->insert(
		$wpdb->prefix . 'dcb_queue',
		array(
			'job_type'     => 'process_upload',
			'payload_json' => wp_json_encode( array( 'doc_id' => $doc_id ) ),
			'status'       => 'pending',
			'scheduled_at' => current_time( 'mysql', true ),
			'updated_at'   => current_time( 'mysql', true ),
		),
		array( '%s', '%s', '%s', '%s', '%s' )
	);

	add_settings_error( 'dcb_upload', 'dcb_upload_success', __( 'Datei erfolgreich hochgeladen und zur Verarbeitung eingereiht.', 'dual-chatbot' ), 'success' );
}

/**
 * Handle document deletion from admin.
 *
 * @param int $doc_id Document ID.
 */
function dcb_handle_admin_delete( $doc_id ) {
	global $wpdb;

	// Get document.
	$doc = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}dcb_docs WHERE id = %d",
			$doc_id
		)
	);

	if ( ! $doc ) {
		add_settings_error( 'dcb_delete', 'dcb_not_found', __( 'Dokument nicht gefunden.', 'dual-chatbot' ), 'error' );
		return;
	}

	// Delete chunks.
	$wpdb->delete(
		$wpdb->prefix . 'dcb_chunks',
		array( 'doc_id' => $doc_id ),
		array( '%d' )
	);

	// Delete embeddings.
	$chunk_ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}dcb_chunks WHERE doc_id = %d",
			$doc_id
		)
	);

	if ( ! empty( $chunk_ids ) ) {
		$placeholders = implode( ',', array_fill( 0, count( $chunk_ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}dcb_embeddings WHERE chunk_id IN ($placeholders)",
				...$chunk_ids
			)
		);
	}

	// Delete document.
	$wpdb->delete(
		$wpdb->prefix . 'dcb_docs',
		array( 'id' => $doc_id ),
		array( '%d' )
	);

	// Delete file.
	if ( file_exists( $doc->source_path ) ) {
		wp_delete_file( $doc->source_path );
	}

	add_settings_error( 'dcb_delete', 'dcb_delete_success', __( 'Dokument erfolgreich gelöscht.', 'dual-chatbot' ), 'success' );
}

/**
 * Render RAG settings page.
 */
function dcb_render_rag_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unzureichende Berechtigungen.', 'dual-chatbot' ) );
	}

	// Save settings.
	if ( isset( $_POST['dcb_save_rag_settings'] ) && check_admin_referer( 'dcb_rag_settings' ) ) {
		dcb_save_rag_settings();
	}

	// Get current values.
	$chunk_size     = get_option( 'dcb_chunk_size', DCB_Config::DEFAULT_CHUNK_SIZE );
	$chunk_overlap  = get_option( 'dcb_chunk_overlap', DCB_Config::DEFAULT_CHUNK_OVERLAP );
	$allowed_mimes  = get_option( 'dcb_allowed_mimes', 'text/plain,text/markdown,text/csv' );
	$max_upload_mb  = get_option( 'dcb_max_upload_mb', 10 );
	$provider_key   = get_option( 'dcb_provider_key', '' );
	$top_k          = get_option( 'dcb_top_k', DCB_Config::DEFAULT_RAG_RESULTS );
	$score_threshold = get_option( 'dcb_score_threshold', 0.7 );
	$rate_limit_faq = get_option( 'dcb_rate_limit_faq', 20 );
	$prompt_global  = get_option( 'dcb_prompt_global', '' );
	$prompt_faq     = get_option( 'dcb_prompt_faq', '' );
	$prompt_members = get_option( 'dcb_prompt_members', '' );

	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'RAG Einstellungen', 'dual-chatbot' ); ?></h1>

		<?php settings_errors( 'dcb_rag_settings' ); ?>

		<form method="post">
			<?php wp_nonce_field( 'dcb_rag_settings' ); ?>

			<h2><?php esc_html_e( 'Prompts', 'dual-chatbot' ); ?></h2>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Globaler Prompt', 'dual-chatbot' ); ?></th>
					<td>
						<textarea name="dcb_prompt_global" rows="4" class="large-text"><?php echo esc_textarea( $prompt_global ); ?></textarea>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'FAQ Prompt', 'dual-chatbot' ); ?></th>
					<td>
						<textarea name="dcb_prompt_faq" rows="3" class="large-text"><?php echo esc_textarea( $prompt_faq ); ?></textarea>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Mitglieder Prompt', 'dual-chatbot' ); ?></th>
					<td>
						<textarea name="dcb_prompt_members" rows="3" class="large-text"><?php echo esc_textarea( $prompt_members ); ?></textarea>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Embeddings & Index', 'dual-chatbot' ); ?></h2>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Provider API Key', 'dual-chatbot' ); ?></th>
					<td>
						<input type="password" name="dcb_provider_key" value="<?php echo esc_attr( $provider_key ); ?>" class="regular-text">
						<p class="description"><?php esc_html_e( 'OpenAI API Key für Embeddings', 'dual-chatbot' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Top-K', 'dual-chatbot' ); ?></th>
					<td>
						<input type="number" name="dcb_top_k" value="<?php echo absint( $top_k ); ?>" min="1" max="20" class="small-text">
						<p class="description"><?php esc_html_e( 'Anzahl der abgerufenen Chunks', 'dual-chatbot' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Score-Schwelle', 'dual-chatbot' ); ?></th>
					<td>
						<input type="number" name="dcb_score_threshold" value="<?php echo esc_attr( $score_threshold ); ?>" min="0" max="1" step="0.01" class="small-text">
						<p class="description"><?php esc_html_e( 'Minimale Ähnlichkeit (0-1)', 'dual-chatbot' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Chunking', 'dual-chatbot' ); ?></h2>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Chunk-Größe (Tokens)', 'dual-chatbot' ); ?></th>
					<td>
						<input type="number" name="dcb_chunk_size" value="<?php echo absint( $chunk_size ); ?>" min="100" max="2000" class="small-text">
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Chunk-Überlappung (Tokens)', 'dual-chatbot' ); ?></th>
					<td>
						<input type="number" name="dcb_chunk_overlap" value="<?php echo absint( $chunk_overlap ); ?>" min="0" max="500" class="small-text">
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Erlaubte MIME-Typen', 'dual-chatbot' ); ?></th>
					<td>
						<input type="text" name="dcb_allowed_mimes" value="<?php echo esc_attr( $allowed_mimes ); ?>" class="large-text">
						<p class="description"><?php esc_html_e( 'Komma-getrennt', 'dual-chatbot' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Max. Upload-Größe (MB)', 'dual-chatbot' ); ?></th>
					<td>
						<input type="number" name="dcb_max_upload_mb" value="<?php echo absint( $max_upload_mb ); ?>" min="1" max="100" class="small-text">
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Sicherheit', 'dual-chatbot' ); ?></h2>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'FAQ Rate-Limit (Anfragen/Minute)', 'dual-chatbot' ); ?></th>
					<td>
						<input type="number" name="dcb_rate_limit_faq" value="<?php echo absint( $rate_limit_faq ); ?>" min="1" max="100" class="small-text">
					</td>
				</tr>
			</table>

			<p class="submit">
				<button type="submit" name="dcb_save_rag_settings" class="button button-primary">
					<?php esc_html_e( 'Einstellungen speichern', 'dual-chatbot' ); ?>
				</button>
			</p>
		</form>
	</div>
	<?php
}

/**
 * Save RAG settings.
 */
function dcb_save_rag_settings() {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$settings = array(
		'dcb_prompt_global'     => isset( $_POST['dcb_prompt_global'] ) ? wp_kses_post( wp_unslash( $_POST['dcb_prompt_global'] ) ) : '',
		'dcb_prompt_faq'        => isset( $_POST['dcb_prompt_faq'] ) ? wp_kses_post( wp_unslash( $_POST['dcb_prompt_faq'] ) ) : '',
		'dcb_prompt_members'    => isset( $_POST['dcb_prompt_members'] ) ? wp_kses_post( wp_unslash( $_POST['dcb_prompt_members'] ) ) : '',
		'dcb_provider_key'      => isset( $_POST['dcb_provider_key'] ) ? sanitize_text_field( wp_unslash( $_POST['dcb_provider_key'] ) ) : '',
		'dcb_top_k'             => isset( $_POST['dcb_top_k'] ) ? absint( $_POST['dcb_top_k'] ) : DCB_Config::DEFAULT_RAG_RESULTS,
		'dcb_score_threshold'   => isset( $_POST['dcb_score_threshold'] ) ? floatval( $_POST['dcb_score_threshold'] ) : 0.7,
		'dcb_chunk_size'        => isset( $_POST['dcb_chunk_size'] ) ? absint( $_POST['dcb_chunk_size'] ) : DCB_Config::DEFAULT_CHUNK_SIZE,
		'dcb_chunk_overlap'     => isset( $_POST['dcb_chunk_overlap'] ) ? absint( $_POST['dcb_chunk_overlap'] ) : DCB_Config::DEFAULT_CHUNK_OVERLAP,
		'dcb_allowed_mimes'     => isset( $_POST['dcb_allowed_mimes'] ) ? sanitize_text_field( wp_unslash( $_POST['dcb_allowed_mimes'] ) ) : 'text/plain,text/markdown,text/csv',
		'dcb_max_upload_mb'     => isset( $_POST['dcb_max_upload_mb'] ) ? absint( $_POST['dcb_max_upload_mb'] ) : 10,
		'dcb_rate_limit_faq'    => isset( $_POST['dcb_rate_limit_faq'] ) ? absint( $_POST['dcb_rate_limit_faq'] ) : 20,
	);

	foreach ( $settings as $key => $value ) {
		update_option( $key, $value );
	}

	add_settings_error( 'dcb_rag_settings', 'dcb_settings_saved', __( 'Einstellungen gespeichert.', 'dual-chatbot' ), 'success' );
}
