<?php
/**
 * Plugin Name: Rami Client Testimonials
 * Description: A secure custom testimonial submission form, admin approval dashboard, and responsive carousel.
 * Author: Rami Akkawi
 * Version: 1.0.0
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: rami-client-testimonials
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RAMICLTE_PLUGIN_FILE', __FILE__ );
define( 'RAMICLTE_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'RAMICLTE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Register the client testimonial post type and meta fields.
 */
function ramiclte_register_testimonial_post_type() {
	$labels = array(
		'name'          => __( 'Testimonials', 'rami-client-testimonials' ),
		'singular_name' => __( 'Testimonial', 'rami-client-testimonials' ),
		'add_new_item'  => __( 'Add New Testimonial', 'rami-client-testimonials' ),
		'edit_item'     => __( 'Edit Testimonial', 'rami-client-testimonials' ),
		'new_item'      => __( 'New Testimonial', 'rami-client-testimonials' ),
		'view_item'     => __( 'View Testimonial', 'rami-client-testimonials' ),
		'search_items'  => __( 'Search Testimonials', 'rami-client-testimonials' ),
		'not_found'     => __( 'No testimonials found.', 'rami-client-testimonials' ),
		'menu_name'     => __( 'Testimonials', 'rami-client-testimonials' ),
	);

	register_post_type(
		'ramiclte_testimonial',
		array(
			'labels'          => $labels,
			'public'          => true,
			'show_in_rest'    => true,
			'has_archive'     => false,
			'capability_type' => 'post',
			'map_meta_cap'    => true,
			'supports'        => array( 'title', 'editor', 'thumbnail' ),
		)
	);

	register_post_meta(
		'ramiclte_testimonial',
		'ramiclte_company',
		array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'sanitize_text_field',
			'auth_callback'     => 'ramiclte_can_edit_testimonial_meta',
		)
	);

	register_post_meta(
		'ramiclte_testimonial',
		'ramiclte_rating',
		array(
			'type'              => 'integer',
			'single'            => true,
			'show_in_rest'      => array(
				'schema' => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 5,
				),
			),
			'sanitize_callback' => 'ramiclte_sanitize_testimonial_rating',
			'auth_callback'     => 'ramiclte_can_edit_testimonial_meta',
		)
	);
}
add_action( 'init', 'ramiclte_register_testimonial_post_type' );

/**
 * Migrate records and settings created with legacy identifiers.
 */
function ramiclte_migrate_legacy_data() {
	if ( get_option( 'ramiclte_identifier_migration_complete' ) ) {
		return;
	}

	$legacy_post_ids = get_posts(
		array(
			'post_type'        => 'client_testimonial',
			'post_status'      => array_keys( get_post_stati() ),
			'numberposts'      => -1,
			'fields'           => 'ids',
			'suppress_filters' => true,
		)
	);

	foreach ( $legacy_post_ids as $post_id ) {
		foreach ( array( 'company', 'rating' ) as $field ) {
			$legacy_meta_key = 'client_' . $field;
			$new_meta_key    = 'ramiclte_' . $field;

			if ( metadata_exists( 'post', $post_id, $legacy_meta_key ) ) {
				if ( ! metadata_exists( 'post', $post_id, $new_meta_key ) ) {
					update_post_meta( $post_id, $new_meta_key, get_post_meta( $post_id, $legacy_meta_key, true ) );
				}
				delete_post_meta( $post_id, $legacy_meta_key );
			}
		}

		$updated_post = wp_update_post(
			array(
				'ID'        => $post_id,
				'post_type' => 'ramiclte_testimonial',
			),
			true
		);
		if ( is_wp_error( $updated_post ) || ! $updated_post ) {
			return;
		}
	}

	$legacy_shortcode_post_ids = get_posts(
		array(
			'post_type'        => array( 'page', 'post', 'ramiclte_testimonial' ),
			'post_status'      => 'any',
			'numberposts'      => -1,
			'fields'           => 'ids',
			'suppress_filters' => true,
			's'                => 'testimonial_',
		)
	);

	foreach ( $legacy_shortcode_post_ids as $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			continue;
		}

		$updated_content = preg_replace_callback(
			'/\[(\/?)testimonial_(form|carousel)(?=[\s\]])/',
			function ( $matches ) {
				return '[' . $matches[1] . 'ramiclte_testimonial_' . $matches[2];
			},
			$post->post_content
		);
		if ( null === $updated_content ) {
			return;
		}
		if ( $updated_content === $post->post_content ) {
			continue;
		}

		$updated_post = wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => wp_slash( $updated_content ),
			),
			true
		);
		if ( is_wp_error( $updated_post ) || ! $updated_post ) {
			return;
		}
	}

	$legacy_option   = 'ct' . '_carousel_settings';
	$legacy_settings = get_option( $legacy_option, false );
	if ( false !== $legacy_settings ) {
		if ( false === get_option( 'ramiclte_carousel_settings', false ) ) {
			update_option( 'ramiclte_carousel_settings', $legacy_settings );
		}
		delete_option( $legacy_option );
	}

	update_option( 'ramiclte_identifier_migration_complete', 1 );
}
add_action( 'init', 'ramiclte_migrate_legacy_data', 20 );

/**
 * Sanitize star rating to an integer between 0 and 5 (0 when unset).
 *
 * @param mixed $rating Raw rating value.
 * @return int
 */
function ramiclte_sanitize_testimonial_rating( $rating ) {
	$value = absint( $rating );
	if ( $value < 1 || $value > 5 ) {
		return 0;
	}
	return $value;
}

/**
 * Use the classic editor for client testimonials.
 *
 * @param bool   $use_block_editor Whether to use the block editor.
 * @param string $post_type        Post type being checked.
 * @return bool
 */
function ramiclte_use_classic_testimonial_editor( $use_block_editor, $post_type ) {
	if ( 'ramiclte_testimonial' === $post_type ) {
		return false;
	}

	return $use_block_editor;
}
add_filter( 'use_block_editor_for_post_type', 'ramiclte_use_classic_testimonial_editor', 10, 2 );

