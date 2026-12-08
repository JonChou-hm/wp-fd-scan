<?php
/** Google Connected Reviews: live, attributed display without local review storage. */

defined( 'ABSPATH' ) || exit;

final class VBRIL_Google {
	public const OPTION = 'vbril_google_reviews_settings';

	public static function init(): void {
		self::maybe_migrate_configuration();
		add_shortcode( 'vanblaisa_google_reviews', array( __CLASS__, 'shortcode' ) );
		add_action( 'admin_post_vbril_purge_legacy_google', array( __CLASS__, 'purge_legacy' ) );
	}

	/**
	 * Migrate only the former Place ID into a disabled connected-review draft.
	 * The former server-side API key is deliberately not copied into the
	 * browser-key setting. This runs during normal upgrades as well as activation.
	 */
	private static function maybe_migrate_configuration(): void {
		if ( false !== get_option( self::OPTION, false ) ) {
			return;
		}

		$settings = self::defaults();
		$legacy   = get_option( 'varm_settings', array() );
		$legacy   = is_array( $legacy ) ? $legacy : array();
		$place_id = sanitize_text_field( (string) ( $legacy['google_place_id'] ?? '' ) );
		if ( self::valid_place_id( $place_id ) ) {
			$settings['place_id'] = $place_id;
		}
		add_option( self::OPTION, $settings, '', false );
	}

	public static function defaults(): array {
		return array(
			'enabled'                  => false,
			'browser_api_key'          => '',
			'place_id'                 => '',
			'load_mode'                => 'click',
			'automatic_load_confirmed' => false,
			'local_label'              => __( 'Google Reviews', 'vanblaisa-review-intelligence-lite' ),
		);
	}

	public static function settings(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return self::sanitize_settings( wp_parse_args( $stored, self::defaults() ), false );
	}

	/**
	 * Sanitize settings. A blank key preserves the current key when requested.
	 */
	public static function sanitize_settings( array $input, bool $preserve_key = true ): array {
		$current = self::settings_without_recursion();
		$key     = isset( $input['browser_api_key'] ) ? trim( sanitize_text_field( (string) $input['browser_api_key'] ) ) : '';
		$place   = isset( $input['place_id'] ) ? trim( sanitize_text_field( (string) $input['place_id'] ) ) : '';
		$mode    = sanitize_key( (string) ( $input['load_mode'] ?? 'click' ) );
		$label   = mb_substr( sanitize_text_field( (string) ( $input['local_label'] ?? '' ) ), 0, 120 );

		if ( $preserve_key && '' === $key ) {
			$key = (string) ( $current['browser_api_key'] ?? '' );
		}
		if ( ! self::valid_place_id( $place ) ) {
			$place = '';
		}
		if ( ! in_array( $mode, array( 'click', 'automatic' ), true ) ) {
			$mode = 'click';
		}
		$confirmed = ! empty( $input['automatic_load_confirmed'] );
		if ( 'automatic' === $mode && ! $confirmed ) {
			$mode = 'click';
		}

		return array(
			'enabled'                  => ! empty( $input['enabled'] ),
			'browser_api_key'          => mb_substr( $key, 0, 255 ),
			'place_id'                 => $place,
			'load_mode'                => $mode,
			'automatic_load_confirmed' => 'automatic' === $mode && $confirmed,
			'local_label'              => '' !== $label ? $label : __( 'Google Reviews', 'vanblaisa-review-intelligence-lite' ),
		);
	}

