<?php
/**
 * Plugin Name:       DiziLuma Turkish TV Schedule & Badges
 * Plugin URI:        https://diziluma.com/en/embed
 * Description:       Embed live Turkish TV drama weekly broadcast schedules and auto-updating SVG series badges from DiziLuma using lightweight shortcodes and a sidebar widget.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            DiziLuma
 * Author URI:        https://diziluma.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       diziluma-turkish-tv-schedule-badges
 *
 * @package DiziLuma_Turkish_TV_Schedule
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DIZILUMA_TV_SCHEDULE_VERSION', '1.0.0' );
define( 'DIZILUMA_TV_SCHEDULE_ORIGIN', 'https://diziluma.com' );

/**
 * Returns the supported DiziLuma embed locales and their human-readable labels.
 *
 * @return array<string, string>
 */
function diziluma_get_supported_locales() {
	return array(
		'en' => __( 'English (en)', 'diziluma-turkish-tv-schedule-badges' ),
		'tr' => __( 'Turkish (tr)', 'diziluma-turkish-tv-schedule-badges' ),
		'ar' => __( 'Arabic (ar)', 'diziluma-turkish-tv-schedule-badges' ),
	);
}

/**
 * Sanitizes a locale code against the strict allowlist (en, tr, ar).
 *
 * @param mixed $locale Raw locale input.
 * @return string Validated locale code.
 */
function diziluma_sanitize_locale( $locale ) {
	if ( ! is_scalar( $locale ) ) {
		return 'en';
	}

	$clean   = strtolower( trim( (string) $locale ) );
	$allowed = array( 'en', 'tr', 'ar' );

	return in_array( $clean, $allowed, true ) ? $clean : 'en';
}

/**
 * Sanitizes and clamps iframe height to the allowed 320..1200 pixel range.
 *
 * @param mixed $height Raw height input.
 * @return int Clamped height in pixels.
 */
function diziluma_sanitize_height( $height ) {
	if ( ! is_scalar( $height ) || '' === trim( (string) $height ) ) {
		return 520;
	}

	$parsed = absint( $height );
	if ( 0 === $parsed ) {
		return 520;
	}

	return max( 320, min( 1200, $parsed ) );
}

/**
 * Strictly validates a DiziLuma series slug.
 *
 * @param mixed $slug Raw series slug.
 * @return string Validated slug, or empty string if invalid.
 */
function diziluma_sanitize_slug( $slug ) {
	if ( ! is_scalar( $slug ) ) {
		return '';
	}

	$clean = strtolower( trim( (string) $slug ) );
	if ( '' === $clean || strlen( $clean ) > 160 ) {
		return '';
	}

	if ( 1 !== preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $clean ) ) {
		return '';
	}

	return $clean;
}

/**
 * Sanitizes a badge style against the strict allowlist.
 *
 * @param mixed $style Raw badge style input.
 * @return string Validated badge style.
 */
function diziluma_sanitize_badge_style( $style ) {
	if ( ! is_scalar( $style ) ) {
		return 'series';
	}

	$clean   = strtolower( trim( (string) $style ) );
	$allowed = array( 'series', 'episodes', 'subs', 'network', 'stream' );

	return in_array( $clean, $allowed, true ) ? $clean : 'series';
}

/**
 * Sanitizes a boolean-like attribute value (strictly opt-in, defaults to false).
 *
 * @param mixed $value Raw boolean input.
 * @return bool
 */
function diziluma_sanitize_bool( $value ) {
	if ( is_bool( $value ) ) {
		return $value;
	}

	if ( ! is_scalar( $value ) ) {
		return false;
	}

	$clean = strtolower( trim( (string) $value ) );

	return in_array( $clean, array( '1', 'true', 'yes', 'on' ), true );
}

/**
 * Returns the strict wp_kses allowlist for calendar embed output.
 *
 * @return array<string, array<string, bool>>
 */
function diziluma_get_allowed_embed_html() {
	return array(
		'div'    => array(
			'class' => true,
			'dir'   => true,
		),
		'iframe' => array(
			'class'          => true,
			'src'            => true,
			'title'          => true,
			'width'          => true,
			'height'         => true,
			'loading'        => true,
			'referrerpolicy' => true,
			'sandbox'        => true,
		),
		'p'      => array(
			'class' => true,
		),
		'a'      => array(
			'class'  => true,
			'href'   => true,
			'target' => true,
			'rel'    => true,
		),
	);
}

