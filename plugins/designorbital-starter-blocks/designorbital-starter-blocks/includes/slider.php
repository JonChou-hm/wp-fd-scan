<?php
/**
 * The Slider block's settings, the Swiper options built from them, its markup
 * and its front-end assets: one slide at a time. Other code can add its own
 * settings, Swiper options, icons, styles and layouts through the filters
 * below.
 *
 * The settings list must match src/shared/slider/settings.js.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the places on a slide where controls can sit, as the block
 * editor's alignment matrix names them. The center is left out, so controls
 * never cover the middle of a slide. On right-to-left sites left and right
 * swap sides.
 *
 * @return string[] Placements.
 */
function dosb_slider_placements() {
	return array( 'top left', 'top center', 'top right', 'center left', 'center right', 'bottom left', 'bottom center', 'bottom right' );
}

/**
 * Returns the settings that take one value, with their defaults and limits.
 *
 * A choice lists its `values`. An `int` with a null default is optional: it
 * is saved only when set, and the stylesheet supplies the default.
 *
 * @return array[] Fields, keyed by setting name.
 */
function dosb_slider_fields() {
	$fields = array(
		'effect'                  => array(
			'type'    => 'choice',
			'default' => 'slide',
			'values'  => array( 'slide' ),
		),
		'speed'                   => array(
			'type'    => 'int',
			'default' => 500,
			'min'     => 100,
			'max'     => 5000,
		),
		'end'                     => array(
			'type'    => 'choice',
			'default' => 'rewind',
			'values'  => array( 'rewind', 'loop', 'stop' ),
		),
		'touch'                   => array(
			'type'    => 'bool',
			'default' => true,
		),
		'autoHeight'              => array(
			'type'    => 'bool',
			'default' => false,
		),
		'fillHeight'              => array(
			'type'    => 'bool',
			'default' => false,
		),
		'autoplay'                => array(
			'type'    => 'bool',
			'default' => false,
		),
		'delay'                   => array(
			'type'    => 'int',
			'default' => 5000,
			'min'     => 1000,
			'max'     => 20000,
		),
		'pauseOnHover'            => array(
			'type'    => 'bool',
			'default' => true,
		),
		'pauseButton'             => array(
			'type'    => 'bool',
			'default' => true,
		),
		'arrows'                  => array(
			'type'    => 'bool',
			'default' => true,
		),
		'arrowsPosition'          => array(
			'type'    => 'choice',
			'default' => 'sides',
			'values'  => array( 'sides', 'outside', 'bottom' ),
		),
		'arrowsHover'             => array(
			'type'    => 'bool',
			'default' => false,
		),
		'arrowsAlign'             => array(
			'type'    => 'choice',
			'default' => 'center',
			'values'  => array( 'center', 'top', 'bottom' ),
		),
		'arrowsOffsetX'           => array(
			'type'    => 'int',
			'default' => null,
			'min'     => 0,
			'max'     => 200,
		),
		'arrowsOffsetY'           => array(
			'type'    => 'int',
			'default' => null,
			'min'     => 0,
			'max'     => 200,
		),
		'arrowIcon'               => array(
			'type'    => 'choice',
			'default' => 'chevron',
			'values'  => array( 'chevron' ),
		),
		'arrowSize'               => array(
			'type'    => 'int',
			'default' => 44,
			'min'     => 24,
			'max'     => 96,
		),
		'showPagination'          => array(
			'type'    => 'bool',
			'default' => true,
		),
		'pagination'              => array(
			'type'    => 'choice',
			'default' => 'dots',
			'values'  => array( 'dots', 'none' ),
		),
		'paginationPosition'      => array(
			'type'    => 'choice',
			'default' => 'below',
			'values'  => array( 'below', 'overlay' ),
		),
		'paginationPlacement'     => array(
			'type'    => 'choice',
			'default' => 'bottom center',
			'values'  => dosb_slider_placements(),
		),
		'paginationAlign'         => array(
			'type'    => 'choice',
			'default' => 'center',
			'values'  => array( 'center', 'start', 'end' ),
		),
		'paginationOffsetX'       => array(
			'type'    => 'int',
			'default' => null,
			'min'     => 0,
			'max'     => 200,
		),
		'paginationOffsetY'       => array(
			'type'    => 'int',
			'default' => null,
			'min'     => 0,
			'max'     => 200,
		),
		'dotStyle'                => array(
			'type'    => 'choice',
			'default' => 'pill',
			'values'  => array( 'pill', 'dots' ),
		),
		'dotSize'                 => array(
			'type'    => 'int',
			'default' => null,
			'min'     => 6,
			'max'     => 16,
		),
		'dotGap'                  => array(
			'type'    => 'int',
			'default' => null,
			'min'     => 0,
			'max'     => 40,
		),
		'paginationDirection'     => array(
			'type'    => 'choice',
			'default' => 'horizontal',
			'values'  => array( 'horizontal', 'vertical' ),
		),
		'arrowColor'              => array(
			'type'    => 'color',
			'default' => '',
		),
		'arrowBackground'         => array(
			'type'    => 'color',
			'default' => '',
		),
		'paginationColor'         => array(
			'type'    => 'color',
			'default' => '',
		),
		'paginationInactiveColor' => array(
			'type'    => 'color',
			'default' => '',
		),
	);

	/**
	 * Filters the slider settings.
	 *
	 * @param array[] $fields Fields, keyed by setting name.
	 */
	return apply_filters( 'dosb_slider_fields', $fields );
}

