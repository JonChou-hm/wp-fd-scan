<?php
/**
 * Responsive Columns: columns per row, order and a filled last row for the
 * Columns block, and a width per screen size for each Column.
 *
 * Off by default for every block. Without saved settings, the block gets no
 * class and no CSS, and follows core. Core sets the wrap and mobile widths of
 * Columns with `!important`, so these rules must too; they only ever reach
 * blocks with a value set.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Columns a Reversed order covers. Columns past this keep their place at the end.
 */
define( 'DOSB_RESPONSIVE_COLUMNS_MAX', 12 );

/**
 * Returns the settings and the values each one accepts.
 *
 * Must match the options in src/extensions/responsive-columns/index.js.
 *
 * @return array[] Values, keyed by setting name.
 */
function dosb_responsive_columns_settings() {
	return array(
		'perRow' => array( '1', '2', '3', '4', '5', '6', 'all' ),
		'order'  => array( 'normal', 'reverse' ),
	);
}

/**
 * Returns the class for one value at one screen size.
 *
 * @param string $setting Setting name.
 * @param string $size    Screen size.
 * @param string $value   Setting value.
 * @return string Class name.
 */
function dosb_responsive_columns_class( $setting, $size, $value ) {
	return 'dosb-cols-' . ( 'perRow' === $setting ? 'per-row' : $setting ) . '-' . $size . '-' . $value;
}

/**
 * Registers the attribute on the server.
 *
 * @param array  $args Block type arguments.
 * @param string $name Block name.
 * @return array Block type arguments.
 */
function dosb_responsive_columns_attribute( $args, $name ) {
	if ( 'core/columns' === $name ) {
		$args['attributes']['dosbResponsiveColumns'] = array( 'type' => 'object' );
	}

	if ( 'core/column' === $name ) {
		$args['attributes']['dosbResponsiveWidth'] = array( 'type' => 'object' );
	}

	return $args;
}
add_filter( 'register_block_type_args', 'dosb_responsive_columns_attribute', 10, 2 );

/**
 * Returns the gap of a Columns block without its own Block spacing: the one
 * the theme sets for Columns, else the site's block gap, else core's 2em.
 *
 * @return string CSS value.
 */
function dosb_responsive_columns_default_gap() {
	static $gap = null;

	if ( null === $gap ) {
		$gap = dosb_gap_to_css(
			wp_get_global_styles( array( 'blocks', 'core/columns', 'spacing', 'blockGap' ) ),
			'var(--wp--style--block-gap, 2em)'
		);
	}

	return $gap;
}

/**
 * Tells the editor script the site's breakpoint widths and default gap.
 */
function dosb_responsive_columns_editor_data() {
	wp_add_inline_script(
		'dosb-extension-responsive-columns',
		'window.dosbBreakpoints = ' . wp_json_encode( dosb_get_breakpoints() ) . ';'
		. 'window.dosbColumnsGap = ' . wp_json_encode( dosb_responsive_columns_default_gap() ) . ';',
		'before'
	);
}
add_action( 'enqueue_block_editor_assets', 'dosb_responsive_columns_editor_data', 11 );

/**
 * Returns the rules for one class.
 *
 * The doubled class outranks core's Columns styles. Every rule of a setting
 * has the same weight, so a larger screen size, printed later, wins.
 *
 * @param string $setting    Setting name.
 * @param string $value      Setting value.
 * @param string $class_name Class name.
 * @return string CSS.
 */
function dosb_responsive_columns_rules( $setting, $value, $class_name ) {
	$block  = '.wp-block-columns.wp-block-columns.' . $class_name;
	$column = $block . '>.wp-block-column';

	if ( 'order' === $setting ) {
		if ( 'normal' === $value ) {
			return $column . ':nth-child(n){order:0}';
		}

		$css = '';

		for ( $i = 1; $i <= DOSB_RESPONSIVE_COLUMNS_MAX; $i++ ) {
			$css .= $column . ':nth-child(' . $i . '){order:-' . $i . '}';
		}

		return $css;
	}

	// All in one row: core's desktop layout, keeping any width set on a Column.
	if ( 'all' === $value ) {
		return $block . '{flex-wrap:nowrap!important}'
			. $column . '{flex-basis:var(--dosb-col-width,0%)!important;flex-grow:1!important}'
			. $column . '[style*="--dosb-col-width"]{flex-grow:0!important}';
	}

	// Equal columns that leave room for the gaps between them. They grow
	// to fill a short last row when the block asks for it.
	$count = (int) $value;
	$basis = 1 === $count ? '100%' : 'calc((100% - ' . ( $count - 1 ) . ' * var(--dosb-cols-gap)) / ' . $count . ')';

	return $block . '{flex-wrap:wrap!important}'
		. $column . '{flex-basis:' . $basis . '!important;flex-grow:var(--dosb-cols-grow,0)!important}';
}

