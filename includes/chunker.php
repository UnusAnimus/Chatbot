<?php
/**
 * Text Chunking and Preprocessing for Dual Chatbot Plugin.
 *
 * @package DualChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Text chunking utility class.
 */
class DCB_Text_Chunker {
	/**
	 * Normalize text.
	 *
	 * @param string $text Input text.
	 * @return string Normalized text.
	 */
	public static function normalize( string $text ): string {
		// Trim whitespace.
		$text = trim( $text );

		// Replace multiple spaces with single space.
		$text = preg_replace( '/\s+/', ' ', $text );

		// Remove hard line breaks within paragraphs.
		$text = preg_replace( '/([^\n])\n([^\n])/', '$1 $2', $text );

		// Unicode normalization.
		if ( function_exists( 'normalizer_normalize' ) ) {
			$text = normalizer_normalize( $text, Normalizer::FORM_C );
		}

		return $text;
	}

	/**
	 * Approximate token count.
	 *
	 * Simple word-based heuristic (1 token ≈ 0.75 words for English/German).
	 *
	 * @param string $text Input text.
	 * @return int Estimated token count.
	 */
	public static function estimate_tokens( string $text ): int {
		$words = str_word_count( $text, 0, 'äöüÄÖÜß' );
		return (int) ceil( $words / 0.75 );
	}

	/**
	 * Split text into chunks with overlap.
	 *
	 * @param string $text       Input text.
	 * @param int    $chunk_size Chunk size in tokens.
	 * @param int    $overlap    Overlap in tokens.
	 * @return array Array of text chunks.
	 */
	public static function chunk( string $text, int $chunk_size = 800, int $overlap = 100 ): array {
		// Split into sentences.
		$sentences = preg_split( '/([.!?]+\s+)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );

		$chunks          = array();
		$current_chunk   = '';
		$current_tokens  = 0;
		$overlap_buffer  = '';
		$overlap_tokens  = 0;

		for ( $i = 0; $i < count( $sentences ); $i++ ) {
			$sentence       = $sentences[ $i ];
			$sentence_tokens = self::estimate_tokens( $sentence );

			// If adding this sentence exceeds chunk size, finalize current chunk.
			if ( $current_tokens + $sentence_tokens > $chunk_size && ! empty( $current_chunk ) ) {
				$chunks[] = trim( $current_chunk );

				// Start new chunk with overlap.
				$current_chunk  = $overlap_buffer . $sentence;
				$current_tokens = $overlap_tokens + $sentence_tokens;

				// Reset overlap buffer.
				$overlap_buffer = '';
				$overlap_tokens = 0;
			} else {
				$current_chunk  .= $sentence;
				$current_tokens += $sentence_tokens;
			}

			// Update overlap buffer.
			if ( $overlap > 0 ) {
				$overlap_buffer .= $sentence;
				$overlap_tokens += $sentence_tokens;

				// Trim overlap buffer if it exceeds overlap size.
				while ( $overlap_tokens > $overlap ) {
					// Remove from beginning of overlap buffer (simplified).
					$parts           = explode( ' ', $overlap_buffer, 2 );
					$removed         = $parts[0] ?? '';
					$overlap_buffer  = $parts[1] ?? '';
					$overlap_tokens -= self::estimate_tokens( $removed );
				}
			}
		}

		// Add final chunk.
		if ( ! empty( $current_chunk ) ) {
			$chunks[] = trim( $current_chunk );
		}

		return $chunks;
	}

	/**
	 * Create chunk metadata.
	 *
	 * @param string $bot       Bot type ('faq' or 'members').
	 * @param string $subscope  Subscope (for members).
	 * @param string $doc_title Document title.
	 * @param int    $seq       Chunk sequence number.
	 * @param array  $extra     Additional metadata.
	 * @return array Metadata array.
	 */
	public static function create_meta( string $bot, string $subscope, string $doc_title, int $seq, array $extra = array() ): array {
		return array_merge(
			array(
				'bot'       => $bot,
				'subscope'  => $subscope,
				'doc_title' => $doc_title,
				'seq'       => $seq,
			),
			$extra
		);
	}
}
