<?php
/** Commercial-derived Lite frontend renderer and hardened public form. */

defined( 'ABSPATH' ) || exit;

final class VBRIL_Frontend {
	public static function init(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_shortcode( 'vanblaisa_reviews', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'vanblaisa_reviews_grid', array( __CLASS__, 'grid' ) );
		add_shortcode( 'vanblaisa_reviews_list', array( __CLASS__, 'grid' ) );
		add_shortcode( 'vanblaisa_reviews_slider', array( __CLASS__, 'slider' ) );
		add_shortcode( 'vanblaisa_reviews_carousel', array( __CLASS__, 'carousel' ) );
		add_shortcode( 'vanblaisa_review_form', array( __CLASS__, 'form' ) );
		add_action( 'admin_post_nopriv_vbril_submit_review', array( __CLASS__, 'submit' ) );
		add_action( 'admin_post_vbril_submit_review', array( __CLASS__, 'submit' ) );
	}

	public static function register_assets(): void {
		wp_register_style( 'vbril-frontend', VBRIL_URL . 'assets/css/frontend-style.css', array(), VBRIL_ASSET_VERSION );
		wp_register_style( 'vbril-frontend-controls', VBRIL_URL . 'assets/css/lite-frontend.css', array( 'vbril-frontend' ), VBRIL_ASSET_VERSION );
		wp_register_script( 'vbril-frontend', VBRIL_URL . 'assets/js/frontend-script.js', array(), VBRIL_ASSET_VERSION, true );
	}

	public static function grid( array|string $atts = array() ): string {
		$atts           = is_array( $atts ) ? $atts : array();
		$atts['preset'] = 'trust-grid';
		return self::shortcode( $atts );
	}

	public static function slider( array|string $atts = array() ): string {
		$atts           = is_array( $atts ) ? $atts : array();
		$atts['preset'] = 'review-spotlight';
		return self::shortcode( $atts );
	}

	public static function carousel( array|string $atts = array() ): string {
		$atts           = is_array( $atts ) ? $atts : array();
		$atts['preset'] = 'carousel';
		return self::shortcode( $atts );
	}

	public static function shortcode( array|string $atts = array() ): string {
		$atts    = is_array( $atts ) ? $atts : array();
		$config  = self::normalize_config( VBRIL_Config::shortcode( $atts ) );
		$reviews = self::reviews( $config );
		return self::render( $reviews, $config, false, false );
	}

	/** Sanitise renderer-produced markup with an allowlist matching this plugin's own templates. */
	public static function kses( string $html ): string {
		return wp_kses( $html, self::allowed_html() );
	}

	/** @return array<string, array<string, bool>> */
	public static function allowed_html(): array {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$global = array(
			'class' => true, 'id' => true, 'style' => true, 'title' => true, 'role' => true, 'tabindex' => true,
			'aria-describedby' => true, 'aria-hidden' => true, 'aria-label' => true, 'aria-labelledby' => true,
			'aria-live' => true, 'data-preset' => true, 'data-review-id' => true, 'data-full-text' => true,
			'data-lpignore' => true, 'data-1p-ignore' => true, 'data-vbril-review-form' => true,
		);
		$extra = array(
			'form'     => array( 'action' => true, 'method' => true, 'novalidate' => true ),
			'input'    => array( 'type' => true, 'name' => true, 'value' => true, 'checked' => true, 'required' => true, 'readonly' => true, 'hidden' => true, 'disabled' => true, 'maxlength' => true, 'minlength' => true, 'autocomplete' => true, 'placeholder' => true, 'min' => true, 'max' => true, 'step' => true, 'pattern' => true ),
			'select'   => array( 'name' => true, 'required' => true, 'disabled' => true, 'multiple' => true ),
			'option'   => array( 'value' => true, 'selected' => true, 'disabled' => true ),
			'textarea' => array( 'name' => true, 'rows' => true, 'cols' => true, 'maxlength' => true, 'minlength' => true, 'required' => true, 'readonly' => true, 'placeholder' => true ),
			'button'   => array( 'type' => true, 'name' => true, 'value' => true, 'disabled' => true ),
			'label'    => array( 'for' => true ),
			'details'  => array( 'open' => true ),
			'template' => array(),
			'noscript' => array(),
			'summary'  => array(),
			'svg'      => array( 'viewbox' => true, 'focusable' => true, 'width' => true, 'height' => true, 'fill' => true, 'stroke' => true, 'xmlns' => true ),
			'path'     => array( 'd' => true, 'fill' => true, 'stroke' => true ),
			'iframe'   => array( 'src' => true, 'width' => true, 'height' => true, 'frameborder' => true, 'allow' => true, 'allowfullscreen' => true, 'referrerpolicy' => true, 'sandbox' => true, 'loading' => true ),
			'img'      => array( 'src' => true, 'alt' => true, 'width' => true, 'height' => true, 'loading' => true ),
		);
		$post = wp_kses_allowed_html( 'post' );
		$cache = array();
		foreach ( array_unique( array_merge( array_keys( $post ), array_keys( $extra ) ) ) as $tag ) {
			$cache[ $tag ] = array_merge( $global, $post[ $tag ] ?? array(), $extra[ $tag ] ?? array() );
		}
		return $cache;
	}

