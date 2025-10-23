<?php
/**
 * Text Chunking Utilities
 *
 * @package DualChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class DCB_Chunking
 * 
 * Handles text chunking for RAG (Retrieval-Augmented Generation).
 * Splits large documents into smaller chunks with overlap for better context.
 */
class DCB_Chunking {

	/**
	 * Split text into chunks with overlap.
	 *
	 * @param string $text       The text to chunk.
	 * @param int    $chunk_size Maximum size of each chunk in characters.
	 * @param int    $overlap    Number of characters to overlap between chunks.
	 * @return array Array of chunks, each with 'text' key.
	 */
	public static function chunk_text( string $text, int $chunk_size = 1000, int $overlap = 200 ): array {
		if ( empty( $text ) ) {
			return array();
		}

		// Normalize line endings and remove excessive whitespace
		$text = self::normalize_text( $text );

		// If text is smaller than chunk size, return as single chunk
		if ( mb_strlen( $text, 'UTF-8' ) <= $chunk_size ) {
			return array(
				array( 'text' => $text ),
			);
		}

		$chunks = array();
		$start = 0;
		$text_length = mb_strlen( $text, 'UTF-8' );

		while ( $start < $text_length ) {
			// Calculate end position
			$end = min( $start + $chunk_size, $text_length );

			// Extract chunk
			$chunk = mb_substr( $text, $start, $chunk_size, 'UTF-8' );

			// Try to break at sentence boundary if not at end
			if ( $end < $text_length ) {
				$chunk = self::break_at_sentence( $chunk );
			}

			// Add chunk if not empty
			$chunk = trim( $chunk );
			if ( ! empty( $chunk ) ) {
				$chunks[] = array( 'text' => $chunk );
			}

			// Move start position, accounting for overlap
			$actual_chunk_length = mb_strlen( $chunk, 'UTF-8' );
			$start += max( 1, $actual_chunk_length - $overlap );
		}

		return $chunks;
	}

	/**
	 * Normalize text for chunking.
	 *
	 * @param string $text The text to normalize.
	 * @return string Normalized text.
	 */
	private static function normalize_text( string $text ): string {
		// Normalize line endings
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );

		// Replace multiple spaces with single space
		$text = preg_replace( '/[ \t]+/', ' ', $text );

		// Replace multiple newlines with double newline (paragraph break)
		$text = preg_replace( '/\n{3,}/', "\n\n", $text );

		// Trim
		$text = trim( $text );