/**
 * Returns the class a Column gets for its own width at one screen size.
 *
 * @param string $size Screen size.
 * @return string Class name.
 */
function dosb_responsive_columns_width_class( $size ) {
	return 'dosb-col-w-' . $size;
}

/**
 * Returns the rules for a Column's own width at one screen size.
 *
 * The width and grow come from the Column's inline variables. A Columns
 * block holding such a Column wraps, so the widths can fill rows. The rules
 * outrank Columns per row and core.
 *
 * @param string $size Screen size.
 * @return string CSS.
 */
function dosb_responsive_columns_width_rules( $size ) {
	$class = dosb_responsive_columns_width_class( $size );

	return '.wp-block-columns.wp-block-columns:has(>.wp-block-column.' . $class . '){flex-wrap:wrap!important}'
		. '.wp-block-columns.wp-block-columns>.wp-block-column.wp-block-column.' . $class
		. '{flex-basis:var(--dosb-colw-' . $size . ')!important;flex-grow:var(--dosb-colg-' . $size . ')!important}';
}

/**
 * Returns the CSS for the given classes, smallest width first.
 *
 * @param bool[]|null $used Classes in use as keys, or null for every class.
 * @return string CSS.
 */
function dosb_responsive_columns_css( $used = null ) {
	// Fill is set per Columns block, so nested blocks start again at 0.
	$css = null === $used || isset( $used['dosb-cols-fill'] )
		? '.wp-block-columns{--dosb-cols-grow:0}.wp-block-columns.dosb-cols-fill{--dosb-cols-grow:1}'
		: '';

	foreach ( dosb_get_min_widths() as $size => $width ) {
		$rules = '';

		foreach ( dosb_responsive_columns_settings() as $setting => $values ) {
			foreach ( $values as $value ) {
				$class = dosb_responsive_columns_class( $setting, $size, $value );

				if ( null === $used || isset( $used[ $class ] ) ) {
					$rules .= dosb_responsive_columns_rules( $setting, $value, $class );
				}
			}
		}

		if ( null === $used || isset( $used[ dosb_responsive_columns_width_class( $size ) ] ) ) {
			$rules .= dosb_responsive_columns_width_rules( $size );
		}

		if ( '' !== $rules ) {
			$css .= $width > 0 ? '@media (min-width:' . (int) $width . 'px){' . $rules . '}' : $rules;
		}
	}

	return $css;
}

/**
 * Records classes in use on the page and sets the CSS they need.
 *
 * @param string[] $classes Classes now in use.
 */
function dosb_responsive_columns_use( $classes ) {
	static $used = array();

	foreach ( $classes as $class ) {
		$used[ $class ] = true;
	}

	dosb_output_responsive_css( 'dosb-responsive-columns', dosb_responsive_columns_css( $used ) );
}

/**
 * Adds every class's CSS to the editor, where any value can be chosen.
 */
function dosb_responsive_columns_editor_css() {
	if ( is_admin() ) {
		dosb_output_responsive_css( 'dosb-responsive-columns', dosb_responsive_columns_css() );
	}
}
add_action( 'enqueue_block_assets', 'dosb_responsive_columns_editor_css' );

/**
 * Returns the block's valid saved values, keyed by setting, then size.
 *
 * @param array $attrs Saved block attributes.
 * @return array[] Values.
 */
