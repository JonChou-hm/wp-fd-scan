<?php
/**
 * Renders the price box. Shared by the block, shortcode, widget and preview.
 *
 * @package MeltValue_Prices
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Server-side HTML for the price box.
 *
 * The prices and links are part of the page's own HTML, so they show without
 * JavaScript and search engines see them. The optional script only swaps in
 * newer numbers while a visitor has the page open.
 */
final class MVGSP_Render {

	const GRAMS_PER_TROY_OZ = 31.1035;
	const SITE              = 'https://meltvalue.com/';

	/**
	 * MeltValue.com page for each metal and unit.
	 *
	 * @param string $metal Metal slug.
	 * @param string $unit  'oz' or 'gram'.
	 * @return string
	 */
	private static function metal_url( $metal, $unit ) {
		$pages = array(
			'gold'      => 'gram' === $unit ? 'gold-price-per-gram' : 'gold-spot-price',
			'silver'    => 'silver-price-per-gram',
			'platinum'  => 'platinum-price-per-gram',
			'palladium' => 'palladium-price-per-gram',
		);
		return self::SITE . ( isset( $pages[ $metal ] ) ? $pages[ $metal ] : '' );
	}

	/**
	 * Formats a dollar amount.
	 *
	 * @param float $value Amount.
	 * @return string
	 */
	private static function money( $value ) {
		return '$' . number_format_i18n( abs( $value ), 2 );
	}

	/**
	 * Normalizes render options against the saved defaults.
	 *
	 * @param array $args Overrides from a block, shortcode or widget.
	 * @return array
	 */
	public static function options( array $args ) {
		$s    = MVGSP_Settings::get();
		$opts = array(
			'metals'      => isset( $args['metals'] ) ? (array) $args['metals'] : $s['metals'],
			'unit'        => isset( $args['unit'] ) ? (string) $args['unit'] : $s['unit'],
			'show_change' => isset( $args['show_change'] ) ? (bool) $args['show_change'] : (bool) $s['show_change'],
			'theme'       => isset( $args['theme'] ) ? (string) $args['theme'] : $s['theme'],
			'title'       => isset( $args['title'] ) ? (string) $args['title'] : $s['title'],
		);

		$valid          = array_keys( MVGSP_Settings::metals() );
		$opts['metals'] = array_values( array_intersect( $valid, array_map( 'sanitize_key', $opts['metals'] ) ) );
		if ( ! $opts['metals'] ) {
			$opts['metals'] = array( 'gold', 'silver' );
		}
		$opts['unit']  = 'gram' === $opts['unit'] ? 'gram' : 'oz';
		$opts['theme'] = 'dark' === $opts['theme'] ? 'dark' : 'light';

		$opts['live']  = (bool) $s['live_updates'];
		$opts['links'] = (bool) $s['show_links'];
		return $opts;
	}

