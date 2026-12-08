<?php
/**
 * Floating widget settings page class.
 *
 * Handles the admin settings page for configuring the floating
 * WhatsApp chat widget display and design options.
 *
 * @package    Magexchat_Multi_Agent_Chat
 * @subpackage Admin
 * @since      1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Floating widget settings page class.
 *
 * Manages the settings page for floating widget configuration.
 *
 * @since 1.0.0
 */
class Magexchat_Floating_Widget_Settings {

	/**
	 * Initialize the class and set up hooks.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'magexchat_register_floating_widget_settings' ) );
		add_action( 'wp_ajax_magexchat_search_agents', array( $this, 'magexchat_ajax_search_agents' ) );
	}

	/**
	 * Register floating widget settings.
	 *
	 * Registers all settings fields for the floating widget including
	 * selected agents, design options, and display settings.
	 *
	 * @since 1.0.0
	 */
	public function magexchat_register_floating_widget_settings() {

		register_setting( 'magexchat_floating_widget', 'magexchat_selected_agents', array( $this, 'magexchat_sanitize_agents' ) );
		register_setting( 'magexchat_floating_widget', 'magexchat_floating_widget_design', array( $this, 'magexchat_sanitize_floating_widget_design' ) );
		register_setting( 'magexchat_floating_widget', 'magexchat_floating_widget_display', array( $this, 'magexchat_sanitize_floating_widget_display' ) );
	}

	/**
	 * Sanitize selected agents input.
	 *
	 * Validates and sanitizes the array of selected agent IDs.
	 *
	 * @since 1.0.0
	 * @param array|mixed $input The input array of agent IDs.
	 * @return array Sanitized array of agent IDs.
	 */
	public function magexchat_sanitize_agents( $input ) {
		if ( ! is_array( $input ) ) {
			return array();
		}
		return array_map( 'absint', $input );
	}

	/**
	 * Sanitize floating widget design settings.
	 *
	 * Validates and sanitizes all design-related settings including
	 * title, subtitle, label, icon, and position.
	 *
	 * @since 1.0.0
	 * @param array $input The input array of design settings.
	 * @return array Sanitized array of design settings.
	 */
	public function magexchat_sanitize_floating_widget_design( $input ) {
		// Verify user capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			return array();
		}

