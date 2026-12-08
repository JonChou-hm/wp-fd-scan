<?php
/**
 * Shared rendering, asset loading, shortcode and block registration.
 *
 * The classic widget, the [vaeret] shortcode and the "Været" block all render
 * through vaeret_render_widget(), so they look and behave the same everywhere.
 *
 * @package Været
 * @since   2.0.0
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Default settings for a widget.
 *
 * @return array
 */
function vaeret_default_settings() {
	return array(
		'city'        => 'Oslo',
		'country'     => 'Norway',
		'language'    => 'norwegian',
		'days'        => 5,
		'showCurrent' => true,
		'showDetails' => true,
		'showSun'     => true,
		'theme'       => 'auto',
		'unit'        => 'c',
		'width'       => 'full',
		'title'       => '',
		'background'  => '',
		'textColor'   => '',
	);
}

/**
 * Return a #rrggbb / #rgb colour or an empty string.
 *
 * sanitize_hex_color() is not loaded on the front end of older WordPress
 * versions, so this plugin uses its own check.
 *
 * @param string $color Raw colour.
 * @return string
 */
function vaeret_sanitize_color( $color ) {
	$color = trim( (string) $color );
	if ( preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', $color ) ) {
		return strtolower( $color );
	}
	return '';
}

/**
 * Interpret the many "on" values that old widget settings and shortcodes use.
 *
 * @param mixed $value Raw value.
 * @return bool
 */
function vaeret_to_bool( $value ) {
	if ( is_bool( $value ) ) {
		return $value;
	}
	$value = strtolower( trim( (string) $value ) );
	return in_array( $value, array( '1', 'on', 'yes', 'true' ), true );
}

/**
 * Validate and normalise a settings array.
 *
 * @param array $raw Raw settings (widget instance, shortcode atts or block attributes).
 * @return array
 */
function vaeret_sanitize_settings( $raw ) {
	$defaults = vaeret_default_settings();
	$raw      = is_array( $raw ) ? $raw : array();
	$s        = array();

	$s['city']    = isset( $raw['city'] ) && '' !== trim( $raw['city'] ) ? sanitize_text_field( $raw['city'] ) : $defaults['city'];
	$s['country'] = isset( $raw['country'] ) ? sanitize_text_field( $raw['country'] ) : $defaults['country'];
	$s['title']   = isset( $raw['title'] ) ? sanitize_text_field( $raw['title'] ) : '';

	$s['language'] = isset( $raw['language'] ) && in_array( $raw['language'], array( 'norwegian', 'english' ), true ) ? $raw['language'] : $defaults['language'];
	$s['theme']    = isset( $raw['theme'] ) && in_array( $raw['theme'], array( 'auto', 'light', 'dark', 'custom' ), true ) ? $raw['theme'] : $defaults['theme'];
	$s['unit']     = isset( $raw['unit'] ) && in_array( $raw['unit'], array( 'c', 'f' ), true ) ? $raw['unit'] : $defaults['unit'];
	$s['width']    = isset( $raw['width'] ) && in_array( $raw['width'], array( 'full', 'tight' ), true ) ? $raw['width'] : $defaults['width'];

	$days      = isset( $raw['days'] ) ? (int) $raw['days'] : $defaults['days'];
	$s['days'] = max( 0, min( 7, $days ) );

	foreach ( array( 'showCurrent', 'showDetails', 'showSun' ) as $key ) {
		$s[ $key ] = isset( $raw[ $key ] ) ? vaeret_to_bool( $raw[ $key ] ) : $defaults[ $key ];
	}

	$s['background'] = isset( $raw['background'] ) ? vaeret_sanitize_color( $raw['background'] ) : '';
	$s['textColor']  = isset( $raw['textColor'] ) ? vaeret_sanitize_color( $raw['textColor'] ) : '';

	return $s;
}

/**
 * Register the front-end script and style (front end and editor).
 */
function vaeret_register_assets() {
	$base = plugin_dir_url( dirname( __FILE__ ) ) . 'public/';
	wp_register_style( 'vaeret-widget', $base . 'css/vaeret-public.css', array(), VAERET_VERSION, 'all' );
	wp_register_script( 'vaeret-widget', $base . 'js/vaeret-public.js', array(), VAERET_VERSION, true );
}
add_action( 'init', 'vaeret_register_assets', 5 );

/**
 * Enqueue the assets.
 */
function vaeret_enqueue_assets() {
	if ( ! wp_script_is( 'vaeret-widget', 'registered' ) ) {
		vaeret_register_assets();
	}
	wp_enqueue_style( 'vaeret-widget' );
	wp_enqueue_script( 'vaeret-widget' );
}

/**
 * Load the stylesheet in <head> when we already know the page shows a weather
 * widget. vaeret_render_widget() also enqueues as a fallback, so page builders,
 * template parts and widgets added by other means still work.
 */
