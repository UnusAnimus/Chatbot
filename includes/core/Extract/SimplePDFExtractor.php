<?php
/**
 * Simple PDF Extractor for Dual Chatbot Plugin.
 * Uses pdftotext command-line tool or falls back to basic extraction.
 *
 * @package DualChatbot
 */

namespace DualChatbot\Extract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PDF extractor supporting application/pdf MIME type.
 */
class SimplePDFExtractor implements ExtractorInterface {
	/**
	 * Supported MIME types.
	 *
	 * @var array
	 */
	private $supported_mimes = array(
		'application/pdf',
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
	 * Extract text from a PDF file.
	 *
	 * @param string $file_path Path to PDF file.
	 * @return array Array with single item [['text' => string, 'meta' => array]].
	 * @throws \Exception On read errors.
	 */
	public function extract( string $file_path ): array {
		if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new \Exception( 'File not readable: ' . $file_path );
		}

		$text = '';

		// Method 1: Try pdftotext command-line tool (if available)
		if ( $this->is_command_available( 'pdftotext' ) ) {
			$text = $this->extract_with_pdftotext( $file_path );
		}

		// Method 2: Try using PHP's PDF parser libraries (if installed via Composer)
		if ( empty( $text ) && class_exists( '\Smalot\PdfParser\Parser' ) ) {
			$text = $this->extract_with_smalot( $file_path );
		}

		// Method 3: Fallback - basic text extraction (limited)
		if ( empty( $text ) ) {
			$text = $this->extract_fallback( $file_path );
		}

		if ( empty( $text ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new \Exception( 'Could not extract text from PDF. Please install pdftotext or enable PDF support.' );
		}

		return array(
			array(
				'text' => $text,
				'meta' => array(
					'filename' => basename( $file_path ),
					'type'     => 'pdf',
				),
			),
		);
	}

	/**
	 * Check if a command-line tool is available.
	 *
	 * @param string $command Command name.
	 * @return bool True if available.
	 */
	private function is_command_available( string $command ): bool {
		// Check if function is disabled
		if ( ! function_exists( 'shell_exec' ) ) {
			return false;
		}

		// Try to find command
		$os = strtoupper( substr( PHP_OS, 0, 3 ) );
		if ( 'WIN' === $os ) {
			$result = shell_exec( "where $command 2>nul" );
		} else {
			$result = shell_exec( "which $command 2>/dev/null" );
		}

		return ! empty( $result );
	}

	/**
	 * Extract text using pdftotext command-line tool.
	 *
	 * @param string $file_path Path to PDF file.
	 * @return string Extracted text.
	 */
	private function extract_with_pdftotext( string $file_path ): string {
		if ( ! function_exists( 'shell_exec' ) ) {
			return '';
		}

		$escaped_path = escapeshellarg( $file_path );
		$output       = shell_exec( "pdftotext -layout $escaped_path - 2>&1" );

		return is_string( $output ) ? trim( $output ) : '';
	}

	/**
	 * Extract text using Smalot PDF Parser library.
	 *
	 * @param string $file_path Path to PDF file.
	 * @return string Extracted text.
	 */
	private function extract_with_smalot( string $file_path ): string {
		try {
			$parser = new \Smalot\PdfParser\Parser();
			$pdf    = $parser->parseFile( $file_path );
			$text   = $pdf->getText();

			return trim( $text );
		} catch ( \Exception $e ) {
			return '';
		}
	}

	/**
	 * Fallback method: Basic text extraction from PDF.
	 * This is very limited and only works for simple PDFs.
	 *
	 * @param string $file_path Path to PDF file.
	 * @return string Extracted text (may be incomplete).
	 */
	private function extract_fallback( string $file_path ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$content = file_get_contents( $file_path );

		if ( false === $content ) {
			return '';
		}

		// Very basic PDF text extraction using regex
		// This only works for uncompressed PDFs with simple text streams
		$text = '';

		// Find text between BT and ET markers (BeginText and EndText)
		if ( preg_match_all( '/BT\s+(.*?)\s+ET/s', $content, $matches ) ) {
			foreach ( $matches[1] as $match ) {
				// Extract text within parentheses and brackets
				if ( preg_match_all( '/\[(.*?)\]|\((.*?)\)/s', $match, $text_matches ) ) {
					foreach ( $text_matches[1] as $idx => $bracket_text ) {
						$text .= ! empty( $bracket_text ) ? $bracket_text : $text_matches[2][ $idx ];
						$text .= ' ';
					}
				}
			}
		}

		// Clean up common PDF encoding artifacts
		$text = str_replace( array( '\\n', '\\r', '\\t' ), array( "\n", "\r", "\t" ), $text );
		$text = preg_replace( '/\s+/', ' ', $text );

		return trim( $text );
	}
}

