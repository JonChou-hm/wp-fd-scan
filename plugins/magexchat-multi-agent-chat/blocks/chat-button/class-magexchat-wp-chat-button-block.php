<?php
/**
 * Exit if accessed directly.
 *
 * @since      1.0.0
 * @package    Magexchat_Multi_Agent_Chat
 * @subpackage Blocks\Chat_Button
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class to handle the WhatsApp Chat Button Gutenberg Block.
 *
 * @since 1.0.0
 * @package    Magexchat_Multi_Agent_Chat
 * @subpackage Blocks\Chat_Button
 */
class Magexchat_WP_Chat_Button_Block {
	/**
	 * Initialize the block by registering it.
	 */
	public function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'magexchat_enqueue_block_assets' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'magexchat_enqueue_block_editor_assets' ) );
		add_action( 'init', array( $this, 'magexchat_register_block' ) );
		add_action( 'rest_api_init', array( $this, 'magexchat_register_rest_routes' ) );
	}

	/**
	 * Enqueue block assets.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function magexchat_enqueue_block_assets() {
		// Enqueue frontend styles if they exist.
		if ( file_exists( MAGEXCHAT_PLUGIN_DIR . 'blocks/chat-button/build/style-index.css' ) ) {
			wp_enqueue_style(
				'magexchat-chat-button-style',
				MAGEXCHAT_PLUGIN_URL . 'blocks/chat-button/build/style-index.css',
				array(),
				MAGEXCHAT_VERSION,
			);
		}
	}

	/**
	 * Enqueue block editor assets and localize data.
	 *
	 * @since 1.0.0
	 */
	public function magexchat_enqueue_block_editor_assets() {
		// Prepare localized data.
		$localized_data = array(
			'pluginUrl'     => MAGEXCHAT_PLUGIN_URL,
			'pluginVersion' => MAGEXCHAT_VERSION,
			'restUrl'       => rest_url( 'magexchat/v1/' ),
			'restNonce'     => wp_create_nonce( 'wp_rest' ),
			'strings'       => array(
				'selectAgentSettings'            => esc_html__( 'Select Agent Settings', 'magexchat-multi-agent-chat' ),
				'AgentSelection'                 => esc_html__( 'Agent Selection', 'magexchat-multi-agent-chat' ),
				'loadingAgents'                  => esc_html__( 'Loading agents...', 'magexchat-multi-agent-chat' ),
				'ButtonSettings'                 => esc_html__( 'Button Settings', 'magexchat-multi-agent-chat' ),
				'PhoneNumber'                    => esc_html__( 'WhatsApp Number or Group Link', 'magexchat-multi-agent-chat' ),
				'EnterWhatsAppNumberOrGroupLink' => esc_html__( 'Enter WhatsApp number or group link', 'magexchat-multi-agent-chat' ),
				'AgentName'                      => esc_html__( 'Agent Name', 'magexchat-multi-agent-chat' ),
				'ButtonLabel'                    => esc_html__( 'Button Label', 'magexchat-multi-agent-chat' ),
				'AvatarSettings'                 => esc_html__( 'Avatar Settings', 'magexchat-multi-agent-chat' ),
				'Avatar'                         => esc_html__( 'Avatar', 'magexchat-multi-agent-chat' ),
				'ReplaceAvatar'                  => esc_html__( 'Replace Avatar', 'magexchat-multi-agent-chat' ),
				'SelectAvatar'                   => esc_html__( 'Select Avatar', 'magexchat-multi-agent-chat' ),
				'RemoveAvatar'                   => esc_html__( 'Remove Avatar', 'magexchat-multi-agent-chat' ),
				'ButtonStyleSettings'            => esc_html__( 'Button Style Settings', 'magexchat-multi-agent-chat' ),
				'ButtonShape'                    => esc_html__( 'Button Shape', 'magexchat-multi-agent-chat' ),
				'Round'                          => esc_html__( 'Round', 'magexchat-multi-agent-chat' ),
				'Square'                         => esc_html__( 'Square', 'magexchat-multi-agent-chat' ),
				'ButtonColorSettings'            => esc_html__( 'Button Color Settings', 'magexchat-multi-agent-chat' ),
				'BackgroundColor'                => esc_html__( 'Background Color', 'magexchat-multi-agent-chat' ),
				'TextColor'                      => esc_html__( 'Text Color', 'magexchat-multi-agent-chat' ),
				'ColorThemes'                    => esc_html__( 'Color Themes', 'magexchat-multi-agent-chat' ),
				'WhatsAppGreen'                  => esc_html__( 'WhatsApp Green', 'magexchat-multi-agent-chat' ),
				'DarkGreen'                      => esc_html__( 'Dark Green', 'magexchat-multi-agent-chat' ),
				'Blue'                           => esc_html__( 'Blue', 'magexchat-multi-agent-chat' ),
				'Red'                            => esc_html__( 'Red', 'magexchat-multi-agent-chat' ),
				'Yellow'                         => esc_html__( 'Yellow', 'magexchat-multi-agent-chat' ),
				'Purple'                         => esc_html__( 'Purple', 'magexchat-multi-agent-chat' ),
				'Orange'                         => esc_html__( 'Orange', 'magexchat-multi-agent-chat' ),
				'Gray'                           => esc_html__( 'Gray', 'magexchat-multi-agent-chat' ),
				'Black'                          => esc_html__( 'Black', 'magexchat-multi-agent-chat' ),
				'White'                          => esc_html__( 'White', 'magexchat-multi-agent-chat' ),
				'customButtonLabel'              => esc_html__( 'Custom Button', 'magexchat-multi-agent-chat' ),
				'selectAgent'                    => esc_html__( 'Select an agent', 'magexchat-multi-agent-chat' ),
				'noAgentsFound'                  => esc_html__( 'No agents found.', 'magexchat-multi-agent-chat' ),
				'agentFoundError'                => esc_html__( 'Error fetching agents:', 'magexchat-multi-agent-chat' ),
			),
			'settings'      => array(
				'defaultShape'  => 'round',
				'allowedShapes' => array( 'round', 'square' ),
			),
		);

		// Add inline script early to ensure data is available before block script loads.
		// This prevents the "blank first call" issue.
		wp_add_inline_script(
			'wp-blocks', // Use wp-blocks as it loads early.
			'window.magexchatChatButtonData = ' . wp_json_encode( $localized_data ) . ';',
			'before'
		);

		// Also try to localize the actual block script if we can find it.
		// WordPress auto-enqueues block scripts with handle: block-{namespace}-{blockname}-editor-script.
		$block_handle = 'block-magexchat-chat-button-editor-script';

		// Register and enqueue with localization as backup.
		if ( ! wp_script_is( $block_handle, 'registered' ) ) {
			$asset_file_path = MAGEXCHAT_PLUGIN_DIR . 'blocks/chat-button/build/index.asset.php';
			if ( file_exists( $asset_file_path ) ) {
				$asset_file = include $asset_file_path;
				wp_register_script(
					$block_handle,
					MAGEXCHAT_PLUGIN_URL . 'blocks/chat-button/build/index.js',
					$asset_file['dependencies'],
					$asset_file['version'],
					true
				);
				wp_localize_script( $block_handle, 'magexchatChatButtonData', $localized_data );
			}
		} else {
			// Script already registered, just localize it.
			wp_localize_script( $block_handle, 'magexchatChatButtonData', $localized_data );
		}
	}
	/**
	 * Register the block.
	 *
	 * @return void if block.json is not found or if the block is not registered successfully
	 * @since 1.0.0
	 */
	public function magexchat_register_block() {
		$block_json_path = MAGEXCHAT_PLUGIN_DIR . 'blocks/chat-button/build/block.json';
		if ( ! file_exists( $block_json_path ) ) {
			$block_json_path = MAGEXCHAT_PLUGIN_DIR . 'blocks/chat-button/block.json';
			if ( ! file_exists( $block_json_path ) ) {
				return;
			}
			$block_dir = MAGEXCHAT_PLUGIN_DIR . 'blocks/chat-button';
		} else {
			$block_dir = MAGEXCHAT_PLUGIN_DIR . 'blocks/chat-button/build';
		}

		// Register the block using metadata from block.json.
		$result = register_block_type(
			$block_dir,
			array(
				'render_callback' => array( $this, 'magexchat_render_chat_button' ),
			)
		);
	}

	/**
	 * Render callback for the chat button block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string Rendered output.
	 */
	public function magexchat_render_chat_button( $attributes ) {
		$advance_class         = isset( $attributes['className'] ) ? esc_attr( $attributes['className'] ) : '';
		$agent_id              = isset( $attributes['agentId'] ) ? intval( $attributes['agentId'] ) : 0;
		$is_custom             = isset( $attributes['isCustom'] ) && $attributes['isCustom'];
		$phone_number          = isset( $attributes['phoneNumber'] ) ? esc_attr( $attributes['phoneNumber'] ) : '';
		$agent_name            = isset( $attributes['agentName'] ) ? esc_attr( $attributes['agentName'] ) : '';
		$button_label          = isset( $attributes['buttonLabel'] ) ? esc_attr( $attributes['buttonLabel'] ) : '';
		$avatar_url            = isset( $attributes['avatarUrl'] ) ? esc_url( $attributes['avatarUrl'] ) : '';
		$button_shape          = isset( $attributes['buttonShape'] ) ? esc_attr( $attributes['buttonShape'] ) : 'magexchat-round';
		$bg_color              = isset( $attributes['backgroundColor'] ) ? esc_attr( $attributes['backgroundColor'] ) : '#25D366';
		$text_color            = isset( $attributes['textColor'] ) ? esc_attr( $attributes['textColor'] ) : '#ffffff';
		$agent_predefined_text = get_post_meta( $agent_id, 'magexchat_predefined_text', true ) ?? '';

		// Build wrapper classes.
		$wrapper_classes = array( 'magexchat-button-wrap' );
		if ( $advance_class ) {
			$wrapper_classes[] = $advance_class;
		}
		$wrapper_class_string = implode( ' ', $wrapper_classes );

		// Build inline styles.
		$button_styles   = array();
		$button_styles[] = sprintf( 'background-color: %s;', $bg_color );
		$button_styles[] = sprintf( 'color: %s;', $text_color );

		$aget_button_class = $avatar_url ? 'magexchat-avatar' : 'magexchat-no-avatar';

		$magexchat_analytic_settings = get_option( 'magexchat_analytics_settings', array() );
		$magexchat_ga_tracking       = isset( $magexchat_analytic_settings['ga_enabled'] ) && ! empty( $magexchat_analytic_settings['ga_enabled'] ) ? 'magexchat-track-ga' : '';
		$magexchat_fb_tracking       = isset( $magexchat_analytic_settings['fb_enabled'] ) && ! empty( $magexchat_analytic_settings['fb_enabled'] ) ? 'magexchat-track-fb' : '';

		$button_classes   = array();
		$button_classes[] = $button_shape;
		$button_classes[] = $magexchat_ga_tracking;
		$button_classes[] = $magexchat_fb_tracking;
		$button_classes[] = $aget_button_class;
		// Build output.
		ob_start();
		?>
		<div class="<?php echo esc_attr( $wrapper_class_string ); ?>">
			<a 
				href="#" 
				class="magexchat-button <?php echo ( isset( $button_classes ) && ! empty( $button_classes ) ) ? esc_attr( implode( ' ', $button_classes ) ) : ''; ?>" 
				<?php echo ( isset( $button_styles ) && ! empty( $button_styles ) ) ? 'style="' . esc_attr( implode( ' ', $button_styles ) ) . '"' : ''; ?>
				data-phone="<?php echo esc_attr( $phone_number ); ?>" 
				data-agentname="<?php echo esc_attr( $agent_name ); ?>" 
				data-predefinedtext="<?php echo esc_attr( $agent_predefined_text ); ?>"
			>
				<div class="magexchat-button-icon">
					<?php if ( $avatar_url ) : ?>
						<img src="<?php echo esc_url( $avatar_url ); ?>" alt="<?php echo esc_attr( $agent_name ); ?>"/>
					<?php endif; ?>
				</div>
				<div class="magexchat-button-info">
					<div class="magexchat-button-info-inner">
						<div class="magexchat-btn-agent-name"><?php echo esc_html( $agent_name ); ?></div>
						<div class="magexchat-btn-agent-text"><?php echo esc_html( $button_label ); ?></div>
					</div>
				</div>
			</a>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Register REST API endpoint for magex-wa-account.
	 *
	 * @since 1.0.0
	 */
	public function magexchat_register_rest_routes() {
		register_rest_route(
			'magexchat/v1',
			'/agents',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'magexchat_get_agents' ),
				'permission_callback' => array( $this, 'magexchat_rest_permission_check' ),
			)
		);
	}

	/**
	 * Check permissions for REST API requests.
	 *
	 * Verifies nonce (when provided) and checks user capabilities.
	 * Supports both cookie-based authentication (Gutenberg editor) and nonce-based authentication.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The REST API request object.
	 * @return bool|WP_Error True if user has permission, WP_Error otherwise.
	 */
	public function magexchat_rest_permission_check( $request ) {
		// Check user capability first.
		if ( ! current_user_can( 'edit_posts' ) ) {
			return new WP_Error(
				'rest_forbidden',
				esc_html__( 'You do not have permission to access this resource.', 'magexchat-multi-agent-chat' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		/**
		 * Filters whether nonce verification is required for REST API requests.
		 *
		 * @since 1.0.0
		 * @param bool $require_nonce Whether to require nonce verification. Default false (allows cookie auth).
		 */
		$require_nonce = apply_filters( 'magexchat_rest_require_nonce', false );

		// Verify nonce if provided (required for external requests, optional for cookie-authenticated requests).
		$nonce = $request->get_header( 'X-WP-Nonce' );

		if ( empty( $nonce ) ) {
			// Try to get nonce from _wpnonce parameter as fallback.
			$nonce = $request->get_param( '_wpnonce' );
		}

		// If nonce is provided, it must be valid.
		if ( ! empty( $nonce ) ) {
			$nonce_verified = wp_verify_nonce( sanitize_text_field( $nonce ), 'wp_rest' );
			if ( ! $nonce_verified ) {
				return new WP_Error(
					'rest_invalid_nonce',
					esc_html__( 'Invalid security token. Please refresh the page and try again.', 'magexchat-multi-agent-chat' ),
					array( 'status' => 403 )
				);
			}
		} elseif ( $require_nonce ) {
			// If filter requires nonce and none provided, reject request.
			return new WP_Error(
				'rest_missing_nonce',
				esc_html__( 'Security token is required.', 'magexchat-multi-agent-chat' ),
				array( 'status' => 403 )
			);
		}

		// If no nonce provided and not required, rely on cookie authentication (valid for logged-in admin users).
		// This allows Gutenberg editor to work with cookie-based auth.
		// but we still require the capability check above.
		return true;
	}

	/**
	 * Get agents via REST API.
	 *
	 * Retrieves all published WhatsApp agent accounts for use in the Gutenberg block.
	 *
	 * @since 1.0.0
	 */
	public function magexchat_get_agents() {
		$args = array(
			'post_type'      => 'magex-wa-account',
			'posts_per_page' => apply_filters( 'magexchat_wa_agents_posts_per_page', 100 ), // Limit results for performance.
			'post_status'    => 'publish',
			'orderby'        => 'title',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		);

		$posts = get_posts( $args );

		if ( is_wp_error( $posts ) ) {
			return new WP_Error(
				'rest_query_error',
				esc_html__( 'Error retrieving agents.', 'magexchat-multi-agent-chat' ),
				array( 'status' => 500 )
			);
		}

		$agents = array();

		foreach ( $posts as $post ) {
			$avatar = get_post_meta( $post->ID, 'magexchat_avatar', true );
			$number = get_post_meta( $post->ID, 'magexchat_number', true );

			$agents[] = array(
				'id'               => absint( $post->ID ),
				'magexchat_name'         => sanitize_text_field( $post->post_title ),
				'magexchat_number'       => sanitize_text_field( $number ),
				'magexchat_avatar'       => esc_url_raw( $avatar ),
				'magexchat_button_label' => sanitize_text_field( get_post_meta( $post->ID, 'magexchat_label', true ) ),
				'magexchat_shape'        => sanitize_text_field( get_post_meta( $post->ID, 'magexchat_shape', true ) ),
				'magexchat_bg_color'     => sanitize_hex_color( get_post_meta( $post->ID, 'magexchat_bg_color', true ) ),
				'magexchat_text_color'   => sanitize_hex_color( get_post_meta( $post->ID, 'magexchat_text_color', true ) ),
			);
		}

		return new WP_REST_Response( $agents, 200 );
	}

}