/**
 * Set the title placeholder for client testimonials.
 *
 * @param string  $title Placeholder text.
 * @param WP_Post $post  Current post.
 * @return string
 */
function ramiclte_testimonial_title_placeholder( $title, $post ) {
	if ( $post instanceof WP_Post && 'ramiclte_testimonial' === $post->post_type ) {
		return __( 'Enter Client Name', 'rami-client-testimonials' );
	}

	return $title;
}
add_filter( 'enter_title_here', 'ramiclte_testimonial_title_placeholder', 10, 2 );

/**
 * Label the testimonial content editor.
 *
 * @param WP_Post $post Current post.
 */
function ramiclte_testimonial_content_heading( $post ) {
	if ( ! ( $post instanceof WP_Post ) || 'ramiclte_testimonial' !== $post->post_type ) {
		return;
	}
	?>
	<h2 class="ramiclte-testimonial-content-heading"><?php esc_html_e( 'Client Testimonial Message', 'rami-client-testimonials' ); ?></h2>
	<?php
}
add_action( 'edit_form_after_title', 'ramiclte_testimonial_content_heading' );

/**
 * Register the testimonial details meta box.
 *
 * @param WP_Post $post Current post.
 */
function ramiclte_add_testimonial_details_meta_box( $post ) {
	add_meta_box(
		'ramiclte_testimonial_details',
		__( 'Client Details', 'rami-client-testimonials' ),
		'ramiclte_render_testimonial_details_meta_box',
		'ramiclte_testimonial',
		'normal',
		'high'
	);
}
add_action( 'add_meta_boxes_ramiclte_testimonial', 'ramiclte_add_testimonial_details_meta_box' );

/**
 * Render the company and rating fields.
 *
 * @param WP_Post $post Current post.
 */
function ramiclte_render_testimonial_details_meta_box( $post ) {
	$company = get_post_meta( $post->ID, 'ramiclte_company', true );
	$rating  = get_post_meta( $post->ID, 'ramiclte_rating', true );
	wp_nonce_field( 'ramiclte_save_testimonial_details', 'ramiclte_testimonial_details_nonce' );
	?>
	<div class="ramiclte-testimonial-details">
		<div class="ramiclte-testimonial-details__field">
			<label for="ramiclte-testimonial-company"><?php esc_html_e( 'Client Company / Role', 'rami-client-testimonials' ); ?></label>
			<input class="regular-text" type="text" id="ramiclte-testimonial-company" name="ramiclte_company" value="<?php echo esc_attr( $company ); ?>">
		</div>
		<div class="ramiclte-testimonial-details__field">
			<label for="ramiclte-testimonial-rating"><?php esc_html_e( 'Star Rating', 'rami-client-testimonials' ); ?></label>
			<select id="ramiclte-testimonial-rating" name="ramiclte_rating">
				<option value=""><?php esc_html_e( 'Select a rating', 'rami-client-testimonials' ); ?></option>
				<?php for ( $option = 1; $option <= 5; $option++ ) : ?>
					<?php
					/* translators: %s: number of stars from 1 to 5 */
					$star_label = sprintf( _n( '%s star', '%s stars', $option, 'rami-client-testimonials' ), number_format_i18n( $option ) );
					?>
					<option value="<?php echo esc_attr( $option ); ?>" <?php selected( (string) $rating, (string) $option ); ?>>
						<?php echo esc_html( $star_label ); ?>
					</option>
				<?php endfor; ?>
			</select>
		</div>
	</div>
	<?php
}

/**
 * Save the testimonial details meta box fields.
 *
 * @param int $post_id Testimonial post ID.
 */