function dosb_responsive_columns_values( $attrs ) {
	$saved = isset( $attrs['dosbResponsiveColumns'] ) ? $attrs['dosbResponsiveColumns'] : null;

	if ( ! is_array( $saved ) ) {
		return array();
	}

	$sizes  = array_keys( dosb_get_min_widths() );
	$values = array();

	foreach ( dosb_responsive_columns_settings() as $setting => $allowed ) {
		foreach ( $sizes as $size ) {
			$value = isset( $saved[ $setting ][ $size ] ) ? $saved[ $setting ][ $size ] : null;

			if ( in_array( $value, $allowed, true ) ) {
				$values[ $setting ][ $size ] = $value;
			}
		}
	}

	return $values;
}

/**
 * Returns a Column's valid saved widths, keyed by screen size.
 *
 * A width is a percentage above 0 and up to 100, or "auto" for the Column's
 * own width. Must match WIDTH_PATTERN in src/extensions/responsive-columns/column-width.js.
 *
 * @param array $attrs Saved block attributes.
 * @return string[] Widths.
 */
function dosb_responsive_columns_width_values( $attrs ) {
	$saved = isset( $attrs['dosbResponsiveWidth'] ) ? $attrs['dosbResponsiveWidth'] : null;

	if ( ! is_array( $saved ) ) {
		return array();
	}

	$values = array();

	foreach ( array_keys( dosb_get_min_widths() ) as $size ) {
		$value = isset( $saved[ $size ] ) ? $saved[ $size ] : null;

		if (
			'auto' === $value
			|| ( is_string( $value ) && preg_match( '/^\d{1,3}(\.\d{1,2})?%\z/', $value ) && (float) $value > 0 && (float) $value <= 100 )
		) {
			$values[ $size ] = $value;
		}
	}

	return $values;
}

/**
 * Returns a Column's own width set in the block editor, if it is valid.
 *
 * @param array $attrs Saved block attributes.
 * @return string Width, or an empty string.
 */
function dosb_responsive_columns_core_width( $attrs ) {
	$width = isset( $attrs['width'] ) ? $attrs['width'] : '';

	return is_string( $width ) && preg_match( '/^\d{1,4}(\.\d{1,4})?(px|%|em|rem|vw|vh)\z/', $width ) ? $width : '';
}

/**
 * Returns the flex basis and grow for one responsive width.
 *
 * A percentage leaves room for its share of the gaps, so widths that add up
 * to 100% fill a row exactly. "auto" goes back to the Column's own width, or
 * shares the free space when it has none. Mirrors getWidthStyle() in
 * src/extensions/responsive-columns/column-width.js.
 *
 * @param string $value      Responsive width.
 * @param string $core_width The Column's own width.
 * @param string $gap        Gap of the Columns block, as CSS.
 * @return string[] Basis and grow.
 */
function dosb_responsive_columns_width_style( $value, $core_width, $gap ) {
	if ( 'auto' === $value ) {
		return '' === $core_width ? array( '0%', '1' ) : array( $core_width, '0' );
	}

	$percent = (float) $value;

	if ( $percent >= 100 ) {
		return array( '100%', '0' );
	}

	return array( 'calc(' . $value . ' - ' . $gap . ' * ' . round( 1 - $percent / 100, 4 ) . ')', '0' );
}

/**
 * Notes, on each Column of a Columns block, what its width needs from the
 * parent: whether "All in one row" keeps its own width, and the gap its
 * responsive widths leave room for.
 *
 * @param array         $parsed_block Block being rendered.
 * @param array         $source_block Block before any filter.
 * @param WP_Block|null $parent_block Parent block.
 * @return array Block being rendered.
 */
function dosb_responsive_columns_note_width( $parsed_block, $source_block, $parent_block = null ) {
	if (
		'core/column' !== $parsed_block['blockName']
		|| ! $parent_block instanceof WP_Block
		|| 'core/columns' !== $parent_block->name
	) {
		return $parsed_block;
	}

	$parent_attrs = $parent_block->parsed_block['attrs'];

	if ( ! empty( $parsed_block['attrs']['width'] ) ) {
		$values = dosb_responsive_columns_values( $parent_attrs );

		if ( isset( $values['perRow'] ) && in_array( 'all', $values['perRow'], true ) ) {
			$parsed_block['dosbColumnWidth'] = true;
		}
	}

	if ( dosb_responsive_columns_width_values( $parsed_block['attrs'] ) ) {
		$parsed_block['dosbColumnsGap'] = dosb_get_block_gap( $parent_attrs, dosb_responsive_columns_default_gap() );
	}

	return $parsed_block;
}
add_filter( 'render_block_data', 'dosb_responsive_columns_note_width', 10, 3 );

