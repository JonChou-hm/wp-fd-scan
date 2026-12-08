<?php
/**
 * The tracking result card.
 *
 * @package SoftSquare_Parcel_Tracking_For_TCS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class PTFT_Render
 */
final class PTFT_Render {

	/**
	 * The markup a card may contain, for wp_kses() when it is printed.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		$basic = array(
			'class'        => true,
			'aria-hidden'  => true,
			'aria-label'   => true,
			'aria-current' => true,
		);

		return array(
			'div'     => $basic,
			'span'    => $basic,
			'p'       => $basic,
			'strong'  => $basic,
			'h3'      => $basic,
			'ol'      => $basic,
			'li'      => $basic,
			'dl'      => $basic,
			'dt'      => $basic,
			'dd'      => $basic,
			'details' => $basic,
			'summary' => $basic,
			'svg'     => array(
				'viewbox'         => true,
				'width'           => true,
				'height'          => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'aria-hidden'     => true,
			),
			'path'    => array( 'd' => true ),
			'circle'  => array(
				'cx' => true,
				'cy' => true,
				'r'  => true,
			),
		);
	}

	/**
	 * Plain-language headline for a stage.
	 *
	 * @param string $stage  Stage key.
	 * @param string $status TCS status text.
	 * @return string
	 */
	protected static function headline( $stage, $status ) {
		if ( 'delivery' === $stage && PTFT_Status::is_attempted( strtolower( (string) $status ) ) ) {
			return __( 'Delivery attempted', 'softsquare-parcel-tracking-for-tcs' );
		}

		$headlines = array(
			'booked'    => __( 'Booked with TCS', 'softsquare-parcel-tracking-for-tcs' ),
			'transit'   => __( 'On its way', 'softsquare-parcel-tracking-for-tcs' ),
			'delivery'  => __( 'Out for delivery', 'softsquare-parcel-tracking-for-tcs' ),
			'delivered' => __( 'Delivered', 'softsquare-parcel-tracking-for-tcs' ),
			'returned'  => __( 'Returning to sender', 'softsquare-parcel-tracking-for-tcs' ),
		);

		return isset( $headlines[ $stage ] ) ? $headlines[ $stage ] : $headlines['booked'];
	}

	/**
	 * Decorative stage icon.
	 *
	 * @param string $stage Stage key.
	 * @return string
	 */
	protected static function icon( $stage ) {
		$paths = array(
			'booked'    => '<path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/>',
			'transit'   => '<path d="M3 7h11v9H3z"/><path d="M14 10h4l3 3v3h-7"/><circle cx="7.5" cy="17.5" r="1.5"/><circle cx="17.5" cy="17.5" r="1.5"/>',
			'delivery'  => '<path d="M12 21s-7-5.6-7-11a7 7 0 0 1 14 0c0 5.4-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
			'delivered' => '<path d="M20 6L9 17l-5-5"/>',
			'returned'  => '<path d="M9 14L4 9l5-5"/><path d="M4 9h11a5 5 0 0 1 0 10h-3"/>',
		);

		$path = isset( $paths[ $stage ] ) ? $paths[ $stage ] : $paths['booked'];

		return '<span class="ptft-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $path . '</svg></span>';
	}

	/**
	 * The progress bar.
	 *
	 * @param int $index Position of the current stage.
	 * @return string
	 */
	protected static function progress( $index ) {
		$stages = PTFT_Status::stages();
		$html   = '<ol class="ptft-progress" aria-label="' . esc_attr__( 'Delivery progress', 'softsquare-parcel-tracking-for-tcs' ) . '">';

		foreach ( array_values( $stages ) as $position => $label ) {
			$classes = 'ptft-step' . ( $position <= $index ? ' is-done' : '' ) . ( $position === $index ? ' is-current' : '' );

			$html .= '<li class="' . esc_attr( $classes ) . '"' . ( $position === $index ? ' aria-current="step"' : '' ) . '>'
				. '<span class="ptft-dot" aria-hidden="true"></span>'
				. '<span class="ptft-step-label">' . esc_html( $label ) . '</span></li>';
		}

		return $html . '</ol>';
	}

	/**
	 * One line of history.
	 *
	 * @param array $line      Checkpoint.
	 * @param bool  $is_latest Newest line.
	 * @param bool  $receiver  Show who received it.
	 * @return string
	 */
	protected static function line( $line, $is_latest, $receiver ) {
		$html = '<li class="ptft-line' . ( $is_latest ? ' is-latest' : '' ) . '">'
			. '<span class="ptft-line-status">' . esc_html( isset( $line['status'] ) ? $line['status'] : '' ) . '</span>';

		if ( ! empty( $line['datetime'] ) ) {
			$html .= '<span class="ptft-line-date">' . esc_html( $line['datetime'] ) . '</span>';
		}

		// On a scan, TCS fills "recievedby" with the station's city. On a
		// delivery it can be a person, so that one follows the setting.
		if ( ! empty( $line['recievedby'] ) && ( $receiver || ! self::is_delivery( $line ) ) ) {
			$html .= '<span class="ptft-line-date">' . esc_html( $line['recievedby'] ) . '</span>';
		}

		return $html . '</li>';
	}

	/**
	 * Whether a TCS line records the parcel being handed over.
	 *
	 * @param array $line Checkpoint or delivery line.
	 * @return bool
	 */
	protected static function is_delivery( $line ) {
		$status = strtolower( isset( $line['status'] ) ? (string) $line['status'] : '' );

		return false !== strpos( $status, 'deliver' )
			&& false === strpos( $status, 'undeliver' )
			&& false === strpos( $status, 'out for' );
	}