function ramiclte_save_testimonial_details( $post_id ) {
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
		return;
	}

	if ( ! isset( $_POST['ramiclte_testimonial_details_nonce'] ) || ! is_string( $_POST['ramiclte_testimonial_details_nonce'] ) ) {
		return;
	}

	$nonce = sanitize_text_field( wp_unslash( $_POST['ramiclte_testimonial_details_nonce'] ) );
	if ( ! wp_verify_nonce( $nonce, 'ramiclte_save_testimonial_details' ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	if ( isset( $_POST['ramiclte_company'] ) && is_string( $_POST['ramiclte_company'] ) ) {
		$company = sanitize_text_field( wp_unslash( $_POST['ramiclte_company'] ) );
		if ( '' === $company ) {
			delete_post_meta( $post_id, 'ramiclte_company' );
		} else {
			update_post_meta( $post_id, 'ramiclte_company', $company );
		}
	}

	if ( isset( $_POST['ramiclte_rating'] ) && is_string( $_POST['ramiclte_rating'] ) ) {
		$rating = sanitize_text_field( wp_unslash( $_POST['ramiclte_rating'] ) );
		if ( '' === $rating ) {
			delete_post_meta( $post_id, 'ramiclte_rating' );
		} elseif ( in_array( $rating, array( '1', '2', '3', '4', '5' ), true ) ) {
			update_post_meta( $post_id, 'ramiclte_rating', absint( $rating ) );
		}
	}
}
add_action( 'save_post_ramiclte_testimonial', 'ramiclte_save_testimonial_details' );

/**
 * Restrict testimonial meta edits to users who can edit the post.
 *
 * @param bool   $allowed  Whether the user may edit the meta.
 * @param string $meta_key Meta key being checked.
 * @param int    $post_id  Testimonial post ID.
 * @param int    $user_id  User ID.
 * @param string $cap      Capability being checked.
 * @param array  $caps     Primitive capabilities required.
 * @return bool
 */
function ramiclte_can_edit_testimonial_meta( $allowed, $meta_key, $post_id, $user_id, $cap, $caps ) {
	return user_can( $user_id, 'edit_post', $post_id );
}

/**
 * Handle a frontend testimonial form submission (Free version - initials/auto avatars only).
 *
 * @return string Submission feedback, or an empty string when no form was submitted.
 */
function ramiclte_process_testimonial_submission() {
	if ( ! isset( $_POST['ramiclte_action'] ) || ! is_string( $_POST['ramiclte_action'] ) || 'ramiclte_submit_testimonial' !== sanitize_key( wp_unslash( $_POST['ramiclte_action'] ) ) ) {
		return '';
	}

	$nonce = isset( $_POST['ramiclte_testimonial_nonce'] ) && is_string( $_POST['ramiclte_testimonial_nonce'] )
		? sanitize_text_field( wp_unslash( $_POST['ramiclte_testimonial_nonce'] ) )
		: '';

	if ( ! $nonce || ! wp_verify_nonce( $nonce, 'ramiclte_submit_testimonial' ) ) {
		return '<p class="ramiclte-form-message ramiclte-form-message-error">' . esc_html__( 'Your submission could not be verified. Please refresh the page and try again.', 'rami-client-testimonials' ) . '</p>';
	}

	$name = isset( $_POST['ramiclte_name'] ) && is_string( $_POST['ramiclte_name'] )
		? sanitize_text_field( wp_unslash( $_POST['ramiclte_name'] ) )
		: '';
	$company = isset( $_POST['ramiclte_company'] ) && is_string( $_POST['ramiclte_company'] )
		? sanitize_text_field( wp_unslash( $_POST['ramiclte_company'] ) )
		: '';
	$rating = isset( $_POST['ramiclte_rating'] ) && is_string( $_POST['ramiclte_rating'] )
		? absint( wp_unslash( $_POST['ramiclte_rating'] ) )
		: 0;
	$message = isset( $_POST['ramiclte_message'] ) && is_string( $_POST['ramiclte_message'] )
		? wp_kses_post( wp_unslash( $_POST['ramiclte_message'] ) )
		: '';

	if ( '' === $name || '' === $company || '' === trim( wp_strip_all_tags( $message ) ) || $rating < 1 || $rating > 5 ) {
		return '<p class="ramiclte-form-message ramiclte-form-message-error">' . esc_html__( 'Please complete every field and choose a rating from 1 to 5.', 'rami-client-testimonials' ) . '</p>';
	}

	$post_id = wp_insert_post(
		array(
			'post_type'    => 'ramiclte_testimonial',
			'post_status'  => 'pending',
			'post_title'   => $name,
			'post_content' => $message,
		),
		true
	);

	if ( is_wp_error( $post_id ) || ! $post_id ) {
		return '<p class="ramiclte-form-message ramiclte-form-message-error">' . esc_html__( 'We could not save your testimonial. Please try again later.', 'rami-client-testimonials' ) . '</p>';
	}

	update_post_meta( $post_id, 'ramiclte_company', $company );
	update_post_meta( $post_id, 'ramiclte_rating', $rating );

	return '<p class="ramiclte-form-message ramiclte-form-message-success">' . esc_html__( 'Thank you. Your testimonial has been submitted for review.', 'rami-client-testimonials' ) . '</p>';
}

/**
 * Enqueue the scoped testimonial form stylesheet.
 */
function ramiclte_enqueue_frontend_assets() {
	$style_path = RAMICLTE_PLUGIN_PATH . 'assets/css/frontend.css';
	if ( ! file_exists( $style_path ) ) {
		return;
	}

	wp_enqueue_style(
		'ramiclte-testimonial-form',
		RAMICLTE_PLUGIN_URL . 'assets/css/frontend.css',
		array(),
		(string) filemtime( $style_path )
	);
}
add_action( 'wp_enqueue_scripts', 'ramiclte_enqueue_frontend_assets' );

/**
 * Render the frontend testimonial submission form (Free version - no file upload).
 *
 * @return string
 */
function ramiclte_testimonial_form_shortcode() {
	$feedback  = ramiclte_process_testimonial_submission();
	$form_id   = wp_unique_id( 'ramiclte-testimonial-' );
	$rating_id = wp_unique_id( 'ramiclte-rating-' );

	ob_start();
	?>
	<div class="ramiclte-testimonial-form">
		<?php echo wp_kses_post( $feedback ); ?>
		<div class="ramiclte-testimonial-form__header">
			<h2 class="ramiclte-testimonial-form__title"><?php esc_html_e( 'Share your experience', 'rami-client-testimonials' ); ?></h2>
			<p class="ramiclte-testimonial-form__intro"><?php esc_html_e( 'We would love to hear what you think.', 'rami-client-testimonials' ); ?></p>
		</div>
		<form class="ramiclte-testimonial-form__fields" method="post">
			<div class="ramiclte-testimonial-form__field">
				<label class="ramiclte-testimonial-form__label" for="<?php echo esc_attr( $form_id . 'name' ); ?>"><?php esc_html_e( 'Name', 'rami-client-testimonials' ); ?></label>
				<input class="ramiclte-testimonial-form__input" type="text" id="<?php echo esc_attr( $form_id . 'name' ); ?>" name="ramiclte_name" autocomplete="name" required>
			</div>
			<div class="ramiclte-testimonial-form__field">
				<label class="ramiclte-testimonial-form__label" for="<?php echo esc_attr( $form_id . 'company' ); ?>"><?php esc_html_e( 'Company / Role', 'rami-client-testimonials' ); ?></label>
				<input class="ramiclte-testimonial-form__input" type="text" id="<?php echo esc_attr( $form_id . 'company' ); ?>" name="ramiclte_company" autocomplete="organization-title" required>
			</div>
			<fieldset class="ramiclte-testimonial-form__field ramiclte-testimonial-form__rating">
				<legend class="ramiclte-testimonial-form__label"><?php esc_html_e( 'Your rating', 'rami-client-testimonials' ); ?></legend>
				<p class="ramiclte-testimonial-form__hint" id="<?php echo esc_attr( $rating_id . 'hint' ); ?>"><?php esc_html_e( 'Choose a star rating from 1 to 5.', 'rami-client-testimonials' ); ?></p>
				<div class="ramiclte-testimonial-form__stars" role="radiogroup" aria-describedby="<?php echo esc_attr( $rating_id . 'hint' ); ?>">
					<?php for ( $rating = 5; $rating >= 1; $rating-- ) : ?>
						<?php
						/* translators: %1$s: star rating value from 1 to 5 */
						$rating_aria_label = sprintf( _n( '%1$s star', '%1$s stars', $rating, 'rami-client-testimonials' ), number_format_i18n( $rating ) );
						?>
						<input
							class="ramiclte-testimonial-form__rating-input"
							type="radio"
							id="<?php echo esc_attr( $rating_id . $rating ); ?>"
							name="ramiclte_rating"
							value="<?php echo esc_attr( $rating ); ?>"
							aria-label="<?php echo esc_attr( $rating_aria_label ); ?>"
							required
						>
						<label class="ramiclte-testimonial-form__star" for="<?php echo esc_attr( $rating_id . $rating ); ?>" aria-hidden="true">&#9733;</label>
					<?php endfor; ?>
				</div>
			</fieldset>
			<div class="ramiclte-testimonial-form__field">
				<label class="ramiclte-testimonial-form__label" for="<?php echo esc_attr( $form_id . 'message' ); ?>"><?php esc_html_e( 'Your testimonial', 'rami-client-testimonials' ); ?></label>
				<textarea class="ramiclte-testimonial-form__input ramiclte-testimonial-form__textarea" id="<?php echo esc_attr( $form_id . 'message' ); ?>" name="ramiclte_message" rows="5" required></textarea>
			</div>
			<input type="hidden" name="ramiclte_action" value="ramiclte_submit_testimonial">
			<?php wp_nonce_field( 'ramiclte_submit_testimonial', 'ramiclte_testimonial_nonce' ); ?>
			<button class="ramiclte-testimonial-form__submit" type="submit"><?php esc_html_e( 'Submit testimonial', 'rami-client-testimonials' ); ?></button>
		</form>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'ramiclte_testimonial_form', 'ramiclte_testimonial_form_shortcode' );

/**
 * Get default carousel presentation settings (Free version - Modern Minimal style locked).
 *
 * @return array<string, string>
 */
function ramiclte_get_default_carousel_settings() {
	return array(
		'style'                  => 'modern-minimal',
		'accent_color'           => '#6658d3',
		'accent_secondary_color' => '#e6a51a',
		'arrow_style'            => 'pill',
	);
}

/**
 * Sanitize saved carousel presentation settings.
 *
 * @param mixed $settings Submitted settings.
 * @return array<string, string>
 */
function ramiclte_sanitize_carousel_settings( $settings ) {
	$defaults = ramiclte_get_default_carousel_settings();
	if ( ! is_array( $settings ) ) {
		return $defaults;
	}

	$accent_color = isset( $settings['accent_color'] ) && is_string( $settings['accent_color'] )
		? sanitize_hex_color( $settings['accent_color'] )
		: false;
	$secondary_color = isset( $settings['accent_secondary_color'] ) && is_string( $settings['accent_secondary_color'] )
		? sanitize_hex_color( $settings['accent_secondary_color'] )
		: false;
	$arrow_style = isset( $settings['arrow_style'] ) && is_string( $settings['arrow_style'] )
		? sanitize_key( $settings['arrow_style'] )
		: '';

	return array(
		'style'                  => $defaults['style'],
		'accent_color'           => $accent_color ? $accent_color : $defaults['accent_color'],
		'accent_secondary_color' => $secondary_color ? $secondary_color : $defaults['accent_secondary_color'],
		'arrow_style'            => in_array( $arrow_style, array( 'circle', 'pill', 'square' ), true ) ? $arrow_style : $defaults['arrow_style'],
	);
}

/**
 * Get validated carousel settings with defaults.
 *
 * @return array<string, string>
 */
function ramiclte_get_carousel_settings() {
	return ramiclte_sanitize_carousel_settings( get_option( 'ramiclte_carousel_settings', ramiclte_get_default_carousel_settings() ) );
}

/**
 * Register carousel settings with the WordPress Settings API.
 */
function ramiclte_register_carousel_settings() {
	register_setting(
		'ramiclte_carousel_settings_group',
		'ramiclte_carousel_settings',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'ramiclte_sanitize_carousel_settings',
			'default'           => ramiclte_get_default_carousel_settings(),
		)
	);
}
add_action( 'admin_init', 'ramiclte_register_carousel_settings' );