	/**
	 * The only tags and attributes the price box uses. Every place that
	 * outputs the box passes it through wp_kses() with this list, so output is
	 * escaped at the point it is printed.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		return array(
			'div'  => array(
				'class'      => true,
				'data-mvgsp' => true,
				'data-api'   => true,
				'data-unit'  => true,
				'data-live'  => true,
				'data-tz'    => true,
				'data-ts'    => true,
			),
			'p'    => array( 'class' => true ),
			'ul'   => array( 'class' => true ),
			'li'   => array(
				'class'      => true,
				'data-metal' => true,
			),
			'span' => array( 'class' => true ),
			'a'    => array( 'href' => true ),
			'time' => array(
				'class'    => true,
				'datetime' => true,
			),
		);
	}

	/**
	 * Builds the price box HTML.
	 *
	 * @param array $args    Overrides; see options().
	 * @param bool  $enqueue Whether to enqueue the front-end assets.
	 * @return string
	 */
	public static function render( array $args = array(), $enqueue = true ) {
		$o      = self::options( $args );
		$prices = MVGSP_Api::get_prices();

		if ( $enqueue ) {
			wp_enqueue_style( 'mvgsp-prices' );
		}

		$classes = 'mvgsp mvgsp--' . $o['theme'];

		if ( ! $prices ) {
			return '<div class="' . esc_attr( $classes . ' mvgsp--empty' ) . '"><p class="mvgsp__note">'
				. esc_html__( 'Live metal prices are updating. Please check back in a minute.', 'meltvalue-gold-silver-prices' )
				. '</p></div>';
		}

		if ( $enqueue && $o['live'] ) {
			wp_enqueue_script( 'mvgsp-live' );
		}

		$labels  = MVGSP_Settings::metals();
		$divisor = 'gram' === $o['unit'] ? self::GRAMS_PER_TROY_OZ : 1;
		$suffix  = 'gram' === $o['unit'] ? __( '/g', 'meltvalue-gold-silver-prices' ) : __( '/oz', 'meltvalue-gold-silver-prices' );
		$ts      = strtotime( $prices['timestamp'] );

		$html  = '<div class="' . esc_attr( $classes ) . '"';
		$html .= ' data-mvgsp="1"';
		$html .= ' data-api="' . esc_url( MVGSP_Api::url() ) . '"';
		$html .= ' data-unit="' . esc_attr( $o['unit'] ) . '"';
		$html .= ' data-live="' . ( $o['live'] ? '1' : '0' ) . '"';
		$html .= ' data-tz="' . esc_attr( wp_timezone_string() ) . '"';
		$html .= ' data-ts="' . esc_attr( $prices['timestamp'] ) . '">';

		if ( '' !== trim( $o['title'] ) ) {
			$html .= '<p class="mvgsp__title">' . esc_html( $o['title'] ) . '</p>';
		}

		$html .= '<ul class="mvgsp__list">';
		foreach ( $o['metals'] as $metal ) {
			if ( empty( $prices['metals'][ $metal ] ) ) {
				continue;
			}
			$row   = $prices['metals'][ $metal ];
			$label = esc_html( $labels[ $metal ] );
			$name  = $o['links']
				? '<a href="' . esc_url( self::metal_url( $metal, $o['unit'] ) ) . '">' . $label . '</a>'
				: $label;

			$html .= '<li class="mvgsp__row" data-metal="' . esc_attr( $metal ) . '">';
			$html .= '<span class="mvgsp__metal">' . $name . '</span>';
			$html .= '<span class="mvgsp__price"><span class="mvgsp__amount">' . esc_html( self::money( $row['price'] / $divisor ) ) . '</span>';
			$html .= '<span class="mvgsp__unit">' . esc_html( $suffix ) . '</span></span>';

			if ( $o['show_change'] && null !== $row['change'] ) {
				$change = $row['change'] / $divisor;
				$dir    = $change > 0 ? 'up' : ( $change < 0 ? 'down' : 'flat' );
				$sign   = $change > 0 ? '+' : ( $change < 0 ? '-' : '' );
				$pct    = null !== $row['change_percent'] ? ' (' . $sign . number_format_i18n( abs( $row['change_percent'] ), 2 ) . '%)' : '';
				$html  .= '<span class="mvgsp__change mvgsp__change--' . esc_attr( $dir ) . '">'
					. esc_html( $sign . self::money( $change ) . $pct ) . '</span>';
			}
			$html .= '</li>';
		}
		$html .= '</ul>';

		$updated = $prices['stale']
			/* translators: %s: time of the last price update. */
			? __( 'Last updated %s', 'meltvalue-gold-silver-prices' )
			/* translators: %s: time of the last price update. */
			: __( 'Updated %s', 'meltvalue-gold-silver-prices' );

		$html .= '<p class="mvgsp__foot">';
		$clock = '<time class="mvgsp__clock" datetime="' . esc_attr( $prices['timestamp'] ) . '">'
			. esc_html( wp_date( get_option( 'time_format', 'g:i a' ) . ' T', $ts ) ) . '</time>';
		$html .= '<span class="mvgsp__time">' . sprintf( esc_html( $updated ), $clock ) . '</span>';
		if ( $o['links'] ) {
			$html .= '<span class="mvgsp__credit">'
				. esc_html__( 'Prices from', 'meltvalue-gold-silver-prices' )
				. ' <a href="' . esc_url( self::SITE ) . '">MeltValue.com</a></span>';
		}
		$html .= '</p></div>';

		return $html;
	}
}