function vaeret_maybe_enqueue_assets() {
	if ( is_admin() ) {
		return;
	}

	$needed = false;

	if ( function_exists( 'is_active_widget' ) && is_active_widget( false, false, 'vaeret_widget', true ) ) {
		$needed = true;
	}

	if ( ! $needed && is_singular() ) {
		$post = get_post();
		if ( $post ) {
			if ( function_exists( 'has_shortcode' ) && has_shortcode( $post->post_content, 'vaeret' ) ) {
				$needed = true;
			} elseif ( function_exists( 'has_block' ) && has_block( 'vaeret/widget', $post ) ) {
				$needed = true;
			}
		}
	}

	if ( $needed ) {
		vaeret_enqueue_assets();
	}
}

/**
 * Build the widget's HTML. The forecast itself is fetched in the browser by
 * public/js/vaeret-public.js, which fills in this container.
 *
 * @param array $settings Raw settings.
 * @return string
 */
function vaeret_render_widget( $settings ) {
	$s = vaeret_sanitize_settings( $settings );

	vaeret_enqueue_assets();

	$is_english = ( 'english' === $s['language'] );
	$label      = $s['title'] ? $s['title'] : sprintf( $is_english ? 'Weather in %s' : 'Været i %s', $s['city'] );

	$data = array(
		'city'     => $s['city'],
		'country'  => $s['country'],
		'language' => $s['language'],
		'days'     => (string) $s['days'],
		'current'  => $s['showCurrent'] ? '1' : '0',
		'details'  => $s['showDetails'] ? '1' : '0',
		'sun'      => $s['showSun'] ? '1' : '0',
		'theme'    => $s['theme'],
		'unit'     => $s['unit'],
		'title'    => $s['title'],
		'bg'       => $s['background'],
		'text'     => $s['textColor'],
		// Lets the script load the stylesheet itself when an optimiser removed it.
		'css'      => plugin_dir_url( dirname( __FILE__ ) ) . 'public/css/vaeret-public.css?ver=' . VAERET_VERSION,
	);

	$attrs = '';
	foreach ( $data as $key => $value ) {
		$attrs .= sprintf( ' data-%s="%s"', $key, esc_attr( $value ) );
	}

	$classes = 'vaeret-w vaeret-w--' . $s['width'] . ' vaeret-w--theme-' . $s['theme'];

	ob_start();
	?>
	<div class="<?php echo esc_attr( $classes ); ?>"<?php echo $attrs; // Each value escaped above. ?> role="region" aria-label="<?php echo esc_attr( $label ); ?>">
		<div class="vaeret-w__card vaeret-w__card--loading" aria-busy="true">
			<div class="vaeret-w__skeleton vaeret-w__skeleton--title"></div>
			<div class="vaeret-w__skeleton vaeret-w__skeleton--hero"></div>
			<div class="vaeret-w__skeleton vaeret-w__skeleton--row"></div>
			<noscript><p class="vaeret-w__noscript"><?php echo esc_html( $label ); ?></p></noscript>
		</div>
		<div class="vaeret-w__credit">
			<?php echo esc_html( $is_english ? 'Powered by' : 'Data fra' ); ?>
			<a href="https://www.vaeret1.com" target="_blank" rel="noopener">Vaeret1.com</a>
		</div>
	</div>
	<?php
	return trim( ob_get_clean() );
}

/**
 * [vaeret] shortcode. Works in the classic editor, block editor (Shortcode
 * block), text widgets and page builders such as Elementor, Divi and
 * Beaver Builder.
 *
 * Accepts the 2.0 options (current, details, sun, theme, unit, width, bg,
 * color, title) and the 1.0 options (show_current, show_wind, show_sunrise,
 * background_color, text_color, widget_width), so existing shortcodes keep
 * working.
 *
 * Example: [vaeret city="Bergen" country="Norway" days="5" theme="dark"]
 *
 * @param array $atts Shortcode attributes.
 * @return string
 */