/**
 * Enqueue carousel assets only when the current post contains its shortcode.
 */
function ramiclte_enqueue_testimonial_carousel_assets() {
	if ( ! is_singular() ) {
		return;
	}

	$queried_post = get_queried_object();
	if ( ! $queried_post instanceof WP_Post || ! has_shortcode( $queried_post->post_content, 'ramiclte_testimonial_carousel' ) ) {
		return;
	}

	$style_path  = RAMICLTE_PLUGIN_PATH . 'assets/css/carousel.css';
	$script_path = RAMICLTE_PLUGIN_PATH . 'assets/js/carousel.js';

	if ( file_exists( $style_path ) ) {
		wp_enqueue_style(
			'ramiclte-testimonial-carousel',
			RAMICLTE_PLUGIN_URL . 'assets/css/carousel.css',
			array(),
			(string) filemtime( $style_path )
		);

		$settings   = ramiclte_get_carousel_settings();
		$inline_css = sprintf(
			'.ramiclte-testimonial-carousel { --ramiclte-carousel-accent: %1$s; --ramiclte-carousel-accent-secondary: %2$s; }',
			$settings['accent_color'],
			$settings['accent_secondary_color']
		);
		wp_add_inline_style( 'ramiclte-testimonial-carousel', $inline_css );
	}

	if ( file_exists( $script_path ) ) {
		wp_enqueue_script(
			'ramiclte-testimonial-carousel',
			RAMICLTE_PLUGIN_URL . 'assets/js/carousel.js',
			array(),
			(string) filemtime( $script_path ),
			true
		);
	}
}
add_action( 'wp_enqueue_scripts', 'ramiclte_enqueue_testimonial_carousel_assets' );

/**
 * Get up to two initials from a testimonial name.
 *
 * @param string $name Client name.
 * @return string
 */
function ramiclte_get_testimonial_initials( $name ) {
	$parts = preg_split( '/\s+/', trim( wp_strip_all_tags( $name ) ) );
	$parts = array_filter( $parts );

	if ( empty( $parts ) ) {
		return '?';
	}

	$selected_parts = array( reset( $parts ) );
	if ( count( $parts ) > 1 ) {
		$selected_parts[] = end( $parts );
	}

	$initials = '';
	foreach ( $selected_parts as $part ) {
		$initial   = function_exists( 'mb_substr' ) ? mb_substr( $part, 0, 1, 'UTF-8' ) : substr( $part, 0, 1 );
		$initials .= function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $initial, 'UTF-8' ) : strtoupper( $initial );
	}

	return $initials;
}