/**
 * Returns a color that is safe in an inline style, or an empty string.
 *
 * @param mixed $value Saved color.
 * @return string Color.
 */
function dosb_slider_color( $value ) {
	if ( ! is_string( $value ) ) {
		return '';
	}

	$value = trim( $value );

	if ( 'transparent' === $value || preg_match( '/^#[0-9a-f]{3,8}\z/i', $value ) || preg_match( '/^(rgb|rgba|hsl|hsla)\([0-9.,%\s\/-]+\)\z/i', $value ) ) {
		return $value;
	}

	return '';
}

/**
 * Returns the saved settings checked, with defaults for anything missing.
 *
 * A value the known options do not allow falls back to its default.
 *
 * @param mixed $saved Saved settings.
 * @return array Clean settings.
 */
function dosb_slider_sanitize( $saved ) {
	$saved = is_array( $saved ) ? $saved : array();
	$clean = array();

	// One spacing became a side (X) and a top/bottom (Y) distance; an older
	// saved spacing fills both. Must match LEGACY in settings.js.
	foreach ( array( 'arrows', 'pagination' ) as $part ) {
		if ( isset( $saved[ $part . 'Spacing' ] ) ) {
			$saved += array(
				$part . 'OffsetX' => $saved[ $part . 'Spacing' ],
				$part . 'OffsetY' => $saved[ $part . 'Spacing' ],
			);
		}
	}

	foreach ( dosb_slider_fields() as $key => $field ) {
		$value = array_key_exists( $key, $saved ) ? $saved[ $key ] : $field['default'];

		switch ( $field['type'] ) {
			case 'bool':
				$value = is_bool( $value ) ? $value : $field['default'];
				break;

			case 'int':
				$value = is_numeric( $value ) ? max( $field['min'], min( $field['max'], (int) $value ) ) : $field['default'];
				break;

			case 'choice':
				$value = in_array( $value, $field['values'], true ) ? $value : $field['default'];
				break;

			case 'color':
				$value = dosb_slider_color( $value );
				break;
		}

		$clean[ $key ] = $value;
	}

	// The pagination switch. "None" was the older way to hide it.
	if ( 'none' === $clean['pagination'] ) {
		$clean['showPagination'] = false;
	}

	if ( ! $clean['showPagination'] ) {
		$clean['pagination'] = 'none';
	}

	/**
	 * Filters the checked settings.
	 *
	 * @param array $clean Clean settings.
	 * @param array $saved Saved settings.
	 */
	return apply_filters( 'dosb_slider_sanitized', $clean, $saved );
}

/**
 * Returns the Swiper options for the settings.
 *
 * The front-end script adds the arrows, pagination and screen reader texts.
 *
 * @param array $settings Clean settings.
 * @return array Swiper options.
 */
function dosb_slider_swiper_options( $settings ) {
	// One slide at a time, Swiper's default.
	$options = array(
		'speed'          => $settings['speed'],
		'allowTouchMove' => $settings['touch'],
	);

	if ( 'loop' === $settings['end'] ) {
		$options['loop'] = true;
	} elseif ( 'rewind' === $settings['end'] ) {
		$options['rewind'] = true;
	}

	// Filled slides take the height around them, so they never fit their own.
	if ( $settings['autoHeight'] && ! $settings['fillHeight'] ) {
		$options['autoHeight'] = true;
	}

	if ( $settings['autoplay'] ) {
		$options['autoplay'] = array(
			'delay'                => $settings['delay'],
			'pauseOnMouseEnter'    => $settings['pauseOnHover'],
			'disableOnInteraction' => false,
		);
	}

	if ( $settings['arrows'] ) {
		$options['navigation'] = true;
	}

	if ( 'none' !== $settings['pagination'] ) {
		$options['pagination'] = array( 'type' => 'bullets' );
	}

	/**
	 * Filters the Swiper options.
	 *
	 * @param array $options  Swiper options.
	 * @param array $settings Clean settings.
	 */
	return apply_filters( 'dosb_slider_swiper_options', $options, $settings );
}