/**
 * Registers the lightweight front-end stylesheet for calendar embeds and badges.
 *
 * @return void
 */
function diziluma_register_embed_styles() {
	wp_register_style(
		'diziluma-turkish-tv-schedule-badges',
		plugins_url( 'assets/css/diziluma-embed.css', __FILE__ ),
		array(),
		DIZILUMA_TV_SCHEDULE_VERSION
	);
}
add_action( 'wp_enqueue_scripts', 'diziluma_register_embed_styles' );

/**
 * Enqueues the plugin stylesheet on demand when a shortcode or widget renders.
 *
 * @return void
 */
function diziluma_enqueue_embed_styles() {
	if ( ! wp_style_is( 'diziluma-turkish-tv-schedule-badges', 'registered' ) ) {
		diziluma_register_embed_styles();
	}

	wp_enqueue_style( 'diziluma-turkish-tv-schedule-badges' );
}

/**
 * Renders the responsive sandboxed Turkish TV broadcast calendar embed.
 *
 * Uses the frame-allowed DiziLuma calendar widget endpoint (/api/widget/calendar)
 * with strict iframe sandboxing, lazy loading, and opt-in attribution.
 *
 * @param array<string, mixed> $args Embed configuration options.
 * @return string Escaped HTML markup.
 */
function diziluma_render_calendar_embed( $args = array() ) {
	diziluma_enqueue_embed_styles();

	$locale           = diziluma_sanitize_locale( isset( $args['locale'] ) ? $args['locale'] : 'en' );
	$height           = diziluma_sanitize_height( isset( $args['height'] ) ? $args['height'] : 520 );
	$show_attribution = diziluma_sanitize_bool( isset( $args['attribution'] ) ? $args['attribution'] : false );

	$custom_title = ( isset( $args['title'] ) && is_scalar( $args['title'] ) )
		? sanitize_text_field( (string) $args['title'] )
		: '';

	if ( '' !== $custom_title ) {
		$iframe_title = $custom_title;
	} else {
		$iframe_title = __( 'DiziLuma Turkish TV Weekly Broadcast Schedule', 'diziluma-turkish-tv-schedule-badges' );
	}

	$iframe_url   = add_query_arg( 'locale', $locale, DIZILUMA_TV_SCHEDULE_ORIGIN . '/api/widget/calendar' );
	$calendar_url = sprintf( '%s/%s/calendar', DIZILUMA_TV_SCHEDULE_ORIGIN, $locale );
	$direction    = ( 'ar' === $locale ) ? 'rtl' : 'ltr';

	$html = sprintf(
		'<div class="diziluma-calendar-wrap" dir="%1$s"><iframe class="diziluma-calendar-iframe" src="%2$s" title="%3$s" width="100%%" height="%4$s" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" sandbox="allow-popups allow-popups-to-escape-sandbox"></iframe>',
		esc_attr( $direction ),
		esc_url( $iframe_url ),
		esc_attr( $iframe_title ),
		esc_attr( (string) $height )
	);

	if ( $show_attribution ) {
		$html .= sprintf(
			'<p class="diziluma-calendar-credit"><a href="%1$s" target="_blank" rel="noopener">%2$s</a></p>',
			esc_url( $calendar_url ),
			esc_html__( 'Powered by DiziLuma — Turkish TV Broadcast Calendar', 'diziluma-turkish-tv-schedule-badges' )
		);
	}

	$html .= '</div>';

	return $html;
}

/**
 * Shortcode handler for [diziluma_calendar].
 *
 * Example: [diziluma_calendar locale="en" height="520"]
 * Optional opt-in attribution: [diziluma_calendar locale="en" height="520" attribution="true"]
 *
 * @param array<string, mixed>|string $atts Shortcode attributes.
 * @return string Escaped HTML markup.
 */
function diziluma_calendar_shortcode( $atts = array() ) {
	$atts = shortcode_atts(
		array(
			'locale'      => 'en',
			'height'      => 520,
			'title'       => '',
			'attribution' => 'false',
			'show_credit' => 'false',
		),
		$atts,
		'diziluma_calendar'
	);

	$show_attribution = diziluma_sanitize_bool( $atts['attribution'] ) || diziluma_sanitize_bool( $atts['show_credit'] );

	return diziluma_render_calendar_embed(
		array(
			'locale'      => $atts['locale'],
			'height'      => $atts['height'],
			'title'       => $atts['title'],
			'attribution' => $show_attribution,
		)
	);
}