/**
 * Appends CSS declarations to the first tag's style attribute.
 *
 * @param WP_HTML_Tag_Processor $tags  Processor on the block's first tag.
 * @param string                $style Declarations to add.
 */
function dosb_responsive_columns_add_style( $tags, $style ) {
	$existing = rtrim( trim( (string) $tags->get_attribute( 'style' ) ), ';' );

	$tags->set_attribute( 'style', '' === $existing ? $style : $existing . ';' . $style );
}

/**
 * Gives a Column its width as a variable for "All in one row", and its
 * responsive widths as classes and variables.
 *
 * @param string $content Rendered block.
 * @param array  $block   Parsed block.
 * @return string Rendered block.
 */
function dosb_responsive_columns_render_column( $content, $block ) {
	$width  = dosb_responsive_columns_core_width( $block['attrs'] );
	$keep   = ! empty( $block['dosbColumnWidth'] ) && '' !== $width;
	$values = isset( $block['dosbColumnsGap'] ) ? dosb_responsive_columns_width_values( $block['attrs'] ) : array();

	if ( ! $keep && ! $values ) {
		return $content;
	}

	$tags = new WP_HTML_Tag_Processor( $content );

	if ( ! $tags->next_tag() ) {
		return $content;
	}

	$style   = $keep ? '--dosb-col-width:' . $width . ';' : '';
	$classes = array();

	foreach ( $values as $size => $value ) {
		list( $basis, $grow ) = dosb_responsive_columns_width_style( $value, $width, $block['dosbColumnsGap'] );

		$classes[] = dosb_responsive_columns_width_class( $size );
		$style    .= '--dosb-colw-' . $size . ':' . $basis . ';--dosb-colg-' . $size . ':' . $grow . ';';
	}

	foreach ( $classes as $class ) {
		$tags->add_class( $class );
	}

	dosb_responsive_columns_add_style( $tags, $style );

	if ( $classes ) {
		dosb_responsive_columns_use( $classes );
	}

	return $tags->get_updated_html();
}
add_filter( 'render_block_core/column', 'dosb_responsive_columns_render_column', 10, 2 );

/**
 * Adds the classes and gap to the block on the front end and records their CSS.
 *
 * Done here rather than in saved markup, so removing the plugin can never make
 * a block invalid.
 *
 * @param string $content Rendered block.
 * @param array  $block   Parsed block.
 * @return string Rendered block.
 */
function dosb_responsive_columns_render( $content, $block ) {
	$values = dosb_responsive_columns_values( $block['attrs'] );

	if ( ! $values ) {
		return $content;
	}

	$tags = new WP_HTML_Tag_Processor( $content );

	if ( ! $tags->next_tag() ) {
		return $content;
	}

	$classes = array();

	foreach ( $values as $setting => $sizes ) {
		foreach ( $sizes as $size => $value ) {
			$classes[] = dosb_responsive_columns_class( $setting, $size, $value );
		}
	}

	if ( ! empty( $block['attrs']['dosbResponsiveColumns']['fillLastRow'] ) && isset( $values['perRow'] ) ) {
		$classes[] = 'dosb-cols-fill';
	}

	foreach ( $classes as $class ) {
		$tags->add_class( $class );
	}

	if ( isset( $values['perRow'] ) && array_diff( $values['perRow'], array( '1', 'all' ) ) ) {
		$gap = dosb_get_block_gap( $block['attrs'], dosb_responsive_columns_default_gap() );

		dosb_responsive_columns_add_style( $tags, '--dosb-cols-gap:' . $gap . ';' );
	}

	dosb_responsive_columns_use( $classes );

	return $tags->get_updated_html();
}
add_filter( 'render_block_core/columns', 'dosb_responsive_columns_render', 10, 2 );
