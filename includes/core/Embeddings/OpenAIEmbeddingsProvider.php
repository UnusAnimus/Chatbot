<?php
/**
 * OpenAI Embeddings Provider for Dual Chatbot Plugin.
 *
 * @package DualChatbot
 */

namespace DualChatbot\Embeddings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OpenAI embeddings provider implementation.
 */
class OpenAIEmbeddingsProvider implements ProviderInterface {
	/**
	 * API key for OpenAI.
	 *
	 * @var string
	 */
	private $api_key;

	/**
	 * Model name for embeddings.
	 *
	 * @var string
	 */
	private $model;

	/**
	 * Constructor.
	 *
	 * @param string $api_key API key.
	 * @param string $model   Model name (default: text-embedding-ada-002).
	 */
	public function __construct( string $api_key, string $model = 'text-embedding-ada-002' ) {
		$this->api_key = $api_key;
		$this->model   = $model;
	}

	/**
	 * Generate embeddings for texts.
	 *
	 * @param array $texts Array of text strings.
	 * @return array List of float arrays (vectors).
	 * @throws \Exception On API errors.
	 */
	public function embed( array $texts ): array {
		if ( empty( $texts ) ) {
			return array();
		}

		$endpoint = 'https://api.openai.com/v1/embeddings';
		$body     = array(
			'model' => $this->model,
			'input' => $texts,
		);

		$args = array(
			'headers' => array(
				'Content-Type'  => 'application/json',
				'Authorization' => 'Bearer ' . $this->api_key,
			),
			'body'    => wp_json_encode( $body ),
			'timeout' => 60,
			'method'  => 'POST',
		);

		$response = wp_remote_post( $endpoint, $args );

		if ( is_wp_error( $response ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message, not output.
			throw new \Exception( 'OpenAI API error: ' . $response->get_error_message() );
		}

		$status = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			$body_str = wp_remote_retrieve_body( $response );
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message, not output.
			throw new \Exception( 'OpenAI API returned status ' . $status . ': ' . $body_str );
		}

		$json = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! isset( $json['data'] ) || ! is_array( $json['data'] ) ) {
			throw new \Exception( 'Invalid OpenAI API response format' );
		}

		$embeddings = array();
		foreach ( $json['data'] as $item ) {
			if ( isset( $item['embedding'] ) && is_array( $item['embedding'] ) ) {
				$embeddings[] = $item['embedding'];
			}
		}

		return $embeddings;
	}
}
