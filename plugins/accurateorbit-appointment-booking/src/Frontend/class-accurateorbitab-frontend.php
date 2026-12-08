<?php
/**
 * Public booking and authenticated customer self-service.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded live catalogue and owner queries use dedicated tables.

/** Customer-facing WordPress integration. */
final class accurateorbitab_Frontend {
	/** Register narrowly scoped routes, shortcodes, and assets. */
	public function __construct() {
		add_shortcode( 'accurateorbitab_booking', array( $this, 'accurateorbitab_booking' ) );
		add_shortcode( 'accurateorbitab_booking_button', array( $this, 'accurateorbitab_booking_button' ) );
		add_shortcode( 'accurateorbitab_my_bookings', array( $this, 'accurateorbitab_account' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'accurateorbitab_assets' ) );
		add_action( 'rest_api_init', array( $this, 'accurateorbitab_routes' ) );
		add_action( 'admin_post_accurateorbitab_form_preview', array( $this, 'accurateorbitab_form_preview' ) );
		// A page cache can serve the booking form with a nonce that has expired; the form asks for a fresh one here.
		add_action( 'wp_ajax_accurateorbitab_rest_nonce', array( $this, 'accurateorbitab_rest_nonce' ) );
		add_action( 'wp_ajax_nopriv_accurateorbitab_rest_nonce', array( $this, 'accurateorbitab_rest_nonce' ) );
	}

	/**
	 * Send a fresh wp_rest nonce for the current visitor (guest or signed in), never cached.
	 *
	 * The booking form calls this only after a request failed because the nonce printed in a cached
	 * page had expired. A nonce grants nothing by itself: every route still checks its own permission.
	 *
	 * @return void
	 */
	public function accurateorbitab_rest_nonce(): void {
		nocache_headers();
		wp_send_json_success( array( 'accurateorbitab_nonce' => wp_create_nonce( 'wp_rest' ) ) );
	}

