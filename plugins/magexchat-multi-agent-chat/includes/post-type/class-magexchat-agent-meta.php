<?php
/**
 * Agent meta boxes and fields management class.
 *
 * Handles all meta boxes, fields, and data saving for
 * the agent custom post type.
 *
 * @package    Magexchat_Multi_Agent_Chat
 * @subpackage Includes/Post_Type
 * @since      1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Agent meta boxes and fields class.
 *
 * Manages meta boxes, field rendering, and data validation/saving.
 *
 * @since 1.0.0
 */
class Magexchat_Agent_Meta {

	/**
	 * Initialize the class and set up hooks.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'magexchat_enqueue_admin_scripts' ) );
		add_action( 'add_meta_boxes', array( $this, 'magexchat_register_metaboxes' ) );
		add_action( 'save_post', array( $this, 'magexchat_save_agent_meta' ), 10, 2 );
		add_action( 'admin_notices', array( $this, 'magexchat_admin_notices' ) );
	}

	/**
	 * Enqueue admin scripts and styles.
	 *
	 * Loads necessary scripts and styles for the agent edit screen,
	 * including media uploader, color picker, and timepicker.
	 *
	 * @since 1.0.0
	 * @param string $hook The current admin page hook.
	 */
	public function magexchat_enqueue_admin_scripts( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}

		$screen = get_current_screen();