/**
 * Returns where the arrows, pagination and pause button go: on the slides
 * (`stage`), or in a row above or below them.
 *
 * Each part is a name (`prev`, `next`, `pagination`, `pause`) or a group:
 * an array with `class` and `parts`. A row has `class` and `parts`.
 * Mirrors getSliderLayout() in src/shared/slider/settings.js.
 *
 * @param array $settings Clean settings.
 * @return array Layout: `stage`, `above` and `below` parts, and wrapper `classes`.
 *               While filtering, `corners` lists the slide corners controls take.
 */
function dosb_slider_layout( $settings ) {
	$arrows     = $settings['arrows'];
	$pagination = 'none' !== $settings['pagination'];
	$position   = $settings['paginationPosition'];
	$bottom     = $arrows && 'bottom' === $settings['arrowsPosition'];

	$layout = array(
		'stage'   => array(),
		'above'   => null,
		'below'   => null,
		'corners' => array(),
		'classes' => array(
			'dosb-slider--arrows-' . $settings['arrowsPosition'],
			'dosb-slider--pagination-' . $position,
		),
	);

	if ( $arrows && ! $bottom ) {
		array_push( $layout['stage'], 'prev', 'next' );

		if ( 'center' !== $settings['arrowsAlign'] ) {
			$layout['classes'][] = 'dosb-slider--arrows-align-' . $settings['arrowsAlign'];

			if ( 'sides' === $settings['arrowsPosition'] ) {
				array_push( $layout['corners'], $settings['arrowsAlign'] . ' left', $settings['arrowsAlign'] . ' right' );
			}
		}
	}

	if ( $pagination && 'overlay' === $position ) {
		$layout['stage'][] = 'pagination';

		list( $vertical, $horizontal ) = explode( ' ', $settings['paginationPlacement'] );

		if ( 'bottom' !== $vertical ) {
			$layout['classes'][] = 'dosb-slider--pagination-v-' . $vertical;
		}

		if ( 'center' !== $horizontal ) {
			$layout['classes'][] = 'dosb-slider--pagination-h-' . $horizontal;
		}

		if ( 'dots' === $settings['pagination'] && 'vertical' === $settings['paginationDirection'] ) {
			$layout['classes'][] = 'dosb-slider--pagination-vertical';
		}
	}

	if ( 'dots' === $settings['pagination'] && 'pill' !== $settings['dotStyle'] ) {
		$layout['classes'][] = 'dosb-slider--dots-' . $settings['dotStyle'];
	}

	if ( $pagination && '' !== $settings['paginationInactiveColor'] ) {
		$layout['classes'][] = 'dosb-slider--pagination-inactive-color';
	}

	$in_row = $pagination && 'below' === $position;

	if ( $bottom ) {
		$layout['below'] = array(
			'class' => $in_row ? '' : 'dosb-slider__bar--arrows',
			'parts' => $in_row ? array( 'prev', 'pagination', 'next' ) : array( 'prev', 'next' ),
		);
	} elseif ( $in_row ) {
		$layout['below'] = array(
			'class' => '',
			'parts' => array( 'pagination' ),
		);
	}

	if ( $in_row && 'center' !== $settings['paginationAlign'] ) {
		$layout['below']['class'] = trim( $layout['below']['class'] . ' dosb-slider__bar--' . $settings['paginationAlign'] );
	}

	if ( $settings['autoplay'] && $settings['pauseButton'] ) {
		$layout['stage'][] = 'pause';
	}

	/**
	 * Filters the layout.
	 *
	 * @param array $layout   Layout.
	 * @param array $settings Clean settings.
	 */
	$layout = apply_filters( 'dosb_slider_layout', $layout, $settings );

	// The pause button moves to a free corner.
	if ( in_array( 'pause', $layout['stage'], true ) ) {
		$taken  = $layout['corners'];
		$corner = 'bottom right';

		if ( $pagination && 'overlay' === $position ) {
			$taken[] = $settings['paginationPlacement'];
		}

		foreach ( array( 'bottom right', 'bottom left', 'top right', 'top left' ) as $free ) {
			if ( ! in_array( $free, $taken, true ) ) {
				$corner = $free;
				break;
			}
		}

		if ( 'bottom right' !== $corner ) {
			$layout['classes'][] = 'dosb-slider--pause-' . str_replace( ' ', '-', $corner );
		}
	}

	// Arrows on the slides can wait for the mouse (CSS keeps them on touch screens).
	if ( $settings['arrowsHover'] && dosb_slider_has_arrows_on_slides( $layout, $settings ) ) {
		$layout['classes'][] = 'dosb-slider--arrows-hover';
	}

	// The slider and its slides stretch to the height of the block around it.
	if ( $settings['fillHeight'] ) {
		$layout['classes'][] = 'dosb-slider--fill';
	}

	unset( $layout['corners'] );

	return $layout;
}