	public static function preview( array $input, string $content_state = 'actual' ): string {
		$config        = self::normalize_config( VBRIL_Config::preview( $input ) );
		$content_state = in_array( $content_state, array( 'actual', 'sample', 'empty' ), true ) ? $content_state : 'actual';
		$reviews       = 'empty' === $content_state ? array() : self::reviews( $config );
		$demo          = false;

		if ( 'sample' === $content_state ) {
			$demo    = true;
			$reviews = self::sample_reviews();
		}

		return self::render( $reviews, $config, $demo, true );
	}

	private static function sample_reviews(): array {
		return array(
			array(
				'id'     => 0,
				'name'   => __( 'Amelia Hart', 'vanblaisa-review-intelligence-lite' ),
				'photo'  => '',
				'rating' => 5,
				'date'   => gmdate( 'Y-m-d' ),
				'text'   => __( 'The team made every step clear and delivered a result we were genuinely proud to share.', 'vanblaisa-review-intelligence-lite' ),
				'source' => 'manual',
				'url'    => '',
			),
			array(
				'id'     => 0,
				'name'   => __( 'Jordan Lee', 'vanblaisa-review-intelligence-lite' ),
				'photo'  => '',
				'rating' => 5,
				'date'   => gmdate( 'Y-m-d', strtotime( '-9 days' ) ),
				'text'   => __( 'Professional, responsive and thoughtful from the first conversation through to completion.', 'vanblaisa-review-intelligence-lite' ),
				'source' => 'manual',
				'url'    => '',
			),
			array(
				'id'     => 0,
				'name'   => __( 'Priya Nair', 'vanblaisa-review-intelligence-lite' ),
				'photo'  => '',
				'rating' => 4,
				'date'   => gmdate( 'Y-m-d', strtotime( '-18 days' ) ),
				'text'   => __( 'A polished experience and excellent communication throughout.', 'vanblaisa-review-intelligence-lite' ),
				'source' => 'website',
				'url'    => '',
			),
		);
	}

	/**
	 * Return the submitted value only when it is allowlisted; otherwise the default.
	 * Never reads an undefined array key, so missing settings cannot raise PHP warnings.
	 */
	private static function allowed( array $raw, string $key, string $default, array $allowed ): string {
		$candidate = $raw[ $key ] ?? $default;
		return is_string( $candidate ) && in_array( $candidate, $allowed, true ) ? $candidate : $default;
	}