	/**
	 * Admin-only page with the real booking form, framed by the Booking Form screen.
	 *
	 * The admin screen sends unsaved settings to this page with postMessage; nothing is saved here.
	 * Confirming a booking in preview mode shows the confirmation screen without creating a booking.
	 */
	public function accurateorbitab_form_preview(): void {
		if ( ! current_user_can( 'accurateorbitab_manage_services' ) ) {
			wp_die( esc_html__( 'You cannot manage the booking form.', 'accurateorbit-appointment-booking' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'accurateorbitab_form_preview' );
		$this->accurateorbitab_register_assets();
		if ( ! wp_script_is( 'accurateorbitab-frontend', 'registered' ) ) {
			wp_die( esc_html__( 'The booking form assets are missing. Rebuild the plugin.', 'accurateorbit-appointment-booking' ), '', array( 'response' => 500 ) );
		}
		// The Booking Form screen previews either the booking form or the My Bookings panel.
		$accurateorbitab_mode = isset( $_GET['accurateorbitab_mode'] ) && 'account' === sanitize_key( wp_unslash( $_GET['accurateorbitab_mode'] ) ) ? 'account' : 'booking'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checked by check_admin_referer() above; this only picks what to show.
		wp_add_inline_script( 'accurateorbitab-frontend', 'window.accurateorbitabPublic.accurateorbitab_preview = true;', 'before' );
		wp_add_inline_script( 'accurateorbitab-frontend', 'window.accurateorbitabPublic.accurateorbitab_preview_mode = ' . wp_json_encode( $accurateorbitab_mode ) . ';', 'before' );
		// Texts of the label edit box that the preview script shows beside each label.
		wp_add_inline_script(
			'accurateorbitab-frontend',
			'window.accurateorbitabPublic.accurateorbitab_preview_text = ' . wp_json_encode(
				array(
					'accurateorbitab_edit'       => __( 'Edit label', 'accurateorbit-appointment-booking' ),
					'accurateorbitab_hint'       => __( 'Leave empty to use the default text.', 'accurateorbit-appointment-booking' ),
					'accurateorbitab_saved_hint' => __( 'Saved as soon as you apply it.', 'accurateorbit-appointment-booking' ),
					'accurateorbitab_apply'      => __( 'Apply', 'accurateorbit-appointment-booking' ),
					'accurateorbitab_cancel'     => __( 'Cancel', 'accurateorbit-appointment-booking' ),
				)
			) . ';',
			'before'
		);
		// Readable source: src/resources/css/booking-preview.css (copied by scripts/build-frontend.js).
		wp_register_style(
			'accurateorbitab-booking-preview',
			accurateorbitab_Plugin::accurateorbitab_build_url( 'accurateorbitab-booking-preview.css' ),
			array( 'accurateorbitab-frontend' ),
			wp_styles()->registered['accurateorbitab-frontend']->ver
		);
		// Readable source: src/resources/js/booking-preview.js (copied by scripts/build-frontend.js).
		wp_register_script(
			'accurateorbitab-booking-preview',
			accurateorbitab_Plugin::accurateorbitab_build_url( 'accurateorbitab-booking-preview.js' ),
			array( 'accurateorbitab-frontend' ),
			wp_scripts()->registered['accurateorbitab-frontend']->ver,
			true
		);
		wp_add_inline_style(
			'accurateorbitab-frontend',
			implode(
				"\n",
				array(
					'html, body.accurateorbitab-preview-body { margin: 0; background: #fff; }',
					'body.accurateorbitab-preview-body { padding: 8px 0; }',
					'body.accurateorbitab-preview-body .accurateorbitab-frontend { margin: 8px auto; }',
				)
			)
		);
		nocache_headers();
		header( 'X-Frame-Options: SAMEORIGIN' );
		$accurateorbitab_markup = 'account' === $accurateorbitab_mode ? $this->accurateorbitab_account() : $this->accurateorbitab_booking();
		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?php esc_html_e( 'Booking form preview', 'accurateorbit-appointment-booking' ); ?></title>
		<?php wp_print_styles( 'accurateorbitab-booking-preview' ); ?>
</head>
<body class="accurateorbitab-preview-body">
		<?php
		echo wp_kses_post( $accurateorbitab_markup );
		wp_print_scripts( 'accurateorbitab-booking-preview' );
		?>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Link to a chosen plugin page, only when the current visitor can open it.
	 *
	 * A trashed, drafted or deleted page gives no link, and a private page links only for users
	 * who may read it, so customers are never sent to a "Page not found" screen.
	 *
	 * @param int $accurateorbitab_page_id Page ID from the settings.
	 * @return string Page URL, or an empty string.
	 */
	public static function accurateorbitab_page_link( int $accurateorbitab_page_id ): string {
		if ( $accurateorbitab_page_id <= 0 || 'page' !== get_post_type( $accurateorbitab_page_id ) ) {
			return '';
		}
		$accurateorbitab_status = get_post_status( $accurateorbitab_page_id );
		if ( 'publish' !== $accurateorbitab_status && ! ( 'private' === $accurateorbitab_status && current_user_can( 'read_post', $accurateorbitab_page_id ) ) ) {
			return '';
		}
		$accurateorbitab_url = get_permalink( $accurateorbitab_page_id );
		return $accurateorbitab_url ? $accurateorbitab_url : '';
	}

	/** Create the two plugin pages once, preserving existing selections and content. */
	public static function accurateorbitab_install_pages(): void {
		if ( get_option( 'ACCURATEORBITAB_pages_installed' ) ) {
			return; }
		$accurateorbitab_settings = get_option( 'ACCURATEORBITAB_settings', array() );
		foreach ( array(
			'accurateorbitab_booking_page_id' => array( 'accurateorbit-booking', __( 'Book an Appointment', 'accurateorbit-appointment-booking' ), '[accurateorbitab_booking]' ),
			'accurateorbitab_account_page_id' => array( 'accurate-my-bookings', __( 'My Bookings', 'accurateorbit-appointment-booking' ), '[accurateorbitab_my_bookings]' ),
		) as $accurateorbitab_key => $accurateorbitab_spec ) {
			if ( ! empty( $accurateorbitab_settings[ $accurateorbitab_key ] ) && 'page' === get_post_type( $accurateorbitab_settings[ $accurateorbitab_key ] ) ) {
				continue; }
			$accurateorbitab_id = self::accurateorbitab_existing_page( $accurateorbitab_spec[0], trim( $accurateorbitab_spec[2], '[]' ) );
			if ( ! $accurateorbitab_id ) {
				$accurateorbitab_id = wp_insert_post(
					array(
						'post_type'      => 'page',
						'post_status'    => 'publish',
						'post_title'     => $accurateorbitab_spec[1],
						'post_name'      => $accurateorbitab_spec[0],
						'post_content'   => $accurateorbitab_spec[2],
						'comment_status' => 'closed',
					),
					true
				);
			}
			if ( is_wp_error( $accurateorbitab_id ) || ! $accurateorbitab_id ) {
				return; }
			$accurateorbitab_settings[ $accurateorbitab_key ] = (int) $accurateorbitab_id;
		}
		if ( empty( $accurateorbitab_settings['accurateorbitab_reschedule_page_id'] ) ) {
			$accurateorbitab_settings['accurateorbitab_reschedule_page_id'] = $accurateorbitab_settings['accurateorbitab_account_page_id']; }
		update_option( 'ACCURATEORBITAB_settings', $accurateorbitab_settings );
		update_option( 'ACCURATEORBITAB_pages_installed', true, false );
	}

	/**
	 * Find a published page that already holds a plugin shortcode, so reinstalling never adds duplicate pages.
	 *
	 * Checks the default slug first, then any page whose content contains the shortcode. The match uses
	 * get_shortcode_regex() because has_shortcode() is false until the shortcode is registered, which is
	 * not yet the case during activation.
	 *
	 * @param string $accurateorbitab_slug Default page slug.
	 * @param string $accurateorbitab_tag  Shortcode tag.
	 * @return int Page ID, or 0 when none exists.
	 */
	private static function accurateorbitab_existing_page( string $accurateorbitab_slug, string $accurateorbitab_tag ): int {
		$accurateorbitab_pattern    = '/' . get_shortcode_regex( array( $accurateorbitab_tag ) ) . '/';
		$accurateorbitab_candidates = get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				's'           => '[' . $accurateorbitab_tag,
				'sentence'    => true,
				'orderby'     => 'ID',
				'order'       => 'ASC',
				'numberposts' => 10,
			)
		);
		$accurateorbitab_by_slug    = get_page_by_path( $accurateorbitab_slug, OBJECT, 'page' );
		if ( $accurateorbitab_by_slug && 'publish' === $accurateorbitab_by_slug->post_status ) {
			array_unshift( $accurateorbitab_candidates, $accurateorbitab_by_slug );
		}
		foreach ( $accurateorbitab_candidates as $accurateorbitab_page ) {
			if ( preg_match( $accurateorbitab_pattern, $accurateorbitab_page->post_content ) ) {
				return (int) $accurateorbitab_page->ID;
			}
		}
		return 0;
	}

	/** Register assets without loading them on unrelated pages. */
	public function accurateorbitab_register_assets(): void {
		if ( wp_script_is( 'accurateorbitab-frontend', 'registered' ) ) {
			return; }
		$accurateorbitab_file = ACCURATEORBITAB_PLUGIN_PATH . 'public/build/accurateorbitab-frontend-asset.php';
		if ( ! is_readable( $accurateorbitab_file ) ) {
			return; }
		$accurateorbitab_asset = require $accurateorbitab_file;
		/**
		 * Fires before the booking form assets are registered.
		 *
		 * Extensions register their booking-form assets here and add their handles through the
		 * accurateorbitab_frontend_script_dependencies and accurateorbitab_frontend_style_dependencies
		 * filters, so they load wherever the booking form loads (including the Booking Form preview).
		 */
		do_action( 'accurateorbitab_register_frontend_assets' );
		/**
		 * Filters the booking form stylesheet's dependencies.
		 *
		 * @param string[] $accurateorbitab_dependencies Style handles.
		 */
		$accurateorbitab_style_dependencies = (array) apply_filters( 'accurateorbitab_frontend_style_dependencies', array() );
		/**
		 * Filters the booking form script's dependencies.
		 *
		 * @param string[] $accurateorbitab_dependencies Script handles.
		 */
		$accurateorbitab_script_dependencies = (array) apply_filters( 'accurateorbitab_frontend_script_dependencies', $accurateorbitab_asset['dependencies'] );
		if ( accurateorbitab_Stripe::accurateorbitab_ready() ) {
			// Stripe requires Stripe.js to be loaded from js.stripe.com; it loads only after the site owner turns on Stripe.
			wp_register_script( 'accurateorbitab-stripe-js', 'https://js.stripe.com/v3/', array(), null, array( 'in_footer' => true ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Stripe serves one always-current Stripe.js and asks sites not to add a version.
			$accurateorbitab_script_dependencies[] = 'accurateorbitab-stripe-js';
		}
		wp_register_style( 'accurateorbitab-frontend', accurateorbitab_Plugin::accurateorbitab_build_url( 'accurateorbitab-frontend.css' ), $accurateorbitab_style_dependencies, $accurateorbitab_asset['version'] );
		wp_add_inline_style( 'accurateorbitab-frontend', $this->accurateorbitab_form_color_css() );
		wp_register_script( 'accurateorbitab-frontend', accurateorbitab_Plugin::accurateorbitab_build_url( 'accurateorbitab-frontend.js' ), $accurateorbitab_script_dependencies, $accurateorbitab_asset['version'], true );
		wp_add_inline_script(
			'accurateorbitab-frontend',
			'window.accurateorbitabPublic = ' . wp_json_encode(
				array(
					'accurateorbitab_booking_translations' => accurateorbitab_Validation::accurateorbitab_booking_translations(),
					'accurateorbitab_root'                 => rest_url( 'accurateorbitab/v1' ),
					'accurateorbitab_booking_form_type'    => ( get_option( 'ACCURATEORBITAB_settings', array() )['accurateorbitab_booking_form_type'] ?? 'simple' ) === 'steps' ? 'steps' : 'simple',
					'accurateorbitab_booking_labels'       => accurateorbitab_Validation::accurateorbitab_booking_labels( get_option( 'ACCURATEORBITAB_settings', array() ) ),
					'accurateorbitab_ajax_url'             => admin_url( 'admin-ajax.php' ),
					'accurateorbitab_nonce'                => wp_create_nonce( 'wp_rest' ),
					'accurateorbitab_nonce_url'            => admin_url( 'admin-ajax.php?action=accurateorbitab_rest_nonce' ),
					'accurateorbitab_logged_in'            => is_user_logged_in(),
					'accurateorbitab_login_url'            => wp_login_url( get_permalink() ),
					'accurateorbitab_logout_url'           => html_entity_decode( wp_logout_url( get_permalink() ), ENT_QUOTES, 'UTF-8' ),
					'accurateorbitab_profile_url'          => get_edit_profile_url(),
					'accurateorbitab_password_url'         => wp_lostpassword_url( get_permalink() ),
					'accurateorbitab_returned_booking'     => $this->accurateorbitab_returned_booking(),
				)
			) . ';',
			'before'
		);
		wp_set_script_translations( 'accurateorbitab-frontend', 'accurateorbit-appointment-booking', ACCURATEORBITAB_PLUGIN_PATH . 'languages' );
	}

	/** Preload assets before the head when normal page content contains a shortcode. */
	public function accurateorbitab_assets(): void {
		$this->accurateorbitab_register_assets();
		$accurateorbitab_post = get_post();
		if ( $accurateorbitab_post && ( has_shortcode( $accurateorbitab_post->post_content, 'accurateorbitab_booking_button' ) || has_shortcode( $accurateorbitab_post->post_content, 'accurateorbitab_booking' ) || has_shortcode( $accurateorbitab_post->post_content, 'accurateorbitab_my_bookings' ) ) ) {
			$this->accurateorbitab_enqueue_assets();
		}
	}

	/** Load registered assets when a shortcode actually renders, including builder content. */
	public function accurateorbitab_enqueue_assets(): void {
		$this->accurateorbitab_register_assets();
		wp_enqueue_style( 'accurateorbitab-frontend' );
		wp_enqueue_script( 'accurateorbitab-frontend' );
		if ( is_user_logged_in() && ! headers_sent() ) {
			nocache_headers(); }
	}

	/**
	 * Print only our stylesheet when a builder renders the shortcode after the head.
	 *
	 * @return string Late stylesheet markup, once per request.
	 */
	/**
	 * CSS variables for the booking form colors chosen on the Booking Form page.
	 *
	 * Only validated hex colors are printed; hover and soft tints are derived from the primary color.
	 *
	 * @return string Inline CSS.
	 */
	private function accurateorbitab_form_color_css(): string {
		$accurateorbitab_settings = array_merge( accurateorbitab_Validation::accurateorbitab_booking_form_defaults(), (array) get_option( 'ACCURATEORBITAB_settings', array() ) );
		$accurateorbitab_primary  = self::accurateorbitab_color( $accurateorbitab_settings['accurateorbitab_form_primary_color'], '#1e7bff' );
		$accurateorbitab_text     = self::accurateorbitab_color( $accurateorbitab_settings['accurateorbitab_form_text_color'], '#101114' );
		$accurateorbitab_body     = self::accurateorbitab_color( $accurateorbitab_settings['accurateorbitab_form_body_color'], '#64748b' );
		$accurateorbitab_rules    = array(
			'.accurateorbitab-frontend {',
			'	--aab-primary: ' . $accurateorbitab_primary . ';',
			'	--aab-primary-hover: ' . self::accurateorbitab_mix_color( $accurateorbitab_primary, '#000000', 0.18 ) . ';',
			'	--aab-primary-soft: ' . self::accurateorbitab_mix_color( $accurateorbitab_primary, '#ffffff', 0.88 ) . ';',
			'	--aab-text: ' . $accurateorbitab_text . ';',
		);
		// The body color is printed only when it was changed, so the form keeps its own greys by default.
		if ( '#64748b' !== strtolower( $accurateorbitab_body ) ) {
			$accurateorbitab_rules[] = '	--aab-muted: ' . $accurateorbitab_body . ';';
		}
		$accurateorbitab_rules[] = '}';
		return implode( "\n", $accurateorbitab_rules );
	}

	/**
	 * Mix two #rrggbb colors.
	 *
	 * @param string $accurateorbitab_color  Base color.
	 * @param string $accurateorbitab_with   Color mixed in.
	 * @param float  $accurateorbitab_amount Share of the mixed-in color, 0 to 1.
	 * @return string Resulting #rrggbb color.
	 */
	private static function accurateorbitab_mix_color( string $accurateorbitab_color, string $accurateorbitab_with, float $accurateorbitab_amount ): string {
		$accurateorbitab_result = '#';
		for ( $accurateorbitab_index = 1; $accurateorbitab_index < 7; $accurateorbitab_index += 2 ) {
			$accurateorbitab_from    = hexdec( substr( $accurateorbitab_color, $accurateorbitab_index, 2 ) );
			$accurateorbitab_to      = hexdec( substr( $accurateorbitab_with, $accurateorbitab_index, 2 ) );
			$accurateorbitab_result .= str_pad( dechex( (int) round( $accurateorbitab_from + ( $accurateorbitab_to - $accurateorbitab_from ) * $accurateorbitab_amount ) ), 2, '0', STR_PAD_LEFT );
		}
		return $accurateorbitab_result;
	}

	/**
	 * A valid hex color, or the fallback.
	 *
	 * @param mixed  $accurateorbitab_value    Color to check.
	 * @param string $accurateorbitab_fallback Color used when the value is not a hex color.
	 * @return string Hex color.
	 */
	private static function accurateorbitab_color( $accurateorbitab_value, string $accurateorbitab_fallback ): string {
		$accurateorbitab_color = sanitize_hex_color( (string) $accurateorbitab_value );
		return $accurateorbitab_color ? $accurateorbitab_color : $accurateorbitab_fallback;
	}

	/**
	 * A thumbnail URL for an attachment, or an empty string.
	 *
	 * @param int $accurateorbitab_image_id Attachment ID.
	 * @return string Image URL.
	 */
	private static function accurateorbitab_thumbnail( int $accurateorbitab_image_id ): string {
		$accurateorbitab_url = $accurateorbitab_image_id ? wp_get_attachment_image_url( $accurateorbitab_image_id, 'thumbnail' ) : '';
		return $accurateorbitab_url ? $accurateorbitab_url : '';
	}

	/**
	 * Print the form styles inline when a shortcode renders after wp_head already ran.
	 *
	 * @return string Style tag, or an empty string.
	 */
	private function accurateorbitab_late_style(): string {
		if ( ! did_action( 'wp_head' ) || wp_style_is( 'accurateorbitab-frontend', 'done' ) ) {
			return ''; }
		ob_start();
		wp_print_styles( 'accurateorbitab-frontend' );
		return (string) ob_get_clean();
	}

	/**
	 * Render the booking mount.
	 *
	 * @param array|string $accurateorbitab_attributes Shortcode attributes.
	 * @return string Booking mount.
	 */
	public function accurateorbitab_booking( $accurateorbitab_attributes = array() ): string {
		$this->accurateorbitab_enqueue_assets();
		$accurateorbitab_attributes = shortcode_atts(
			array(
				'service' => 0,
				'staff'   => 0,
			),
			$accurateorbitab_attributes,
			'accurateorbitab_booking'
		);
		return $this->accurateorbitab_late_style() . '<div class="accurateorbitab-frontend alignwide" data-accurateorbitab-mode="booking" data-accurateorbitab-service="' . absint( $accurateorbitab_attributes['service'] ) . '" data-accurateorbitab-staff="' . absint( $accurateorbitab_attributes['staff'] ) . '"><div class="accurateorbitab-loading" role="status">' . esc_html__( 'Loading booking form…', 'accurateorbit-appointment-booking' ) . '</div></div>';
	}

	/**
	 * Booking button opens the same React form in a native modal dialog.
	 *
	 * @param array|string $accurateorbitab_attributes Shortcode attributes.
	 * @return string Button markup.
	 */
	public function accurateorbitab_booking_button( $accurateorbitab_attributes = array() ): string {
		$this->accurateorbitab_enqueue_assets();
		$accurateorbitab_values  = shortcode_atts(
			array(
				'service'    => 0,
				'staff'      => 0,
				'label'      => __( 'Book Appointment', 'accurateorbit-appointment-booking' ),
				'class'      => '',
				'align'      => 'default',
				'color'      => '#1e7bff',
				'text_color' => '#ffffff',
			),
			$accurateorbitab_attributes,
			'accurateorbitab_booking_button'
		);
		$accurateorbitab_align   = in_array( $accurateorbitab_values['align'], array( 'left', 'center', 'right' ), true ) ? $accurateorbitab_values['align'] : 'default';
		$accurateorbitab_classes = implode( ' ', array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $accurateorbitab_values['class'] ) ) ) );
		$accurateorbitab_color   = self::accurateorbitab_color( $accurateorbitab_values['color'], '#1e7bff' );
		$accurateorbitab_text    = self::accurateorbitab_color( $accurateorbitab_values['text_color'], '#ffffff' );
		return $this->accurateorbitab_late_style() . '<div class="accurateorbitab-button-wrap accurateorbitab-align-' . esc_attr( $accurateorbitab_align ) . '"><button type="button" class="accurateorbitab-popup-button ' . esc_attr( $accurateorbitab_classes ) . '" data-accurateorbitab-popup data-accurateorbitab-service="' . absint( $accurateorbitab_values['service'] ) . '" data-accurateorbitab-staff="' . absint( $accurateorbitab_values['staff'] ) . '" aria-haspopup="dialog" style="background-color:' . esc_attr( $accurateorbitab_color ) . ';color:' . esc_attr( $accurateorbitab_text ) . '">' . esc_html( $accurateorbitab_values['label'] ) . '</button></div>';
	}