/**
 * Render published testimonials as a responsive carousel (Modern Minimal style).
 *
 * @param array $attributes Shortcode attributes.
 * @return string
 */
function ramiclte_testimonial_carousel_shortcode( $attributes ) {
	$attributes = shortcode_atts(
		array(
			'autoplay' => 'false',
		),
		$attributes,
		'ramiclte_testimonial_carousel'
	);

	$autoplay = is_string( $attributes['autoplay'] ) && in_array( strtolower( trim( $attributes['autoplay'] ) ), array( 'true', '1', 'yes' ), true );
	$settings = ramiclte_get_carousel_settings();
	$query    = new WP_Query(
		array(
			'post_type'      => 'ramiclte_testimonial',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		)
	);

	if ( ! $query->have_posts() ) {
		return '<p class="ramiclte-testimonial-carousel__empty">' . esc_html__( 'No testimonials are available yet.', 'rami-client-testimonials' ) . '</p>';
	}

	$carousel_id = wp_unique_id( 'ramiclte-testimonial-carousel-' );
	$track_id    = $carousel_id . '-track';
	$total       = count( $query->posts );

	/* translators: %d: carousel page number */
	$page_label_template = __( 'Go to page %d', 'rami-client-testimonials' );

	ob_start();
	?>
	<section
		class="ramiclte-testimonial-carousel ramiclte-testimonial-carousel--modern-minimal"
		data-ramiclte-carousel
		data-autoplay="<?php echo $autoplay ? 'true' : 'false'; ?>"
		data-arrow-style="<?php echo esc_attr( $settings['arrow_style'] ); ?>"
		data-page-label="<?php echo esc_attr( $page_label_template ); ?>"
		aria-label="<?php esc_attr_e( 'Client testimonials', 'rami-client-testimonials' ); ?>"
		aria-roledescription="<?php esc_attr_e( 'carousel', 'rami-client-testimonials' ); ?>"
	>
		<div class="ramiclte-testimonial-carousel__viewport" id="<?php echo esc_attr( $carousel_id ); ?>" tabindex="0" aria-live="off">
			<div class="ramiclte-testimonial-carousel__track" id="<?php echo esc_attr( $track_id ); ?>">
				<?php foreach ( $query->posts as $index => $testimonial ) : ?>
					<?php
					$name     = get_the_title( $testimonial );
					$company  = get_post_meta( $testimonial->ID, 'ramiclte_company', true );
					$rating   = absint( get_post_meta( $testimonial->ID, 'ramiclte_rating', true ) );
					$initials = ramiclte_get_testimonial_initials( $name );
					/* translators: 1: current slide number, 2: total number of slides */
					$slide_aria_label = sprintf( __( 'Testimonial %1$d of %2$d', 'rami-client-testimonials' ), $index + 1, $total );
					?>
					<article
						class="ramiclte-testimonial-carousel__slide"
						role="group"
						aria-roledescription="<?php esc_attr_e( 'slide', 'rami-client-testimonials' ); ?>"
						aria-label="<?php echo esc_attr( $slide_aria_label ); ?>"
					>
						<div class="ramiclte-testimonial-carousel__card">
							<span class="ramiclte-testimonial-carousel__quote-mark" aria-hidden="true">&#8220;</span>
							<?php if ( $rating >= 1 && $rating <= 5 ) : ?>
								<?php
								/* translators: %1$s: star rating value from 1 to 5 */
								$stars_aria_label = sprintf( _n( '%1$s star out of 5', '%1$s stars out of 5', $rating, 'rami-client-testimonials' ), number_format_i18n( $rating ) );
								?>
								<div class="ramiclte-testimonial-carousel__stars" role="img" aria-label="<?php echo esc_attr( $stars_aria_label ); ?>">
									<?php for ( $star = 1; $star <= 5; $star++ ) : ?>
										<span class="<?php echo $star <= $rating ? 'ramiclte-testimonial-carousel__star ramiclte-testimonial-carousel__star--filled' : 'ramiclte-testimonial-carousel__star'; ?>" aria-hidden="true">&#9733;</span>
									<?php endfor; ?>
								</div>
							<?php endif; ?>
							<blockquote class="ramiclte-testimonial-carousel__quote">
								<?php echo wpautop( wp_kses_post( $testimonial->post_content ) ); ?>
							</blockquote>
							<span class="ramiclte-testimonial-carousel__divider" aria-hidden="true"></span>
							<div class="ramiclte-testimonial-carousel__author">
								<span class="ramiclte-testimonial-carousel__avatar" aria-hidden="true"><?php echo esc_html( $initials ); ?></span>
								<div class="ramiclte-testimonial-carousel__author-details">
									<cite class="ramiclte-testimonial-carousel__name"><?php echo esc_html( $name ); ?></cite>
									<?php if ( '' !== $company ) : ?>
										<span class="ramiclte-testimonial-carousel__company"><?php echo esc_html( $company ); ?></span>
									<?php endif; ?>
								</div>
							</div>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
		</div>
		<div class="ramiclte-testimonial-carousel__controls" hidden>
			<button class="ramiclte-testimonial-carousel__arrow ramiclte-testimonial-carousel__arrow--previous" type="button" aria-label="<?php esc_attr_e( 'Previous testimonials', 'rami-client-testimonials' ); ?>" aria-controls="<?php echo esc_attr( $track_id ); ?>">
				<span aria-hidden="true">&#8592;</span>
			</button>
			<div class="ramiclte-testimonial-carousel__pagination" role="group" aria-label="<?php esc_attr_e( 'Testimonial pages', 'rami-client-testimonials' ); ?>"></div>
			<button class="ramiclte-testimonial-carousel__arrow ramiclte-testimonial-carousel__arrow--next" type="button" aria-label="<?php esc_attr_e( 'Next testimonials', 'rami-client-testimonials' ); ?>" aria-controls="<?php echo esc_attr( $track_id ); ?>">
				<span aria-hidden="true">&#8594;</span>
			</button>
		</div>
	</section>
	<?php
	return ob_get_clean();
}
add_shortcode( 'ramiclte_testimonial_carousel', 'ramiclte_testimonial_carousel_shortcode' );

