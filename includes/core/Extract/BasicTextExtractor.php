<?php
/**
 * Basic Text Extractor for Dual Chatbot Plugin.
 *
 * @package DualChatbot
 */

namespace DualChatbot\Extract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Basic text extractor for TXT, MD, and CSV files.
 */
class BasicTextExtractor implements ExtractorInterface {
	/**
	 * Supported MIME types.
	 *
	 * @var array
	 */
	private $supported_mimes = array(
		'text/plain',
		'text/markdown',
		'text/csv',
	);

	/**
	 * Check if this extractor supports a MIME type.
	 *
	 * @param string $mime MIME type.
	 * @return bool True if supported.
	 */
	public function supports( string $mime ): bool {
		return in_array( $mime, $this->supported_mimes, true );
	}

	/**
	 * Extract text from a file.
	 *
	 * @param string $file_path Path to file.
	 * @return array Array with single item [['text' => string, 'meta' => array]].
	 * @throws \Exception On read errors.
	 */
	public function extract( string $file_path ): array {
		if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message, not output.
			throw new \Exception( 'File not readable: ' . $file_path );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$content = file_get_contents( $file_path );

		if ( false === $content ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message, not output.
			throw new \Exception( 'Failed to read file: ' . $file_path );
		}

		return array(
			array(
				'text' => $content,
				'meta' => array(
					'filename' => basename( $file_path ),
				),
			),
		);
	}
}