	/**
	 * Render the customer dashboard mount.
	 *
	 * @return string Customer dashboard mount.
	 */
	public function accurateorbitab_account(): string {
		$this->accurateorbitab_enqueue_assets();
		return $this->accurateorbitab_late_style() . '<div class="accurateorbitab-frontend accurateorbitab-customer-panel-mount alignwide" data-accurateorbitab-mode="account"><div class="accurateorbitab-loading" role="status">' . esc_html__( 'Loading your bookings…', 'accurateorbit-appointment-booking' ) . '</div></div>';
	}

	/**
	 * Permission for the public booking routes (services catalogue, open days and time slots).
	 *
	 * These routes are intentionally public: visitors must see availability before they book, and they
	 * return only published, non-personal data. Instead of a capability, each visitor is rate limited
	 * without storing the remote address.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return bool|WP_Error Permission.
	 */
	public static function accurateorbitab_public_permission( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_address  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$accurateorbitab_read     = 'GET' === $accurateorbitab_request->get_method();
		$accurateorbitab_identity = $accurateorbitab_address . ( is_user_logged_in() ? ':user:' . get_current_user_id() : ':guest' );
		$accurateorbitab_window   = $accurateorbitab_read ? MINUTE_IN_SECONDS : 10 * MINUTE_IN_SECONDS;
		$accurateorbitab_bucket   = (int) floor( time() / $accurateorbitab_window );
		$accurateorbitab_key      = 'accurateorbitab_public_v2_' . hash_hmac( 'sha256', $accurateorbitab_identity . ( $accurateorbitab_read ? ':read:' : ':write:' ) . $accurateorbitab_bucket, wp_salt() );
		$accurateorbitab_count    = (int) get_transient( $accurateorbitab_key );
		if ( $accurateorbitab_count >= ( $accurateorbitab_read ? 120 : 30 ) ) {
			return new WP_Error(
				'accurateorbitab_rate',
				__( 'Too many requests. Please try again shortly.', 'accurateorbit-appointment-booking' ),
				array(
					'status'      => 429,
					'retry_after' => $accurateorbitab_window - ( time() % $accurateorbitab_window ),
				)
			);
		}
		set_transient( $accurateorbitab_key, $accurateorbitab_count + 1, $accurateorbitab_window );
		return true;
	}