/**
 * Register the testimonial review submenu.
 */
function ramiclte_add_testimonial_review_page() {
	$counts     = wp_count_posts( 'ramiclte_testimonial' );
	$pending    = isset( $counts->pending ) ? absint( $counts->pending ) : 0;
	$menu_title = esc_html__( 'Review & Approve', 'rami-client-testimonials' );

	if ( $pending > 0 ) {
		$menu_title .= sprintf(
			' <span class="awaiting-mod count-%1$d"><span class="pending-count">%2$s</span></span>',
			$pending,
			esc_html( number_format_i18n( $pending ) )
		);
	}

	$GLOBALS['ramiclte_testimonial_review_page_hook'] = add_submenu_page(
		'edit.php?post_type=ramiclte_testimonial',
		__( 'Review & Approve', 'rami-client-testimonials' ),
		$menu_title,
		'edit_posts',
		'ramiclte-testimonial-review',
		'ramiclte_render_testimonial_review_page'
	);

	$GLOBALS['ramiclte_testimonial_carousel_settings_page_hook'] = add_submenu_page(
		'edit.php?post_type=ramiclte_testimonial',
		__( 'Color & Arrow Settings', 'rami-client-testimonials' ),
		__( 'Color & Arrow Settings', 'rami-client-testimonials' ),
		'manage_options',
		'ramiclte-testimonial-carousel-settings',
		'ramiclte_render_carousel_settings_page'
	);
}
add_action( 'admin_menu', 'ramiclte_add_testimonial_review_page' );

/**
 * Enqueue testimonial admin styles and scripts on review and edit screens.
 *
 * @param string $hook_suffix Current admin page hook suffix.
 */
function ramiclte_enqueue_admin_assets( $hook_suffix ) {
	$is_review_screen = ! empty( $GLOBALS['ramiclte_testimonial_review_page_hook'] ) && $GLOBALS['ramiclte_testimonial_review_page_hook'] === $hook_suffix;
	$screen           = get_current_screen();
	$is_edit_screen   = in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) && $screen && 'ramiclte_testimonial' === $screen->post_type;

	if ( ! $is_review_screen && ! $is_edit_screen ) {
		return;
	}

	$style_path = RAMICLTE_PLUGIN_PATH . 'assets/css/admin.css';
	if ( file_exists( $style_path ) ) {
		wp_enqueue_style(
			'ramiclte-testimonial-admin',
			RAMICLTE_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			(string) filemtime( $style_path )
		);
	}

	if ( $is_review_screen ) {
		$script_path = RAMICLTE_PLUGIN_PATH . 'assets/js/admin.js';
		if ( file_exists( $script_path ) ) {
			wp_enqueue_script(
				'ramiclte-testimonial-admin',
				RAMICLTE_PLUGIN_URL . 'assets/js/admin.js',
				array(),
				(string) filemtime( $script_path ),
				true
			);
		}
	}
}
add_action( 'admin_enqueue_scripts', 'ramiclte_enqueue_admin_assets' );

/**
 * Add useful fields to the default testimonial list table.
 *
 * @param array $columns Existing columns.
 * @return array
 */
function ramiclte_testimonial_admin_columns( $columns ) {
	$custom_columns  = array(
		'ramiclte_company' => __( 'Company / Role', 'rami-client-testimonials' ),
		'ramiclte_rating'  => __( 'Rating', 'rami-client-testimonials' ),
		'ramiclte_status'  => __( 'Status', 'rami-client-testimonials' ),
	);
	$updated_columns = array();

	foreach ( $columns as $key => $label ) {
		$updated_columns[ $key ] = $label;
		if ( 'title' === $key ) {
			$updated_columns = array_merge( $updated_columns, $custom_columns );
		}
	}

	return $updated_columns;
}
add_filter( 'manage_ramiclte_testimonial_posts_columns', 'ramiclte_testimonial_admin_columns' );

/**
 * Render the custom testimonial list table columns.
 *
 * @param string $column  Column name.
 * @param int    $post_id Testimonial post ID.
 */
function ramiclte_render_testimonial_admin_column( $column, $post_id ) {
	if ( 'ramiclte_company' === $column ) {
		$company = get_post_meta( $post_id, 'ramiclte_company', true );
		echo '' !== $company ? esc_html( $company ) : '&mdash;';
		return;
	}

	if ( 'ramiclte_rating' === $column ) {
		$rating = absint( get_post_meta( $post_id, 'ramiclte_rating', true ) );
		if ( $rating >= 1 && $rating <= 5 ) {
			/* translators: %s: star rating value from 1 to 5 */
			echo esc_html( sprintf( __( '%s / 5', 'rami-client-testimonials' ), number_format_i18n( $rating ) ) );
		} else {
			echo '&mdash;';
		}
		return;
	}

	if ( 'ramiclte_status' === $column ) {
		$post   = get_post( $post_id );
		$labels = array(
			'pending' => __( 'Pending', 'rami-client-testimonials' ),
			'publish' => __( 'Approved', 'rami-client-testimonials' ),
			'draft'   => __( 'Rejected', 'rami-client-testimonials' ),
		);
		$status = $post ? $post->post_status : '';

		if ( isset( $labels[ $status ] ) ) {
			echo esc_html( $labels[ $status ] );
		} else {
			$status_object = get_post_status_object( $status );
			echo $status_object ? esc_html( $status_object->label ) : '&mdash;';
		}
	}
}
add_action( 'manage_ramiclte_testimonial_posts_custom_column', 'ramiclte_render_testimonial_admin_column', 10, 2 );

/**
 * Enqueue carousel settings styles only on the settings screen.
 *
 * @param string $hook_suffix Current admin page hook suffix.
 */
