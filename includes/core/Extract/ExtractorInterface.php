<?php
/**
 * Text Extractor Interface for Dual Chatbot Plugin.
 *
 * @package DualChatbot
 */

namespace DualChatbot\Extract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Interface for content extractors.
 */
interface ExtractorInterface {
	/**
	 * Check if this extractor supports a given MIME type.
	 *
	 * @param string $mime MIME type to check.
	 * @return bool True if supported.
	 */
	public function supports( string $mime ): bool;

	/**
	 * Extract text from a file.
	 *
	 * @param string $file_path Absolute path to the file.
	 * @return array Array of extracted chunks [['text' => string, 'meta' => array], ...].
	 * @throws \Exception On extraction errors.
	 */
	public function extract( string $file_path ): array;
}
