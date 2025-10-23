<?php
/**
 * Shortcode implementation for Dual Chatbot RAG.
 *
 * @package DualChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register dual_chatbot shortcode.
 */
function dcb_register_shortcode() {
	add_shortcode( 'dual_chatbot', 'dcb_render_shortcode' );
}
add_action( 'init', 'dcb_register_shortcode' );

/**
 * Render the dual_chatbot shortcode.
 *
 * @param array $atts Shortcode attributes.
 * @return string HTML output.
 */
function dcb_render_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'bot'      => 'faq',
			'subscope' => '',
		),
		$atts,
		'dual_chatbot'
	);

	$bot      = sanitize_text_field( $atts['bot'] );
	$subscope = sanitize_text_field( $atts['subscope'] );

	// Validate bot type.
	if ( ! in_array( $bot, array( 'faq', 'members' ), true ) ) {
		$bot = 'faq';
	}

	// Check permissions for members bot.
	if ( 'members' === $bot ) {
		if ( ! is_user_logged_in() ) {
			return '<div class="dcb-chat-widget dcb-error">' . esc_html__( 'Bitte melden Sie sich an, um den Mitglieder-Bot zu nutzen.', 'dual-chatbot' ) . '</div>';
		}

		if ( ! current_user_can( 'dcb_members_access' ) ) {
			return '<div class="dcb-chat-widget dcb-error">' . esc_html__( 'Sie haben keine Berechtigung für den Mitglieder-Bot.', 'dual-chatbot' ) . '</div>';
		}

		// Check subscope access if specified.
		if ( $subscope && ! dcb_check_user_subscope_access( $subscope ) ) {
			return '<div class="dcb-chat-widget dcb-error">' . esc_html__( 'Dieser Inhalt ist nur für bestimmte Mitglieder verfügbar.', 'dual-chatbot' ) . '</div>';
		}
	}

	// Enqueue scripts.
	wp_enqueue_script( 'dcb-chat-widget' );
	wp_enqueue_style( 'dcb-chat-widget' );

	// Create nonce for FAQ bot.
	$nonce = wp_create_nonce( 'dcb_faq_query' );

	// Build widget HTML.
	$widget_id = 'dcb-chat-' . wp_generate_password( 8, false );

	ob_start();
	?>
	<div id="<?php echo esc_attr( $widget_id ); ?>" 
		 class="dcb-chat-widget" 
		 data-bot="<?php echo esc_attr( $bot ); ?>" 
		 data-subscope="<?php echo esc_attr( $subscope ); ?>"
		 data-nonce="<?php echo esc_attr( $nonce ); ?>">
		<div class="dcb-chat-header">
			<h3><?php echo 'faq' === $bot ? esc_html__( 'FAQ Chatbot', 'dual-chatbot' ) : esc_html__( 'Mitglieder Chatbot', 'dual-chatbot' ); ?></h3>
		</div>
		<div class="dcb-chat-messages" id="<?php echo esc_attr( $widget_id ); ?>-messages">
			<div class="dcb-message dcb-message-bot">
				<?php
				echo esc_html(
					'faq' === $bot
						? __( 'Hallo! Ich bin der FAQ-Bot. Wobei kann ich helfen?', 'dual-chatbot' )
						: __( 'Willkommen! Ich bin der Mitglieder-Bot. Wie darf ich unterstützen?', 'dual-chatbot' )
				);
				?>
			</div>
		</div>
		<?php if ( 'faq' === $bot ) : ?>
		<div class="dcb-suggestions">
			<div class="dcb-suggestions-title"><?php esc_html_e( 'Häufige Fragen:', 'dual-chatbot' ); ?></div>
			<div class="dcb-suggestions-list"></div>
		</div>
		<?php endif; ?>
		<div class="dcb-chat-input">
			<input type="text" 
				   class="dcb-input-field" 
				   placeholder="<?php esc_attr_e( 'Ihre Frage eingeben...', 'dual-chatbot' ); ?>" 
				   id="<?php echo esc_attr( $widget_id ); ?>-input">
			<button class="dcb-send-button" id="<?php echo esc_attr( $widget_id ); ?>-send">
				<?php esc_html_e( 'Senden', 'dual-chatbot' ); ?>
			</button>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Check if current user has access to a subscope.
 *
 * @param string $subscope Subscope to check.
 * @return bool True if user has access.
 */
function dcb_check_user_subscope_access( string $subscope ): bool {
	if ( ! is_user_logged_in() ) {
		return false;
	}

	$access_map = json_decode( get_option( 'dcb_members_access_map', '{}' ), true );

	if ( ! isset( $access_map[ $subscope ] ) ) {
		return false;
	}

	$allowed      = $access_map[ $subscope ];
	$current_user = wp_get_current_user();

	// Check roles.
	if ( isset( $allowed['roles'] ) && is_array( $allowed['roles'] ) ) {
		foreach ( $allowed['roles'] as $role ) {
			if ( in_array( $role, $current_user->roles, true ) ) {
				return true;
			}
		}
	}

	// Check user IDs.
	if ( isset( $allowed['user_ids'] ) && is_array( $allowed['user_ids'] ) ) {
		if ( in_array( $current_user->ID, $allowed['user_ids'], true ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Enqueue chat widget assets.
 */
function dcb_enqueue_chat_widget_assets() {
	// Register script.
	wp_register_script(
		'dcb-chat-widget',
		plugins_url( 'assets/js/chat-widget.js', dirname( __FILE__ ) ),
		array(),
		'1.0.0',
		true
	);

	// Localize script.
	wp_localize_script(
		'dcb-chat-widget',
		'dcbChatWidget',
		array(
			'restUrl'   => rest_url( 'dualchatbot/v1' ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'strings'   => array(
				'error'             => __( 'Ein Fehler ist aufgetreten. Bitte versuchen Sie es erneut.', 'dual-chatbot' ),
				'rateLimited'       => __( 'Zu viele Anfragen. Bitte warten Sie einen Moment.', 'dual-chatbot' ),
				'thinking'          => __( 'Bot denkt nach...', 'dual-chatbot' ),
				'sources'           => __( 'Quellen:', 'dual-chatbot' ),
				'relatedQuestions'  => __( 'Verwandte Fragen:', 'dual-chatbot' ),
			),
		)
	);

	// Register style.
	wp_register_style(
		'dcb-chat-widget',
		plugins_url( 'assets/css/chat-widget.css', dirname( __FILE__ ) ),
		array(),
		'1.0.0'
	);
}
add_action( 'wp_enqueue_scripts', 'dcb_enqueue_chat_widget_assets' );