/**
 * Whether the arrows sit over the slides: on the stage, and not beside it.
 * Mirrors hasArrowsOnSlides() in src/shared/slider/settings.js.
 *
 * @param array $layout   Layout from dosb_slider_layout().
 * @param array $settings Clean settings.
 * @return bool
 */
function dosb_slider_has_arrows_on_slides( $layout, $settings ) {
	if ( ! $settings['arrows'] || 'outside' === $settings['arrowsPosition'] ) {
		return false;
	}

	foreach ( $layout['stage'] as $part ) {
		if ( 'prev' === $part || ( is_array( $part ) && in_array( 'prev', $part['parts'], true ) ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Returns the wrapper's classes, inline style and options.
 *
 * The per-size variables lay the slides out before Swiper starts, so the page
 * does not jump, and in the editor, where Swiper does not run.
 *
 * @param array $settings Clean settings.
 * @return array Attributes: `class`, `style` and `data-dosb-slider`.
 */
function dosb_slider_wrapper_attributes( $settings ) {
	$layout  = dosb_slider_layout( $settings );
	$classes = array_merge( array( 'dosb-slider' ), $layout['classes'] );
	$styles  = array( '--dosb-slider-arrow-size:' . $settings['arrowSize'] . 'px' );

	$colors = array(
		'arrowColor'              => 'arrow-color',
		'arrowBackground'         => 'arrow-background',
		'paginationColor'         => 'pagination-color',
		'paginationInactiveColor' => 'pagination-inactive-color',
	);

	foreach ( $colors as $key => $name ) {
		if ( '' !== $settings[ $key ] ) {
			$styles[] = '--dosb-slider-' . $name . ':' . $settings[ $key ];
		}
	}

	foreach ( dosb_slider_fields() as $key => $field ) {
		// Optional sizes, such as the distances, become variables when set.
		if ( 'int' === $field['type'] && null === $field['default'] && null !== $settings[ $key ] ) {
			$styles[] = '--dosb-slider-' . strtolower( preg_replace( '/([A-Z])/', '-$1', $key ) ) . ':' . (int) $settings[ $key ] . 'px';
		}
	}

	/**
	 * Filters the wrapper's inline style declarations.
	 *
	 * @param string[] $styles   Declarations.
	 * @param array    $settings Clean settings.
	 */
	$styles = apply_filters( 'dosb_slider_styles', $styles, $settings );

	return array(
		'class'            => implode( ' ', $classes ),
		'style'            => implode( ';', $styles ) . ';',
		'data-dosb-slider' => wp_json_encode( dosb_slider_swiper_options( $settings ) ),
	);
}

/**
 * Returns the SVG of an arrow, pointing to the next slide.
 *
 * Must match the icons in src/shared/slider/icons.js.
 *
 * @param string $icon Icon name.
 * @return string SVG.
 */
function dosb_slider_arrow_svg( $icon ) {
	/**
	 * Filters the arrow icons.
	 *
	 * @param string[] $paths SVG paths, keyed by icon name.
	 */
	$paths = apply_filters(
		'dosb_slider_arrow_paths',
		array(
			'chevron' => '<path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>',
		)
	);

	return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . ( $paths[ $icon ] ?? $paths['chevron'] ) . '</svg>';
}

/**
 * Returns the HTML of the slider's controls, by name.
 *
 * @param array $settings Clean settings.
 * @return string[] HTML, keyed by part name.
 */
function dosb_slider_parts( $settings ) {
	$svg = dosb_slider_arrow_svg( $settings['arrowIcon'] );

	$parts = array(
		'prev'       => sprintf( '<button type="button" class="dosb-slider__arrow dosb-slider__arrow--prev" aria-label="%1$s">%2$s</button>', esc_attr__( 'Previous slide', 'designorbital-starter-blocks' ), $svg ),
		'next'       => sprintf( '<button type="button" class="dosb-slider__arrow dosb-slider__arrow--next" aria-label="%1$s">%2$s</button>', esc_attr__( 'Next slide', 'designorbital-starter-blocks' ), $svg ),
		'pagination' => '<div class="dosb-slider__pagination"></div>',
		'pause'      => sprintf(
			'<button type="button" class="dosb-slider__pause" aria-pressed="false" aria-label="%s"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path class="dosb-slider__pause-icon" d="M8 5v14M16 5v14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/><path class="dosb-slider__play-icon" d="M8 5.5v13l10.5-6.5z" fill="currentColor"/></svg></button>',
			esc_attr__( 'Pause slider', 'designorbital-starter-blocks' )
		),
	);

	/**
	 * Filters the controls' HTML.
	 *
	 * @param string[] $parts    HTML, keyed by part name.
	 * @param array    $settings Clean settings.
	 */
	return apply_filters( 'dosb_slider_parts', $parts, $settings );
}

/**
 * Returns the HTML of a list of layout parts.
 *
 * @param array    $items Part names and groups.
 * @param string[] $parts HTML, keyed by part name.
 * @return string HTML.
 */
function dosb_slider_render_parts( $items, $parts ) {
	$html = '';

	foreach ( $items as $part ) {
		if ( is_array( $part ) ) {
			$html .= '<div class="' . esc_attr( $part['class'] ) . '">' . dosb_slider_render_parts( $part['parts'], $parts ) . '</div>';
		} else {
			$html .= $parts[ $part ] ?? '';
		}
	}

	return $html;
}

/**
 * Returns the slider's markup around the slides.
 *
 * @param string $wrapper_attributes Attributes of the outer element, escaped.
 * @param string $track              The element that holds the slides.
 * @param array  $settings           Clean settings.
 * @return string HTML.
 */
function dosb_slider_markup( $wrapper_attributes, $track, $settings ) {
	$layout = dosb_slider_layout( $settings );
	$parts  = dosb_slider_parts( $settings );

	$row = static function ( $bar, $where ) use ( $parts ) {
		if ( empty( $bar ) ) {
			return '';
		}

		return '<div class="' . esc_attr( trim( 'dosb-slider__bar dosb-slider__bar--' . $where . ' ' . $bar['class'] ) ) . '">' . dosb_slider_render_parts( $bar['parts'], $parts ) . '</div>';
	};

	return '<div ' . $wrapper_attributes . '>'
		. $row( $layout['above'], 'above' )
		. '<div class="dosb-slider__stage"><div class="swiper dosb-slider__viewport">' . $track . '</div>' . dosb_slider_render_parts( $layout['stage'], $parts ) . '</div>'
		. $row( $layout['below'], 'below' )
		. '</div>';
}

/**
 * Registers the front-end script and style shared by every slider.
 *
 * Both load only on pages that show a slider.
 */
function dosb_slider_register_assets() {
	$asset_file = DOSB_DIR . 'build/slider-frontend/index.asset.php';

	if ( ! file_exists( $asset_file ) ) {
		return;
	}

	$asset = require $asset_file;
	$url   = plugin_dir_url( DOSB_FILE ) . 'build/slider-frontend/';

	wp_register_script(
		'dosb-slider',
		$url . 'index.js',
		$asset['dependencies'],
		$asset['version'],
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);

	wp_add_inline_script(
		'dosb-slider',
		'window.dosbSliderI18n = ' . wp_json_encode(
			array(
				'prevSlideMessage'         => __( 'Previous slide', 'designorbital-starter-blocks' ),
				'nextSlideMessage'         => __( 'Next slide', 'designorbital-starter-blocks' ),
				'firstSlideMessage'        => __( 'This is the first slide', 'designorbital-starter-blocks' ),
				'lastSlideMessage'         => __( 'This is the last slide', 'designorbital-starter-blocks' ),
				/* translators: {{index}} is replaced with the slide number. Keep it as is. */
				'paginationBulletMessage'  => __( 'Go to slide {{index}}', 'designorbital-starter-blocks' ),
				/* translators: {{index}} and {{slidesLength}} are replaced with numbers. Keep them as is. */
				'slideLabelMessage'        => __( '{{index}} of {{slidesLength}}', 'designorbital-starter-blocks' ),
				'containerRoleDescription' => __( 'carousel', 'designorbital-starter-blocks' ),
				'itemRoleDescription'      => __( 'slide', 'designorbital-starter-blocks' ),
				'pause'                    => __( 'Pause slider', 'designorbital-starter-blocks' ),
				'play'                     => __( 'Play slider', 'designorbital-starter-blocks' ),
			)
		) . ';',
		'before'
	);

	wp_register_style( 'dosb-slider', $url . 'style-index.css', array(), $asset['version'] );
}
add_action( 'init', 'dosb_slider_register_assets', 5 );
