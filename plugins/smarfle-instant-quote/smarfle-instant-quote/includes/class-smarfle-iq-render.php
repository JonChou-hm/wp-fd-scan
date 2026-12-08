<?php
/**
 * One renderer for the instant quote: block, Elementor widget and shortcode. Prices come from the saved weekly
 * business info, so showing and calculating a price costs no call to Smarfle.
 *
 * @package Smarfle_Instant_Quote
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the calculator.
 */
final class Smarfle_IQ_Render {

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function block( $attributes ) {
		return Smarfle_Core::block_wrap( self::render( is_array( $attributes ) ? $attributes : array() ) );
	}

	/**
	 * [smarfle_quote services="id,id" heading="" price_label="exact|from" book="yes"]
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$a = shortcode_atts(
			array(
				'services'    => '',
				'heading'     => '',
				'price_label' => 'exact',
				'book'        => 'yes',
			),
			$atts,
			'smarfle_quote'
		);
		return self::render(
			array(
				'services'   => array_filter( array_map( 'trim', explode( ',', (string) $a['services'] ) ) ),
				'heading'    => $a['heading'],
				'priceLabel' => $a['price_label'],
				'showBook'   => 'no' !== $a['book'],
			)
		);
	}

	/**
	 * Services that have a price, from the weekly business info.
	 *
	 * @param array $site Business info.
	 * @return array
	 */
	public static function services( $site ) {
		$out = array();
		foreach ( isset( $site['services'] ) && is_array( $site['services'] ) ? $site['services'] : array() as $s ) {
			if ( ! is_array( $s ) || empty( $s['id'] ) || empty( $s['name'] ) || empty( $s['price'] ) || (float) $s['price'] <= 0 ) {
				continue;
			}
			$group  = isset( $s['group'] ) ? sanitize_text_field( (string) $s['group'] ) : '';
			$option = isset( $s['option'] ) ? sanitize_text_field( (string) $s['option'] ) : '';
			$out[]  = array(
				'id'      => sanitize_text_field( $s['id'] ),
				'name'    => sanitize_text_field( $s['name'] ),
				'label'   => '' !== $group && '' !== $option ? $group . ': ' . $option : sanitize_text_field( $s['name'] ),
				'group'   => $group,
				'option'  => $option,
				'price'   => (float) $s['price'],
				'perItem' => ! empty( $s['per_item'] ),
				'unit'    => isset( $s['unit'] ) ? sanitize_text_field( (string) $s['unit'] ) : '',
				'max'     => isset( $s['max_quantity'] ) ? absint( $s['max_quantity'] ) : 0,
				'bySize'  => ! empty( $s['price_by_size'] ),
			);
		}
		return $out;
	}

	/**
	 * Service names for the block editor and Elementor.
	 *
	 * @return array
	 */
	public static function editor_data() {
		$core = Smarfle_Core::instance();
		$out  = array(
			'connected' => $core && $core->is_connected(),
			'services'  => array(),
		);
		foreach ( $core ? self::services( $core->site_data() ) : array() as $s ) {
			$out['services'][] = array(
				'id'   => $s['id'],
				'name' => $s['label'],
			);
		}
		return $out;
	}

	/**
	 * The quote as text, from the saved prices (for the owner's email when Smarfle cannot take it).
	 *
	 * @param array $items Items (service_id, quantity, size).
	 * @param array $site  Business info.
	 * @return string
	 */
	public static function quote_text( $items, $site ) {
		$by    = array();
		$lines = array();
		$total = 0.0;
		foreach ( self::services( $site ) as $s ) {
			$by[ $s['id'] ] = $s;
		}
		foreach ( $items as $it ) {
			if ( ! isset( $by[ $it['service_id'] ] ) ) {
				continue;
			}
			$s   = $by[ $it['service_id'] ];
			$qty = 1;
			if ( $s['bySize'] && preg_match( '/^([\d.]+)x([\d.]+)$/', $it['size'], $m ) ) {
				$qty = (int) min( $s['max'] ? $s['max'] : 999, max( 1, ceil( (float) $m[1] * (float) $m[2] ) ) );
			} elseif ( $s['perItem'] ) {
				$qty = (int) min( $s['max'] ? $s['max'] : 20, max( 1, (int) $it['quantity'] ) );
			}
			$amount  = round( $s['price'] * $qty, 2 );
			$total  += $amount;
			$lines[] = $s['label'] . ( $qty > 1 || $s['bySize'] ? ' (' . $qty . ( $s['bySize'] ? ' sq ft' : '' ) . ')' : '' ) . ': $' . number_format( $amount, 2 );
		}
		return implode( '; ', $lines ) . ( $lines ? ' - total $' . number_format( $total, 2 ) : '' );
	}