	public static function normalize_config( array $raw ): array {
		$preset = sanitize_key( (string) ( $raw['preset'] ?? $raw['display_preset'] ?? 'trust-grid' ) );
		$preset = in_array( $preset, array( 'trust-grid', 'clean-cards', 'review-spotlight', 'carousel' ), true ) ? $preset : 'trust-grid';
		$layout = in_array( $preset, array( 'review-spotlight', 'carousel' ), true ) ? 'carousel' : 'grid';
		$source = sanitize_key( (string) ( $raw['source'] ?? $raw['display_source'] ?? 'all' ) );
		$order  = sanitize_key( (string) ( $raw['orderby'] ?? $raw['display_orderby'] ?? 'date' ) );
		$bool   = static fn( string $key, bool $fallback ): bool => array_key_exists( $key, $raw ) ? filter_var( $raw[ $key ], FILTER_VALIDATE_BOOLEAN ) : $fallback;
		$color      = static fn( string $key, string $fallback ): string => sanitize_hex_color( (string) ( $raw[ $key ] ?? '' ) ) ? sanitize_hex_color( (string) ( $raw[ $key ] ?? '' ) ) : $fallback;
		$empty_mode = sanitize_key( (string) ( $raw['empty_state_mode'] ?? 'message' ) );
		$empty_mode = in_array( $empty_mode, array( 'hidden', 'message', 'button', 'form' ), true ) ? $empty_mode : 'message';
		$empty_url  = self::sanitize_empty_state_url( (string) ( $raw['empty_state_button_url'] ?? '' ) );
		return array(
			'preset'         => $preset,
			'layout'         => $layout,
			'count'          => max( 1, min( 100, absint( $raw['reviews_per_page'] ?? $raw['count'] ?? 6 ) ) ),
			'min_rating'     => max( 1, min( 5, absint( $raw['min_rating'] ?? $raw['min_rating_display'] ?? 1 ) ) ),
			'source'         => in_array( $source, array( 'all', 'manual', 'website' ), true ) ? $source : 'all',
			'orderby'        => in_array( $order, array( 'date', 'rating', 'rand' ), true ) ? $order : 'date',
			'show_photo'     => $bool( 'show_reviewer_photo', true ),
			'show_name'      => $bool( 'show_reviewer_name', true ),
			'show_date'      => $bool( 'show_date', true ),
			'show_source'    => $bool( 'show_google_icon', true ),
			'show_rating'    => $bool( 'show_rating', true ),
			'show_read_more' => $bool( 'show_read_more', true ),
			'show_quotes'    => $bool( 'show_quote_marks', true ),
			'excerpt'        => max( 20, min( 180, absint( $raw['review_excerpt_words'] ?? 55 ) ) ),
			'theme'          => self::allowed( $raw, 'display_theme', 'dark', array( 'dark', 'light', 'minimal', 'brand' ) ),
			'background'     => $color( 'style_background_color', '#07111f' ),
			'card'           => $color( 'style_card_background_color', '#111827' ),
			'text'           => $color( 'style_text_color', '#f8fafc' ),
			'muted'          => $color( 'style_muted_text_color', '#94a3b8' ),
			'border'         => $color( 'style_border_color', '#1f3b57' ),
			'stars'          => $color( 'style_star_color', '#f5a623' ),
			'primary'        => $color( 'style_primary_color', '#00c8ff' ),
			'accent'         => $color( 'style_accent_color', '#00e5ff' ),
			'radius'         => max( 0, min( 48, absint( $raw['style_card_radius'] ?? 18 ) ) ),
			'shadow'         => $bool( 'style_card_shadow', true ),
			'gap'            => max( 0, min( 64, absint( $raw['style_card_gap'] ?? 24 ) ) ),
			'font_size'      => max( 12, min( 24, absint( $raw['style_review_font_size'] ?? 16 ) ) ),
			'max_width'      => max( 320, min( 1800, absint( $raw['style_max_width'] ?? 1200 ) ) ),
			'outer_padding'  => max( 0, min( 96, absint( $raw['style_outer_padding'] ?? 32 ) ) ),
			'card_padding'   => max( 12, min( 64, absint( $raw['style_card_padding'] ?? 24 ) ) ),
			'border_width'   => max( 0, min( 6, absint( $raw['style_border_width'] ?? 1 ) ) ),
			'equal_height'   => $bool( 'style_equal_height', true ),
			'image_size'     => max( 32, min( 96, absint( $raw['style_reviewer_image_size'] ?? 48 ) ) ),
			'image_shape'    => self::allowed( $raw, 'style_reviewer_image_shape', 'circle', array( 'circle', 'rounded', 'square' ) ),
			'name_size'      => max( 12, min( 24, absint( $raw['style_reviewer_name_size'] ?? 15 ) ) ),
			'name_color'     => $color( 'style_reviewer_name_color', '#f8fafc' ),
			'review_color'   => $color( 'style_review_text_color', '#f8fafc' ),
			'text_align'     => self::allowed( $raw, 'style_review_text_align', 'left', array( 'left', 'center', 'right' ) ),
			'star_size'      => max( 12, min( 32, absint( $raw['style_star_size'] ?? 18 ) ) ),
			'desktop'        => max( 1, min( 6, absint( $raw['cards_desktop'] ?? 3 ) ) ),
			'tablet'         => max( 1, min( 4, absint( $raw['cards_tablet'] ?? 2 ) ) ),
			'mobile'         => max( 1, min( 2, absint( $raw['cards_mobile'] ?? 1 ) ) ),
			'navigation'     => $bool( 'slider_navigation', true ),
			'schema'         => VBRIL_Config::review_schema_enabled(),
			'form_enabled'   => $bool( 'show_website_review_button', false ),
			'form_placement' => self::allowed( $raw, 'review_form_placement', 'hidden', array( 'hidden', 'above', 'below' ) ),
			'form_heading'   => mb_substr( sanitize_text_field( (string) ( $raw['website_review_form_heading'] ?? '' ) ), 0, 120 ),
			'form_intro'     => mb_substr( sanitize_text_field( (string) ( $raw['website_review_form_intro'] ?? '' ) ), 0, 300 ),
			'form_help'      => mb_substr( sanitize_text_field( (string) ( $raw['website_review_field_help_text'] ?? '' ) ), 0, 300 ),
			'form_button'    => mb_substr( sanitize_text_field( (string) ( $raw['website_review_button_label'] ?? '' ) ), 0, 80 ),
			'form_success'   => mb_substr( sanitize_text_field( (string) ( $raw['website_review_success_message'] ?? '' ) ), 0, 240 ),
			'form_email'     => $bool( 'review_form_show_email', false ),
			'form_match'     => $bool( 'review_form_match_display', true ),
			'empty_mode'     => $empty_mode,
			'empty_heading'  => mb_substr( sanitize_text_field( (string) ( $raw['empty_state_heading'] ?? '' ) ), 0, 120 ),
			'empty_message'  => mb_substr( sanitize_textarea_field( (string) ( $raw['empty_state_message'] ?? '' ) ), 0, 500 ),
			'empty_button'   => mb_substr( sanitize_text_field( (string) ( $raw['empty_state_button_label'] ?? '' ) ), 0, 80 ),
			'empty_url'      => $empty_url,
		);
	}