/**
 * Shortcode handler for [diziluma_badge].
 *
 * Example: [diziluma_badge slug="uzak-sehir" style="episodes" locale="en"]
 *
 * @param array<string, mixed>|string $atts Shortcode attributes.
 * @return string Escaped HTML markup, or empty string if slug is missing or invalid.
 */
function diziluma_badge_shortcode( $atts = array() ) {
	$atts = shortcode_atts(
		array(
			'slug'   => '',
			'style'  => 'series',
			'locale' => 'en',
			'alt'    => '',
		),
		$atts,
		'diziluma_badge'
	);

	$slug = diziluma_sanitize_slug( $atts['slug'] );
	if ( '' === $slug ) {
		return '';
	}

	diziluma_enqueue_embed_styles();

	$style  = diziluma_sanitize_badge_style( $atts['style'] );
	$locale = diziluma_sanitize_locale( $atts['locale'] );

	$custom_alt = is_scalar( $atts['alt'] ) ? sanitize_text_field( (string) $atts['alt'] ) : '';
	if ( '' !== $custom_alt ) {
		$alt_text = $custom_alt;
	} else {
		$readable_title = ucwords( str_replace( '-', ' ', $slug ) );
		/* translators: %s: Turkish TV series title derived from its URL slug. */
		$alt_text = sprintf( __( '%s — DiziLuma Turkish TV Series Badge', 'diziluma-turkish-tv-schedule-badges' ), $readable_title );
	}

	$target_url = sprintf( '%s/%s/sources/%s', DIZILUMA_TV_SCHEDULE_ORIGIN, $locale, rawurlencode( $slug ) );
	$badge_url  = add_query_arg(
		'style',
		$style,
		sprintf( '%s/api/badge/%s', DIZILUMA_TV_SCHEDULE_ORIGIN, rawurlencode( $slug ) )
	);

	return sprintf(
		'<a class="diziluma-badge-link" href="%1$s" target="_blank" rel="noopener"><img class="diziluma-badge-img" src="%2$s" alt="%3$s" loading="lazy" decoding="async" /></a>',
		esc_url( $target_url ),
		esc_url( $badge_url ),
		esc_attr( $alt_text )
	);
}

/**
 * Registers the plugin shortcodes.
 *
 * @return void
 */
function diziluma_register_shortcodes() {
	add_shortcode( 'diziluma_calendar', 'diziluma_calendar_shortcode' );
	add_shortcode( 'diziluma_badge', 'diziluma_badge_shortcode' );
}
add_action( 'init', 'diziluma_register_shortcodes' );

/**
 * Classic Sidebar Widget displaying the DiziLuma Turkish TV weekly broadcast schedule.
 */
class DiziLuma_Schedule_Widget extends WP_Widget {

	/**
	 * Sets up the widget name and options.
	 */
	public function __construct() {
		parent::__construct(
			'diziluma_schedule_widget',
			esc_html__( 'DiziLuma Turkish TV Schedule', 'diziluma-turkish-tv-schedule-badges' ),
			array(
				'description'                 => esc_html__( 'Displays the live DiziLuma Turkish TV weekly broadcast schedule in a responsive sandboxed iframe.', 'diziluma-turkish-tv-schedule-badges' ),
				'customize_selective_refresh' => true,
			)
		);
	}

	/**
	 * Outputs the widget content on the front end.
	 *
	 * @param array<string, mixed> $args     Display arguments including before_title, after_title, before_widget, and after_widget.
	 * @param array<string, mixed> $instance Settings for the current widget instance.
	 * @return void
	 */
	public function widget( $args, $instance ) {
		$title            = isset( $instance['title'] ) ? sanitize_text_field( (string) $instance['title'] ) : '';
		$locale           = diziluma_sanitize_locale( isset( $instance['locale'] ) ? $instance['locale'] : 'en' );
		$height           = diziluma_sanitize_height( isset( $instance['height'] ) ? $instance['height'] : 520 );
		$show_attribution = diziluma_sanitize_bool( isset( $instance['show_attribution'] ) ? $instance['show_attribution'] : false );

		$before_widget = isset( $args['before_widget'] ) ? (string) $args['before_widget'] : '';
		$after_widget  = isset( $args['after_widget'] ) ? (string) $args['after_widget'] : '';
		$before_title  = isset( $args['before_title'] ) ? (string) $args['before_title'] : '';
		$after_title   = isset( $args['after_title'] ) ? (string) $args['after_title'] : '';

		echo wp_kses_post( $before_widget );

		if ( '' !== $title ) {
			/** This filter is documented in wp-includes/widgets/class-wp-widget-pages.php */
			$filtered_title = apply_filters( 'widget_title', $title, $instance, $this->id_base );
			if ( '' !== $filtered_title ) {
				echo wp_kses_post( $before_title ) . esc_html( $filtered_title ) . wp_kses_post( $after_title );
			}
		}

		echo wp_kses(
			diziluma_render_calendar_embed(
				array(
					'locale'      => $locale,
					'height'      => $height,
					'attribution' => $show_attribution,
				)
			),
			diziluma_get_allowed_embed_html()
		);

		echo wp_kses_post( $after_widget );
	}

