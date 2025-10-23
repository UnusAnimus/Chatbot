<?php
/**
 * Vector Index Store Interface for Dual Chatbot Plugin.
 *
 * @package DualChatbot
 */

namespace DualChatbot\Index;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Interface for vector index stores.
 */
interface StoreInterface {
	/**
	 * Upsert vectors into the index.
	 *
	 * @param array  $vectors   Array of vectors with metadata [['chunk_id' => int, 'vector' => float[], ...], ...].
	 * @param string $namespace Namespace for isolation (e.g., 'faq', 'members:pro').
	 * @return void
	 * @throws \Exception On storage errors.
	 */
	public function upsert( array $vectors, string $namespace ): void;

	/**
	 * Query similar vectors from the index.
	 *
	 * @param array  $vector    Query vector (array of floats).
	 * @param int    $k         Number of results to return.
	 * @param string $namespace Namespace to search within.
	 * @return array Array of results [['chunk_id' => int, 'score' => float], ...].
	 * @throws \Exception On query errors.
	 */
	public function query( array $vector, int $k, string $namespace ): array;

	/**
	 * Delete all vectors associated with a document.
	 *
	 * @param int    $doc_id    Document ID.
	 * @param string $namespace Namespace.
	 * @return void
	 * @throws \Exception On deletion errors.
	 */
	public function delete_by_doc( int $doc_id, string $namespace ): void;
}