	/**
	 * Return the shared inline CSS custom properties used by local and Google review displays.
	 *
	 * @param array $raw Normalized display configuration or saved/raw settings.
	 */
	public static function style_string( array $raw ): string {
		$config = isset( $raw['background'] ) ? $raw : self::normalize_config( $raw );

		return '--varm-bg:' . $config['background']
			. ';--varm-card:' . $config['card']
			. ';--varm-text:' . $config['text']
			. ';--varm-muted:' . $config['muted']
			. ';--varm-border:' . $config['border']
			. ';--varm-star:' . $config['stars']
			. ';--varm-primary:' . $config['primary']
			. ';--varm-accent:' . $config['accent']
			. ';--varm-radius:' . $config['radius'] . 'px'
			. ';--varm-cards-desktop:' . $config['desktop']
			. ';--varm-cards-tablet:' . $config['tablet']
			. ';--varm-cards-mobile:' . $config['mobile']
			. ';--varm-shadow:' . ( $config['shadow'] ? '0 20px 60px rgba(0,0,0,.28)' : 'none' )
			. ';--vbril-gap:' . $config['gap'] . 'px'
			. ';--vbril-font-size:' . $config['font_size'] . 'px'
			. ';--vbril-max-width:' . $config['max_width'] . 'px'
			. ';--vbril-outer-padding:' . $config['outer_padding'] . 'px'
			. ';--vbril-card-padding:' . $config['card_padding'] . 'px'
			. ';--vbril-border-width:' . $config['border_width'] . 'px'
			. ';--vbril-image-size:' . $config['image_size'] . 'px'
			. ';--vbril-name-size:' . $config['name_size'] . 'px'
			. ';--vbril-name-color:' . $config['name_color']
			. ';--vbril-review-color:' . $config['review_color']
			. ';--vbril-text-align:' . $config['text_align']
			. ';--vbril-star-size:' . $config['star_size'] . 'px;';
	}

	/**
	 * Return the shared renderer classes used by local and Google review displays.
	 *
	 * @param array $raw   Normalized display configuration or saved/raw settings.
	 * @param array $extra Additional safe class names.
	 */
	public static function wrapper_classes( array $raw, array $extra = array() ): string {
		$config  = isset( $raw['background'] ) ? $raw : self::normalize_config( $raw );
		$classes = array(
			'varm-reviews-wrapper',
			'varm-layout-' . $config['layout'],
			'varm-preset-' . $config['preset'],
			'varm-theme-' . $config['theme'],
			'varm-image-' . $config['image_shape'],
		);

		if ( ! $config['shadow'] ) {
			$classes[] = 'varm-no-shadow';
		}
		if ( $config['equal_height'] ) {
			$classes[] = 'varm-equal-height';
		}
		if ( $config['show_quotes'] ) {
			$classes[] = 'varm-show-quotes';
		}

		foreach ( $extra as $class ) {
			$class = sanitize_html_class( (string) $class );
			if ( '' !== $class ) {
				$classes[] = $class;
			}
		}

		return implode( ' ', array_values( array_unique( $classes ) ) );
	}