	private static function settings_without_recursion(): array {
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) ? wp_parse_args( $stored, self::defaults() ) : self::defaults();
	}

	public static function valid_place_id( string $place_id ): bool {
		return 1 === preg_match( '/^[A-Za-z0-9_-]{5,255}$/', $place_id );
	}

	public static function configured(): bool {
		$settings = self::settings();
		return ! empty( $settings['enabled'] ) && '' !== $settings['browser_api_key'] && self::valid_place_id( $settings['place_id'] );
	}

	public static function shortcode( array|string $atts = array() ): string {
		$atts           = is_array( $atts ) ? $atts : array();
		$settings       = self::settings();
		$display_config = VBRIL_Frontend::normalize_config( VBRIL_Config::saved() );
		$atts           = shortcode_atts(
			array(
				'label' => '',
				'load'  => '',
			),
			$atts,
			'vanblaisa_google_reviews'
		);

		if ( ! self::configured() ) {
			$fallback = VBRIL_Frontend::empty_display( $display_config, 'google' );
			$notice   = current_user_can( 'manage_options' )
				? '<div class="vbril-google-reviews-notice">' . esc_html__( 'Google Connected Reviews is not fully configured. Public visitors receive the configured empty-review fallback.', 'vanblaisa-review-intelligence-lite' ) . '</div>'
				: '';

			return $notice . $fallback;
		}

		$requested_mode = sanitize_key( (string) $atts['load'] );
		$mode           = 'click' === $requested_mode ? 'click' : (string) $settings['load_mode'];
		$can_load       = (bool) apply_filters( 'vbril_google_reviews_can_load', true, $settings, $atts );
		$automatic      = $can_load && 'automatic' === $mode && ! empty( $settings['automatic_load_confirmed'] );
		$label          = mb_substr( sanitize_text_field( (string) $atts['label'] ), 0, 120 );
		$label          = '' !== $label ? $label : (string) $settings['local_label'];

		VBRIL_Frontend::enqueue_frontend_assets();
		self::enqueue_assets();

		return self::render_shell(
			$display_config,
			array(
				'api_key'        => (string) $settings['browser_api_key'],
				'place_id'       => (string) $settings['place_id'],
				'load_mode'      => $automatic ? 'automatic' : 'click',
				'can_load'       => $can_load,
				'debug'          => current_user_can( 'manage_options' ),
				'label'          => $label,
				'preview_sample' => false,
			)
		);
	}

	/**
	 * Render a no-network Google sample through the same frontend DOM and CSS
	 * used by the public connected-review shortcode.
	 */
	public static function preview( array $raw ): string {
		$display_config = VBRIL_Frontend::normalize_config( $raw );

		return self::render_shell(
			$display_config,
			array(
				'api_key'        => '',
				'place_id'       => '',
				'load_mode'      => 'automatic',
				'can_load'       => true,
				'debug'          => true,
				'label'          => __( 'Google Reviews', 'vanblaisa-review-intelligence-lite' ),
				'preview_sample' => true,
			)
		);
	}

	/**
	 * Shared shell for the public Google source and the Display Builder sample.
	 */
	private static function render_shell( array $display_config, array $args ): string {
		$instance_id = wp_unique_id( 'vbril-google-reviews-' );
		$styles      = VBRIL_Frontend::style_string( $display_config );
		$classes     = VBRIL_Frontend::wrapper_classes( $display_config, array( 'vbril-google-reviews' ) );
		$fallback    = VBRIL_Frontend::empty_state( $display_config, ! empty( $args['preview_sample'] ), 'google' );

		ob_start();
		?>
		<section
			id="<?php echo esc_attr( $instance_id ); ?>"
			class="<?php echo esc_attr( $classes ); ?>"
			style="<?php echo esc_attr( $styles ); ?>"
			data-preset="<?php echo esc_attr( $display_config['preset'] ); ?>"
			data-vbril-google-reviews="1"
			data-api-key="<?php echo esc_attr( (string) ( $args['api_key'] ?? '' ) ); ?>"
			data-place-id="<?php echo esc_attr( (string) ( $args['place_id'] ?? '' ) ); ?>"
			data-load-mode="<?php echo esc_attr( (string) ( $args['load_mode'] ?? 'click' ) ); ?>"
			data-can-load="<?php echo ! empty( $args['can_load'] ) ? '1' : '0'; ?>"
			data-debug="<?php echo ! empty( $args['debug'] ) ? '1' : '0'; ?>"
			data-preview-sample="<?php echo ! empty( $args['preview_sample'] ) ? '1' : '0'; ?>"
			data-navigation="<?php echo ! empty( $display_config['navigation'] ) ? '1' : '0'; ?>"
			data-empty-mode="<?php echo esc_attr( (string) ( $display_config['empty_mode'] ?? 'message' ) ); ?>"
			aria-labelledby="<?php echo esc_attr( $instance_id . '-title' ); ?>"
		>
			<div class="vbril-google-reviews__placeholder">
				<h2 id="<?php echo esc_attr( $instance_id . '-title' ); ?>" class="varm-section-title vbril-google-reviews__title"><?php echo esc_html( (string) ( $args['label'] ?? '' ) ); ?></h2>
				<p class="varm-section-subtitle vbril-google-reviews__privacy"><?php esc_html_e( 'Reviews are supplied live by Google Maps. Loading them connects your browser to Google and may transmit your IP address, browser details and page request information.', 'vanblaisa-review-intelligence-lite' ); ?></p>
				<?php if ( ! empty( $args['can_load'] ) && 'automatic' !== (string) ( $args['load_mode'] ?? 'click' ) && empty( $args['preview_sample'] ) ) : ?>
					<button type="button" class="vbril-google-reviews__load"><?php esc_html_e( 'Load Google reviews', 'vanblaisa-review-intelligence-lite' ); ?></button>
				<?php elseif ( empty( $args['can_load'] ) ) : ?>
					<p class="vbril-google-reviews__blocked"><?php esc_html_e( 'Google reviews are waiting for your privacy preferences.', 'vanblaisa-review-intelligence-lite' ); ?></p>
				<?php endif; ?>
			</div>
			<div class="vbril-google-reviews__status" role="status" aria-live="polite"></div>
			<div class="vbril-google-reviews__content" hidden></div>
			<div class="vbril-google-reviews__fallback" hidden><?php echo wp_kses( $fallback, VBRIL_Frontend::allowed_html() ); ?></div>
			<noscript><p><?php esc_html_e( 'JavaScript is required to display connected Google reviews.', 'vanblaisa-review-intelligence-lite' ); ?></p></noscript>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	private static function enqueue_assets(): void {
		if ( ! wp_style_is( 'vbril-google-reviews', 'registered' ) ) {
			wp_register_style( 'vbril-google-reviews', VBRIL_URL . 'assets/css/google-reviews.css', array( 'vbril-frontend-controls' ), VBRIL_ASSET_VERSION );
		}
		if ( ! wp_script_is( 'vbril-google-reviews', 'registered' ) ) {
			wp_register_script( 'vbril-google-reviews', VBRIL_URL . 'assets/js/google-reviews.js', array( 'vbril-frontend' ), VBRIL_ASSET_VERSION, true );
			wp_localize_script(
				'vbril-google-reviews',
				'vbrilGoogleReviews',
				array(
					'loading'         => __( 'Loading reviews from Google Maps…', 'vanblaisa-review-intelligence-lite' ),
					'empty'           => __( 'Google Maps did not return any reviews for this place.', 'vanblaisa-review-intelligence-lite' ),
					'error'           => __( 'Google reviews could not be loaded. Check the browser key, Place ID, enabled APIs, referrer restrictions and billing.', 'vanblaisa-review-intelligence-lite' ),
					'selectionNotice' => __( 'Reviews are selected and ordered by Google Maps.', 'vanblaisa-review-intelligence-lite' ),
					'viewReview'      => __( 'View this review on Google Maps', 'vanblaisa-review-intelligence-lite' ),
					'viewAll'         => __( 'View all reviews on Google Maps', 'vanblaisa-review-intelligence-lite' ),
					'report'          => __( 'Report this review to Google', 'vanblaisa-review-intelligence-lite' ),
					'visited'         => __( 'Visited', 'vanblaisa-review-intelligence-lite' ),
					'retry'           => __( 'Try again', 'vanblaisa-review-intelligence-lite' ),
					'translated'      => __( 'Google Maps translated this review.', 'vanblaisa-review-intelligence-lite' ),
					'showOriginal'    => __( 'Show original review text', 'vanblaisa-review-intelligence-lite' ),
					/* translators: %s: star rating returned by Google, for example 4 or 4.5. */
					'ratingLabel'     => __( 'Rated %s out of 5 stars', 'vanblaisa-review-intelligence-lite' ),
				)
			);
		}
		wp_enqueue_style( 'vbril-google-reviews' );
		wp_enqueue_script( 'vbril-google-reviews' );
	}

	/** IDs created by the former Lite importer, identified by its exact 64-character SHA-256 marker. */
	public static function legacy_imported_ids(): array {
		$statuses = array_values( get_post_stati( array(), 'names' ) );
		if ( ! in_array( 'trash', $statuses, true ) ) {
			$statuses[] = 'trash';
		}
		$ids = get_posts(
			array(
				'post_type'      => VBRIL_Reviews::POST_TYPE,
				'post_status'    => $statuses,
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'   => '_varm_source',
						'value' => 'google',
					),
					array(
						'key'     => '_varm_google_review_id',
						'compare' => 'EXISTS',
					),
				),
			)
		);
		return array_values(
			array_filter(
				array_map( 'absint', $ids ),
				static function ( int $post_id ): bool {
					$marker = (string) get_post_meta( $post_id, '_varm_google_review_id', true );
					return 1 === preg_match( '/^[a-f0-9]{64}$/', $marker );
				}
			)
		);
	}

	public static function legacy_count(): int {
		return count( self::legacy_imported_ids() );
	}

	public static function purge_legacy(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to delete legacy Google review records.', 'vanblaisa-review-intelligence-lite' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'vbril_purge_legacy_google' );
		$deleted = 0;
		foreach ( self::legacy_imported_ids() as $post_id ) {
			if ( wp_delete_post( $post_id, true ) ) {
				++$deleted;
			}
		}
		if ( class_exists( 'VBRIL_Insights' ) ) {
			VBRIL_Insights::invalidate();
		}
		VBRIL_Admin::flash( 'legacy_purged', $deleted );
		wp_safe_redirect( admin_url( 'admin.php?page=vbril-google' ) );
		exit;
	}
}