	/**
	 * Message box.
	 *
	 * @param string $title Title.
	 * @param string $text  Text.
	 * @return string
	 */
	public static function notice( $title, $text ) {
		return '<div class="ptft-notice"><strong>' . esc_html( $title ) . '</strong><span>' . esc_html( $text ) . '</span></div>';
	}

	/**
	 * Render a TCS tracking reply as a card.
	 *
	 * @param array  $reply  TCS reply.
	 * @param string $number The number the visitor searched for. TCS can
	 *                       answer a search with a linked consignment, such as
	 *                       a return, so the card shows the searched number.
	 * @return string
	 */
	public static function card( $reply, $number = '' ) {
		if ( ! is_array( $reply ) || empty( $reply['shipmentinfo'] ) ) {
			return self::notice(
				__( 'No shipment found yet', 'softsquare-parcel-tracking-for-tcs' ),
				__( 'TCS has no tracking for this number yet. Check it against your shipping SMS or email. A new booking can take up to a day to appear, once TCS scans the parcel.', 'softsquare-parcel-tracking-for-tcs' )
			);
		}

		$receiver = 'yes' === PTFT_Settings::get( 'show_receiver' );
		$info     = is_array( $reply['shipmentinfo'] ) ? reset( $reply['shipmentinfo'] ) : array();
		$info     = is_array( $info ) ? $info : array();

		$linked = '';

		if ( '' !== (string) $number ) {
			$answered = isset( $info['consignmentno'] ) ? (string) $info['consignmentno'] : '';
			$linked   = ( '' !== $answered && strcasecmp( $answered, (string) $number ) !== 0 ) ? $answered : '';

			$info['consignmentno'] = (string) $number;
		}
		$history  = ! empty( $reply['checkpoints'] ) && is_array( $reply['checkpoints'] ) ? array_values( array_filter( $reply['checkpoints'], 'is_array' ) ) : array();
		$delivery = ! empty( $reply['deliveryinfo'] ) && is_array( $reply['deliveryinfo'] ) ? array_values( array_filter( $reply['deliveryinfo'], 'is_array' ) ) : array();

		$latest = $delivery ? $delivery[0] : ( $history ? $history[0] : array() );
		$status = isset( $latest['status'] ) ? (string) $latest['status'] : '';
		$code   = isset( $latest['code'] ) ? (string) $latest['code'] : '';
		$when   = ! empty( $latest['datetime'] ) ? (string) $latest['datetime'] : ( $history && ! empty( $history[0]['datetime'] ) ? (string) $history[0]['datetime'] : '' );

		$stage    = PTFT_Status::resolve( array_merge( $history, $delivery ), $status, $code );
		$index    = array_search( $stage, array_keys( PTFT_Status::stages() ), true );
		$index    = false === $index ? 0 : (int) $index;
		$headline = self::headline( $stage, $status );
		$detail   = $status && strtolower( $status ) !== strtolower( $headline ) ? $status : '';
		$recent   = array_slice( $history, 0, 3 );
		$older    = array_slice( $history, 3 );
		$fields   = array(
			'consignmentno' => __( 'Consignment', 'softsquare-parcel-tracking-for-tcs' ),
			'bookingdate'   => __( 'Booked on', 'softsquare-parcel-tracking-for-tcs' ),
			'origin'        => __( 'From', 'softsquare-parcel-tracking-for-tcs' ),
			'destination'   => __( 'To', 'softsquare-parcel-tracking-for-tcs' ),
		);

		$html  = '<div class="ptft-card ptft-' . esc_attr( $stage ) . '">';
		$html .= '<div class="ptft-card-head">' . self::icon( $stage ) . '<div class="ptft-card-heading">';
		$html .= '<p class="ptft-card-status">' . esc_html( $headline ) . '</p>';

		if ( $detail || $when ) {
			$html .= '<p class="ptft-card-when">' . esc_html( trim( $detail . ( $detail && $when ? ' · ' : '' ) . $when ) ) . '</p>';
		}

		$html .= '</div></div>';

		if ( 'returned' !== $stage ) {
			$html .= self::progress( $index );
		}

		$html .= '<dl class="ptft-meta">';

		foreach ( $fields as $field => $label ) {
			if ( ! empty( $info[ $field ] ) ) {
				$html .= '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $info[ $field ] ) . '</dd></div>';
			}
		}

		if ( $linked ) {
			$html .= '<div><dt>' . esc_html__( 'Tracking shown for', 'softsquare-parcel-tracking-for-tcs' ) . '</dt><dd>' . esc_html( $linked ) . '</dd></div>';
		}

		if ( $receiver && 'delivered' === $stage && ! empty( $latest['recievedby'] ) ) {
			$html .= '<div><dt>' . esc_html__( 'Received by', 'softsquare-parcel-tracking-for-tcs' ) . '</dt><dd>' . esc_html( $latest['recievedby'] ) . '</dd></div>';
		}

		$html .= '</dl>';

		if ( $history ) {
			$html .= '<div class="ptft-history"><h3 class="ptft-history-title">' . esc_html__( 'Latest updates', 'softsquare-parcel-tracking-for-tcs' ) . '</h3><ol class="ptft-timeline">';

			foreach ( $recent as $position => $line ) {
				$html .= self::line( $line, 0 === $position, $receiver );
			}

			$html .= '</ol>';

			if ( $older ) {
				$html .= '<details class="ptft-more"><summary>' . esc_html(
					sprintf(
						/* translators: %d: number of earlier updates. */
						_n( 'Show %d earlier update', 'Show %d earlier updates', count( $older ), 'softsquare-parcel-tracking-for-tcs' ),
						count( $older )
					)
				) . '</summary><ol class="ptft-timeline">';

				foreach ( $older as $line ) {
					$html .= self::line( $line, false, $receiver );
				}

				$html .= '</ol></details>';
			}

			$html .= '</div>';
		}

		return $html . '</div>';
	}
}
