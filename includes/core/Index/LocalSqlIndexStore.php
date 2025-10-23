<?php
/**
 * Local SQL Index Store for Dual Chatbot Plugin.
 *
 * @package DualChatbot
 */

namespace DualChatbot\Index;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Local SQL-based vector store with cosine similarity search.
 */
class LocalSqlIndexStore implements StoreInterface {
	/**
	 * Upsert vectors into the index.
	 *
	 * @param array  $vectors   Array of vectors with metadata.
	 * @param string $namespace Namespace for isolation.
	 * @return void
	 * @throws \Exception On storage errors.
	 */
	public function upsert( array $vectors, string $namespace ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'dcb_embeddings';

		foreach ( $vectors as $item ) {
			$chunk_id = absint( $item['chunk_id'] ?? 0 );
			$vector   = $item['vector'] ?? array();

			if ( ! $chunk_id || empty( $vector ) ) {
				continue;
			}

			// Get doc_id from chunk for namespace construction.
			$chunk = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT doc_id FROM {$wpdb->prefix}dcb_chunks WHERE id = %d",
					$chunk_id
				)
			);

			if ( ! $chunk ) {
				continue;
			}

			$vector_blob = $this->serialize_vector( $vector );
			$dims        = count( $vector );
			$provider    = 'openai';

			// Upsert: delete existing then insert.
			$wpdb->delete(
				$table,
				array( 'chunk_id' => $chunk_id ),
				array( '%d' )
			);

			$wpdb->insert(
				$table,
				array(
					'chunk_id'    => $chunk_id,
					'provider'    => $provider,
					'dims'        => $dims,
					'vector_blob' => $vector_blob,
					'vector_ref'  => $namespace,
					'created_at'  => current_time( 'mysql', true ),
				),
				array( '%d', '%s', '%d', '%s', '%s', '%s' )
			);

			if ( ! empty( $wpdb->last_error ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message, not output.
				throw new \Exception( 'Database error during upsert: ' . $wpdb->last_error );
			}
		}
	}

	/**
	 * Query similar vectors from the index.
	 *
	 * @param array  $vector    Query vector.
	 * @param int    $k         Number of results.
	 * @param string $namespace Namespace to search.
	 * @return array Results with chunk_id and score.
	 * @throws \Exception On query errors.
	 */
	public function query( array $vector, int $k, string $namespace ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'dcb_embeddings';

		// Get all embeddings in namespace.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is safe.
				"SELECT chunk_id, vector_blob FROM {$table} WHERE vector_ref = %s",
				$namespace
			)
		);

		if ( empty( $rows ) ) {
			return array();
		}

		$results = array();
		foreach ( $rows as $row ) {
			$stored_vector = $this->deserialize_vector( $row->vector_blob );
			if ( empty( $stored_vector ) ) {
				continue;
			}

			$score = $this->cosine_similarity( $vector, $stored_vector );
			$results[] = array(
				'chunk_id' => (int) $row->chunk_id,
				'score'    => $score,
			);
		}

		// Sort by score descending.
		usort(
			$results,
			function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);

		return array_slice( $results, 0, $k );
	}

	/**
	 * Delete all vectors associated with a document.
	 *
	 * @param int    $doc_id    Document ID.
	 * @param string $namespace Namespace.
	 * @return void
	 * @throws \Exception On deletion errors.
	 */
	public function delete_by_doc( int $doc_id, string $namespace ): void {
		global $wpdb;

		// Get chunk IDs for this document.
		$chunk_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}dcb_chunks WHERE doc_id = %d",
				$doc_id
			)
		);

		if ( empty( $chunk_ids ) ) {
			return;
		}

		$placeholders = implode( ',', array_fill( 0, count( $chunk_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and placeholders are safe.
				"DELETE FROM {$wpdb->prefix}dcb_embeddings WHERE chunk_id IN ($placeholders)",
				...$chunk_ids
			)
		);

		if ( ! empty( $wpdb->last_error ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message, not output.
			throw new \Exception( 'Database error during deletion: ' . $wpdb->last_error );
		}
	}

	/**
	 * Calculate cosine similarity between two vectors.
	 *
	 * @param array $a First vector.
	 * @param array $b Second vector.
	 * @return float Similarity score (0-1).
	 */
	private function cosine_similarity( array $a, array $b ): float {
		if ( count( $a ) !== count( $b ) ) {
			return 0.0;
		}

		$dot_product = 0.0;
		$norm_a      = 0.0;
		$norm_b      = 0.0;

		for ( $i = 0; $i < count( $a ); $i++ ) {
			$dot_product += $a[ $i ] * $b[ $i ];
			$norm_a      += $a[ $i ] * $a[ $i ];
			$norm_b      += $b[ $i ] * $b[ $i ];
		}

		$norm_a = sqrt( $norm_a );
		$norm_b = sqrt( $norm_b );

		if ( 0.0 === $norm_a || 0.0 === $norm_b ) {
			return 0.0;
		}

		return $dot_product / ( $norm_a * $norm_b );
	}

	/**
	 * Serialize vector to binary format.
	 *
	 * @param array $vector Vector as array of floats.
	 * @return string Binary string.
	 */
	private function serialize_vector( array $vector ): string {
		return pack( 'f*', ...$vector );
	}

	/**
	 * Deserialize vector from binary format.
	 *
	 * @param string $binary Binary string.
	 * @return array Vector as array of floats.
	 */
	private function deserialize_vector( string $binary ): array {
		if ( empty( $binary ) ) {
			return array();
		}
		$result = unpack( 'f*', $binary );
		return $result ? array_values( $result ) : array();
	}
}