	private static function sanitize_empty_state_url( string $url ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}
		if ( str_starts_with( $url, '#' ) ) {
			$fragment = preg_replace( '/[^A-Za-z0-9_:\-.]/', '', substr( $url, 1 ) );
			return $fragment ? '#' . $fragment : '';
		}
		return esc_url_raw( $url, array( 'http', 'https' ) );
	}

	/** Render only the configured empty-state component. */
	public static function empty_state( array $raw, bool $preview = false, string $context = 'local', bool $include_form = true ): string {
		$config  = isset( $raw['empty_mode'] ) ? $raw : self::normalize_config( $raw );
		$context = in_array( $context, array( 'local', 'google' ), true ) ? $context : 'local';
		return self::render_empty_state( $config, $preview, $context, $include_form );
	}

	/** Render the empty state inside the exact public review-display wrapper. */
	public static function empty_display( array $raw, string $context = 'local' ): string {
		$config                   = isset( $raw['empty_mode'] ) ? $raw : self::normalize_config( $raw );
		$config['form_placement'] = 'hidden';
		$context                  = in_array( $context, array( 'local', 'google' ), true ) ? $context : 'local';
		return self::render( array(), $config, false, false, $context );
	}

	private static function render_empty_state( array $config, bool $preview, string $context, bool $include_form ): string {
		$mode = $config['empty_mode'] ?? 'message';
		if ( 'hidden' === $mode ) {
			return '';
		}

		$heading   = $config['empty_heading'] ?: __( 'Be the first to share your experience', 'vanblaisa-review-intelligence-lite' );
		$message   = $config['empty_message'] ?: __( 'No reviews have been published yet. Share your experience to help others.', 'vanblaisa-review-intelligence-lite' );
		$button    = $config['empty_button'] ?: __( 'Leave a review', 'vanblaisa-review-intelligence-lite' );
		$url       = $config['empty_url'] ?? '';
		$show_form = 'form' === $mode && $include_form && ! empty( $config['form_enabled'] );

		static $instance = 0;
		++$instance;
		$heading_id = 'vbril-empty-state-heading-' . $instance;

		ob_start();
		?>
		<div class="varm-empty-state varm-empty-state--<?php echo esc_attr( $mode ); ?> varm-empty-state--<?php echo esc_attr( $context ); ?>" role="region" aria-labelledby="<?php echo esc_attr( $heading_id ); ?>">
			<div class="varm-empty-state__icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M12 3.5l2.57 5.2 5.74.84-4.15 4.04.98 5.72L12 16.6 6.86 19.3l.98-5.72-4.15-4.04 5.74-.84L12 3.5z"/></svg></div>
			<div class="varm-empty-state__content">
				<h2 id="<?php echo esc_attr( $heading_id ); ?>"><?php echo esc_html( $heading ); ?></h2>
				<p><?php echo esc_html( $message ); ?></p>
				<?php if ( 'button' === $mode && $url ) : ?>
					<a class="varm-empty-state__button" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $button ); ?></a>
				<?php endif; ?>
			</div>
			<?php if ( $show_form ) : ?>
				<div class="varm-empty-state__form"><?php echo wp_kses( self::render_form( $config, $preview, false ), self::allowed_html() ); ?></div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	private static function reviews( array $config ): array {
		$args = array(
			'post_type'      => VBRIL_Reviews::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => $config['count'],
			'order'          => 'DESC',
			'orderby'        => 'rand' === $config['orderby'] ? 'rand' : 'date',
			'meta_query'     => array(
				array(
					'key'     => '_varm_rating',
					'value'   => $config['min_rating'],
					'compare' => '>=',
					'type'    => 'NUMERIC',
				),
			),
		);
		if ( 'rating' === $config['orderby'] ) {
			$args['meta_key'] = '_varm_rating';
			$args['orderby'] = 'meta_value_num';
		}
		if ( 'all' !== $config['source'] ) {
			$args['meta_query'][] = array(
				'key'   => '_varm_source',
				'value' => $config['source'],
			); }
		$args = apply_filters( 'vbril_review_query_args', $args, $config );
		$args = is_array( $args ) ? $args : array();
		$args['post_type']   = VBRIL_Reviews::POST_TYPE;
		$args['post_status'] = 'publish';
		$filtered_meta       = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array();
		$args['meta_query']  = array(
			'relation' => 'AND',
			VBRIL_Reviews::local_meta_clause(),
			$filtered_meta,
		);
		return array_map(
			static function ( WP_Post $post ): array {
				$meta = VBRIL_Reviews::get_meta( $post->ID );
				return array(
					'id'     => $post->ID,
					'name'   => $meta['reviewer_name'] ? $meta['reviewer_name'] : $post->post_title,
					'photo'  => $meta['reviewer_photo'] ?? '',
					'rating' => $meta['rating'],
					'date'   => $meta['review_date'] ? $meta['review_date'] : get_the_date( 'Y-m-d', $post ),
					'text'   => (string) ( get_post_meta( $post->ID, '_varm_original_text', true ) ? get_post_meta( $post->ID, '_varm_original_text', true ) : $post->post_content ),
					'source' => $meta['source'],
					'url'    => $meta['source_url'],
				);
			},
			get_posts( $args )
		);
	}

	private static function render( array $reviews, array $config, bool $demo, bool $preview, string $empty_context = 'local' ): string {
		if ( ! $preview ) {
			self::enqueue_frontend_assets();
		}
		$empty_context      = in_array( $empty_context, array( 'local', 'google' ), true ) ? $empty_context : 'local';
		$has_reviews        = ! empty( $reviews );
		$form_is_positioned = ! empty( $config['form_enabled'] ) && in_array( $config['form_placement'], array( 'above', 'below' ), true );
		$empty_include_form = ! $form_is_positioned;

		if ( ! $has_reviews && 'hidden' === $config['empty_mode'] && ! $form_is_positioned ) {
			return '';
		}
		$styles  = self::style_string( $config );
		$classes = self::wrapper_classes( $config );
		ob_start(); ?>
		<div class="<?php echo esc_attr( $classes ); ?>" style="<?php echo esc_attr( $styles ); ?>" data-preset="<?php echo esc_attr( $config['preset'] ); ?>">
		<?php
		if ( $demo ) :
			?>
			<div class="varm-demo-notice" role="status"><strong><?php esc_html_e( 'Demonstration preview', 'vanblaisa-review-intelligence-lite' ); ?></strong> <?php esc_html_e( 'Sample reviews are not saved and never enter schema.', 'vanblaisa-review-intelligence-lite' ); ?></div><?php endif; ?>
		<?php
		if ( 'above' === $config['form_placement'] && $config['form_enabled'] ) {
			echo wp_kses( self::render_form( $config, $preview, false ), self::allowed_html() ); }
		?>
		<?php
		if ( ! $has_reviews ) {
			echo wp_kses( self::render_empty_state( $config, $preview, $empty_context, $empty_include_form ), self::allowed_html() );
		}
		?>
		<?php
		if ( $has_reviews && 'carousel' === $config['layout'] && $config['navigation'] && count( $reviews ) > 1 ) :
			?>
			<div class="varm-carousel-controls" aria-label="<?php esc_attr_e( 'Review carousel controls', 'vanblaisa-review-intelligence-lite' ); ?>"><button type="button" class="varm-carousel-btn varm-carousel-prev" aria-label="<?php esc_attr_e( 'Previous reviews', 'vanblaisa-review-intelligence-lite' ); ?>">‹</button><button type="button" class="varm-carousel-btn varm-carousel-next" aria-label="<?php esc_attr_e( 'Next reviews', 'vanblaisa-review-intelligence-lite' ); ?>">›</button></div><?php endif; ?>
		<?php if ( $has_reviews ) : ?>
		<div class="varm-reviews-container">
		<?php
		foreach ( $reviews as $review ) :
			?>
			<article class="varm-review-card" data-review-id="<?php echo esc_attr( (string) $review['id'] ); ?>"><div class="varm-card-glow"></div><div class="varm-card-header">
			<?php
			if ( $config['show_photo'] ) :
				?>
				<div class="varm-reviewer-avatar">
				<?php
				if ( $review['photo'] ) :
					?>
				<img src="<?php echo esc_url( $review['photo'] ); ?>" alt="<?php echo esc_attr( $review['name'] ); ?>" loading="lazy">
					<?php
				else :
					?>
		<div class="varm-avatar-placeholder"><?php echo esc_html( mb_strtoupper( mb_substr( $review['name'] ? $review['name'] : 'A', 0, 1 ) ) ); ?></div><?php endif; ?></div><?php endif; ?>
		<div class="varm-reviewer-info">
			<?php
			if ( $config['show_name'] ) :
				?>
			<span class="varm-reviewer-name"><?php echo esc_html( $review['name'] ? $review['name'] : __( 'Anonymous', 'vanblaisa-review-intelligence-lite' ) ); ?></span><?php endif; ?>
			<?php
			if ( $config['show_date'] && $review['date'] ) :
				?>
			<span class="varm-review-date"><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $review['date'] ) ) ); ?></span><?php endif; ?></div>
			<?php
			if ( $config['show_source'] ) :
				?>
				<div class="varm-source-badge" title="<?php echo esc_attr( ucfirst( $review['source'] ) ); ?>"><span class="varm-source-mark" aria-hidden="true">“</span></div><?php endif; ?></div>
			<?php
			if ( $config['show_rating'] ) :
				// Translators: %d is the numeric review rating.
				$rating_label = sprintf( __( '%d out of 5 stars', 'vanblaisa-review-intelligence-lite' ), $review['rating'] );
				?>
				<div class="varm-star-rating" aria-label="<?php echo esc_attr( $rating_label ); ?>">
				<?php
				for ( $i = 1; $i <= 5; $i++ ) :
					?>
				<span class="varm-star <?php echo $i <= $review['rating'] ? 'varm-star-filled' : 'varm-star-empty'; ?>">★</span><?php endfor; ?></div><?php endif; ?>
			<?php
			$trimmed    = wp_trim_words( $review['text'], $config['excerpt'], '…' );
			$is_trimmed = str_word_count( wp_strip_all_tags( $review['text'] ) ) > $config['excerpt'];
			?>
			<div class="varm-review-text"><div class="varm-text-original"><?php echo wp_kses_post( wpautop( $trimmed ) ); ?></div>
			<?php
			if ( $config['show_read_more'] && $is_trimmed ) :
				?>
			<button type="button" class="varm-read-more" data-full-text="<?php echo esc_attr( wp_strip_all_tags( $review['text'] ) ); ?>"><?php esc_html_e( 'Read full review', 'vanblaisa-review-intelligence-lite' ); ?></button><?php endif; ?></div>
			<?php
			if ( $config['show_source'] ) :
				?>
	<div class="varm-card-footer"><span class="varm-review-source-label"><?php echo esc_html( ucfirst( $review['source'] ) ); ?> review</span>
				<?php
				if ( $review['url'] ) :
					?>
	<a class="varm-review-source-link" href="<?php echo esc_url( $review['url'] ); ?>" target="_blank" rel="noopener noreferrer nofollow"><?php esc_html_e( 'View source', 'vanblaisa-review-intelligence-lite' ); ?></a><?php endif; ?></div><?php endif; ?></article><?php endforeach; ?></div>
		<?php endif; ?>
		<?php
		if ( 'below' === $config['form_placement'] && $config['form_enabled'] ) {
			echo wp_kses( self::render_form( $config, $preview, false ), self::allowed_html() ); }
		?>
	</div>
		<?php
		if ( ! $preview ) {
			$schema_state = VBRIL_Insights::schema_state(
				array_map(
					static function ( array $review ) use ( $demo ): array {
						return array(
							'status' => 'publish',
							'name'   => $review['name'] ?? '',
							'text'   => $review['text'] ?? '',
							'rating' => $review['rating'] ?? 0,
							'date'   => $review['date'] ?? '',
							'source' => $review['source'] ?? '',
							'demo'   => $demo || 'google' === ( $review['source'] ?? '' ),
						);
					},
					$reviews
				),
				array( 'schema' => $config['schema'] )
			);
			if ( $schema_state['can_render'] ) {
				self::schema( $schema_state['eligible_reviews'] );
			}
		}
		return (string) ob_get_clean();
	}

	private static function schema( array $items ): void {
		if ( ! $items ) {
			return;
		}
		/*
		 * Google requires itemReviewed on every standalone Review. Default to the
		 * site as an Organization; sites can supply a LocalBusiness, Service etc.
		 * via the filter, or return an empty value to suppress schema output.
		 */
		$item_reviewed = apply_filters(
			'vbril_schema_item_reviewed',
			array(
				'@type' => 'Organization',
				'name'  => wp_strip_all_tags( (string) get_bloginfo( 'name' ) ),
				'url'   => home_url( '/' ),
			)
		);
		if ( ! is_array( $item_reviewed ) || empty( $item_reviewed['@type'] ) || empty( $item_reviewed['name'] ) ) {
			return;
		}
		foreach ( $items as $index => $item ) {
			$items[ $index ]['itemReviewed'] = $item_reviewed;
		}
		echo '<script type="application/ld+json">' . wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $items,
			),
			JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
		) . '</script>';
	}


	public static function enqueue_frontend_assets(): void {
		self::register_assets();
		wp_enqueue_style( 'vbril-frontend-controls' );
		wp_enqueue_script( 'vbril-frontend' );
	}

	public static function form(): string {
		$settings = VBRIL_Config::saved();
		if ( empty( $settings['show_website_review_button'] ) ) {
			return current_user_can( 'manage_options' ) ? '<p class="varm-form-disabled-note">' . esc_html__( 'The public review form is disabled. Enable it in Review Settings.', 'vanblaisa-review-intelligence-lite' ) . '</p>' : ''; }
		return self::render_form( self::normalize_config( $settings ), false, true );
	}

	private static function render_form( array $config, bool $preview, bool $standalone ): string {
		static $instance = 0;
		++$instance;
		$id = 'vbril-review-form-' . $instance;
		if ( ! $preview ) {
			self::enqueue_frontend_assets();
		}
		$classes = 'varm-website-review-form' . ( $standalone ? ' is-standalone' : ' is-embedded' ) . ( $config['form_match'] ? ' is-display-matched' : '' );
		ob_start();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post-redirect success flag.
		$received = isset( $_GET['vbril-review'] ) && 'received' === sanitize_key( wp_unslash( $_GET['vbril-review'] ) );
		?>
		<div class="varm-review-form-shell<?php echo $standalone ? ' is-standalone' : ''; ?>">
		<?php
		if ( $received ) :
			?>
			<div class="varm-review-form-success" role="status" tabindex="-1"><?php echo esc_html( $config['form_success'] ? $config['form_success'] : __( 'Thank you. Your review has been submitted for moderation.', 'vanblaisa-review-intelligence-lite' ) ); ?></div><?php endif; ?>
		<form id="<?php echo esc_attr( $id ); ?>" class="<?php echo esc_attr( $classes ); ?>" method="post" action="<?php echo $preview ? '#' : esc_url( admin_url( 'admin-post.php' ) ); ?>" data-vbril-review-form="1" <?php echo $preview ? 'data-preview-form="1"' : ''; ?>><div class="varm-form-heading"><span class="varm-form-kicker"><?php esc_html_e( 'Customer feedback', 'vanblaisa-review-intelligence-lite' ); ?></span><h2><?php echo esc_html( $config['form_heading'] ? $config['form_heading'] : __( 'Share your experience', 'vanblaisa-review-intelligence-lite' ) ); ?></h2>
		<?php
		if ( $config['form_intro'] ) :
			?>
			<p><?php echo esc_html( $config['form_intro'] ); ?></p><?php endif; ?></div><input type="hidden" name="action" value="vbril_submit_review"><input type="hidden" name="started" value="<?php echo esc_attr( (string) time() ); ?>"><input type="hidden" name="return_url" value="<?php echo esc_url( self::return_url() ); ?>">
			<?php
			if ( ! $preview ) {
				$nonce = wp_create_nonce( 'vbril_submit_review' );
				echo '<input type="hidden" id="' . esc_attr( $id . '-nonce' ) . '" name="vbril_nonce" value="' . esc_attr( $nonce ) . '">'; }
			?>
			<div class="vbril-hp" aria-hidden="true"><label for="<?php echo esc_attr( $id ); ?>-website"><?php esc_html_e( 'Website', 'vanblaisa-review-intelligence-lite' ); ?></label><input id="<?php echo esc_attr( $id ); ?>-website" name="company_website" type="text" readonly tabindex="-1" autocomplete="new-password" data-lpignore="true" data-1p-ignore="true" aria-hidden="true"></div><label for="<?php echo esc_attr( $id ); ?>-name"><?php esc_html_e( 'Your name', 'vanblaisa-review-intelligence-lite' ); ?><input id="<?php echo esc_attr( $id ); ?>-name" required name="reviewer_name" maxlength="120" autocomplete="name"></label>
			<?php
			if ( $config['form_email'] ) :
				?>
			<label for="<?php echo esc_attr( $id ); ?>-email"><?php esc_html_e( 'Email (optional)', 'vanblaisa-review-intelligence-lite' ); ?><input id="<?php echo esc_attr( $id ); ?>-email" name="reviewer_email" type="email" maxlength="254" autocomplete="email"><small><?php esc_html_e( 'Used only to contact you about this submission and not displayed publicly.', 'vanblaisa-review-intelligence-lite' ); ?></small></label><?php endif; ?><label for="<?php echo esc_attr( $id ); ?>-rating"><?php esc_html_e( 'Rating', 'vanblaisa-review-intelligence-lite' ); ?><select id="<?php echo esc_attr( $id ); ?>-rating" required name="rating">
			<?php
			for ( $i = 5; $i >= 1; $i-- ) :
				?>
				<?php // Translators: %d is a number of stars. ?>
<option value="<?php echo esc_attr( (string) $i ); ?>"><?php echo esc_html( sprintf( _n( '%d star', '%d stars', $i, 'vanblaisa-review-intelligence-lite' ), $i ) ); ?></option><?php endfor; ?></select></label><label for="<?php echo esc_attr( $id ); ?>-text"><?php esc_html_e( 'Your review', 'vanblaisa-review-intelligence-lite' ); ?><textarea id="<?php echo esc_attr( $id ); ?>-text" required name="review_text" minlength="10" maxlength="5000" aria-describedby="<?php echo esc_attr( $id ); ?>-text-help"></textarea><small id="<?php echo esc_attr( $id ); ?>-text-help" class="varm-form-help"><?php echo esc_html( $config['form_help'] ? $config['form_help'] : __( 'Share your experience below. Your review will be submitted for moderation.', 'vanblaisa-review-intelligence-lite' ) ); ?></small></label><p class="varm-form-privacy"><?php esc_html_e( 'By submitting, you consent to this review being moderated and, if approved, displayed publicly.', 'vanblaisa-review-intelligence-lite' ); ?></p><button class="varm-btn varm-btn-primary" type="submit"><?php echo esc_html( $config['form_button'] ? $config['form_button'] : __( 'Submit for review', 'vanblaisa-review-intelligence-lite' ) ); ?></button></form></div>
		<?php
		return (string) ob_get_clean();
	}

	private static function return_url(): string {
		$url = is_singular() ? get_permalink() : home_url( '/' );
		return is_string( $url ) ? $url : home_url( '/' ); }

	public static function submit(): void {
		$generic     = __( 'We could not accept that submission. Please wait and try again.', 'vanblaisa-review-intelligence-lite' );
		$settings    = wp_parse_args( get_option( 'varm_settings', array() ), vbril_defaults() );
		$valid       = isset( $_POST['vbril_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['vbril_nonce'] ) ), 'vbril_submit_review' );
		$started     = absint( $_POST['started'] ?? 0 );
		$minimum     = max( 2, (int) apply_filters( 'vbril_review_minimum_completion_seconds', 3 ) );
		$honeypot    = sanitize_text_field( wp_unslash( $_POST['company_website'] ?? '' ) );
		$remote      = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? 'unknown' ) );
		$key         = 'vbril_rate_' . substr( hash_hmac( 'sha256', $remote, wp_salt( 'nonce' ) ), 0, 32 );
		$limit       = max( 1, (int) apply_filters( 'vbril_review_submission_limit', 3 ) );
		$count       = (int) get_transient( $key );
		$name        = sanitize_text_field( wp_unslash( $_POST['reviewer_name'] ?? '' ) );
		$text        = sanitize_textarea_field( wp_unslash( $_POST['review_text'] ?? '' ) );
		$email       = sanitize_email( wp_unslash( $_POST['reviewer_email'] ?? '' ) );
		$rating      = absint( $_POST['rating'] ?? 0 );
		$fingerprint = 'vbril_duplicate_' . substr( hash_hmac( 'sha256', strtolower( $name ) . '|' . $rating . '|' . $text, wp_salt( 'nonce' ) ), 0, 32 );
		$invalid     = empty( $settings['show_website_review_button'] ) || ! $valid || $honeypot || time() - $started < $minimum || $count >= $limit || get_transient( $fingerprint ) || '' === $name || mb_strlen( $name ) > 120 || mb_strlen( $text ) < 10 || mb_strlen( $text ) > 5000 || ( $email && ( mb_strlen( $email ) > 254 || ! is_email( $email ) ) ) || $rating < 1 || $rating > 5;
		if ( $invalid ) {
			wp_die( esc_html( $generic ), esc_html__( 'Submission unavailable', 'vanblaisa-review-intelligence-lite' ), array( 'response' => 400 ) ); }
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		set_transient( $fingerprint, 1, 5 * MINUTE_IN_SECONDS );
		$post_id = wp_insert_post(
			array(
				'post_type'    => VBRIL_Reviews::POST_TYPE,
				'post_status'  => 'pending',
				'post_title'   => mb_substr( $name, 0, 120 ),
				'post_content' => $text,
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			delete_transient( $fingerprint );
			wp_die( esc_html( $generic ), esc_html__( 'Submission unavailable', 'vanblaisa-review-intelligence-lite' ), array( 'response' => 400 ) ); }
		update_post_meta( $post_id, '_varm_reviewer_name', mb_substr( $name, 0, 120 ) );
		update_post_meta( $post_id, '_varm_rating', $rating );
		update_post_meta( $post_id, '_varm_review_date', gmdate( 'Y-m-d' ) );
		update_post_meta( $post_id, '_varm_original_text', $text );
		update_post_meta( $post_id, '_varm_source', 'website' );
		if ( $email ) {
			update_post_meta( $post_id, '_varm_reviewer_email', $email );
		}
		if ( class_exists( 'VBRIL_Insights' ) ) {
			VBRIL_Insights::invalidate();
		}
		$return = esc_url_raw( wp_unslash( $_POST['return_url'] ?? '' ) );
		$return = wp_validate_redirect( $return, home_url( '/' ) );
		wp_safe_redirect( add_query_arg( 'vbril-review', 'received', $return ) );
		exit;
	}
}