		$sanitized = array(
			'magexchat_widget_title'      => wp_kses_post( $input['magexchat_widget_title'] ?? '' ),
			'magexchat_widget_subtitle'   => wp_kses_post( $input['magexchat_widget_subtitle'] ?? '' ),
			'magexchat_show_widget_label' => sanitize_text_field( $input['magexchat_show_widget_label'] ?? '' ),
			'magexchat_widget_label'      => wp_kses_post( $input['magexchat_widget_label'] ?? '' ),
			'magexchat_response_text'     => wp_kses_post( $input['magexchat_response_text'] ?? '' ),
			'magexchat_widget_icon'       => esc_url_raw( $input['magexchat_widget_icon'] ?? '' ),
		);
		$position = sanitize_text_field( $input['magexchat_widget_position'] ?? 'right' );
		$sanitized['magexchat_widget_position'] = in_array( $position, array( 'left', 'right' ), true ) ? $position : 'right';
		return $sanitized;
	}

	/**
	 * Sanitize floating widget display settings.
	 *
	 * Validates and sanitizes all display-related settings including
	 * device visibility, offline agent display, and page/post visibility.
	 *
	 * @since 1.0.0
	 * @param array $input The input array of display settings.
	 * @return array Sanitized array of display settings.
	 */
	public function magexchat_sanitize_floating_widget_display( $input ) {
		$sanitized = array(
			'magexchat_display_mobile'  => sanitize_text_field( $input['magexchat_display_mobile'] ?? 'off' ),
			'magexchat_show_offline'    => sanitize_text_field( $input['magexchat_show_offline'] ?? '' ),
			'magexchat_visibility'      => $this->magexchat_sanitize_visibility( $input['magexchat_visibility'] ?? array() ),
		);
		$display_desktop = sanitize_text_field( $input['magexchat_display_desktop'] ?? 'off' );
		$sanitized['magexchat_display_desktop'] = ( 'on' === $display_desktop ) ? 'on' : 'off';
		return $sanitized;
	}

	/**
	 * Sanitize visibility settings for post types.
	 *
	 * Validates and sanitizes the nested visibility array structure
	 * containing post type visibility modes and selected post IDs.
	 *
	 * @since 1.0.0
	 * @param array|mixed $visibility_input The input visibility array.
	 * @return array Sanitized visibility array.
	 */
	private function magexchat_sanitize_visibility( $visibility_input ) {
		// Ensure input is an array.
		if ( ! is_array( $visibility_input ) ) {
			return array();
		}

		// Get allowed post types (same filter as in settings page).
		$allowed_post_types = apply_filters(
			'magexchat_allowed_visibility_post_types',
			array( 'post', 'page' )
		);

		// Valid mode values.
		$valid_modes = array( 'all', 'include', 'exclude' );

		$sanitized = array();

		// Iterate through each post type in the input.
		foreach ( $visibility_input as $post_type => $post_type_settings ) {
			// Sanitize post type key - must be a valid post type slug and in allowed list.
			$post_type = sanitize_key( $post_type );
			if ( empty( $post_type ) || ! in_array( $post_type, $allowed_post_types, true ) ) {
				continue;
			}

			// Ensure post type settings is an array.
			if ( ! is_array( $post_type_settings ) ) {
				continue;
			}

			// Sanitize mode.
			$mode = isset( $post_type_settings['mode'] ) ? sanitize_text_field( $post_type_settings['mode'] ) : 'all';
			if ( ! in_array( $mode, $valid_modes, true ) ) {
				$mode = 'all'; // Default to 'all' if invalid.
			}

			// Sanitize post_ids array.
			$post_ids = array();
			if ( isset( $post_type_settings['post_ids'] ) && is_array( $post_type_settings['post_ids'] ) ) {
				$post_ids = array_filter( array_map( 'absint', $post_type_settings['post_ids'] ) );
			}

			// Build sanitized array for this post type.
			$sanitized[ $post_type ] = array(
				'mode'     => $mode,
				'post_ids' => $post_ids,
			);
		}

		return $sanitized;
	}

	/**
	 * Render the floating widget settings page.
	 *
	 * Outputs the HTML for the settings page with tabs for selecting
	 * agents, configuring design, and setting display options.
	 *
	 * @since 1.0.0
	 */
	public function magexchat_render_floating_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You do not have sufficient permissions to access this page.', 'magexchat-multi-agent-chat' )
			);
		}
		$selected_agents = get_option( 'magexchat_selected_agents', array() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Floating Widget Settings', 'magexchat-multi-agent-chat' ); ?></h1>

			<h2 class="nav-tab-wrapper">
				<a href="#tab-select-accounts" class="nav-tab nav-tab-active"><?php esc_html_e( 'Select Accounts', 'magexchat-multi-agent-chat' ); ?></a>
				<a href="#tab-design" class="nav-tab"><?php esc_html_e( 'Design Settings', 'magexchat-multi-agent-chat' ); ?></a>
				<a href="#tab-display" class="nav-tab"><?php esc_html_e( 'Display Settings', 'magexchat-multi-agent-chat' ); ?></a>
			</h2>

			<form method="post" action="options.php">
				<?php settings_fields( 'magexchat_floating_widget' ); ?>
				<div id="tab-select-accounts" class="magexchat-tab-content active">
					<div class="select-agent-wrap">
						<div class="magexchat-search-agent">
							<input type="text" id="magexchat_agent_search" class="regular-text" autocomplete="off" placeholder="<?php esc_attr_e( 'Search agent by name...', 'magexchat-multi-agent-chat' ); ?>" />
							<small><?php echo wp_kses_post( __( 'You can add new agents from <strong>Magexchat > Add New Agent</strong>', 'magexchat-multi-agent-chat' ) ); ?></small>
						</div>
						<div id="magexchat_search_results"></div>
					</div>

					<h3><?php esc_html_e( 'Selected Agents', 'magexchat-multi-agent-chat' ); ?></h3>
					<ul id="magexchat_selected_agents_list" class="magexchat-sortable">
						<?php
						if ( ! empty( $selected_agents ) ) {
							foreach ( $selected_agents as $agent_id ) {
								if ( get_post_status( $agent_id ) === 'publish' ) {
									$title      = get_the_title( $agent_id );
									$avatar     = get_post_meta( $agent_id, 'magexchat_avatar', true );
									$agent_dept = get_post_meta( $agent_id, 'magexchat_dept', true );
									$avatar     = $avatar ? esc_url( $avatar ) : MAGEXCHAT_PLUGIN_URL . 'assets/images/whatsapp-default.png';
									?>
									<li class="magexchat-agent-item" data-id="<?php echo esc_attr( $agent_id ); ?>">
										<img src="<?php echo esc_url( $avatar ); ?>" class="magexchat-avatar" />
										<div class="magexchat-agent-info">
											<span class="agent-name"><?php echo esc_html( $title ); ?></span>
											<?php if ( isset( $agent_dept ) && ! empty( $agent_dept ) ) { ?>
												<span class="agent-dept"><?php echo esc_attr( $agent_dept ); ?></span>
											<?php } ?>
											<?php
											$week_days          = Magexchat_Agent_Timing::magexchat_get_week_days_short();
											$agent_availability = Magexchat_Agent_Timing::magexchat_agent_weekday_availability( $agent_id );
											?>
											<div class="magexchat-agent-availability">
												<?php foreach ( $week_days as $key => $day ) { ?>
													<span class="<?php echo ( isset( $agent_availability[ $key ] ) && 1 === $agent_availability[ $key ] ) ? 'magexchat-online' : 'magexchat-offline'; ?>">
														<?php echo esc_attr( $day ); ?>
													</span>
												<?php } ?>
												
											</div>
											<input type="hidden" name="magexchat_selected_agents[]" value="<?php echo esc_attr( $agent_id ); ?>" />
										</div>
										<div class="magexchat-agent-action">
											<a class="magexchat-btn-remove" title="<?php esc_attr_e( 'Remove', 'magexchat-multi-agent-chat' ); ?>"></a>
										</div>
									</li>
									<?php
								}
							}
						} else {
							echo '<li class="magexchat-no-agent">' . esc_html__( 'No agents selected', 'magexchat-multi-agent-chat' ) . '</li>';
						}
						?>
					</ul>
				</div>

				<div id="tab-design" class="magexchat-tab-content" style="display:none;">
					<?php
					$floating_widget_design = get_option( 'magexchat_floating_widget_design', array() );
					$widget_title           = $floating_widget_design['magexchat_widget_title'] ?? '';
					$widget_subtitle        = $floating_widget_design['magexchat_widget_subtitle'] ?? '';
					$show_widget_label      = $floating_widget_design['magexchat_show_widget_label'] ?? '1';
					$widget_label           = $floating_widget_design['magexchat_widget_label'] ?? '';
					$response_text          = $floating_widget_design['magexchat_response_text'] ?? '';
					$widget_icon            = $floating_widget_design['magexchat_widget_icon'] ?? '';
					$widget_position        = $floating_widget_design['magexchat_widget_position'] ?? 'right';
					?>
					<table class="form-table">
						<tr>
							<th scope="row"><label for="magexchat_widget_title"><?php esc_html_e( 'Widget Title', 'magexchat-multi-agent-chat' ); ?></label></th>
							<td><input type="text" name="magexchat_floating_widget_design[magexchat_widget_title]" id="magexchat_widget_title" class="regular-text" value="<?php echo esc_attr( $widget_title ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="magexchat_widget_subtitle"><?php esc_html_e( 'Widget Sub Title', 'magexchat-multi-agent-chat' ); ?></label></th>
							<td><input type="text" name="magexchat_floating_widget_design[magexchat_widget_subtitle]" id="magexchat_widget_subtitle" class="regular-text" value="<?php echo esc_attr( $widget_subtitle ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="magexchat_show_widget_label"><?php esc_html_e( 'Show Widget Label', 'magexchat-multi-agent-chat' ); ?></label></th>
							<td>
								<label class="magexchat-switch">
									<input type="checkbox" name="magexchat_floating_widget_design[magexchat_show_widget_label]" id="magexchat_show_widget_label" value="1" <?php checked( $show_widget_label, '1' ); ?>>
									<span class="magexchat-slider"></span>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="magexchat_widget_label"><?php esc_html_e( 'Widget Label', 'magexchat-multi-agent-chat' ); ?></label></th>
							<td><input type="text" name="magexchat_floating_widget_design[magexchat_widget_label]" id="magexchat_widget_label" class="regular-text" value="<?php echo esc_attr( $widget_label ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="magexchat_response_text"><?php esc_html_e( 'Response Time Text', 'magexchat-multi-agent-chat' ); ?></label></th>
							<td><input type="text" name="magexchat_floating_widget_design[magexchat_response_text]" id="magexchat_response_text" class="regular-text" value="<?php echo esc_attr( $response_text ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Custom Icon', 'magexchat-multi-agent-chat' ); ?></th>
							<td>
								<input type="hidden" name="magexchat_floating_widget_design[magexchat_widget_icon]" id="magexchat_widget_icon" value="<?php echo esc_attr( $widget_icon ); ?>">
								<img id="magexchat_widget_icon_preview" src="<?php echo esc_url( $widget_icon ); ?>" style="display: <?php echo $widget_icon ? 'block' : 'none'; ?>;">
								<br>
								<button type="button" class="button" id="magexchat_widget_icon_button"><?php esc_html_e( 'Upload Icon', 'magexchat-multi-agent-chat' ); ?></button>
								<button type="button" class="button" id="magexchat_widget_icon_remove" style="display: <?php echo $widget_icon ? 'inline-block' : 'none'; ?>;"><?php esc_html_e( 'Remove', 'magexchat-multi-agent-chat' ); ?></button>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Display Position', 'magexchat-multi-agent-chat' ); ?></th>
							<td>
								<label><input type="radio" name="magexchat_floating_widget_design[magexchat_widget_position]" value="left" <?php checked( $widget_position, 'left' ); ?>> <?php esc_html_e( 'Left', 'magexchat-multi-agent-chat' ); ?></label><br>
								<label><input type="radio" name="magexchat_floating_widget_design[magexchat_widget_position]" value="right" <?php checked( $widget_position, 'right' ); ?>> <?php esc_html_e( 'Right', 'magexchat-multi-agent-chat' ); ?></label>
							</td>
						</tr>
					</table>
				</div>

				<div id="tab-display" class="magexchat-tab-content" style="display:none;">
					<?php
					$floating_widget_display = get_option( 'magexchat_floating_widget_display', array() );
					$display_desktop         = $floating_widget_display['magexchat_display_desktop'] ?? 'on';
					$display_mobile          = $floating_widget_display['magexchat_display_mobile'] ?? 'on';
					$show_offline            = $floating_widget_display['magexchat_show_offline'] ?? '1';
					$display_on_pages        = $floating_widget_display['magexchat_page_visibility']['mode'] ?? 'all';
					$selected_pages          = $floating_widget_display['magexchat_page_visibility']['pages'] ?? array();
					$display_on_posts        = $floating_widget_display['magexchat_post_visibility']['mode'] ?? 'all';
					$selected_posts          = $floating_widget_display['magexchat_post_visibility']['posts'] ?? array();
					$visibility_post_types   = $floating_widget_display['magexchat_visibility'] ?? array();

					$magexchat_post_types = apply_filters(
						'magexchat_allowed_visibility_post_types',
						array( 'post', 'page' )
					);

					?>
					<table class="form-table">
						<tr>
							<th scope="row"><label for="magexchat_display_desktop"><?php esc_html_e( 'Display on Desktop', 'magexchat-multi-agent-chat' ); ?></label></th>
							<td>
								<label class="magexchat-switch">
									<input type="checkbox" name="magexchat_floating_widget_display[magexchat_display_desktop]" id="magexchat_display_desktop" value="on" <?php checked( $display_desktop, 'on' ); ?>>
									<span class="magexchat-slider"></span>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="magexchat_display_mobile"><?php esc_html_e( 'Display on Mobile', 'magexchat-multi-agent-chat' ); ?></label></th>
							<td>
								<label class="magexchat-switch">
									<input type="checkbox" name="magexchat_floating_widget_display[magexchat_display_mobile]" id="magexchat_display_mobile" value="on" <?php checked( $display_mobile, 'on' ); ?>>
									<span class="magexchat-slider"></span>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="magexchat_show_offline"><?php esc_html_e( 'Show Offline Agents', 'magexchat-multi-agent-chat' ); ?></label></th>
							<td>
								<label class="magexchat-switch">
									<input type="checkbox" name="magexchat_floating_widget_display[magexchat_show_offline]" id="magexchat_show_offline" value="1" <?php checked( $show_offline, '1' ); ?>>
									<span class="magexchat-slider"></span>
								</label>
							</td>
						</tr>
						<?php
						foreach ( $magexchat_post_types as $post_type ) :
							$post_type_object = get_post_type_object( $post_type );
							if ( $post_type_object ) {
								$post_type_name   = $post_type_object->labels->name;
								$display_on_posts = $visibility_post_types[ $post_type ]['mode'] ?? 'all';
								$selected_posts   = $visibility_post_types[ $post_type ]['post_ids'] ?? array();
								?>
								<tr data-post-type="<?php echo esc_attr( $post_type ); ?>">
									<th scope="row">
										<label for="magexchat_<?php echo esc_attr( $post_type ); ?>_visibility_mode">
										<?php
											/* translators: %s: Post type name (e.g., Posts, Pages) */
											printf( esc_html__( 'Display on %s', 'magexchat-multi-agent-chat' ), esc_html( $post_type_name ) );
										?>
										</label>
									</th>
									<td>
										<select name="magexchat_floating_widget_display[magexchat_visibility][<?php echo esc_attr( $post_type ); ?>][mode]" id="magexchat_<?php echo esc_attr( $post_type ); ?>_visibility_mode" class="magexchat-select" data-posttype-name="<?php echo esc_attr( $post_type ); ?>">
											<option value="all" <?php selected( $display_on_posts, 'all' ); ?>>
												<?php
													/* translators: %s: Post type name (e.g., Posts, Pages) */
													printf( esc_html__( 'Show on all %s', 'magexchat-multi-agent-chat' ), esc_html( $post_type_name ) );
												?>
											</option>
											<option value="include" <?php selected( $display_on_posts, 'include' ); ?>>
												<?php
													/* translators: %s: Post type name (e.g., Posts, Pages) */
													printf( esc_html__( 'Show on these %s', 'magexchat-multi-agent-chat' ), esc_html( $post_type_name ) );
												?>
											</option>
											<option value="exclude" <?php selected( $display_on_posts, 'exclude' ); ?>>
												<?php
													/* translators: %s: Post type name (e.g., Posts, Pages) */
													printf( esc_html__( 'Hide on these %s', 'magexchat-multi-agent-chat' ), esc_html( $post_type_name ) );
												?>
											</option>
										</select>
									</td>
								</tr>
								<?php $row_style = $this->show_hide_cpt_visibility_rows( $post_type, $visibility_post_types ); ?>
								<tr class="magexchat-display-on-<?php echo esc_attr( $post_type ); ?>" <?php echo wp_kses_post( $row_style ); ?>>
									<th scope="row">
										<label for="magexchat_visibility_<?php echo esc_attr( $post_type ); ?>">
											<?php
												/* translators: %s: Post type name (e.g., Posts, Pages) */
												printf( esc_html__( 'Selected %s', 'magexchat-multi-agent-chat' ), esc_html( $post_type_name ) );
											?>
										</label>
									</th>
									<td>
									<?php $posts = $this->magexchat_get_cpt_posts_list( $post_type ); ?>
										<select name="magexchat_floating_widget_display[magexchat_visibility][<?php echo esc_attr( $post_type ); ?>][post_ids][]" id="magexchat_visibility_<?php echo esc_attr( $post_type ); ?>" multiple="multiple" class="select magexchat-select2">
											<?php if ( isset( $posts ) && ! empty( $posts ) ) : ?>
												<?php foreach ( $posts as $key => $post ) : ?>
													<option value="<?php echo esc_attr( $key ); ?>" <?php echo ( ! empty( $selected_posts ) && in_array( $key, $selected_posts, true ) ) ? 'selected' : ''; ?>><?php echo esc_attr( $post ); ?></option>
												<?php endforeach; ?>
											<?php endif; ?>
										</select>
									</td>
								</tr>
								<?php
							}
						endforeach;
						?>
					</table>
				</div>
				<?php submit_button( esc_html__( 'Save Settings', 'magexchat-multi-agent-chat' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Show/hide the visibility rows for a custom post type.
	 *
	 * @since 1.0.0
	 * @param string $cpt_posttype The post type to show/hide the visibility rows for.
	 * @param array  $visibility_post_types The visibility settings for the custom post type.
	 * @return string The HTML attributes for the visibility rows.
	 */
	public function show_hide_cpt_visibility_rows( $cpt_posttype, $visibility_post_types ) {
		if ( isset( $cpt_posttype ) && ! empty( $cpt_posttype ) && isset( $visibility_post_types[ $cpt_posttype ] ) ) {
			$mode = $visibility_post_types[ $cpt_posttype ]['mode'];
			if ( 'include' === $mode || 'exclude' === $mode ) {
				return '';
			} else {
				return 'style="display:none;"';
			}
		}
		return 'style="display:none;"';
	}


	/**
	 * AJAX handler for searching agents.
	 *
	 * Handles AJAX requests to search for agents by name and returns
	 * matching results with agent information.
	 *
	 * @since 1.0.0
	 */
	public function magexchat_ajax_search_agents() {

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Insufficient permissions.', 'magexchat-multi-agent-chat' ) ) );
		}
		// Verify nonce.
		check_ajax_referer( 'magexchat_agent_search', '_ajax_nonce' );
		$results = array();
		$term    = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';

		if ( empty( $term ) || strlen( $term ) < 2 ) {
			wp_send_json_success( array() );
		}

		if ( isset( $term ) && ! empty( $term ) ) :
			$args  = array(
				'post_type'      => 'magex-wa-account',
				'post_status'    => 'publish',
				's'              => $term,
				'posts_per_page' => apply_filters( 'magexchat_wa_agents_posts_per_page', 100 ),
				'no_found_rows'  => true,
			);
			$query = new WP_Query( $args );

			if ( is_wp_error( $query ) ) {
				wp_send_json_error( array( 'message' => esc_html__( 'Search failed.', 'magexchat-multi-agent-chat' ) ) );
			}

			foreach ( $query->posts as $post ) {
				$avatar             = get_post_meta( $post->ID, 'magexchat_avatar', true );
				$avatar             = $avatar ? esc_url( $avatar ) : MAGEXCHAT_PLUGIN_URL . 'assets/images/whatsapp-default.png';
				$agent_dept         = get_post_meta( $post->ID, 'magexchat_dept', true );
				$agent_availability = Magexchat_Agent_Timing::magexchat_agent_weekday_availability( $post->ID );
				$week_days          = Magexchat_Agent_Timing::magexchat_get_week_days_short();
				$results[]          = array(
					'id'           => $post->ID,
					'name'         => $post->post_title,
					'avatar'       => $avatar,
					'dept'         => $agent_dept,
					'availability' => $agent_availability,
					'week_days'    => $week_days,
				);
			}
		endif;

		wp_send_json_success( $results );
	}

	/**
	 * Get list of all published posts.
	 *
	 * Retrieves all published posts for use in visibility settings.
	 *
	 * @since 1.0.0
	 * @return array Associative array of post IDs and titles.
	 * @param string $post_type The post type to get the list of posts for.
	 */
	public function magexchat_get_cpt_posts_list( $post_type ) {
		$posts = array();
		$args  = array(
			'post_type'      => $post_type,
			'posts_per_page' => apply_filters( 'magexchat_wa_agents_posts_per_page', 100 ),
			'post_status'    => 'publish',
			'orderby'        => 'title',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		);
		$query = new WP_Query( $args );
		if ( ! empty( $query->posts ) ) {
			foreach ( $query->posts as $post ) {
				$posts[ $post->ID ] = $post->post_title;
			}
		}
		wp_reset_postdata();
		return $posts;
	}
}