	/**
	 * Outputs the settings form in the Widgets admin screen.
	 *
	 * @param array<string, mixed> $instance Current widget settings.
	 * @return void
	 */
	public function form( $instance ) {
		$title            = isset( $instance['title'] ) ? sanitize_text_field( (string) $instance['title'] ) : '';
		$locale           = diziluma_sanitize_locale( isset( $instance['locale'] ) ? $instance['locale'] : 'en' );
		$height           = diziluma_sanitize_height( isset( $instance['height'] ) ? $instance['height'] : 520 );
		$show_attribution = diziluma_sanitize_bool( isset( $instance['show_attribution'] ) ? $instance['show_attribution'] : false );
		$locales          = diziluma_get_supported_locales();
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>">
				<?php esc_html_e( 'Title:', 'diziluma-turkish-tv-schedule-badges' ); ?>
			</label>
			<input
				class="widefat"
				id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>"
				type="text"
				value="<?php echo esc_attr( $title ); ?>"
			/>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'locale' ) ); ?>">
				<?php esc_html_e( 'Schedule Language:', 'diziluma-turkish-tv-schedule-badges' ); ?>
			</label>
			<select
				class="widefat"
				id="<?php echo esc_attr( $this->get_field_id( 'locale' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'locale' ) ); ?>"
			>
				<?php foreach ( $locales as $code => $label ) : ?>
					<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $locale, $code ); ?>>
						<?php echo esc_html( $label ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'height' ) ); ?>">
				<?php esc_html_e( 'Height (px, 320–1200):', 'diziluma-turkish-tv-schedule-badges' ); ?>
			</label>
			<input
				class="small-text"
				id="<?php echo esc_attr( $this->get_field_id( 'height' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'height' ) ); ?>"
				type="number"
				min="320"
				max="1200"
				step="10"
				value="<?php echo esc_attr( (string) $height ); ?>"
			/>
		</p>
		<p>
			<input
				class="checkbox"
				type="checkbox"
				id="<?php echo esc_attr( $this->get_field_id( 'show_attribution' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'show_attribution' ) ); ?>"
				value="1"
				<?php checked( $show_attribution, true ); ?>
			/>
			<label for="<?php echo esc_attr( $this->get_field_id( 'show_attribution' ) ); ?>">
				<?php esc_html_e( 'Show optional attribution link to DiziLuma calendar', 'diziluma-turkish-tv-schedule-badges' ); ?>
			</label>
		</p>
		<?php
	}

	/**
	 * Sanitizes widget form values as they are saved.
	 *
	 * @param array<string, mixed> $new_instance Values just sent to be saved.
	 * @param array<string, mixed> $old_instance Previously saved values from database.
	 * @return array<string, mixed> Sanitized settings to save.
	 */
	public function update( $new_instance, $old_instance ) {
		$instance                     = array();
		$instance['title']            = isset( $new_instance['title'] ) ? sanitize_text_field( (string) $new_instance['title'] ) : '';
		$instance['locale']           = diziluma_sanitize_locale( isset( $new_instance['locale'] ) ? $new_instance['locale'] : 'en' );
		$instance['height']           = diziluma_sanitize_height( isset( $new_instance['height'] ) ? $new_instance['height'] : 520 );
		$instance['show_attribution'] = ! empty( $new_instance['show_attribution'] ) ? 1 : 0;

		return $instance;
	}
}

/**
 * Registers the DiziLuma Turkish TV Schedule sidebar widget.
 *
 * @return void
 */
function diziluma_register_widgets() {
	register_widget( 'DiziLuma_Schedule_Widget' );
}
add_action( 'widgets_init', 'diziluma_register_widgets' );