	/**
	 * Permission for a signed-in customer's own bookings and profile: the user must be logged in and send
	 * a valid wp_rest nonce. Each handler then limits data to that customer's own records.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return bool|WP_Error Permission.
	 */
	public static function accurateorbitab_customer_permission( WP_REST_Request $accurateorbitab_request ) {
		if ( ! is_user_logged_in() || ! wp_verify_nonce( $accurateorbitab_request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return new WP_Error( 'accurateorbitab_login', __( 'Sign in to manage the appointments linked to your account. You can book without signing in.', 'accurateorbit-appointment-booking' ), array( 'status' => 401 ) );
		}
		return self::accurateorbitab_public_permission( $accurateorbitab_request );
	}

	/**
	 * Permission for guest bookings: a valid wp_rest nonce from the booking form and a tighter write budget.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return bool|WP_Error Permission.
	 */
	public static function accurateorbitab_guest_permission( WP_REST_Request $accurateorbitab_request ) {
		if ( ! wp_verify_nonce( $accurateorbitab_request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return new WP_Error( 'accurateorbitab_nonce', __( 'Refresh the form and try again.', 'accurateorbit-appointment-booking' ), array( 'status' => 403 ) );
		}
		$accurateorbitab_address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$accurateorbitab_key     = 'accurateorbitab_guest_' . hash_hmac( 'sha256', $accurateorbitab_address, wp_salt() );
		$accurateorbitab_count   = (int) get_transient( $accurateorbitab_key );
		if ( $accurateorbitab_count >= 10 ) {
			return new WP_Error( 'accurateorbitab_rate', __( 'Too many booking attempts. Please try again later.', 'accurateorbit-appointment-booking' ), array( 'status' => 429 ) );
		}
		set_transient( $accurateorbitab_key, $accurateorbitab_count + 1, 10 * MINUTE_IN_SECONDS );
		return self::accurateorbitab_public_permission( $accurateorbitab_request );
	}

	/** Register public data and booking routes. */
	public function accurateorbitab_routes(): void {
		register_rest_route(
			'accurateorbitab/v1',
			'/public/guest-bookings',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'accurateorbitab_guest_permission' ),
				'callback'            => array( $this, 'accurateorbitab_create' ),
				'args'                => array(
					'accurateorbitab_service_id'     => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
					'accurateorbitab_staff_id'       => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
					'accurateorbitab_start'          => array(
						'type'     => 'string',
						'pattern'  => '^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$',
						'required' => true,
					),
					'accurateorbitab_request_key'    => array(
						'type'     => 'string',
						'pattern'  => '^[a-f0-9-]{36}$',
						'required' => true,
					),
					'accurateorbitab_customer_name'  => array(
						'type'              => 'string',
						'minLength'         => 1,
						'maxLength'         => 160,
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'accurateorbitab_customer_email' => array(
						'type'      => 'string',
						'format'    => 'email',
						'maxLength' => 190,
						'required'  => true,
					),
					'accurateorbitab_phone'          => array(
						'type'      => 'string',
						'minLength' => 5,
						'maxLength' => 40,
						'pattern'   => '^[0-9+() .-]+$',
						'required'  => true,
					),
					'accurateorbitab_note'           => array(
						'type'              => 'string',
						'maxLength'         => 2000,
						'default'           => '',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'accurateorbitab_fields'         => array(
						'type'     => 'array',
						'maxItems' => 12,
						'default'  => array(),
						'items'    => array(
							'type'                 => 'object',
							'properties'           => array(
								'accurateorbitab_field_id' => array( 'type' => 'integer' ),
								'accurateorbitab_value'    => array(
									'type'      => 'string',
									'maxLength' => 500,
								),
							),
							'additionalProperties' => false,
						),
					),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/public/days',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( $this, 'accurateorbitab_public_permission' ),
				'callback'            => array( $this, 'accurateorbitab_days' ),
				'args'                => array(
					'accurateorbitab_service_id' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
					'accurateorbitab_staff_id'   => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
					'accurateorbitab_month'      => array(
						'type'     => 'string',
						'pattern'  => '^\d{4}-\d{2}$',
						'required' => true,
					),
					'accurateorbitab_exclude_id' => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/public/catalog',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( $this, 'accurateorbitab_public_permission' ),
				'callback'            => array( $this, 'accurateorbitab_catalog' ),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/public/slots',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( $this, 'accurateorbitab_public_permission' ),
				'callback'            => array( $this, 'accurateorbitab_slots' ),
				'args'                => array(
					'accurateorbitab_service_id' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
					'accurateorbitab_staff_id'   => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
					'accurateorbitab_date'       => array(
						'type'     => 'string',
						'pattern'  => '^\d{4}-\d{2}-\d{2}$',
						'required' => true,
					),
					'accurateorbitab_exclude_id' => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/public/bookings',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'accurateorbitab_customer_permission' ),
				'callback'            => array( $this, 'accurateorbitab_create' ),
				'args'                => array(
					'accurateorbitab_service_id'  => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
					'accurateorbitab_staff_id'    => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
					'accurateorbitab_start'       => array(
						'type'     => 'string',
						'pattern'  => '^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$',
						'required' => true,
					),
					'accurateorbitab_fields'      => array(
						'type'     => 'array',
						'maxItems' => 12,
						'default'  => array(),
						'items'    => array(
							'type'                 => 'object',
							'properties'           => array(
								'accurateorbitab_field_id' => array( 'type' => 'integer' ),
								'accurateorbitab_value'    => array(
									'type'      => 'string',
									'maxLength' => 5000,
								),
							),
							'additionalProperties' => false,
						),
					),
					'accurateorbitab_phone'       => array(
						'type'      => 'string',
						'maxLength' => 40,
						'pattern'   => '^[0-9+() .-]*$',
						'default'   => '',
					),
					'accurateorbitab_note'        => array(
						'type'              => 'string',
						'maxLength'         => 2000,
						'default'           => '',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'accurateorbitab_request_key' => array(
						'type'     => 'string',
						'pattern'  => '^[a-f0-9-]{36}$',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/public/my-bookings',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( $this, 'accurateorbitab_customer_permission' ),
				'callback'            => array( $this, 'accurateorbitab_mine' ),
				'args'                => array(
					'accurateorbitab_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 10000,
						'default' => 1,
					),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/public/my-bookings/(?P<accurateorbitab_id>\d+)',
			array(
				'methods'             => 'PUT',
				'permission_callback' => array( $this, 'accurateorbitab_customer_permission' ),
				'callback'            => array( $this, 'accurateorbitab_change' ),
				'args'                => array(
					'accurateorbitab_id'         => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'accurateorbitab_action'     => array(
						'type'     => 'string',
						'enum'     => array( 'cancel', 'reschedule' ),
						'required' => true,
					),
					'accurateorbitab_start'      => array(
						'type'    => 'string',
						'pattern' => '^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$',
					),
					// Cancel: other appointments of the same order to cancel together with this one.
					'accurateorbitab_cancel_ids' => array(
						'type'     => 'array',
						'maxItems' => 50,
						'default'  => array(),
						'items'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
				),
			)
		);
		register_rest_route(
			'accurateorbitab/v1',
			'/public/my-bookings/(?P<accurateorbitab_id>\d+)/pay',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'accurateorbitab_customer_permission' ),
				'callback'            => array( $this, 'accurateorbitab_pay' ),
				'args'                => array(
					'accurateorbitab_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			)
		);
	}

	/**
	 * Read the safe published catalogue.
	 *
	 * @return array Safe published catalogue.
	 */
	public function accurateorbitab_catalog(): array {
		global $wpdb;
		$accurateorbitab_settings = array_merge( accurateorbitab_Validation::accurateorbitab_general_defaults(), accurateorbitab_Validation::accurateorbitab_booking_form_defaults(), get_option( 'ACCURATEORBITAB_settings', array() ) );
		$accurateorbitab_services = $wpdb->get_results( $wpdb->prepare( 'SELECT accurateorbitab_id, accurateorbitab_category_id, accurateorbitab_name, accurateorbitab_description, accurateorbitab_image_id, accurateorbitab_price, accurateorbitab_duration_value, accurateorbitab_duration_unit FROM %i WHERE accurateorbitab_status = %s ORDER BY accurateorbitab_sort_order, accurateorbitab_id LIMIT 100', accurateorbitab_Database::accurateorbitab_table( 'services' ), 'active' ), ARRAY_A );
		foreach ( $accurateorbitab_services as &$accurateorbitab_service ) {
			$accurateorbitab_service['accurateorbitab_image_url'] = self::accurateorbitab_thumbnail( (int) $accurateorbitab_service['accurateorbitab_image_id'] );
		}
		unset( $accurateorbitab_service );
		$accurateorbitab_staff = $wpdb->get_results( $wpdb->prepare( 'SELECT st.accurateorbitab_id, st.accurateorbitab_name, st.accurateorbitab_image_id, r.accurateorbitab_service_id FROM %i st INNER JOIN %i r ON st.accurateorbitab_id = r.accurateorbitab_staff_id WHERE st.accurateorbitab_status = %s ORDER BY st.accurateorbitab_id LIMIT 500', accurateorbitab_Database::accurateorbitab_table( 'staff' ), accurateorbitab_Database::accurateorbitab_table( 'service_staff' ), 'active' ), ARRAY_A );
		// Match the admin drag order; rows are staff/service pairs, so the sort keeps each pair intact.
		$accurateorbitab_staff = accurateorbitab_Database::accurateorbitab_sort_staff( is_array( $accurateorbitab_staff ) ? $accurateorbitab_staff : array() );
		// Public cards need only the thumbnail URL; the attachment id stays on the server.
		foreach ( $accurateorbitab_staff as &$accurateorbitab_member ) {
			$accurateorbitab_member['accurateorbitab_image_url'] = self::accurateorbitab_thumbnail( (int) $accurateorbitab_member['accurateorbitab_image_id'] );
			unset( $accurateorbitab_member['accurateorbitab_image_id'] );
		}
		unset( $accurateorbitab_member );
		$accurateorbitab_staff_mode = accurateorbitab_Addons::accurateorbitab_staff_enabled();
		if ( $accurateorbitab_staff_mode ) {
			// With the Staff addon, a service is bookable only when an active staff member is assigned to it.
			$accurateorbitab_staffed  = array_flip( array_map( 'intval', array_column( $accurateorbitab_staff, 'accurateorbitab_service_id' ) ) );
			$accurateorbitab_services = array_values(
				array_filter(
					is_array( $accurateorbitab_services ) ? $accurateorbitab_services : array(),
					static function ( $accurateorbitab_item ) use ( $accurateorbitab_staffed ) {
						return isset( $accurateorbitab_staffed[ (int) $accurateorbitab_item['accurateorbitab_id'] ] );
					}
				)
			);
		} else {
			$accurateorbitab_staff = array();
		}
		$accurateorbitab_keys = array_merge( array_keys( accurateorbitab_Validation::accurateorbitab_general_defaults() ), array_keys( accurateorbitab_Validation::accurateorbitab_booking_form_defaults() ), array( 'accurateorbitab_business_name', 'accurateorbitab_currency' ) );
		/**
		 * Filters the public booking form data (services, staff, settings and form fields).
		 *
		 * Extensions may add their own keys; the response is public, so add no private data.
		 *
		 * @param array $accurateorbitab_catalog Booking form data.
		 */
		return (array) apply_filters(
			'accurateorbitab_booking_catalog',
			array(
				'accurateorbitab_services'       => $accurateorbitab_services,
				'accurateorbitab_phone_codes'    => accurateorbitab_Validation::accurateorbitab_phone_codes(),
				'accurateorbitab_staff'          => $accurateorbitab_staff,
				'accurateorbitab_staff_mode'     => $accurateorbitab_staff_mode,
				'accurateorbitab_categories'     => $wpdb->get_results( $wpdb->prepare( 'SELECT accurateorbitab_id, accurateorbitab_name, accurateorbitab_description FROM %i ORDER BY accurateorbitab_sort_order, accurateorbitab_id LIMIT 100', accurateorbitab_Database::accurateorbitab_table( 'categories' ) ), ARRAY_A ),
				'accurateorbitab_settings'       => array_merge( array_intersect_key( $accurateorbitab_settings, array_flip( $accurateorbitab_keys ) ), accurateorbitab_Validation::accurateorbitab_booking_labels( $accurateorbitab_settings ) ),
				'accurateorbitab_fields'         => array_values(
					array_filter(
						accurateorbitab_Form_Repository::accurateorbitab_fields(),
						static function ( $accurateorbitab_field ) {
							return 'email' !== $accurateorbitab_field['accurateorbitab_key'] && 'admin' !== $accurateorbitab_field['accurateorbitab_visibility'];
						}
					)
				),
				// Every field's key in the Form Fields order, Email included, so the form keeps that order.
				'accurateorbitab_field_order'    => array_values(
					array_map(
						static function ( $accurateorbitab_field ) {
							return (string) $accurateorbitab_field['accurateorbitab_key'];
						},
						array_filter(
							accurateorbitab_Form_Repository::accurateorbitab_fields(),
							static function ( $accurateorbitab_field ) {
								return 'admin' !== $accurateorbitab_field['accurateorbitab_visibility'];
							}
						)
					)
				),
				'accurateorbitab_payments'       => accurateorbitab_Stripe::accurateorbitab_public(),
				// Labels of the built-in fields (Name, Email, Phone, Notes), set on the Form Fields page.
				'accurateorbitab_default_fields' => self::accurateorbitab_default_field_labels(),
				'accurateorbitab_timezone'       => wp_timezone_string(),
				'accurateorbitab_today'          => wp_date( 'Y-m-d' ),
				// Signed-in visitors: the name and phone saved with their last booking, else the account name.
				'accurateorbitab_user_name'      => is_user_logged_in() ? self::accurateorbitab_signed_in_details()['name'] : '',
				'accurateorbitab_user_phone'     => is_user_logged_in() ? self::accurateorbitab_signed_in_details()['phone'] : '',
				'accurateorbitab_user_email'     => is_user_logged_in() ? wp_get_current_user()->user_email : '',
				'accurateorbitab_account_url'    => self::accurateorbitab_page_link( (int) ( $accurateorbitab_settings['accurateorbitab_account_page_id'] ?? 0 ) ),
			)
		);
	}

	/**
	 * Details that fill in the booking form for the signed-in visitor.
	 *
	 * The customer record saved with their bookings comes first (full name and phone with its
	 * country code, as "+1 5551234567"); without one, the account's first and last name, then its
	 * display name. Only the visitor's own data, in their own uncached REST response.
	 *
	 * @return array{name: string, phone: string} Name and phone.
	 */
	private static function accurateorbitab_signed_in_details(): array {
		global $wpdb;
		static $accurateorbitab_details = null;
		if ( null !== $accurateorbitab_details ) {
			return $accurateorbitab_details;
		}
		$accurateorbitab_user = wp_get_current_user();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom customer table; the visitor's latest details must not be served from a cache.
		$accurateorbitab_row     = $wpdb->get_row( $wpdb->prepare( 'SELECT accurateorbitab_name, accurateorbitab_phone FROM %i WHERE accurateorbitab_email = %s', accurateorbitab_Database::accurateorbitab_table( 'customers' ), $accurateorbitab_user->user_email ), ARRAY_A );
		$accurateorbitab_name    = trim( (string) ( $accurateorbitab_row['accurateorbitab_name'] ?? '' ) );
		$accurateorbitab_account = trim( $accurateorbitab_user->first_name . ' ' . $accurateorbitab_user->last_name );
		if ( '' === $accurateorbitab_name ) {
			$accurateorbitab_name = '' !== $accurateorbitab_account ? $accurateorbitab_account : (string) $accurateorbitab_user->display_name;
		}
		$accurateorbitab_details = array(
			'name'  => $accurateorbitab_name,
			'phone' => trim( (string) ( $accurateorbitab_row['accurateorbitab_phone'] ?? '' ) ),
		);
		return $accurateorbitab_details;
	}

	/**
	 * List the bookable days of a month for the booking calendar.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return array|WP_Error Days and free/offered counts, without personal data.
	 */
	public function accurateorbitab_days( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_month = DateTimeImmutable::createFromFormat( '!Y-m', $accurateorbitab_request['accurateorbitab_month'], wp_timezone() );
		$accurateorbitab_today = new DateTimeImmutable( 'today', wp_timezone() );
		$accurateorbitab_max   = new DateTimeImmutable( '+1 year', wp_timezone() );
		if ( ! $accurateorbitab_month || $accurateorbitab_month->format( 'Y-m' ) !== $accurateorbitab_request['accurateorbitab_month'] || $accurateorbitab_month->format( 'Y-m' ) < $accurateorbitab_today->format( 'Y-m' ) || $accurateorbitab_month->format( 'Y-m' ) > $accurateorbitab_max->format( 'Y-m' ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose a month within the next year.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_access = $this->accurateorbitab_slot_access( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_access ) ) {
			return $accurateorbitab_access;
		}
		$accurateorbitab_day_count = (int) $accurateorbitab_month->format( 't' );
		// Read the month's bookings and locked times once (a day either side covers overnight hours
		// and buffers); each day's free times are then worked out in PHP from these rows.
		$accurateorbitab_utc = new DateTimeZone( 'UTC' );
		accurateorbitab_Appointment_Repository::accurateorbitab_month_begin(
			$accurateorbitab_month->modify( '-1 day' )->setTimezone( $accurateorbitab_utc )->format( 'Y-m-d H:i:s' ),
			$accurateorbitab_month->modify( '+' . ( $accurateorbitab_day_count + 2 ) . ' days' )->setTimezone( $accurateorbitab_utc )->format( 'Y-m-d H:i:s' )
		);
		try {
			$accurateorbitab_listed = $this->accurateorbitab_month_days( $accurateorbitab_request, $accurateorbitab_month, $accurateorbitab_today, $accurateorbitab_max );
		} finally {
			accurateorbitab_Appointment_Repository::accurateorbitab_month_end();
		}
		return $accurateorbitab_listed;
	}

	/**
	 * List the bookable days of a month and their free and offered start times.
	 *
	 * @param WP_REST_Request   $accurateorbitab_request Request (service, staff, excluded booking).
	 * @param DateTimeImmutable $accurateorbitab_month   First day of the month, site time.
	 * @param DateTimeImmutable $accurateorbitab_today   Today, site time.
	 * @param DateTimeImmutable $accurateorbitab_max     Latest listed day.
	 * @return array|WP_Error Days, counts and the free times of each open day.
	 */
	private function accurateorbitab_month_days( WP_REST_Request $accurateorbitab_request, DateTimeImmutable $accurateorbitab_month, DateTimeImmutable $accurateorbitab_today, DateTimeImmutable $accurateorbitab_max ) {
		$accurateorbitab_days      = array();
		$accurateorbitab_counts    = array();
		$accurateorbitab_lists     = array();
		$accurateorbitab_day_count = (int) $accurateorbitab_month->format( 't' );
		for ( $accurateorbitab_offset = 0; $accurateorbitab_offset < $accurateorbitab_day_count; $accurateorbitab_offset++ ) {
			$accurateorbitab_day = $accurateorbitab_month->modify( '+' . $accurateorbitab_offset . ' days' );
			if ( $accurateorbitab_day < $accurateorbitab_today || $accurateorbitab_day > $accurateorbitab_max ) {
				continue;
			}
			$accurateorbitab_result = $this->accurateorbitab_free_slots( $accurateorbitab_request, $accurateorbitab_day->format( 'Y-m-d' ) );
			if ( is_wp_error( $accurateorbitab_result ) ) {
				return $accurateorbitab_result;
			}
			if ( ! empty( $accurateorbitab_result['accurateorbitab_slots'] ) ) {
				$accurateorbitab_days[] = $accurateorbitab_day->format( 'Y-m-d' );
				// The same list /public/slots returns for this day, so the form needs no second request.
				$accurateorbitab_lists[ $accurateorbitab_day->format( 'Y-m-d' ) ] = $accurateorbitab_result;
			}
			// Free and offered start times, for the calendar's "N available" tip and how full the day looks.
			$accurateorbitab_free = count( $accurateorbitab_result['accurateorbitab_slots'] ?? array() );
			$accurateorbitab_counts[ $accurateorbitab_day->format( 'Y-m-d' ) ] = array(
				'accurateorbitab_available' => $accurateorbitab_free,
				'accurateorbitab_total'     => max( $accurateorbitab_free, (int) ( $accurateorbitab_result['accurateorbitab_total'] ?? $accurateorbitab_free ) ),
			);
		}
		return array(
			'accurateorbitab_days'       => $accurateorbitab_days,
			'accurateorbitab_counts'     => (object) $accurateorbitab_counts,
			'accurateorbitab_slot_lists' => (object) $accurateorbitab_lists,
		);
	}

	/**
	 * Labels of the built-in customer fields, by field key.
	 *
	 * @return array Field ID and label for name, email, phone and note.
	 */
	private static function accurateorbitab_default_field_labels(): array {
		$accurateorbitab_labels = array();
		foreach ( accurateorbitab_Form_Repository::accurateorbitab_fields() as $accurateorbitab_field ) {
			if ( in_array( $accurateorbitab_field['accurateorbitab_key'], array( 'name', 'email', 'phone', 'note' ), true ) ) {
				$accurateorbitab_labels[ $accurateorbitab_field['accurateorbitab_key'] ] = array(
					'accurateorbitab_id'    => (int) $accurateorbitab_field['accurateorbitab_id'],
					'accurateorbitab_label' => (string) $accurateorbitab_field['accurateorbitab_label'],
				);
			}
		}
		return $accurateorbitab_labels;
	}

	/**
	 * Return slots without personal data.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return array|WP_Error Slots for the day.
	 */
	public function accurateorbitab_slots( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_access = $this->accurateorbitab_slot_access( $accurateorbitab_request );
		if ( is_wp_error( $accurateorbitab_access ) ) {
			return $accurateorbitab_access;
		}
		return $this->accurateorbitab_free_slots( $accurateorbitab_request, (string) $accurateorbitab_request['accurateorbitab_date'] );
	}

	/**
	 * Check the excluded booking and the staff member of a slot or day request.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return true|WP_Error True when the request may list times.
	 */
	private function accurateorbitab_slot_access( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_exclude = (int) $accurateorbitab_request['accurateorbitab_exclude_id'];
		if ( $accurateorbitab_exclude && is_wp_error( $this->accurateorbitab_owned( $accurateorbitab_exclude ) ) ) {
			return new WP_Error( 'accurateorbitab_owner', __( 'Appointment not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) ); }
		// Staff 0 means "Any available"; a named member must be active and assigned. Without the Staff addon the staff is ignored.
		if ( accurateorbitab_Addons::accurateorbitab_staff_enabled() && (int) $accurateorbitab_request['accurateorbitab_staff_id'] > 0 && ! accurateorbitab_Staff_Repository::accurateorbitab_eligible( (int) $accurateorbitab_request['accurateorbitab_staff_id'], (int) $accurateorbitab_request['accurateorbitab_service_id'] ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose a staff member assigned to this service.', 'accurateorbit-appointment-booking' ) ); }
		return true;
	}

	/**
	 * Free start times of one date that are still in the future, without personal data.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request (service, staff, excluded booking).
	 * @param string          $accurateorbitab_date    Site-local date, Y-m-d.
	 * @return array|WP_Error Slots for the day.
	 */
	private function accurateorbitab_free_slots( WP_REST_Request $accurateorbitab_request, string $accurateorbitab_date ) {
		$accurateorbitab_exclude = (int) $accurateorbitab_request['accurateorbitab_exclude_id'];
		$accurateorbitab_day     = DateTimeImmutable::createFromFormat( '!Y-m-d', $accurateorbitab_date, wp_timezone() );
		if ( ! $accurateorbitab_day || $accurateorbitab_day->format( 'Y-m-d' ) !== $accurateorbitab_date || $accurateorbitab_day < new DateTimeImmutable( 'today', wp_timezone() ) || $accurateorbitab_day > new DateTimeImmutable( '+1 year', wp_timezone() ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose a date within the next year.', 'accurateorbit-appointment-booking' ) ); }
		$accurateorbitab_result = accurateorbitab_Appointment_Repository::accurateorbitab_slots( (int) $accurateorbitab_request['accurateorbitab_service_id'], $accurateorbitab_date, (int) $accurateorbitab_request['accurateorbitab_staff_id'], $accurateorbitab_exclude );
		if ( is_wp_error( $accurateorbitab_result ) ) {
			return $accurateorbitab_result; }
		$accurateorbitab_result['accurateorbitab_slots'] = array_values(
			array_filter(
				$accurateorbitab_result['accurateorbitab_slots'],
				static function ( $accurateorbitab_slot ) {
					return ( new DateTimeImmutable( $accurateorbitab_slot['accurateorbitab_start'], wp_timezone() ) )->getTimestamp() > time();
				}
			)
		);
		return $accurateorbitab_result;
	}

	/**
	 * Process a customer-scoped booking request.
	 *
	 * @param int $accurateorbitab_id Appointment.
	 * @return array|WP_Error Owned record.
	 */
	private function accurateorbitab_owned( int $accurateorbitab_id ) {
		global $wpdb;
		if ( ! get_current_user_id() || ! $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_id = %d AND accurateorbitab_user_id = %d AND accurateorbitab_status <> %s', accurateorbitab_Database::accurateorbitab_table( 'appointments' ), $accurateorbitab_id, get_current_user_id(), 'draft' ) ) ) {
			return new WP_Error( 'accurateorbitab_owner', __( 'Appointment not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) ); }
		return accurateorbitab_Appointment_Repository::accurateorbitab_get( $accurateorbitab_id );
	}

	/**
	 * The booking a customer comes back to after paying on another page, as its confirmation shows it.
	 *
	 * @return array|null Customer-safe booking, or null.
	 */
	private function accurateorbitab_returned_booking(): ?array {
		$accurateorbitab_id = self::accurateorbitab_returned_id();
		if ( $accurateorbitab_id < 1 ) {
			return null;
		}
		$accurateorbitab_row = accurateorbitab_Appointment_Repository::accurateorbitab_get( $accurateorbitab_id );
		return is_array( $accurateorbitab_row ) ? $this->accurateorbitab_present( $accurateorbitab_row ) : null;
	}

	/**
	 * The appointment a customer comes back to after paying on another page, 0 for none.
	 *
	 * @return int Appointment ID.
	 */
	public static function accurateorbitab_returned_id(): int {
		static $accurateorbitab_id = null;
		if ( null === $accurateorbitab_id ) {
			/**
			 * Filters the appointment a customer comes back to after paying on another page. The
			 * booking form then opens on its confirmation step for it.
			 *
			 * Return an ID only after checking that this visitor may see the booking (for example
			 * with an order key in the address).
			 *
			 * @param int $accurateorbitab_id Appointment ID, 0 for none.
			 */
			$accurateorbitab_id = max( 0, (int) apply_filters( 'accurateorbitab_returned_appointment', 0 ) );
		}
		return $accurateorbitab_id;
	}

	/**
	 * Process a customer-scoped booking request.
	 *
	 * @param array $accurateorbitab_row Internal record.
	 * @return array Customer-safe record with policy flags.
	 */
	private function accurateorbitab_present( array $accurateorbitab_row ): array {
		$accurateorbitab_settings = array_merge( accurateorbitab_Validation::accurateorbitab_general_defaults(), get_option( 'ACCURATEORBITAB_settings', array() ) );
		$accurateorbitab_open     = in_array( $accurateorbitab_row['accurateorbitab_status'], array( 'pending', 'confirmed' ), true ) && strtotime( $accurateorbitab_row['accurateorbitab_start_utc'] . ' UTC' ) > time();
		$accurateorbitab_safe     = array_intersect_key( $accurateorbitab_row, array_flip( array( 'accurateorbitab_id', 'accurateorbitab_order_id', 'accurateorbitab_service_id', 'accurateorbitab_staff_id', 'accurateorbitab_service_name', 'accurateorbitab_start_local', 'accurateorbitab_end_local', 'accurateorbitab_all_day', 'accurateorbitab_last_date', 'accurateorbitab_status', 'accurateorbitab_price', 'accurateorbitab_payment_status', 'accurateorbitab_payment_gateway', 'accurateorbitab_duration_minutes' ) ) );
		// The order the appointment belongs to: the booking confirmation shows its number.
		if ( empty( $accurateorbitab_safe['accurateorbitab_order_id'] ) ) {
			global $wpdb;
			$accurateorbitab_safe['accurateorbitab_order_id'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_order_id FROM %i WHERE accurateorbitab_appointment_id = %d', accurateorbitab_Database::accurateorbitab_table( 'order_items' ), (int) $accurateorbitab_row['accurateorbitab_id'] ) );
		}
		$accurateorbitab_safe['accurateorbitab_can_cancel']     = self::accurateorbitab_cancellable( $accurateorbitab_row, $accurateorbitab_settings );
		$accurateorbitab_safe['accurateorbitab_can_reschedule'] = $accurateorbitab_open && ! empty( $accurateorbitab_settings['accurateorbitab_allow_reschedule'] ) && strtotime( $accurateorbitab_row['accurateorbitab_start_utc'] . ' UTC' ) > time() + accurateorbitab_Shifts::accurateorbitab_policy_cutoff( $accurateorbitab_settings, 'reschedule' );
		$accurateorbitab_safe                                   = array_merge( $accurateorbitab_safe, $this->accurateorbitab_order_money( $accurateorbitab_row, (int) $accurateorbitab_safe['accurateorbitab_order_id'], $accurateorbitab_settings ) );
		/**
		 * Filters an appointment as the customer sees it (booking confirmation and customer panel).
		 * Add only data the customer may see.
		 *
		 * @param array $accurateorbitab_safe Customer-safe appointment fields.
		 * @param array $accurateorbitab_row  Full appointment.
		 */
		$accurateorbitab_shown = apply_filters( 'accurateorbitab_public_appointment', $accurateorbitab_safe, $accurateorbitab_row );
		return is_array( $accurateorbitab_shown ) ? $accurateorbitab_shown : $accurateorbitab_safe;
	}

	/**
	 * Whether the customer may still cancel an appointment online (Booking Form settings).
	 *
	 * @param array $accurateorbitab_row      Appointment.
	 * @param array $accurateorbitab_settings General settings.
	 * @return bool
	 */
	private static function accurateorbitab_cancellable( array $accurateorbitab_row, array $accurateorbitab_settings ): bool {
		$accurateorbitab_start = strtotime( $accurateorbitab_row['accurateorbitab_start_utc'] . ' UTC' );
		return in_array( $accurateorbitab_row['accurateorbitab_status'], array( 'pending', 'confirmed' ), true )
			&& $accurateorbitab_start > time()
			&& ! empty( $accurateorbitab_settings['accurateorbitab_allow_cancel'] )
			&& $accurateorbitab_start > time() + accurateorbitab_Shifts::accurateorbitab_policy_cutoff( $accurateorbitab_settings, 'cancel' );
	}

	/**
	 * The order's money for My Bookings, and the customer's other appointments in the same order.
	 *
	 * Signed-in customers only: a guest confirmation shows none of it.
	 *
	 * @param array $accurateorbitab_row      Appointment.
	 * @param int   $accurateorbitab_order_id Order ID.
	 * @param array $accurateorbitab_settings General settings.
	 * @return array
	 */
	private function accurateorbitab_order_money( array $accurateorbitab_row, int $accurateorbitab_order_id, array $accurateorbitab_settings ): array {
		global $wpdb;
		$accurateorbitab_user = get_current_user_id();
		if ( ! $accurateorbitab_order_id || ! $accurateorbitab_user ) {
			return array();
		}
		$accurateorbitab_owner = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_user_id FROM %i WHERE accurateorbitab_id = %d', accurateorbitab_Database::accurateorbitab_table( 'appointments' ), (int) $accurateorbitab_row['accurateorbitab_id'] ) );
		if ( $accurateorbitab_owner !== $accurateorbitab_user ) {
			return array();
		}
		$accurateorbitab_summary = accurateorbitab_Order_Payments::accurateorbitab_customer_summary( $accurateorbitab_order_id );
		if ( ! $accurateorbitab_summary ) {
			return array();
		}
		$accurateorbitab_ids   = $wpdb->get_col( $wpdb->prepare( 'SELECT i.accurateorbitab_appointment_id FROM %i i INNER JOIN %i a ON a.accurateorbitab_id = i.accurateorbitab_appointment_id WHERE i.accurateorbitab_order_id = %d AND a.accurateorbitab_user_id = %d ORDER BY a.accurateorbitab_start_utc, a.accurateorbitab_id LIMIT 50', accurateorbitab_Database::accurateorbitab_table( 'order_items' ), accurateorbitab_Database::accurateorbitab_table( 'appointments' ), $accurateorbitab_order_id, $accurateorbitab_user ) );
		$accurateorbitab_items = array();
		foreach ( array_map( 'intval', (array) $accurateorbitab_ids ) as $accurateorbitab_id ) {
			$accurateorbitab_item = (int) $accurateorbitab_row['accurateorbitab_id'] === $accurateorbitab_id ? $accurateorbitab_row : accurateorbitab_Appointment_Repository::accurateorbitab_get( $accurateorbitab_id );
			if ( ! is_array( $accurateorbitab_item ) ) {
				continue;
			}
			$accurateorbitab_items[] = array(
				'accurateorbitab_id'           => $accurateorbitab_id,
				'accurateorbitab_service_name' => (string) $accurateorbitab_item['accurateorbitab_service_name'],
				'accurateorbitab_start_local'  => (string) $accurateorbitab_item['accurateorbitab_start_local'],
				'accurateorbitab_all_day'      => ! empty( $accurateorbitab_item['accurateorbitab_all_day'] ),
				'accurateorbitab_last_date'    => (string) ( $accurateorbitab_item['accurateorbitab_last_date'] ?? '' ),
				'accurateorbitab_status'       => (string) $accurateorbitab_item['accurateorbitab_status'],
				'accurateorbitab_can_cancel'   => self::accurateorbitab_cancellable( $accurateorbitab_item, $accurateorbitab_settings ),
				'accurateorbitab_share'        => (string) ( $accurateorbitab_summary['accurateorbitab_shares'][ $accurateorbitab_id ] ?? '0.00' ),
			);
		}
		$accurateorbitab_balance = (float) $accurateorbitab_summary['accurateorbitab_balance'];
		return array(
			'accurateorbitab_order_total'   => $accurateorbitab_summary['accurateorbitab_owed'],
			'accurateorbitab_amount_paid'   => $accurateorbitab_summary['accurateorbitab_paid'],
			'accurateorbitab_balance_due'   => $accurateorbitab_summary['accurateorbitab_balance'],
			'accurateorbitab_refundable'    => $accurateorbitab_summary['accurateorbitab_refundable'],
			'accurateorbitab_order_items'   => $accurateorbitab_items,
			// Pay now: an open appointment with a balance, while Stripe takes card payments.
			'accurateorbitab_can_pay'       => $accurateorbitab_balance > 0
				&& accurateorbitab_Stripe::accurateorbitab_ready()
				&& in_array( $accurateorbitab_row['accurateorbitab_status'], array( 'pending', 'confirmed' ), true )
				&& strtotime( $accurateorbitab_row['accurateorbitab_start_utc'] . ' UTC' ) > time(),
			'accurateorbitab_refund_cancel' => accurateorbitab_Order_Payments::accurateorbitab_customer_refund_on(),
		);
	}

	/**
	 * Process a customer-scoped booking request.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return WP_REST_Response|WP_Error Customer's own page of appointments.
	 */
	public function accurateorbitab_mine( WP_REST_Request $accurateorbitab_request ) {
		global $wpdb;
		$accurateorbitab_page = max( 1, min( 10000, (int) $accurateorbitab_request['accurateorbitab_page'] ) );
		$accurateorbitab_from = sanitize_text_field( (string) $accurateorbitab_request->get_param( 'accurateorbitab_from' ) );
		$accurateorbitab_to   = sanitize_text_field( (string) $accurateorbitab_request->get_param( 'accurateorbitab_to' ) );
		foreach ( array( $accurateorbitab_from, $accurateorbitab_to ) as $accurateorbitab_date ) {
			if ( '' !== $accurateorbitab_date && ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $accurateorbitab_date, $accurateorbitab_parts ) || ! checkdate( (int) $accurateorbitab_parts[2], (int) $accurateorbitab_parts[3], (int) $accurateorbitab_parts[1] ) ) ) {
				return new WP_Error( 'accurateorbitab_date', __( 'Select a valid date range.', 'accurateorbit-appointment-booking' ), array( 'status' => 400 ) );
			}
		}
		if ( $accurateorbitab_from && $accurateorbitab_to && $accurateorbitab_from > $accurateorbitab_to ) {
			return new WP_Error( 'accurateorbitab_date', __( 'The end date must follow the start date.', 'accurateorbit-appointment-booking' ), array( 'status' => 400 ) ); }
		$accurateorbitab_from_utc = $accurateorbitab_from ? ( new DateTimeImmutable( $accurateorbitab_from, wp_timezone() ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) : '';
		$accurateorbitab_to_utc   = $accurateorbitab_to ? ( new DateTimeImmutable( $accurateorbitab_to, wp_timezone() ) )->modify( '+1 day' )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) : '';
		$accurateorbitab_search   = substr( sanitize_text_field( (string) $accurateorbitab_request->get_param( 'accurateorbitab_search' ) ), 0, 160 );
		$accurateorbitab_like     = '%' . $wpdb->esc_like( $accurateorbitab_search ) . '%';
		$accurateorbitab_now      = gmdate( 'Y-m-d H:i:s' );
		// Without dates or a search every appointment of the customer is listed: each 0/1 flag below
		// switches its date or search condition off when that filter is empty, so filters only narrow the list.
		$accurateorbitab_args = array(
			accurateorbitab_Database::accurateorbitab_table( 'appointments' ),
			accurateorbitab_Database::accurateorbitab_table( 'services' ),
			get_current_user_id(),
			( '' === $accurateorbitab_from ) ? 0 : 1,
			$accurateorbitab_from_utc,
			( '' === $accurateorbitab_to ) ? 0 : 1,
			$accurateorbitab_to_utc,
			( '' === $accurateorbitab_search ) ? 0 : 1,
			$accurateorbitab_like,
			$accurateorbitab_like,
		);
		// Upcoming appointments first, soonest first; then past ones, newest first.
		// The file-level phpcs:disable already covers the direct query: the customer's own live list must not be cached.
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Replacements come as one array that matches the placeholders.
		$accurateorbitab_ids   = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT a.accurateorbitab_id FROM %i a
				INNER JOIN %i s ON s.accurateorbitab_id = a.accurateorbitab_service_id
				WHERE a.accurateorbitab_user_id = %d AND a.accurateorbitab_status <> \'draft\'
				AND (%d = 0 OR a.accurateorbitab_start_utc >= %s)
				AND (%d = 0 OR a.accurateorbitab_start_utc < %s)
				AND (%d = 0 OR s.accurateorbitab_name LIKE %s OR CAST(a.accurateorbitab_id AS CHAR) LIKE %s)
				ORDER BY CASE WHEN a.accurateorbitab_start_utc >= %s THEN 0 ELSE 1 END,
				CASE WHEN a.accurateorbitab_start_utc >= %s THEN a.accurateorbitab_start_utc END ASC,
				a.accurateorbitab_start_utc DESC, a.accurateorbitab_id DESC
				LIMIT 10 OFFSET %d',
				array_merge( $accurateorbitab_args, array( $accurateorbitab_now, $accurateorbitab_now, ( $accurateorbitab_page - 1 ) * 10 ) )
			)
		);
		$accurateorbitab_total = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i a
				INNER JOIN %i s ON s.accurateorbitab_id = a.accurateorbitab_service_id
				WHERE a.accurateorbitab_user_id = %d AND a.accurateorbitab_status <> \'draft\'
				AND (%d = 0 OR a.accurateorbitab_start_utc >= %s)
				AND (%d = 0 OR a.accurateorbitab_start_utc < %s)
				AND (%d = 0 OR s.accurateorbitab_name LIKE %s OR CAST(a.accurateorbitab_id AS CHAR) LIKE %s)',
				$accurateorbitab_args
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$accurateorbitab_rows = array();
		foreach ( $accurateorbitab_ids as $accurateorbitab_id ) {
			$accurateorbitab_row = $this->accurateorbitab_owned( (int) $accurateorbitab_id );
			if ( ! is_wp_error( $accurateorbitab_row ) ) {
				$accurateorbitab_rows[] = $this->accurateorbitab_present( $accurateorbitab_row ); }
		}
		$accurateorbitab_response = rest_ensure_response(
			array(
				'accurateorbitab_items' => $accurateorbitab_rows,
				'accurateorbitab_total' => $accurateorbitab_total,
			)
		);
		// A private, changing list: browsers, proxies and page caches must never reuse it, or a
		// customer could see an old (empty) list until a filter changes the address.
		$accurateorbitab_response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
		$accurateorbitab_response->header( 'Expires', 'Wed, 11 Jan 1984 05:00:00 GMT' );
		return $accurateorbitab_response;
	}

	/**
	 * Process a customer-scoped booking request.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return array|WP_Error Booking confirmation; price/status/identity are server-owned.
	 */
	public function accurateorbitab_create( WP_REST_Request $accurateorbitab_request ) {
		global $wpdb;
		$accurateorbitab_key      = accurateorbitab_Payment_REST::accurateorbitab_request_hash( (string) $accurateorbitab_request['accurateorbitab_customer_email'], (string) $accurateorbitab_request['accurateorbitab_request_key'] );
		$accurateorbitab_existing = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_request_key = %s', accurateorbitab_Database::accurateorbitab_table( 'appointments' ), $accurateorbitab_key ) );
		if ( $accurateorbitab_existing ) {
			$accurateorbitab_row = accurateorbitab_Appointment_Repository::accurateorbitab_get( $accurateorbitab_existing );
			return self::accurateorbitab_booking_response( $this->accurateorbitab_present( $accurateorbitab_row ), $accurateorbitab_existing, (string) ( $accurateorbitab_row['accurateorbitab_payment_gateway'] ?? '' ) );
		}
		$accurateorbitab_note = sanitize_textarea_field( (string) $accurateorbitab_request['accurateorbitab_note'] );
		foreach ( accurateorbitab_Form_Repository::accurateorbitab_fields() as $accurateorbitab_field ) {
			if ( 'note' === $accurateorbitab_field['accurateorbitab_key'] && ! $accurateorbitab_request->has_param( 'accurateorbitab_note' ) ) {
				foreach ( $accurateorbitab_request['accurateorbitab_fields'] as $accurateorbitab_answer ) {
					if ( (int) $accurateorbitab_answer['accurateorbitab_field_id'] === (int) $accurateorbitab_field['accurateorbitab_id'] ) {
						$accurateorbitab_note = sanitize_textarea_field( $accurateorbitab_answer['accurateorbitab_value'] ); }
				}
			}
		}
		$accurateorbitab_name  = sanitize_text_field( (string) $accurateorbitab_request['accurateorbitab_customer_name'] );
		$accurateorbitab_email = sanitize_email( (string) $accurateorbitab_request['accurateorbitab_customer_email'] );
		if ( is_user_logged_in() ) {
			// Signed-in identity is server-owned: book under the account email, defaulting to the account name.
			$accurateorbitab_user  = wp_get_current_user();
			$accurateorbitab_email = $accurateorbitab_user->user_email;
			if ( '' === $accurateorbitab_name ) {
				$accurateorbitab_name = $accurateorbitab_user->display_name;
			}
		}
		// A card payment is read back from Stripe before the booking is saved; the browser's word is not enough.
		$accurateorbitab_intent = (string) $accurateorbitab_request->get_param( 'accurateorbitab_stripe_payment_intent' );
		$accurateorbitab_paid   = array();
		if ( '' !== $accurateorbitab_intent ) {
			$accurateorbitab_paid = accurateorbitab_Stripe::accurateorbitab_verify( $accurateorbitab_intent, $accurateorbitab_key, (int) $accurateorbitab_request['accurateorbitab_service_id'], (string) $accurateorbitab_request['accurateorbitab_start'] );
			if ( is_wp_error( $accurateorbitab_paid ) ) {
				return $accurateorbitab_paid;
			}
		}
		// A payment method added by an extension: the booking holds its time until that payment is taken.
		$accurateorbitab_gateway = 'on_arrival';
		$accurateorbitab_method  = sanitize_key( (string) $accurateorbitab_request->get_param( 'accurateorbitab_payment_method' ) );
		if ( ! $accurateorbitab_paid && '' !== $accurateorbitab_method && in_array( $accurateorbitab_method, array_keys( accurateorbitab_Stripe::accurateorbitab_extra_methods() ), true ) ) {
			$accurateorbitab_gateway = $accurateorbitab_method;
		}
		$accurateorbitab_input = array(
			'accurateorbitab_service_id'      => (int) $accurateorbitab_request['accurateorbitab_service_id'],
			'accurateorbitab_staff_id'        => (int) $accurateorbitab_request['accurateorbitab_staff_id'],
			'accurateorbitab_start'           => $accurateorbitab_request['accurateorbitab_start'],
			'accurateorbitab_note'            => $accurateorbitab_note,
			'accurateorbitab_customer_name'   => $accurateorbitab_name,
			'accurateorbitab_customer_email'  => $accurateorbitab_email,
			'accurateorbitab_customer_phone'  => $accurateorbitab_request['accurateorbitab_phone'],
			'accurateorbitab_fields'          => $accurateorbitab_request['accurateorbitab_fields'],
			'accurateorbitab_payment_status'  => 'pending',
			'accurateorbitab_payment_gateway' => $accurateorbitab_gateway,
			'accurateorbitab_request_key'     => $accurateorbitab_key,
			// Extension data (for example a coupon code); each extension validates its own keys.
			'accurateorbitab_extensions'      => is_array( $accurateorbitab_request->get_param( 'accurateorbitab_extensions' ) ) ? $accurateorbitab_request->get_param( 'accurateorbitab_extensions' ) : array(),
		);
		/**
		 * Filters whether a customer booking is saved as a draft: it holds its time but stays hidden
		 * (no lists, calendar or emails) until accurateorbitab_Appointment_Repository::accurateorbitab_publish_draft()
		 * publishes it, for example once the customer placed the order at another checkout.
		 *
		 * @param bool   $accurateorbitab_draft   Whether to save a draft.
		 * @param string $accurateorbitab_gateway Payment method of the booking.
		 */
		if ( apply_filters( 'accurateorbitab_public_booking_draft', false, $accurateorbitab_gateway ) ) {
			$accurateorbitab_input['accurateorbitab_status'] = 'draft';
		}
		/**
		 * Filters a customer booking before it is saved: return a saved appointment (or a WP_Error)
		 * to save it another way, for example together with other appointments of the same checkout.
		 *
		 * A card payment is already verified for this request; when the result is an error the
		 * payment is refunded as usual.
		 *
		 * @param array|WP_Error|null $accurateorbitab_result  Null to save the booking as usual.
		 * @param array               $accurateorbitab_input   Booking input.
		 * @param WP_REST_Request     $accurateorbitab_request The booking request.
		 * @param array               $accurateorbitab_paid    Verified card payment, or empty.
		 */
		$accurateorbitab_result = apply_filters( 'accurateorbitab_pre_public_booking', null, $accurateorbitab_input, $accurateorbitab_request, $accurateorbitab_paid );
		if ( null === $accurateorbitab_result ) {
			$accurateorbitab_result = accurateorbitab_Appointment_Repository::accurateorbitab_save( $accurateorbitab_input, 0, true, $accurateorbitab_paid );
		}
		if ( is_wp_error( $accurateorbitab_result ) && $accurateorbitab_paid ) {
			return self::accurateorbitab_refund_failed( $accurateorbitab_result, $accurateorbitab_paid['accurateorbitab_intent'] );
		}
		if ( is_array( $accurateorbitab_result ) && ! $accurateorbitab_paid ) {
			// Pay Later: email a link to pay by card before the appointment, when the site owner turned it on.
			accurateorbitab_Order_Payments::accurateorbitab_pay_later_link( accurateorbitab_Order_Repository::accurateorbitab_for_appointment( (int) $accurateorbitab_result['accurateorbitab_id'] ) );
		}
		if ( is_wp_error( $accurateorbitab_result ) ) {
			return $accurateorbitab_result;
		}
		return self::accurateorbitab_booking_response( $this->accurateorbitab_present( $accurateorbitab_result ), (int) $accurateorbitab_result['accurateorbitab_id'], $accurateorbitab_gateway );
	}

	/**
	 * Run a saved customer booking's response through its filter and keep only a checkout page of this site.
	 *
	 * @param array  $accurateorbitab_response       Booking response.
	 * @param int    $accurateorbitab_appointment_id Appointment ID.
	 * @param string $accurateorbitab_gateway        Payment method the booking was saved with.
	 * @return mixed Booking response.
	 */
	private static function accurateorbitab_booking_response( $accurateorbitab_response, int $accurateorbitab_appointment_id, string $accurateorbitab_gateway ) {
		/**
		 * Filters the response of a saved customer booking.
		 *
		 * An extension that takes the payment on another page adds that page as
		 * "accurateorbitab_checkout_url" (a URL of this site); the booking form then opens it.
		 *
		 * @param mixed  $accurateorbitab_response       Booking response.
		 * @param int    $accurateorbitab_appointment_id Appointment ID.
		 * @param string $accurateorbitab_gateway        Payment method the booking was saved with.
		 */
		$accurateorbitab_response = apply_filters( 'accurateorbitab_public_booking_response', $accurateorbitab_response, $accurateorbitab_appointment_id, $accurateorbitab_gateway );
		if ( is_array( $accurateorbitab_response ) && isset( $accurateorbitab_response['accurateorbitab_checkout_url'] ) ) {
			$accurateorbitab_response['accurateorbitab_checkout_url'] = wp_validate_redirect( esc_url_raw( (string) $accurateorbitab_response['accurateorbitab_checkout_url'] ), '' );
			if ( '' === $accurateorbitab_response['accurateorbitab_checkout_url'] ) {
				unset( $accurateorbitab_response['accurateorbitab_checkout_url'] );
			}
		}
		return $accurateorbitab_response;
	}

	/**
	 * Give the money back when a paid booking could not be saved, and say so in the error.
	 *
	 * A payment that already belongs to a saved booking is never refunded here.
	 *
	 * @param WP_Error $accurateorbitab_error  Why the booking was not saved.
	 * @param string   $accurateorbitab_intent PaymentIntent ID.
	 * @return WP_Error The same error with the refund result added to its message.
	 */
	private static function accurateorbitab_refund_failed( WP_Error $accurateorbitab_error, string $accurateorbitab_intent ): WP_Error {
		if ( accurateorbitab_Stripe::accurateorbitab_used( $accurateorbitab_intent ) ) {
			return $accurateorbitab_error;
		}
		$accurateorbitab_refund                           = accurateorbitab_Stripe::accurateorbitab_refund( $accurateorbitab_intent );
		$accurateorbitab_data                             = (array) $accurateorbitab_error->get_error_data();
		$accurateorbitab_text                             = true === $accurateorbitab_refund
			? __( 'Your card payment has been refunded.', 'accurateorbit-appointment-booking' )
			: __( 'Your card was charged but the booking was not saved. Please contact us for a refund.', 'accurateorbit-appointment-booking' );
		$accurateorbitab_data['accurateorbitab_refunded'] = true === $accurateorbitab_refund;
		return new WP_Error( $accurateorbitab_error->get_error_code(), $accurateorbitab_error->get_error_message() . ' ' . $accurateorbitab_text, $accurateorbitab_data );
	}

	/**
	 * Process a customer-scoped booking request.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return array|WP_Error Updated owned booking.
	 */
	public function accurateorbitab_change( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_row = $this->accurateorbitab_owned( (int) $accurateorbitab_request['accurateorbitab_id'] );
		if ( is_wp_error( $accurateorbitab_row ) ) {
			return $accurateorbitab_row; }
		if ( 'cancel' === $accurateorbitab_request['accurateorbitab_action'] ) {
			return $this->accurateorbitab_cancel_order( $accurateorbitab_row, array_map( 'absint', (array) $accurateorbitab_request['accurateorbitab_cancel_ids'] ) );
		}
		$accurateorbitab_row['accurateorbitab_customer_email'] = $accurateorbitab_row['accurateorbitab_email'];
		$accurateorbitab_row['accurateorbitab_customer_phone'] = $accurateorbitab_row['accurateorbitab_phone'];
		$accurateorbitab_row['accurateorbitab_start']          = (string) $accurateorbitab_request['accurateorbitab_start'];
		$accurateorbitab_result                                = accurateorbitab_Appointment_Repository::accurateorbitab_save( $accurateorbitab_row, (int) $accurateorbitab_row['accurateorbitab_id'], true );
		return is_wp_error( $accurateorbitab_result ) ? $accurateorbitab_result : $this->accurateorbitab_present( $accurateorbitab_result );
	}

	/**
	 * Cancel one appointment, or several of the same order, and give back the card money paid for them.
	 *
	 * Every appointment must belong to the signed-in customer and the same order, and still be open
	 * to cancelling under the Booking Form rules; nothing is cancelled when one of them is not.
	 *
	 * @param array $accurateorbitab_row Appointment the customer opened.
	 * @param int[] $accurateorbitab_ids Other appointments of its order to cancel too.
	 * @return array|WP_Error The opened appointment as it is now, the cancelled IDs and the refund.
	 */
	private function accurateorbitab_cancel_order( array $accurateorbitab_row, array $accurateorbitab_ids ) {
		$accurateorbitab_settings = array_merge( accurateorbitab_Validation::accurateorbitab_general_defaults(), get_option( 'ACCURATEORBITAB_settings', array() ) );
		$accurateorbitab_order_id = accurateorbitab_Order_Repository::accurateorbitab_for_appointment( (int) $accurateorbitab_row['accurateorbitab_id'] );
		$accurateorbitab_ids      = array_values( array_unique( array_filter( array_merge( array( (int) $accurateorbitab_row['accurateorbitab_id'] ), $accurateorbitab_ids ) ) ) );
		$accurateorbitab_rows     = array();
		foreach ( $accurateorbitab_ids as $accurateorbitab_id ) {
			$accurateorbitab_item = (int) $accurateorbitab_row['accurateorbitab_id'] === $accurateorbitab_id ? $accurateorbitab_row : $this->accurateorbitab_owned( $accurateorbitab_id );
			if ( is_wp_error( $accurateorbitab_item ) || ! is_array( $accurateorbitab_item ) || accurateorbitab_Order_Repository::accurateorbitab_for_appointment( $accurateorbitab_id ) !== $accurateorbitab_order_id ) {
				return new WP_Error( 'accurateorbitab_owner', __( 'Appointment not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
			}
			if ( ! self::accurateorbitab_cancellable( $accurateorbitab_item, $accurateorbitab_settings ) ) {
				return new WP_Error(
					'accurateorbitab_cancel_closed',
					sprintf(
						/* translators: %d: appointment ID. */
						__( 'Appointment #%d can no longer be cancelled online.', 'accurateorbit-appointment-booking' ),
						$accurateorbitab_id
					),
					array( 'status' => 400 )
				);
			}
			$accurateorbitab_rows[] = $accurateorbitab_item;
		}
		$accurateorbitab_summary   = $accurateorbitab_order_id ? accurateorbitab_Order_Payments::accurateorbitab_customer_summary( $accurateorbitab_order_id ) : null;
		$accurateorbitab_cancelled = array();
		$accurateorbitab_share     = 0.0;
		$accurateorbitab_problem   = null;
		foreach ( $accurateorbitab_rows as $accurateorbitab_item ) {
			$accurateorbitab_item['accurateorbitab_customer_email'] = $accurateorbitab_item['accurateorbitab_email'];
			$accurateorbitab_item['accurateorbitab_customer_phone'] = $accurateorbitab_item['accurateorbitab_phone'];
			$accurateorbitab_item['accurateorbitab_start']          = $accurateorbitab_item['accurateorbitab_start_local'];
			$accurateorbitab_item['accurateorbitab_status']         = 'cancelled';
			// Saved as the customer, so the Booking Form cancel rules and the cancellation emails apply.
			$accurateorbitab_saved = accurateorbitab_Appointment_Repository::accurateorbitab_save( $accurateorbitab_item, (int) $accurateorbitab_item['accurateorbitab_id'], true );
			if ( is_wp_error( $accurateorbitab_saved ) ) {
				$accurateorbitab_problem = $accurateorbitab_saved;
				break;
			}
			$accurateorbitab_cancelled[] = (int) $accurateorbitab_item['accurateorbitab_id'];
			$accurateorbitab_share      += (float) ( $accurateorbitab_summary['accurateorbitab_shares'][ (int) $accurateorbitab_item['accurateorbitab_id'] ] ?? 0 );
		}
		if ( ! $accurateorbitab_cancelled ) {
			return $accurateorbitab_problem instanceof WP_Error ? $accurateorbitab_problem : new WP_Error( 'accurateorbitab_cancel', __( 'The appointment could not be cancelled. Please try again.', 'accurateorbit-appointment-booking' ), array( 'status' => 500 ) );
		}
		$accurateorbitab_refund = $accurateorbitab_order_id
			? accurateorbitab_Order_Payments::accurateorbitab_customer_refund( $accurateorbitab_order_id, round( $accurateorbitab_share, 2 ) )
			: array(
				'accurateorbitab_refunded' => '0.00',
				'accurateorbitab_pending'  => false,
				'accurateorbitab_error'    => '',
			);
		if ( '' !== $accurateorbitab_refund['accurateorbitab_error'] ) {
			// The customer sees a plain message; the reason from Stripe stays with the site owner.
			$accurateorbitab_refund['accurateorbitab_error'] = __( 'Your booking was cancelled, but the refund could not be sent automatically. We will refund you as soon as possible.', 'accurateorbit-appointment-booking' );
		}
		$accurateorbitab_now                                  = accurateorbitab_Appointment_Repository::accurateorbitab_get( (int) $accurateorbitab_row['accurateorbitab_id'] );
		$accurateorbitab_out                                  = $this->accurateorbitab_present( is_array( $accurateorbitab_now ) ? $accurateorbitab_now : $accurateorbitab_row );
		$accurateorbitab_out['accurateorbitab_cancelled_ids'] = $accurateorbitab_cancelled;
		$accurateorbitab_out['accurateorbitab_refund']        = $accurateorbitab_refund;
		if ( $accurateorbitab_problem instanceof WP_Error ) {
			$accurateorbitab_out['accurateorbitab_cancel_error'] = $accurateorbitab_problem->get_error_message();
		}
		return $accurateorbitab_out;
	}

	/**
	 * Pay now: a secure payment link for the balance of the customer's order.
	 *
	 * @param WP_REST_Request $accurateorbitab_request Request.
	 * @return array|WP_Error The link to open.
	 */
	public function accurateorbitab_pay( WP_REST_Request $accurateorbitab_request ) {
		$accurateorbitab_row = $this->accurateorbitab_owned( (int) $accurateorbitab_request['accurateorbitab_id'] );
		if ( is_wp_error( $accurateorbitab_row ) ) {
			return $accurateorbitab_row;
		}
		if ( ! in_array( $accurateorbitab_row['accurateorbitab_status'], array( 'pending', 'confirmed' ), true ) || strtotime( $accurateorbitab_row['accurateorbitab_start_utc'] . ' UTC' ) <= time() ) {
			return new WP_Error( 'accurateorbitab_pay_closed', __( 'This appointment can no longer be paid online.', 'accurateorbit-appointment-booking' ), array( 'status' => 400 ) );
		}
		$accurateorbitab_order_id = accurateorbitab_Order_Repository::accurateorbitab_for_appointment( (int) $accurateorbitab_row['accurateorbitab_id'] );
		if ( ! $accurateorbitab_order_id ) {
			return new WP_Error( 'accurateorbitab_not_found', __( 'Order not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
		}
		$accurateorbitab_url = accurateorbitab_Order_Payments::accurateorbitab_customer_link( $accurateorbitab_order_id );
		return is_wp_error( $accurateorbitab_url ) ? $accurateorbitab_url : array( 'accurateorbitab_url' => esc_url_raw( $accurateorbitab_url ) );
	}
}
