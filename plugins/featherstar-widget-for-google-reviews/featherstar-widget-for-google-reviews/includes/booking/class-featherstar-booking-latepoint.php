<?php
/**
 * LatePoint: bookings that took place.
 *
 * A booking counts when it is approved or completed once it has ended; cancelled, no-show, pending and
 * payment-pending bookings never count. LatePoint keeps each booking's end in UTC (end_datetime_utc); bookings saved
 * without it are read from their local end date and time.
 *
 * Only when the site asks for consent: Featherstar adds an optional, unticked box at the end of the booking form's
 * contact step and saves the answer with the customer (customer meta featherstar_review_consent, "yes" or "no").
 * The latest answer counts: a customer who books again and leaves the box unticked gets no request.
 *
 * @package Featherstar
 */

defined( 'ABSPATH' ) || exit;

final class Featherstar_Booking_LatePoint extends Featherstar_Booking_Source {

	const META = 'featherstar_review_consent';

	/** @var string */
	public $id = 'latepoint';

	/** @var string */
	public $name = 'LatePoint';

	public function active() {
		return defined( 'LATEPOINT_VERSION' );
	}

	public function statuses() {
		return __( 'approved and completed bookings, once the appointment has ended.', 'featherstar-widget-for-google-reviews' );
	}

	public function due( $from, $to ) {
		global $wpdb;
		$p = $wpdb->prefix . 'latepoint_';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- LatePoint's own tables, read once an hour.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT b.id, c.email, c.first_name, b.end_datetime_utc, b.end_date, b.end_time, b.location_id,
					( SELECT m.meta_value FROM %i m WHERE m.object_id = c.id AND m.meta_key = %s ORDER BY m.id DESC LIMIT 1 ) AS consent
				FROM %i b
				INNER JOIN %i c ON c.id = b.customer_id
				WHERE b.status IN ( %s, %s )
				AND ( b.end_datetime_utc BETWEEN %s AND %s OR ( b.end_datetime_utc IS NULL AND b.end_date BETWEEN %s AND %s ) )',
				$p . 'customer_meta',
				self::META,
				$p . 'bookings',
				$p . 'customers',
				'approved',
				'completed',
				gmdate( 'Y-m-d H:i:s', (int) $from ),
				gmdate( 'Y-m-d H:i:s', (int) $to ),
				wp_date( 'Y-m-d', (int) $from ),
				wp_date( 'Y-m-d', (int) $to )
			),
			ARRAY_A
		);
		$due = array();
		foreach ( (array) $rows as $row ) {
			if ( ! empty( $row['end_datetime_utc'] ) ) {
				$d   = date_create_immutable( (string) $row['end_datetime_utc'], new DateTimeZone( 'UTC' ) );
				$end = $d ? $d->getTimestamp() : 0;
			} else {
				// The local end date, plus the end time in minutes after midnight.
				$end = self::from_local( $row['end_date'] . ' 00:00:00' ) + 60 * (int) $row['end_time'];
			}
			if ( $end < $from || $end > $to ) {
				continue;
			}
			$due[] = array(
				'id'         => (int) $row['id'],
				'email'      => (string) $row['email'],
				'first_name' => (string) $row['first_name'],
				'locale'     => '',
				'end'        => $end,
				'consent'    => 'yes' === $row['consent'],
				'location'   => (int) $row['location_id'],
			);
		}
		usort(
			$due,
			static function ( $a, $b ) {
				return $a['end'] <=> $b['end'];
			}
		);
		return $due;
	}

	public function consent_hooks() {
		add_action( 'latepoint_booking_steps_contact_after', array( $this, 'consent_box' ), 20, 0 );
		add_action( 'latepoint_customer_created', array( $this, 'save_consent' ) );
		add_action( 'latepoint_customer_updated', array( $this, 'save_consent' ) );
	}

	/**
	 * The optional box, always unticked (like the one at the WooCommerce checkout), in LatePoint's own checkbox markup.
	 * The hidden "no" before it tells save_consent() that the form had the box.
	 */
	public function consent_box() {
		$texts = Featherstar_Review_Requests::texts( determine_locale(), true );
		$name  = 'customer[' . self::META . ']';
		?>
		<div class="os-col-12">
			<div class="os-form-group os-form-checkbox-group">
				<label for="featherstar-review-consent">
					<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="no">
					<input type="checkbox" class="os-form-checkbox" id="featherstar-review-consent" name="<?php echo esc_attr( $name ); ?>" value="yes">
					<div><?php echo esc_html( $texts['consent'] ); ?></div>
				</label>
			</div>
		</div>
		<?php
	}

	/**
	 * Saves the answer when LatePoint saves the customer of a booking form that had the box.
	 *
	 * @param OsCustomerModel $customer The customer LatePoint has just saved.
	 */
	public function save_consent( $customer ) {
		if ( ! class_exists( 'OsParamsHelper' ) || ! is_object( $customer ) || empty( $customer->id ) || ! method_exists( $customer, 'save_meta_by_key' ) ) {
			return;
		}
		$params = OsParamsHelper::get_param( 'customer' );
		if ( ! is_array( $params ) || ! isset( $params[ self::META ] ) ) {
			return;
		}
		$customer->save_meta_by_key( self::META, 'yes' === $params[ self::META ] ? 'yes' : 'no' );
	}

	public function consent_note() {
		return __( 'Featherstar adds the box at the end of the contact step of the booking form, unticked, and saves the answer with the customer. The latest answer counts, so a customer who books again without ticking it gets no request.', 'featherstar-widget-for-google-reviews' );
	}

	public function reply_to() {
		$from = class_exists( 'OsSettingsHelper' ) ? (string) OsSettingsHelper::get_settings_value( 'notification_email_setting_from_email', '' ) : '';
		return is_email( $from ) ? $from : '';
	}
}