		if ( ! $screen || 'magex-wa-account' !== $screen->post_type ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );
		wp_enqueue_style( 'jquery-timepicker-css', MAGEXCHAT_PLUGIN_URL . 'assets/css/vendor/timepicker/jquery.timepicker.min.css', array(), MAGEXCHAT_VERSION );
		wp_enqueue_script( 'jquery-timepicker-js', MAGEXCHAT_PLUGIN_URL . 'assets/js/vendor/timepicker/jquery.timepicker.min.js', array( 'jquery' ), MAGEXCHAT_VERSION, true );
	}

	/**
	 * Register meta boxes for agent post type.
	 *
	 * Registers all meta boxes needed for agent information,
	 * availability, and button styling.
	 *
	 * @since 1.0.0
	 */
	public function magexchat_register_metaboxes() {
		/**
		 * Fires before registering agent meta boxes.
		 *
		 * @since 1.0.0
		 */
		do_action( 'magexchat_before_register_metaboxes' );

		add_meta_box(
			'magexchat_agent_info',
			apply_filters( 'magexchat_agent_info_metabox_title', esc_html__( 'Agent Information', 'magexchat-multi-agent-chat' ) ),
			array( $this, 'magexchat_render_agent_info_metabox' ),
			'magex-wa-account',
			'normal',
			'default'
		);

		add_meta_box(
			'magexchat_agent_timing_availability',
			apply_filters( 'magexchat_agent_timing_metabox_title', esc_html__( 'Agent Time Availability', 'magexchat-multi-agent-chat' ) ),
			array( $this, 'magexchat_agent_time_availability_metabox' ),
			'magex-wa-account',
			'normal',
			'default'
		);

		add_meta_box(
			'magexchat_button_style',
			apply_filters( 'magexchat_button_style_metabox_title', esc_html__( 'Button Style', 'magexchat-multi-agent-chat' ) ),
			array( $this, 'magexchat_render_button_style_metabox' ),
			'magex-wa-account',
			'normal',
			'default'
		);

		/**
		 * Fires after registering agent meta boxes.
		 *
		 * Allows third-party plugins to add custom meta boxes.
		 *
		 * @since 1.0.0
		 */
		do_action( 'magexchat_after_register_metaboxes' );
	}

	/**
	 * Render agent information meta box.
	 *
	 * Outputs the HTML for the agent information fields including
	 * WhatsApp number, department, Predefine Text, offline text, and avatar.
	 *
	 * @since 1.0.0
	 * @param WP_Post $post The current post object.
	 */
	public function magexchat_render_agent_info_metabox( $post ) {
		/**
		 * Fires before rendering agent information meta box.
		 *
		 * @since 1.0.0
		 * @param WP_Post $post The current post object.
		 */
		do_action( 'magexchat_before_agent_info_metabox', $post );

		wp_nonce_field( 'magexchat_save_agent_meta', 'magexchat_agent_meta_nonce' );

		$number          = get_post_meta( $post->ID, 'magexchat_number', true );
		$dept            = get_post_meta( $post->ID, 'magexchat_dept', true );
		$predefined_text = get_post_meta( $post->ID, 'magexchat_predefined_text', true );
		$offline         = get_post_meta( $post->ID, 'magexchat_offline', true );
		$avatar          = get_post_meta( $post->ID, 'magexchat_avatar', true );

		/**
		 * Filters agent meta values before rendering.
		 *
		 * @since 1.0.0
		 * @param array   $meta_values Array of meta values.
		 * @param WP_Post $post         The current post object.
		 */
		$meta_values = apply_filters(
			'magexchat_agent_info_meta_values',
			array(
				'number'          => $number,
				'dept'            => $dept,
				'predefined_text' => $predefined_text,
				'offline'         => $offline,
				'avatar'          => $avatar,
			),
			$post
		);

		$number                 = $meta_values['number'] ?? $number;
		$dept                   = $meta_values['dept'] ?? $dept;
		$predefined_text        = $meta_values['predefined_text'] ?? $predefined_text;
		$offline                = $meta_values['offline'] ?? $offline;
		$avatar                 = $meta_values['avatar'] ?? $avatar;
		$whatsapp_reference_url = apply_filters(
			'magexchat_whatsapp_reference_url',
			'https://faq.whatsapp.com/640432094208718/'
		);
		?>
		<div class="magexchat-meta-row">
			<label for="magexchat_number"><?php esc_html_e( 'WhatsApp Number or Group Link', 'magexchat-multi-agent-chat' ); ?>:</label>
			<div class="magexchat-meta-field">
				<input type="text" name="magexchat_number" id="magexchat_number" value="<?php echo esc_attr( $number ); ?>" />
			</div>
		</div>

		<div class="magexchat-meta-row">
			<label for="magexchat_dept"><?php esc_html_e( 'Department', 'magexchat-multi-agent-chat' ); ?>:</label>
			<input type="text" name="magexchat_dept" id="magexchat_dept" value="<?php echo esc_attr( $dept ); ?>" />
		</div>

		<div class="magexchat-meta-row">
			<label for="magexchat_predefined_text"><?php esc_html_e( 'Predefined Text', 'magexchat-multi-agent-chat' ); ?>:</label>
			<textarea name="magexchat_predefined_text" id="magexchat_predefined_text" rows="3"><?php echo esc_textarea( $predefined_text ); ?></textarea>
		</div>

		<div class="magexchat-meta-row">
			<label for="magexchat_offline"><?php esc_html_e( 'Text When Offline', 'magexchat-multi-agent-chat' ); ?>:</label>
			<input type="text" name="magexchat_offline" id="magexchat_offline" value="<?php echo esc_attr( $offline ); ?>" />
		</div>

		<div class="magexchat-meta-row">
			<label for="magexchat_avatar"><?php esc_html_e( 'Agent Icon', 'magexchat-multi-agent-chat' ); ?>:</label>
			<div class="magexchat-avatar-wrap">
				<input type="hidden" name="magexchat_avatar" id="magexchat_avatar" value="<?php echo esc_attr( $avatar ); ?>">
				<img id="magexchat_avatar_preview" src="<?php echo esc_url( $avatar ); ?>" style="display: <?php echo $avatar ? 'block' : 'none'; ?>;">
				<div class="magexchat-avatar-buttons">
					<button type="button" class="button" id="magexchat_avatar_upload"><?php esc_html_e( 'Upload Icon', 'magexchat-multi-agent-chat' ); ?></button>
					<button type="button" class="button" id="magexchat_avatar_remove" style="display: <?php echo $avatar ? 'inline-block' : 'none'; ?>;"><?php esc_html_e( 'Remove', 'magexchat-multi-agent-chat' ); ?></button>
				</div>
			</div>
		</div>
		<?php
		/**
		 * Fires after rendering agent information meta box.
		 *
		 * @since 1.0.0
		 * @param WP_Post $post The current post object.
		 */
		do_action( 'magexchat_after_agent_info_metabox', $post );
	}

	/**
	 * Render agent time availability meta box.
	 *
	 * Outputs the HTML for managing agent availability schedules,
	 * including always online, shared schedule, and individual day schedules.
	 *
	 * @since 1.0.0
	 * @param WP_Post $post The current post object.
	 */
	public function magexchat_agent_time_availability_metabox( $post ) {
		/**
		 * Fires before rendering agent time availability meta box.
		 *
		 * @since 1.0.0
		 * @param WP_Post $post The current post object.
		 */
		do_action( 'magexchat_before_agent_time_availability_metabox', $post );

		wp_nonce_field( 'magexchat_save_agent_meta', 'magexchat_agent_meta_nonce' );

		$always_online = get_post_meta( $post->ID, 'magexchat_always_online', true );
		/**
		 * Filters agent availability meta values before rendering.
		 *
		 * @since 1.0.0
		 * @param array   $availability_data Array of availability data.
		 * @param WP_Post $post              The current post object.
		 */
		$availability_data = apply_filters(
			'magexchat_agent_availability_meta_values',
			array(
				'always_online' => $always_online
			),
			$post
		);

		$always_online = $availability_data['always_online'] ?? $always_online;
		?>
		<div class="magexchat-meta-row magexchat-chk-field">
			<label for="magexchat_always_online"><?php esc_html_e( 'Always Online', 'magexchat-multi-agent-chat' ); ?>:</label>
			<input type="checkbox" name="magexchat_always_online" id="magexchat_always_online" value="1" <?php checked( $always_online, '1' ); ?> />
		</div>

		<?php
		/**
		 * Fires after rendering agent time availability meta box.
		 *
		 * @since 1.0.0
		 * @param WP_Post $post The current post object.
		 */
		do_action( 'magexchat_after_agent_time_availability_metabox', $post );
	}

	/**
	 * Render button style meta box.
	 *
	 * Outputs the HTML for customizing the agent button appearance,
	 * including label, shape, background color, and text color.
	 *
	 * @since 1.0.0
	 * @param WP_Post $post The current post object.
	 */
	public function magexchat_render_button_style_metabox( $post ) {
		/**
		 * Fires before rendering button style meta box.
		 *
		 * @since 1.0.0
		 * @param WP_Post $post The current post object.
		 */
		do_action( 'magexchat_before_button_style_metabox', $post );

		wp_nonce_field( 'magexchat_save_agent_meta', 'magexchat_agent_meta_nonce' );

		$label      = get_post_meta( $post->ID, 'magexchat_label', true );
		$shape      = get_post_meta( $post->ID, 'magexchat_shape', true );
		$bg         = get_post_meta( $post->ID, 'magexchat_bg_color', true );
		$text_color = get_post_meta( $post->ID, 'magexchat_text_color', true );

		/**
		 * Filters button style meta values before rendering.
		 *
		 * @since 1.0.0
		 * @param array   $button_style Array of button style values.
		 * @param WP_Post $post          The current post object.
		 */
		$button_style = apply_filters(
			'magexchat_button_style_meta_values',
			array(
				'label'      => $label,
				'shape'      => $shape,
				'bg'         => $bg,
				'text_color' => $text_color,
			),
			$post
		);

		$label      = $button_style['label'] ?? $label;
		$shape      = $button_style['shape'] ?? $shape;
		$bg         = $button_style['bg'] ?? $bg;
		$text_color = $button_style['text_color'] ?? $text_color;
		?>
		<div class="magexchat-meta-row">
			<label for="magexchat_label"><?php esc_html_e( 'Button Label', 'magexchat-multi-agent-chat' ); ?>:</label>
			<input type="text" name="magexchat_label" id="magexchat_label" value="<?php echo esc_attr( $label ); ?>" />
		</div>

		<div class="magexchat-meta-row">
			<label for="magexchat_shape"><?php esc_html_e( 'Button Shape', 'magexchat-multi-agent-chat' ); ?>:</label>
			<select name="magexchat_shape" id="magexchat_shape">
				<option value="magexchat-round" <?php selected( $shape, 'magexchat-round' ); ?>><?php esc_html_e( 'Round', 'magexchat-multi-agent-chat' ); ?></option>
				<option value="magexchat-square" <?php selected( $shape, 'magexchat-square' ); ?>><?php esc_html_e( 'Square', 'magexchat-multi-agent-chat' ); ?></option>
			</select>
		</div>

		<div class="magexchat-meta-row">
			<label for="magexchat_bg_color"><?php esc_html_e( 'Background Color', 'magexchat-multi-agent-chat' ); ?>:</label>
			<input type="text" class="magexchat-color-field" name="magexchat_bg_color" id="magexchat_bg_color" value="<?php echo esc_attr( $bg ); ?>" />
		</div>

		<div class="magexchat-meta-row">
			<label for="magexchat_text_color"><?php esc_html_e( 'Text Color', 'magexchat-multi-agent-chat' ); ?>:</label>
			<input type="text" class="magexchat-color-field" name="magexchat_text_color" id="magexchat_text_color" value="<?php echo esc_attr( $text_color ); ?>" />
		</div>
		<?php
		/**
		 * Fires after rendering button style meta box.
		 *
		 * @since 1.0.0
		 * @param WP_Post $post The current post object.
		 */
		do_action( 'magexchat_after_button_style_metabox', $post );
	}

	/**
	 * Save agent meta data.
	 *
	 * Validates and saves all agent meta fields including WhatsApp number,
	 * department, greeting, availability schedules, and button styles.
	 *
	 * @since 1.0.0
	 * @param int     $post_id The post ID.
	 * @param WP_Post $post    The post object.
	 */
	public function magexchat_save_agent_meta( $post_id, $post ) {
		if (
			! isset( $_POST['magexchat_agent_meta_nonce'] ) ||
			! wp_verify_nonce(
				sanitize_text_field( wp_unslash( $_POST['magexchat_agent_meta_nonce'] ) ),
				'magexchat_save_agent_meta'
			)
		) {
			return;
		}

		// Prevent autosave or unauthorized edits.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		/**
		 * Fires before saving agent meta data.
		 *
		 * @since 1.0.0
		 * @param int     $post_id The post ID.
		 * @param WP_Post $post    The post object.
		 */
		do_action( 'magexchat_before_save_agent_meta', $post_id, $post );

		// Clear previous errors.
		delete_post_meta( $post_id, '_magexchat_errors' );

		$errors       = array();
		$pending_meta = array();

		// Validate text fields.
		$text_fields = array(
			'magexchat_dept',
			'magexchat_predefined_text',
			'magexchat_offline',
			'magexchat_always_online',
			'magexchat_avatar',
			'magexchat_label',
			'magexchat_shape',
			'magexchat_bg_color',
			'magexchat_text_color',
		);

		foreach ( $text_fields as $field ) {
			if ( ! isset( $_POST[ $field ] ) ) {
				$pending_meta[ $field ] = '';
				continue;
			}
			$value = sanitize_text_field( wp_unslash( $_POST[ $field ] ) );

			if ( in_array( $field, array( 'magexchat_bg_color', 'magexchat_text_color' ), true ) ) {
				$color                  = sanitize_hex_color( $value );
				$pending_meta[ $field ] = ( $color && preg_match( '/^#[0-9A-Fa-f]{6}$/', $color ) ) ? $color : '';
			} else {
				$pending_meta[ $field ] = sanitize_text_field( $value );
			}
		}

		// Validate WhatsApp Number.
		$magexchat_number = '';
		if ( isset( $_POST['magexchat_number'] ) ) {
			$magexchat_number = sanitize_text_field( wp_unslash( $_POST['magexchat_number'] ) );
		}

		/**
		 * Filters WhatsApp number validation.
		 *
		 * Allows third-party plugins to override or extend validation.
		 *
		 * @since 1.0.0
		 * @param bool|null $is_valid  Whether the number is valid. Null to use default validation.
		 * @param string    $number    The WhatsApp number to validate.
		 * @param int       $post_id   The post ID.
		 */
		$is_valid = apply_filters( 'magexchat_validate_whatsapp_number', null, $magexchat_number, $post_id );

		if ( empty( $magexchat_number ) ) {
			/**
			 * Filters the error message for empty WhatsApp number.
			 *
			 * @since 1.0.0
			 * @param string $message The error message.
			 */
			$errors[] = apply_filters(
				'magexchat_error_empty_whatsapp_number',
				esc_html__( 'WhatsApp number or group link is required.', 'magexchat-multi-agent-chat' )
			);
		} elseif ( false === $is_valid || ( null === $is_valid && ! $this->is_valid_whats_app_input( $magexchat_number ) ) ) {
			/**
			 * Filters the error message for invalid WhatsApp number.
			 *
			 * @since 1.0.0
			 * @param string $message The error message.
			 */
			$errors[] = apply_filters(
				'magexchat_error_invalid_whatsapp_number',
				esc_html__( 'WhatsApp number or group link is not valid.', 'magexchat-multi-agent-chat' )
			);
		} else {
			$pending_meta['magexchat_number'] = $magexchat_number;
		}

		// Checkbox and shared times.
		$always_online = isset( $_POST['magexchat_always_online'] ) ? '1' : '';

		/**
		 * Filters validation errors before saving.
		 *
		 * Allows third-party plugins to add custom validation errors.
		 *
		 * @since 1.0.0
		 * @param array   $errors  Array of error messages.
		 * @param int     $post_id The post ID.
		 * @param WP_Post $post    The post object.
		 */
		$errors = apply_filters( 'magexchat_agent_meta_validation_errors', $errors, $post_id, $post );

		/**
		 * Filters pending meta data before saving.
		 *
		 * Allows third-party plugins to modify or add meta fields before saving.
		 *
		 * @since 1.0.0
		 * @param array   $pending_meta Array of meta data to save.
		 * @param int     $post_id     The post ID.
		 * @param WP_Post $post        The post object.
		 */
		$pending_meta = apply_filters( 'magexchat_agent_meta_before_save', $pending_meta, $post_id, $post );

		// If there are errors, do not update anything.
		if ( ! empty( $errors ) ) {
			update_post_meta( $post_id, '_magexchat_errors', $errors );
			/**
			 * Fires when agent meta save fails due to validation errors.
			 *
			 * @since 1.0.0
			 * @param array   $errors  Array of error messages.
			 * @param int     $post_id The post ID.
			 * @param WP_Post $post    The post object.
			 */
			do_action( 'magexchat_agent_meta_save_failed', $errors, $post_id, $post );
			return;
		}

		// Save all validated meta values.
		foreach ( $pending_meta as $key => $value ) {
			if ( ! empty( $value ) ) {
				update_post_meta( $post_id, $key, $value );
			} else {
				delete_post_meta( $post_id, $key );
			}
		}

		// Clear any previous error if successful.
		delete_post_meta( $post_id, '_magexchat_errors' );

		/**
		 * Fires after successfully saving agent meta data.
		 *
		 * @since 1.0.0
		 * @param int     $post_id       The post ID.
		 * @param WP_Post $post          The post object.
		 * @param array   $pending_meta  Array of saved meta data.
		 */
		do_action( 'magexchat_after_save_agent_meta', $post_id, $post, $pending_meta );
	}

	/**
	 * Display admin notices for validation errors.
	 *
	 * Shows error messages if there were validation issues
	 * when saving agent meta data.
	 *
	 * @since 1.0.0
	 */
	public function magexchat_admin_notices() {
		global $post;

		if ( ! isset( $post->ID ) ) {
			return;
		}

		$errors = get_post_meta( $post->ID, '_magexchat_errors', true );

		/**
		 * Filters admin error messages before display.
		 *
		 * @since 1.0.0
		 * @param array   $errors Array of error messages.
		 * @param WP_Post $post   The current post object.
		 */
		$errors = apply_filters( 'magexchat_admin_error_notices', $errors, $post );

		if ( ! empty( $errors ) && is_array( $errors ) ) {
			/**
			 * Fires before displaying admin error notices.
			 *
			 * @since 1.0.0
			 * @param array   $errors Array of error messages.
			 * @param WP_Post $post   The current post object.
			 */
			do_action( 'magexchat_before_admin_error_notices', $errors, $post );

			echo '<div class="notice notice-error"><ul>';
			foreach ( $errors as $error ) {
				/**
				 * Filters individual error message before display.
				 *
				 * @since 1.0.0
				 * @param string  $error The error message.
				 * @param WP_Post $post  The current post object.
				 */
				$error = apply_filters( 'magexchat_admin_error_notice', $error, $post );
				echo '<li>' . esc_html( $error ) . '</li>';
			}
			echo '</ul></div>';

			/**
			 * Fires after displaying admin error notices.
			 *
			 * @since 1.0.0
			 * @param array   $errors Array of error messages.
			 * @param WP_Post $post   The current post object.
			 */
			do_action( 'magexchat_after_admin_error_notices', $errors, $post );

			delete_post_meta( $post->ID, '_magexchat_errors' ); // Show only once.
		}
	}

	/**
	 * Validate WhatsApp number format.
	 *
	 * Checks if the provided number matches valid WhatsApp number format.
	 *
	 * @since 1.0.0
	 * @param string $number The WhatsApp number to validate.
	 * @return bool True if valid, false otherwise.
	 */
	public function is_valid_whats_app_number( $number ) {
		/**
		 * Filters WhatsApp number validation pattern.
		 *
		 * @since 1.0.0
		 * @param string $pattern The regex pattern for validation.
		 */
		$pattern = apply_filters( 'magexchat_whatsapp_number_pattern', '/^\+?[1-9][0-9]{7,14}$/' );

		/**
		 * Filters WhatsApp number validation result.
		 *
		 * Allows third-party plugins to override validation.
		 *
		 * @since 1.0.0
		 * @param bool|null $is_valid Whether the number is valid. Null to use default validation.
		 * @param string    $number   The WhatsApp number to validate.
		 */
		$is_valid = apply_filters( 'magexchat_is_valid_whatsapp_number', null, $number );

		if ( null !== $is_valid ) {
			return (bool) $is_valid;
		}

		return (bool) preg_match( $pattern, $number );
	}

	/**
	 * Validate WhatsApp group link format.
	 *
	 * Checks if the provided URL matches valid WhatsApp group link format.
	 *
	 * @since 1.0.0
	 * @param string $url The WhatsApp group link to validate.
	 * @return bool True if valid, false otherwise.
	 */
	public function is_valid_whats_app_group_link( $url ) {
		/**
		 * Filters WhatsApp group link validation pattern.
		 *
		 * @since 1.0.0
		 * @param string $pattern The regex pattern for validation.
		 */
		$pattern = apply_filters(
			'magexchat_whatsapp_group_link_pattern',
			'/^https?:\/\/(chat\.whatsapp\.com\/[A-Za-z0-9]{22}|www\.whatsapp\.com\/accept\?code=[A-Za-z0-9]{22})$/'
		);

		/**
		 * Filters WhatsApp group link validation result.
		 *
		 * Allows third-party plugins to override validation.
		 *
		 * @since 1.0.0
		 * @param bool|null $is_valid Whether the link is valid. Null to use default validation.
		 * @param string    $url      The WhatsApp group link to validate.
		 */
		$is_valid = apply_filters( 'magexchat_is_valid_whatsapp_group_link', null, $url );

		if ( null !== $is_valid ) {
			return (bool) $is_valid;
		}

		return (bool) preg_match( $pattern, $url );
	}

	/**
	 * Validate WhatsApp input (number or group link).
	 *
	 * Checks if the input is either a valid WhatsApp number or
	 * a valid WhatsApp group link.
	 *
	 * @since 1.0.0
	 * @param string $input The input to validate (number or group link).
	 * @return bool True if valid, false otherwise.
	 */
	public function is_valid_whats_app_input( $input ) {
		/**
		 * Filters WhatsApp input validation result.
		 *
		 * Allows third-party plugins to override validation completely.
		 *
		 * @since 1.0.0
		 * @param bool|null $is_valid Whether the input is valid. Null to use default validation.
		 * @param string    $input    The WhatsApp input to validate.
		 */
		$is_valid = apply_filters( 'magexchat_is_valid_whatsapp_input', null, $input );

		if ( null !== $is_valid ) {
			return (bool) $is_valid;
		}

		return $this->is_valid_whats_app_number( $input ) || $this->is_valid_whats_app_group_link( $input );
	}
}