function ramiclte_enqueue_carousel_settings_assets( $hook_suffix ) {
	if ( empty( $GLOBALS['ramiclte_testimonial_carousel_settings_page_hook'] ) || $GLOBALS['ramiclte_testimonial_carousel_settings_page_hook'] !== $hook_suffix ) {
		return;
	}

	$style_path = RAMICLTE_PLUGIN_PATH . 'assets/css/settings.css';
	if ( ! file_exists( $style_path ) ) {
		return;
	}

	wp_enqueue_style(
		'ramiclte-testimonial-settings',
		RAMICLTE_PLUGIN_URL . 'assets/css/settings.css',
		array(),
		(string) filemtime( $style_path )
	);
}
add_action( 'admin_enqueue_scripts', 'ramiclte_enqueue_carousel_settings_assets' );

/**
 * Render carousel appearance settings (Free version - Color & Arrow controls).
 */
function ramiclte_render_carousel_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to manage settings.', 'rami-client-testimonials' ), '', array( 'response' => 403 ) );
	}

	$settings     = ramiclte_get_carousel_settings();
	$arrow_styles = array(
		'circle' => __( 'Circular', 'rami-client-testimonials' ),
		'pill'   => __( 'Pill-shaped', 'rami-client-testimonials' ),
		'square' => __( 'Square', 'rami-client-testimonials' ),
	);
	?>
	<div class="wrap ramiclte-carousel-settings">
		<h1><?php esc_html_e( 'Color & Arrow Settings', 'rami-client-testimonials' ); ?></h1>
		<p class="ramiclte-carousel-settings__intro"><?php esc_html_e( 'Configure the accent colors and arrow styles for your Modern Minimal testimonial carousel.', 'rami-client-testimonials' ); ?></p>

		<form action="options.php" method="post">
			<?php settings_fields( 'ramiclte_carousel_settings_group' ); ?>

			<section class="ramiclte-carousel-settings__panel">
				<h2><?php esc_html_e( 'Accent colors', 'rami-client-testimonials' ); ?></h2>
				<p><?php esc_html_e( 'These colors update accent details across your carousel.', 'rami-client-testimonials' ); ?></p>
				<div class="ramiclte-carousel-settings__colors">
					<label class="ramiclte-carousel-settings__color-field" for="ramiclte-carousel-accent-color">
						<span><?php esc_html_e( 'Primary accent', 'rami-client-testimonials' ); ?></span>
						<input id="ramiclte-carousel-accent-color" type="color" name="ramiclte_carousel_settings[accent_color]" value="<?php echo esc_attr( $settings['accent_color'] ); ?>">
					</label>
					<label class="ramiclte-carousel-settings__color-field" for="ramiclte-carousel-accent-secondary-color">
						<span><?php esc_html_e( 'Secondary accent', 'rami-client-testimonials' ); ?></span>
						<input id="ramiclte-carousel-accent-secondary-color" type="color" name="ramiclte_carousel_settings[accent_secondary_color]" value="<?php echo esc_attr( $settings['accent_secondary_color'] ); ?>">
					</label>
				</div>
			</section>

			<section class="ramiclte-carousel-settings__panel ramiclte-carousel-settings__panel--compact">
				<label for="ramiclte-carousel-arrow-style"><strong><?php esc_html_e( 'Navigation arrow style', 'rami-client-testimonials' ); ?></strong></label>
				<select id="ramiclte-carousel-arrow-style" name="ramiclte_carousel_settings[arrow_style]">
					<?php foreach ( $arrow_styles as $arrow_style => $label ) : ?>
						<option value="<?php echo esc_attr( $arrow_style ); ?>" <?php selected( $settings['arrow_style'], $arrow_style ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</section>

			<?php submit_button( __( 'Save Settings', 'rami-client-testimonials' ) ); ?>
		</form>
	</div>
	<?php
}

/**
 * Handle a nonce-protected review action.
 */
function ramiclte_handle_testimonial_review_action() {
	$post_id = isset( $_POST['post_id'] ) && is_string( $_POST['post_id'] )
		? absint( wp_unslash( $_POST['post_id'] ) )
		: 0;
	$review_action = isset( $_POST['ramiclte_action'] ) && is_string( $_POST['ramiclte_action'] )
		? sanitize_key( wp_unslash( $_POST['ramiclte_action'] ) )
		: '';

	if ( ! $post_id || ! in_array( $review_action, array( 'approve', 'reject', 'delete' ), true ) ) {
		wp_die( esc_html__( 'Invalid testimonial review action.', 'rami-client-testimonials' ), '', array( 'response' => 400 ) );
	}

	check_admin_referer( 'ramiclte_review_testimonial_' . $post_id );

	$testimonial = get_post( $post_id );
	if ( ! $testimonial || 'ramiclte_testimonial' !== $testimonial->post_type || ! in_array( $testimonial->post_status, array( 'pending', 'publish', 'draft' ), true ) ) {
		wp_die( esc_html__( 'This testimonial cannot be reviewed.', 'rami-client-testimonials' ), '', array( 'response' => 404 ) );
	}

	if ( 'delete' === $review_action ) {
		if ( ! current_user_can( 'delete_post', $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to delete this testimonial.', 'rami-client-testimonials' ), '', array( 'response' => 403 ) );
		}

		$deleted_post = wp_delete_post( $post_id, true );
		$notice       = ! is_wp_error( $deleted_post ) && $deleted_post ? 'deleted' : 'error';
	} else {
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to review this testimonial.', 'rami-client-testimonials' ), '', array( 'response' => 403 ) );
		}

		$new_status = 'approve' === $review_action ? 'publish' : 'draft';
		$updated    = wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => $new_status,
			),
			true
		);
		$notice = is_wp_error( $updated ) || ! $updated ? 'error' : ( 'approve' === $review_action ? 'approved' : 'rejected' );
	}

	wp_safe_redirect(
		add_query_arg(
			array(
				'post_type'               => 'ramiclte_testimonial',
				'page'                    => 'ramiclte-testimonial-review',
				'ramiclte_review_notice' => $notice,
			),
			admin_url( 'edit.php' )
		)
	);
	exit;
}
add_action( 'admin_post_ramiclte_review_testimonial', 'ramiclte_handle_testimonial_review_action' );