function vaeret_shortcode( $atts ) {
	$atts     = is_array( $atts ) ? $atts : array();
	$defaults = vaeret_default_settings();
	$global   = get_option( 'vaeret_global_settings', array() ); // Set by 1.0 sites, if at all.
	$global   = is_array( $global ) ? $global : array();

	$pick = function ( $new, $old, $fallback ) use ( $atts ) {
		if ( isset( $atts[ $new ] ) ) {
			return $atts[ $new ];
		}
		if ( $old && isset( $atts[ $old ] ) ) {
			return $atts[ $old ];
		}
		return $fallback;
	};

	$bg    = $pick( 'bg', 'background_color', '' );
	$color = $pick( 'color', 'text_color', '' );
	$theme = $pick( 'theme', '', '' );
	if ( '' === $theme ) {
		$theme = vaeret_sanitize_color( $bg ) && ! vaeret_is_legacy_default_bg( $bg ) ? 'custom' : 'auto';
	}
	$width = $pick( 'width', 'widget_width', 'full' );

	return vaeret_render_widget(
		array(
			'city'        => $pick( 'city', '', isset( $global['city'] ) ? $global['city'] : $defaults['city'] ),
			'country'     => $pick( 'country', '', isset( $global['country'] ) ? $global['country'] : $defaults['country'] ),
			'language'    => $pick( 'language', '', isset( $global['language'] ) ? $global['language'] : $defaults['language'] ),
			'days'        => $pick( 'days', '', isset( $global['days'] ) ? $global['days'] : $defaults['days'] ),
			'showCurrent' => $pick( 'current', 'show_current', 'yes' ),
			'showDetails' => $pick( 'details', 'show_wind', isset( $atts['show_current'] ) ? 'no' : 'yes' ),
			'showSun'     => $pick( 'sun', 'show_sunrise', isset( $atts['show_current'] ) ? 'no' : 'yes' ),
			'theme'       => $theme,
			'unit'        => $pick( 'unit', '', 'c' ),
			'width'       => 'tight' === $width ? 'tight' : 'full',
			'title'       => $pick( 'title', '', '' ),
			'background'  => vaeret_is_legacy_default_bg( $bg ) ? '' : $bg,
			'textColor'   => $color,
		)
	);
}
add_shortcode( 'vaeret', 'vaeret_shortcode' );

/**
 * Whether a background is one of the defaults 1.0 stored when the user never
 * picked a colour.
 *
 * @param string $bg Background value.
 * @return bool
 */
function vaeret_is_legacy_default_bg( $bg ) {
	$bg = strtolower( trim( (string) $bg ) );
	return '' === $bg || '#becffb' === $bg || '#eff3ff' === $bg || 0 === strpos( $bg, 'linear-gradient' );
}

/**
 * Register the "Været" block (WordPress 5.8+). Older sites keep the classic
 * widget and the shortcode. The block name vaeret/widget is unchanged from 1.0.
 */
function vaeret_register_block() {
	if ( ! function_exists( 'register_block_type' ) || version_compare( get_bloginfo( 'version' ), '5.8', '<' ) ) {
		return;
	}

	register_block_type(
		dirname( dirname( __FILE__ ) ) . '/blocks/vaeret',
		array(
			'render_callback' => 'vaeret_render_block',
		)
	);
}
add_action( 'init', 'vaeret_register_block' );

/**
 * Block render callback. The block keeps the attribute names it had in 1.0
 * (showWind, showSunrise, widgetWidth, backgroundColor...), so blocks saved
 * by 1.0 render with their own settings.
 *
 * @param array $a Block attributes.
 * @return string
 */
function vaeret_render_block( $a ) {
	$a     = is_array( $a ) ? $a : array();
	$bg    = isset( $a['backgroundColor'] ) ? $a['backgroundColor'] : '';
	$theme = isset( $a['theme'] ) ? $a['theme'] : '';
	if ( '' === $theme ) {
		$theme = vaeret_sanitize_color( $bg ) && ! vaeret_is_legacy_default_bg( $bg ) ? 'custom' : 'auto';
	}

	$html = vaeret_render_widget(
		array(
			'city'        => isset( $a['city'] ) ? $a['city'] : '',
			'country'     => isset( $a['country'] ) ? $a['country'] : 'Norway',
			'language'    => isset( $a['language'] ) ? $a['language'] : 'norwegian',
			'days'        => isset( $a['days'] ) ? $a['days'] : 3,
			'showCurrent' => isset( $a['showCurrent'] ) ? $a['showCurrent'] : 'on',
			'showDetails' => isset( $a['showWind'] ) ? $a['showWind'] : '',
			'showSun'     => isset( $a['showSunrise'] ) ? $a['showSunrise'] : '',
			'theme'       => $theme,
			'unit'        => isset( $a['unit'] ) ? $a['unit'] : 'c',
			'width'       => ( isset( $a['widgetWidth'] ) && 'tight' === $a['widgetWidth'] ) ? 'tight' : 'full',
			'title'       => isset( $a['title'] ) ? $a['title'] : '',
			'background'  => vaeret_is_legacy_default_bg( $bg ) ? '' : $bg,
			'textColor'   => isset( $a['textColor'] ) ? $a['textColor'] : '',
		)
	);

	if ( function_exists( 'get_block_wrapper_attributes' ) ) {
		return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), $html );
	}
	return $html;
}

/**
 * Whether the current admin screen edits classic widgets.
 *
 * @return bool
 */
function vaeret_is_widget_admin_screen() {
	global $pagenow;
	return in_array( $pagenow, array( 'widgets.php', 'customize.php' ), true );
}