	/**
	 * The calculator.
	 *
	 * @param array $a services (ids), heading, priceLabel (exact|from), showBook.
	 * @return string
	 */
	public static function render( $a ) {
		$core     = Smarfle_Core::instance();
		$site     = $core->site_data();
		$services = self::services( $site );
		$chosen   = isset( $a['services'] ) && is_array( $a['services'] ) ? array_map( 'strval', $a['services'] ) : array();
		if ( $chosen ) {
			$services = array_values(
				array_filter(
					$services,
					function ( $s ) use ( $chosen ) {
						return in_array( $s['id'], $chosen, true );
					}
				)
			);
		}
		if ( ! $core->is_connected() || empty( $services ) ) {
			if ( ! current_user_can( 'edit_posts' ) ) {
				return '';
			}
			$why = ! $core->is_connected()
				? __( 'Smarfle instant quote: connect this website to Smarfle (Smarfle menu) to show your prices. Visitors see nothing until then.', 'smarfle-instant-quote' )
				: __( 'Smarfle instant quote: no service with a price to show. Add prices to your website services in Smarfle, then press Refresh now on the Smarfle page.', 'smarfle-instant-quote' );
			wp_enqueue_style( 'smarfle-instant-quote' );
			return '<div class="smarfle-editor-note"><p>' . esc_html( $why ) . '</p><p><a href="' . esc_url( admin_url( 'admin.php?page=' . Smarfle_Core::PAGE ) ) . '">' . esc_html__( 'Open the Smarfle settings', 'smarfle-instant-quote' ) . '</a></p></div>';
		}

		wp_enqueue_style( 'smarfle-instant-quote' );
		wp_enqueue_script( 'smarfle-instant-quote' );
		$booking = isset( $site['booking'] ) && is_array( $site['booking'] ) ? $site['booking'] : array();
		$book    = ( ! isset( $a['showBook'] ) || (bool) $a['showBook'] ) && $core->is_live() && ! empty( $booking['enabled'] ) && 'quote' !== ( isset( $booking['mode'] ) ? $booking['mode'] : '' ) && ! empty( $booking['page_url'] ) ? esc_url_raw( $booking['page_url'] ) : '';
		$consent = $core->is_live() && isset( $site['consent']['text'], $site['consent']['version'] ) ? $site['consent'] : null;
		$from    = isset( $a['priceLabel'] ) && 'from' === $a['priceLabel'];
		$heading = isset( $a['heading'] ) ? sanitize_text_field( $a['heading'] ) : '';

		$config = array(
			'endpoint' => esc_url_raw( rest_url( 'smarfle/v1/quote' ) ),
			'book'     => $book,
			'services' => $services,
			'consent'  => $consent ? sanitize_text_field( $consent['version'] ) : '',
			'strings'  => array(
				'service'   => __( 'Service', 'smarfle-instant-quote' ),
				'quantity'  => __( 'How many', 'smarfle-instant-quote' ),
				'length'    => __( 'Length (ft)', 'smarfle-instant-quote' ),
				'width'     => __( 'Width (ft)', 'smarfle-instant-quote' ),
				'price'     => $from ? __( 'Prices start at', 'smarfle-instant-quote' ) : __( 'Your price', 'smarfle-instant-quote' ),
				'perSqft'   => __( 'per sq ft', 'smarfle-instant-quote' ),
				/* translators: %s: unit, for example "window". */
				'perUnit'   => __( 'per %s', 'smarfle-instant-quote' ),
				'enterSize' => __( 'Enter the length and width.', 'smarfle-instant-quote' ),
				'bookIt'    => __( 'Book it', 'smarfle-instant-quote' ),
				'getQuote'  => __( 'Get this quote', 'smarfle-instant-quote' ),
				'name'      => __( 'Name', 'smarfle-instant-quote' ),
				'email'     => __( 'Email', 'smarfle-instant-quote' ),
				'phone'     => __( 'Phone', 'smarfle-instant-quote' ),
				'message'   => __( 'Anything we should know?', 'smarfle-instant-quote' ),
				'send'      => __( 'Send my quote', 'smarfle-instant-quote' ),
				'sending'   => __( 'Sending...', 'smarfle-instant-quote' ),
				'sent'      => __( 'Thanks! Your quote was sent. We will get back to you soon.', 'smarfle-instant-quote' ),
				'missing'   => __( 'Please fill in your name and a valid email.', 'smarfle-instant-quote' ),
				'error'     => __( 'Your quote could not be sent. Please try again or call us.', 'smarfle-instant-quote' ),
				'note'      => __( 'Final price confirmed by the business.', 'smarfle-instant-quote' ),
			),
		);

		$html = '<div class="smarfle-quote-wrap"><div class="smarfle-quote" data-smarfle-config="' . esc_attr( wp_json_encode( $config ) ) . '">';
		if ( '' !== $heading ) {
			$html .= '<h3 class="smarfle-quote__heading">' . esc_html( $heading ) . '</h3>';
		}
		$html .= '<p class="smarfle-quote__loading">' . esc_html__( 'Get your price in seconds.', 'smarfle-instant-quote' ) . '</p>';
		if ( $consent ) {
			$html .= '<template class="smarfle-quote__consent">' . self::consent_box( (string) $consent['text'], $consent ) . '</template>';
		}
		$html .= '<template class="smarfle-quote__hp"><p class="smarfle-hp" aria-hidden="true"><label>' . esc_html__( 'Leave this empty', 'smarfle-instant-quote' ) . ' <input type="text" name="smarfle_hp" tabindex="-1" autocomplete="off" value=""></label></p></template>';
		$html .= '</div>' . $core->credit_html( 'smarfle-instant-quote' ) . '</div>';
		return $html;
	}

	/**
	 * The text-consent checkbox (never ticked, never required), wording word for word with the policies linked.
	 *
	 * @param string $text    Wording.
	 * @param array  $consent Consent info.
	 * @return string
	 */
	private static function consent_box( $text, $consent ) {
		$html = Smarfle_Core::linked_consent( $text, $consent );
		return '<p class="smarfle-quote__consent-box"><label><input type="checkbox" name="sms_consent" value="1"> <span>' . $html . '</span></label></p>';
	}
}