/**
 * Render the testimonial review dashboard.
 */
function ramiclte_render_testimonial_review_page() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( esc_html__( 'You are not allowed to review testimonials.', 'rami-client-testimonials' ), '', array( 'response' => 403 ) );
	}

	$notice = isset( $_GET['ramiclte_review_notice'] ) && is_string( $_GET['ramiclte_review_notice'] )
		? sanitize_key( wp_unslash( $_GET['ramiclte_review_notice'] ) )
		: '';
	$notices = array(
		'approved' => array( 'success', __( 'Testimonial approved and published.', 'rami-client-testimonials' ) ),
		'rejected' => array( 'success', __( 'Testimonial rejected and saved as a draft.', 'rami-client-testimonials' ) ),
		'deleted'  => array( 'success', __( 'Testimonial permanently deleted.', 'rami-client-testimonials' ) ),
		'error'    => array( 'error', __( 'The testimonial could not be updated. Please try again.', 'rami-client-testimonials' ) ),
	);
	$query = new WP_Query(
		array(
			'post_type'      => 'ramiclte_testimonial',
			'post_status'    => array( 'pending', 'publish', 'draft' ),
			'posts_per_page' => -1,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		)
	);
	?>
	<div class="wrap ramiclte-admin-review">
		<h1><?php esc_html_e( 'Review & Approve Testimonials', 'rami-client-testimonials' ); ?></h1>
		<p class="ramiclte-admin-review__intro"><?php esc_html_e( 'Review submissions, publish approved testimonials, or save rejected entries as drafts.', 'rami-client-testimonials' ); ?></p>

		<?php if ( isset( $notices[ $notice ] ) ) : ?>
			<div class="notice notice-<?php echo esc_attr( $notices[ $notice ][0] ); ?> is-dismissible">
				<p><?php echo esc_html( $notices[ $notice ][1] ); ?></p>
			</div>
		<?php endif; ?>

		<div class="ramiclte-admin-review__table-wrap">
			<table class="widefat striped ramiclte-admin-review__table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Testimonial', 'rami-client-testimonials' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Company / Role', 'rami-client-testimonials' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Rating', 'rami-client-testimonials' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'rami-client-testimonials' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Submitted', 'rami-client-testimonials' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Actions', 'rami-client-testimonials' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( $query->have_posts() ) : ?>
						<?php foreach ( $query->posts as $testimonial ) : ?>
							<?php
							$status_class = 'pending' === $testimonial->post_status ? 'pending' : ( 'publish' === $testimonial->post_status ? 'approved' : 'rejected' );
							$status_label = 'pending' === $testimonial->post_status ? __( 'Pending', 'rami-client-testimonials' ) : ( 'publish' === $testimonial->post_status ? __( 'Approved', 'rami-client-testimonials' ) : __( 'Rejected', 'rami-client-testimonials' ) );
							$company      = get_post_meta( $testimonial->ID, 'ramiclte_company', true );
							$rating       = absint( get_post_meta( $testimonial->ID, 'ramiclte_rating', true ) );
							$confirm_msg  = __( 'Are you sure you want to permanently delete this testimonial?', 'rami-client-testimonials' );
							?>
							<tr>
								<td class="ramiclte-admin-review__testimonial">
									<strong><?php echo esc_html( get_the_title( $testimonial ) ); ?></strong>
									<p><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $testimonial->post_content ), 24 ) ); ?></p>
								</td>
								<td><?php echo '' !== $company ? esc_html( $company ) : '&mdash;'; ?></td>
								<td>
									<?php
									if ( $rating >= 1 && $rating <= 5 ) {
										/* translators: %s: star rating value from 1 to 5 */
										echo esc_html( sprintf( __( '%s / 5', 'rami-client-testimonials' ), number_format_i18n( $rating ) ) );
									} else {
										echo '&mdash;';
									}
									?>
								</td>
								<td><span class="ramiclte-admin-review__status ramiclte-admin-review__status--<?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( $status_label ); ?></span></td>
								<td><?php echo esc_html( get_the_date( get_option( 'date_format' ), $testimonial ) ); ?></td>
								<td>
									<div class="ramiclte-admin-review__actions">
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<input type="hidden" name="action" value="ramiclte_review_testimonial">
											<input type="hidden" name="post_id" value="<?php echo esc_attr( $testimonial->ID ); ?>">
											<?php wp_nonce_field( 'ramiclte_review_testimonial_' . $testimonial->ID, '_wpnonce', false ); ?>
											<?php if ( 'publish' !== $testimonial->post_status ) : ?>
												<button class="button ramiclte-admin-review__button ramiclte-admin-review__button--approve" type="submit" name="ramiclte_action" value="approve"><?php esc_html_e( 'Approve', 'rami-client-testimonials' ); ?></button>
											<?php endif; ?>
											<?php if ( 'draft' !== $testimonial->post_status ) : ?>
												<button class="button ramiclte-admin-review__button ramiclte-admin-review__button--reject" type="submit" name="ramiclte_action" value="reject"><?php esc_html_e( 'Reject', 'rami-client-testimonials' ); ?></button>
											<?php endif; ?>
											<a class="button ramiclte-admin-review__button" href="<?php echo esc_url( get_edit_post_link( $testimonial->ID ) ); ?>"><?php esc_html_e( 'Edit', 'rami-client-testimonials' ); ?></a>
											<?php if ( current_user_can( 'delete_post', $testimonial->ID ) ) : ?>
												<button
													class="button ramiclte-admin-review__button ramiclte-admin-review__button--delete"
													type="submit"
													name="ramiclte_action"
													value="delete"
													data-ramiclte-confirm="<?php echo esc_attr( $confirm_msg ); ?>"
												><?php esc_html_e( 'Delete', 'rami-client-testimonials' ); ?></button>
											<?php endif; ?>
										</form>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php else : ?>
						<tr>
							<td class="ramiclte-admin-review__empty" colspan="6"><?php esc_html_e( 'There are no testimonials to review yet.', 'rami-client-testimonials' ); ?></td>
						</tr>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
	</div>
	<?php
}