		return $text;
	}

	/**
	 * Try to break chunk at sentence boundary.
	 * Looks for sentence endings (. ! ?) near the end of the chunk.
	 *
	 * @param string $chunk The chunk to break.
	 * @return string Chunk broken at sentence boundary if possible.
	 */
	private static function break_at_sentence( string $chunk ): string {
		// Look for sentence endings in the last 20% of the chunk
		$chunk_length = mb_strlen( $chunk, 'UTF-8' );
		$search_start = (int) ( $chunk_length * 0.8 );
		$search_portion = mb_substr( $chunk, $search_start, null, 'UTF-8' );

		// Find last sentence ending
		$sentence_endings = array( '. ', '! ', '? ', ".\n", "!\n", "?\n" );
		$last_pos = -1;

		foreach ( $sentence_endings as $ending ) {
			$pos = mb_strrpos( $search_portion, $ending, 0, 'UTF-8' );
			if ( false !== $pos && $pos > $last_pos ) {
				$last_pos = $pos + mb_strlen( $ending, 'UTF-8' );
			}
		}

		// If found, break there
		if ( $last_pos > 0 ) {
			$break_point = $search_start + $last_pos;
			return mb_substr( $chunk, 0, $break_point, 'UTF-8' );
		}

		// Otherwise, try to break at paragraph
		$last_paragraph = mb_strrpos( $chunk, "\n\n", 0, 'UTF-8' );
		if ( false !== $last_paragraph && $last_paragraph > $chunk_length * 0.5 ) {
			return mb_substr( $chunk, 0, $last_paragraph, 'UTF-8' );
		}

		// Otherwise, try to break at word boundary
		$last_space = mb_strrpos( $chunk, ' ', 0, 'UTF-8' );
		if ( false !== $last_space && $last_space > $chunk_length * 0.8 ) {
			return mb_substr( $chunk, 0, $last_space, 'UTF-8' );
		}

		// Give up, return full chunk
		return $chunk;
	}

	/**
	 * Split text by paragraphs, useful for maintaining document structure.
	 *
	 * @param string $text The text to split.
	 * @return array Array of paragraphs.
	 */
	public static function split_by_paragraphs( string $text ): array {
		$text = self::normalize_text( $text );
		$paragraphs = preg_split( '/\n\n+/', $text );

		return array_filter(
			array_map( 'trim', $paragraphs ),
			function( $p ) {
				return ! empty( $p );
			}
		);
	}

	/**
	 * Chunk text by semantic sections (headers, paragraphs).
	 * Better for structured documents like legal texts with numbered sections.
	 *
	 * @param string $text       The text to chunk.
	 * @param int    $max_size   Maximum chunk size.
	 * @param int    $overlap    Overlap between chunks.
	 * @return array Array of chunks.
	 */
	public static function chunk_semantic( string $text, int $max_size = 1000, int $overlap = 200 ): array {
		$text = self::normalize_text( $text );

		// Try to detect section markers (§, Art., Kapitel, etc.)
		$section_pattern = '/^(?:§|Art\.|Kapitel|Abschnitt|Paragraph)\s*\d+/m';
		$has_sections = preg_match( $section_pattern, $text );

		if ( $has_sections ) {
			return self::chunk_by_sections( $text, $max_size, $overlap );
		}

		// Fallback to paragraph-based chunking
		$paragraphs = self::split_by_paragraphs( $text );
		return self::chunk_paragraphs( $paragraphs, $max_size, $overlap );
	}

	/**
	 * Chunk text by detecting sections (§1, §2, etc.).
	 *
	 * @param string $text     The text to chunk.
	 * @param int    $max_size Maximum chunk size.
	 * @param int    $overlap  Overlap between chunks.
	 * @return array Array of chunks.
	 */
	private static function chunk_by_sections( string $text, int $max_size, int $overlap ): array {
		// Split by section markers
		$section_pattern = '/^((?:§|Art\.|Kapitel|Abschnitt|Paragraph)\s*\d+.*?)$/m';
		$parts = preg_split( $section_pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );

		$chunks = array();
		$current_chunk = '';

		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( empty( $part ) ) {
				continue;
			}

			// Check if adding this part would exceed max size
			$potential_length = mb_strlen( $current_chunk . "\n\n" . $part, 'UTF-8' );

			if ( $potential_length > $max_size && ! empty( $current_chunk ) ) {
				// Save current chunk
				$chunks[] = array( 'text' => trim( $current_chunk ) );

				// Start new chunk with overlap
				if ( $overlap > 0 ) {
					$overlap_text = mb_substr( $current_chunk, -$overlap, null, 'UTF-8' );
					$current_chunk = $overlap_text . "\n\n" . $part;
				} else {
					$current_chunk = $part;
				}
			} else {
				// Add to current chunk
				$current_chunk = empty( $current_chunk ) ? $part : $current_chunk . "\n\n" . $part;
			}
		}

		// Add final chunk
		if ( ! empty( $current_chunk ) ) {
			$chunks[] = array( 'text' => trim( $current_chunk ) );
		}

		return ! empty( $chunks ) ? $chunks : self::chunk_text( $text, $max_size, $overlap );
	}

	/**
	 * Chunk paragraphs intelligently, keeping them together when possible.
	 *
	 * @param array $paragraphs Array of paragraphs.
	 * @param int   $max_size   Maximum chunk size.
	 * @param int   $overlap    Overlap between chunks.
	 * @return array Array of chunks.
	 */
	private static function chunk_paragraphs( array $paragraphs, int $max_size, int $overlap ): array {
		$chunks = array();
		$current_chunk = '';

		foreach ( $paragraphs as $paragraph ) {
			$potential_length = mb_strlen( $current_chunk . "\n\n" . $paragraph, 'UTF-8' );

			if ( $potential_length > $max_size && ! empty( $current_chunk ) ) {
				// Save current chunk
				$chunks[] = array( 'text' => trim( $current_chunk ) );

				// Start new chunk with overlap
				if ( $overlap > 0 ) {
					$overlap_text = mb_substr( $current_chunk, -$overlap, null, 'UTF-8' );
					$current_chunk = $overlap_text . "\n\n" . $paragraph;
				} else {
					$current_chunk = $paragraph;
				}
			} else {
				// Add to current chunk
				$current_chunk = empty( $current_chunk ) ? $paragraph : $current_chunk . "\n\n" . $paragraph;
			}
		}

		// Add final chunk
		if ( ! empty( $current_chunk ) ) {
			$chunks[] = array( 'text' => trim( $current_chunk ) );
		}

		return $chunks;
	}

	/**
	 * Estimate token count for a text (rough approximation).
	 * Uses ~4 characters per token rule of thumb.
	 *
	 * @param string $text The text to estimate.
	 * @return int Estimated token count.
	 */
	public static function estimate_tokens( string $text ): int {
		return (int) ceil( mb_strlen( $text, 'UTF-8' ) / 4 );
	}

	/**
	 * Validate chunk quality.
	 * Checks if chunk is not too small, not empty, and has meaningful content.
	 *
	 * @param string $chunk      The chunk to validate.
	 * @param int    $min_length Minimum acceptable length.
	 * @return bool True if chunk is valid.
	 */
	public static function is_valid_chunk( string $chunk, int $min_length = 50 ): bool {
		$chunk = trim( $chunk );

		// Check length
		if ( mb_strlen( $chunk, 'UTF-8' ) < $min_length ) {
			return false;
		}

		// Check if chunk has meaningful content (not just punctuation/whitespace)
		$alphanumeric = preg_replace( '/[^a-zA-Z0-9äöüÄÖÜß]/', '', $chunk );
		if ( mb_strlen( $alphanumeric, 'UTF-8' ) < 20 ) {
			return false;
		}

		return true;
	}
}
