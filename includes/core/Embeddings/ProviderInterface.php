<?php
/**
 * Embeddings Provider Interface for Dual Chatbot Plugin.
 *
 * @package DualChatbot
 */

namespace DualChatbot\Embeddings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Interface for embedding providers.
 */
interface ProviderInterface {
	/**
	 * Generate embeddings for an array of texts.
	 *
	 * @param array $texts Array of text strings to embed.
	 * @return array List of float arrays (vectors).
	 * @throws \Exception On API or processing errors.
	 */
	public function embed( array $texts ): array;
}
