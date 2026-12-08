<?php
/**
 * Sell personalised PDF and MP3 reports with WooCommerce.
 *
 * - A product becomes a report in its "96Astro report" tab: which report, PDF or MP3, language, and the narration's
 *   voice, style and length.
 * - The buyer enters birth details on the product page; they are checked on the server and kept on the order item.
 * - When the order is paid, each report item becomes one API job. The Idempotency-Key is the site, order, item and
 *   attempt, so a repeated hook never makes (or charges) a second job.
 * - WP-Cron polls the jobs. A finished file is kept in a protected folder, and the buyer gets an email with a signed
 *   link; the link serves the file only for that order. A failed job is retried up to three times, then the order
 *   gets a note and the shop owner an email.
 *
 * @package Astro96_API
 */

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce report products and their fulfilment.
 */
class Astro96_WooCommerce {

	const CRON        = 'astro96_poll_reports';
	const PENDING     = 'astro96_pending_reports';
	const MAX_ATTEMPT = 3;
	const MAX_MAIL    = 12; // five-minute runs: an hour of email retries
	const DIR         = 'astro96-reports';

	/** Report capabilities offered in the product tab: id => label. Each takes one person's birth details. */
	public static function reports() {
		return array(
			'classical-kundli-report'  => __( 'Complete Kundli (birth chart) report', 'astro96-api' ),
			'report-career'            => __( 'Career report', 'astro96-api' ),
			'report-marriage'          => __( 'Marriage report', 'astro96-api' ),
			'report-wealth'            => __( 'Wealth report', 'astro96-api' ),
			'report-health'            => __( 'Health report', 'astro96-api' ),
			'report-children'          => __( 'Children report', 'astro96-api' ),
			'report-spiritual'         => __( 'Spiritual report', 'astro96-api' ),
			'report-varshaphal'        => __( 'Annual forecast (Varshaphal)', 'astro96-api' ),
			'report-five-year'         => __( 'Five-year journey', 'astro96-api' ),
			'report-past-life'         => __( 'Past-life themes', 'astro96-api' ),
			'report-child-personality' => __( 'Child personality (for parents)', 'astro96-api' ),
			'report-big-three'         => __( 'Big Three portrait (Western)', 'astro96-api' ),
			'report-transit-forecast'  => __( 'Personal transit forecast (Western)', 'astro96-api' ),
			'western-yearly-forecast'  => __( 'Western year ahead', 'astro96-api' ),
			'report-solar-return'      => __( 'Solar return (birthday year)', 'astro96-api' ),
		);
	}

	/** Narration styles and voices accepted by POST /v1/jobs/audio. */
	const TONES  = array( 'warm', 'calm', 'formal', 'friendly', 'storyteller', 'roast', 'pandit', 'genz', 'coach', 'mystic', 'news', 'bestie' );
	const VOICES = array( 'meera', 'tara', 'isha', 'anaya', 'priya', 'sara', 'naina', 'lila', 'zoya', 'arjun', 'dev', 'kabir', 'rohan', 'vikram', 'neel', 'ravi', 'aditya', 'omkar' );

	/** Hooks, only when WooCommerce is active. */
	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'panel' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save_product' ) );
		add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'birth_fields' ) );
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate' ), 10, 2 );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'cart_item_data' ), 10, 2 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'show_in_cart' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'save_to_order' ), 10, 3 );
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'fulfil' ) );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'fulfil' ) );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'fulfil' ) );
		add_action( 'woocommerce_order_item_meta_end', array( __CLASS__, 'download_link_in_order' ), 10, 3 );
		add_filter( 'cron_schedules', array( __CLASS__, 'schedule' ) );
		add_action( self::CRON, array( __CLASS__, 'poll' ) );
		add_action( 'template_redirect', array( __CLASS__, 'serve' ) );
	}

	/* ── The product tab ──────────────────────────────────────────────────────────────────────────── */

	/**
	 * @param array $tabs Product data tabs.
	 * @return array
	 */
	public static function tab( $tabs ) {
		$tabs['astro96'] = array( 'label' => __( '96Astro report', 'astro96-api' ), 'target' => 'astro96_report_data', 'priority' => 80 );
		return $tabs;
	}

	/** The tab's fields. */
	public static function panel() {
		echo '<div id="astro96_report_data" class="panel woocommerce_options_panel">';
		woocommerce_wp_checkbox( array( 'id' => '_astro96_report', 'label' => __( 'Personalised report', 'astro96-api' ), 'description' => __( 'Ask the buyer for birth details and deliver this report when the order is paid.', 'astro96-api' ) ) );
		woocommerce_wp_select( array( 'id' => '_astro96_capability', 'label' => __( 'Report', 'astro96-api' ), 'options' => self::reports() ) );
		woocommerce_wp_select( array( 'id' => '_astro96_kind', 'label' => __( 'Deliver as', 'astro96-api' ), 'options' => array( 'pdf' => 'PDF', 'audio' => __( 'Narrated MP3', 'astro96-api' ) ) ) );
		woocommerce_wp_text_input( array( 'id' => '_astro96_language', 'label' => __( 'Language code', 'astro96-api' ), 'placeholder' => 'en', 'description' => __( 'e.g. en, hi, ta, hinglish. See the languages guide.', 'astro96-api' ) ) );
		woocommerce_wp_select( array( 'id' => '_astro96_chart_style', 'label' => __( 'PDF chart style', 'astro96-api' ), 'options' => array( 'north' => 'North Indian', 'south' => 'South Indian', 'east' => 'East Indian' ) ) );
		woocommerce_wp_select( array( 'id' => '_astro96_voice', 'label' => __( 'MP3 voice', 'astro96-api' ), 'options' => array_combine( self::VOICES, array_map( 'ucfirst', self::VOICES ) ) ) );
		woocommerce_wp_select( array( 'id' => '_astro96_tone', 'label' => __( 'MP3 style', 'astro96-api' ), 'options' => array_combine( self::TONES, array_map( 'ucfirst', self::TONES ) ) ) );
		woocommerce_wp_text_input( array( 'id' => '_astro96_minutes', 'label' => __( 'MP3 minutes', 'astro96-api' ), 'type' => 'number', 'placeholder' => '5', 'custom_attributes' => array( 'min' => 1, 'max' => 30 ) ) );
		woocommerce_wp_checkbox( array( 'id' => '_astro96_dialogue', 'label' => __( 'MP3 as a podcast', 'astro96-api' ), 'description' => __( 'A host and an astrologer in two voices.', 'astro96-api' ) ) );
		woocommerce_wp_checkbox( array( 'id' => '_astro96_music', 'label' => __( 'MP3 with soft music', 'astro96-api' ) ) );
		echo '</div>';
	}

	/**
	 * Save the tab, keeping only known values.
	 *
	 * @param int $product_id Product id.
	 */
	public static function save_product( $product_id ) {
		// WooCommerce has already checked the product edit nonce and the user's capability before this action.
		$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$pick = static function ( $key, $allowed, $default ) use ( $post ) {
			$v = isset( $post[ $key ] ) ? sanitize_key( $post[ $key ] ) : $default;
			return in_array( $v, $allowed, true ) ? $v : $default;
		};
		update_post_meta( $product_id, '_astro96_report', isset( $post['_astro96_report'] ) ? 'yes' : 'no' );
		update_post_meta( $product_id, '_astro96_capability', $pick( '_astro96_capability', array_keys( self::reports() ), 'classical-kundli-report' ) );
		update_post_meta( $product_id, '_astro96_kind', $pick( '_astro96_kind', array( 'pdf', 'audio' ), 'pdf' ) );
		$lang = isset( $post['_astro96_language'] ) ? strtolower( preg_replace( '/[^a-zA-Z-]/', '', (string) $post['_astro96_language'] ) ) : 'en';
		update_post_meta( $product_id, '_astro96_language', '' !== $lang ? substr( $lang, 0, 12 ) : 'en' );
		update_post_meta( $product_id, '_astro96_chart_style', $pick( '_astro96_chart_style', array( 'north', 'south', 'east' ), 'north' ) );
		update_post_meta( $product_id, '_astro96_voice', $pick( '_astro96_voice', self::VOICES, 'meera' ) );
		update_post_meta( $product_id, '_astro96_tone', $pick( '_astro96_tone', self::TONES, 'warm' ) );
		update_post_meta( $product_id, '_astro96_minutes', max( 1, min( 30, (int) ( isset( $post['_astro96_minutes'] ) ? $post['_astro96_minutes'] : 5 ) ) ) );
		update_post_meta( $product_id, '_astro96_dialogue', isset( $post['_astro96_dialogue'] ) ? 'yes' : 'no' );
		update_post_meta( $product_id, '_astro96_music', isset( $post['_astro96_music'] ) ? 'yes' : 'no' );
	}

	/**
	 * @param int $product_id Product id.
	 * @return bool
	 */
	private static function is_report( $product_id ) {
		return 'yes' === get_post_meta( $product_id, '_astro96_report', true );
	}

	/* ── Birth details on the product page ────────────────────────────────────────────────────────── */

	/** The fields, shown only on report products. */
	public static function birth_fields() {
		global $product;
		if ( ! $product || ! self::is_report( $product->get_id() ) ) {
			return;
		}
		wp_nonce_field( 'astro96_birth', 'astro96_birth_nonce' );
		$zone = Astro96_Settings::get( 'timezone' );
		echo '<fieldset class="astro96-birth"><legend>' . esc_html__( 'Birth details for the report', 'astro96-api' ) . '</legend>';
		echo '<p class="astro96-privacy">' . esc_html__( 'These details are sent to the 96Astro API (api.96astroapi.com) to make your report. For a narrated (MP3) report, the name is also sent so the narrator can address you by name.', 'astro96-api' ) . '</p>';
		$fields = array(
			'astro96_name'      => array( __( 'Name', 'astro96-api' ), 'text', '' ),
			'astro96_date'      => array( __( 'Date of birth', 'astro96-api' ), 'date', '' ),
			'astro96_time'      => array( __( 'Time of birth', 'astro96-api' ), 'time', '' ),
			'astro96_place'     => array( __( 'Place of birth', 'astro96-api' ), 'text', '' ),
			'astro96_latitude'  => array( __( 'Latitude', 'astro96-api' ), 'number', '' ),
			'astro96_longitude' => array( __( 'Longitude', 'astro96-api' ), 'number', '' ),
		);
		foreach ( $fields as $id => $f ) {
			$step = 'number' === $f[1] ? ' step="any"' : '';
			printf( '<p><label for="%1$s">%2$s</label><input id="%1$s" name="%1$s" type="%3$s"%4$s required></p>', esc_attr( $id ), esc_html( $f[0] ), esc_attr( $f[1] ), $step ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $step is a fixed literal.
		}
		echo '<p><label for="astro96_timezone">' . esc_html__( 'Time zone', 'astro96-api' ) . '</label><select id="astro96_timezone" name="astro96_timezone">';
		foreach ( timezone_identifiers_list() as $tz ) {
			printf( '<option value="%1$s"%2$s>%1$s</option>', esc_attr( $tz ), selected( $tz, $zone, false ) );
		}
		echo '</select></p></fieldset>';
	}

	/**
	 * The posted birth details, checked. An array, or a message saying what is wrong.
	 *
	 * @return array|string
	 */
	private static function posted_birth() {
		if ( ! isset( $_POST['astro96_birth_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['astro96_birth_nonce'] ) ), 'astro96_birth' ) ) {
			return __( 'Please reload the page and enter the birth details again.', 'astro96-api' );
		}
		$get  = static function ( $k ) {
			return isset( $_POST[ $k ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		};
		$date = $get( 'astro96_date' );
		$time = $get( 'astro96_time' );
		$lat  = $get( 'astro96_latitude' );
		$lon  = $get( 'astro96_longitude' );
		$tz   = $get( 'astro96_timezone' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! checkdate( (int) substr( $date, 5, 2 ), (int) substr( $date, 8, 2 ), (int) substr( $date, 0, 4 ) ) ) {
			return __( 'Enter a valid date of birth.', 'astro96-api' );
		}
		if ( ! preg_match( '/^\d{2}:\d{2}$/', $time ) ) {
			return __( 'Enter the time of birth as hours and minutes.', 'astro96-api' );
		}
		if ( ! is_numeric( $lat ) || abs( (float) $lat ) > 90 || ! is_numeric( $lon ) || abs( (float) $lon ) > 180 ) {
			return __( 'Enter the latitude (-90 to 90) and longitude (-180 to 180) of the place of birth.', 'astro96-api' );
		}
		if ( ! in_array( $tz, timezone_identifiers_list(), true ) ) {
			return __( 'Choose the time zone of the place of birth.', 'astro96-api' );
		}
		return array(
			'name'      => substr( $get( 'astro96_name' ), 0, 120 ),
			'place'     => substr( $get( 'astro96_place' ), 0, 160 ),
			'datetime'  => $date . 'T' . $time . ':00',
			'timezone'  => $tz,
			'latitude'  => round( (float) $lat, 5 ),
			'longitude' => round( (float) $lon, 5 ),
		);
	}

	/**
	 * @param bool $ok         Valid so far.
	 * @param int  $product_id Product id.
	 * @return bool
	 */
	public static function validate( $ok, $product_id ) {
		if ( ! self::is_report( $product_id ) ) {
			return $ok;
		}
		$birth = self::posted_birth();
		if ( is_string( $birth ) ) {
			wc_add_notice( $birth, 'error' );
			return false;
		}
		return $ok;
	}

	/**
	 * Each report is its own cart line (the birth details differ), so a unique key keeps lines apart.
	 *
	 * @param array $data       Cart item data.
	 * @param int   $product_id Product id.
	 * @return array
	 */
	public static function cart_item_data( $data, $product_id ) {
		if ( self::is_report( $product_id ) ) {
			$birth = self::posted_birth();
			if ( is_array( $birth ) ) {
				$data['astro96_birth'] = $birth;
				$data['astro96_key']   = wp_generate_uuid4();
			}
		}
		return $data;
	}

	/**
	 * @param array $items     Shown item data.
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public static function show_in_cart( $items, $cart_item ) {
		if ( ! empty( $cart_item['astro96_birth'] ) ) {
			$b       = $cart_item['astro96_birth'];
			$items[] = array( 'key' => __( 'For', 'astro96-api' ), 'value' => esc_html( trim( $b['name'] . ', ' . str_replace( 'T', ' ', substr( $b['datetime'], 0, 16 ) ) . ', ' . $b['place'], ', ' ) ) );
		}
		return $items;
	}

	/**
	 * @param WC_Order_Item_Product $item     Order item.
	 * @param string                $cart_key Cart key.
	 * @param array                 $values   Cart item.
	 */
	public static function save_to_order( $item, $cart_key, $values ) {
		if ( ! empty( $values['astro96_birth'] ) ) {
			$b = $values['astro96_birth'];
			$item->add_meta_data( '_astro96_birth', $b, true );
			$item->add_meta_data( __( 'Report for', 'astro96-api' ), trim( $b['name'] . ', ' . str_replace( 'T', ' ', substr( $b['datetime'], 0, 16 ) ) . ', ' . $b['place'], ', ' ), true );
		}
	}

	/* ── Fulfilment ───────────────────────────────────────────────────────────────────────────────── */

	/**
	 * Start a job for every report item of a paid order that has none yet. Safe to call many times.
	 *
	 * @param int $order_id Order id.
	 */
	public static function fulfil( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->is_paid() ) {
			return;
		}
		foreach ( $order->get_items() as $item_id => $item ) {
			if ( ! $item->get_meta( '_astro96_birth' ) || $item->get_meta( '_astro96_job' ) || 'failed' === $item->get_meta( '_astro96_state' ) ) {
				continue;
			}
			self::start( $order, $item, 1 );
		}
	}

	/**
	 * The job request for one item, from its product's settings.
	 *
	 * @param WC_Order_Item_Product $item Order item.
	 * @return array [kind, body]
	 */
	private static function job_request( $item ) {
		$pid   = $item->get_product_id();
		$birth = $item->get_meta( '_astro96_birth' );
		$kind  = 'audio' === get_post_meta( $pid, '_astro96_kind', true ) ? 'audio' : 'pdf';
		$body  = array(
			'capability' => get_post_meta( $pid, '_astro96_capability', true ) ? get_post_meta( $pid, '_astro96_capability', true ) : 'classical-kundli-report',
			'input'      => array(
				'datetime'  => $birth['datetime'],
				'timezone'  => $birth['timezone'],
				'latitude'  => $birth['latitude'],
				'longitude' => $birth['longitude'],
			),
			'language'   => get_post_meta( $pid, '_astro96_language', true ) ? get_post_meta( $pid, '_astro96_language', true ) : 'en',
		);
		if ( 'audio' === $kind ) {
			$body += array(
				'minutes'       => (int) get_post_meta( $pid, '_astro96_minutes', true ) ? (int) get_post_meta( $pid, '_astro96_minutes', true ) : 5,
				'voice'         => get_post_meta( $pid, '_astro96_voice', true ) ? get_post_meta( $pid, '_astro96_voice', true ) : 'meera',
				'tone'          => get_post_meta( $pid, '_astro96_tone', true ) ? get_post_meta( $pid, '_astro96_tone', true ) : 'warm',
				'format'        => 'yes' === get_post_meta( $pid, '_astro96_dialogue', true ) ? 'dialogue' : 'monologue',
				'music'         => 'yes' === get_post_meta( $pid, '_astro96_music', true ),
				'listener_name' => '' !== $birth['name'] ? $birth['name'] : null,
			);
		} else {
			$body['chart_style'] = get_post_meta( $pid, '_astro96_chart_style', true ) ? get_post_meta( $pid, '_astro96_chart_style', true ) : 'north';
			$branding            = Astro96_Settings::branding();
			if ( $branding ) {
				$body['branding'] = $branding;
			}
		}
		return array( $kind, $body );
	}

	/**
	 * Submit one item's job. The key names the site, order, item and attempt: a repeat of the same attempt is the same job.
	 *
	 * @param WC_Order              $order   Order.
	 * @param WC_Order_Item_Product $item    Item.
	 * @param int                   $attempt 1 to MAX_ATTEMPT.
	 */
	private static function start( $order, $item, $attempt ) {
		list( $kind, $body ) = self::job_request( $item );
		$key                 = 'wc-' . substr( md5( home_url() ), 0, 10 ) . '-' . $order->get_id() . '-' . $item->get_id() . '-' . $attempt;
		$job                 = Astro96_Client::request( 'POST', 'jobs/' . $kind, $body, $key );
		$item->update_meta_data( '_astro96_attempt', $attempt );
		if ( is_wp_error( $job ) ) {
			$data = $job->get_error_data();
			if ( ! empty( $data['retryable'] ) && $attempt < self::MAX_ATTEMPT ) {
				$item->update_meta_data( '_astro96_state', 'retry' );
				$item->save();
				self::remember( $order->get_id(), $item->get_id() );
				return;
			}
			self::fail( $order, $item, $job->get_error_message() );
			return;
		}
		$item->update_meta_data( '_astro96_job', sanitize_text_field( $job['id'] ) );
		$item->update_meta_data( '_astro96_kind', $kind );
		$item->update_meta_data( '_astro96_state', 'running' );
		$item->save();
		/* translators: 1: product name, 2: job id */
		$order->add_order_note( sprintf( __( '96Astro: report job started for %1$s (%2$s).', 'astro96-api' ), $item->get_name(), $job['id'] ) );
		self::remember( $order->get_id(), $item->get_id() );
	}

	/**
	 * Track an item until it is finished, and make sure the poller runs.
	 *
	 * @param int $order_id Order id.
	 * @param int $item_id  Item id.
	 */
	private static function remember( $order_id, $item_id ) {
		$pending                            = (array) get_option( self::PENDING, array() );
		$pending[ $order_id . ':' . $item_id ] = array( (int) $order_id, (int) $item_id );
		update_option( self::PENDING, $pending, false );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 60, 'astro96_five_minutes', self::CRON );
		}
	}

	/**
	 * @param int $order_id Order id.
	 * @param int $item_id  Item id.
	 */
	private static function forget( $order_id, $item_id ) {
		$pending = (array) get_option( self::PENDING, array() );
		unset( $pending[ $order_id . ':' . $item_id ] );
		update_option( self::PENDING, $pending, false );
		if ( ! $pending ) {
			wp_clear_scheduled_hook( self::CRON );
		}
	}

	/**
	 * @param array $schedules Cron schedules.
	 * @return array
	 */
	public static function schedule( $schedules ) {
		$schedules['astro96_five_minutes'] = array( 'interval' => 300, 'display' => __( 'Every five minutes', 'astro96-api' ) );
		return $schedules;
	}

	/** Check every unfinished job; deliver, retry or give up. */
	public static function poll() {
		foreach ( (array) get_option( self::PENDING, array() ) as $pair ) {
			list( $order_id, $item_id ) = $pair;
			$order                      = wc_get_order( $order_id );
			$item                       = $order ? $order->get_item( $item_id ) : null;
			if ( ! $item ) {
				self::forget( $order_id, $item_id );
				continue;
			}
			if ( 'ready' === $item->get_meta( '_astro96_state' ) ) {
				self::notify( $order, $item ); // The report is made; only the email is still owed. Never regenerate it.
				continue;
			}
			$attempt = (int) $item->get_meta( '_astro96_attempt' );
			if ( 'retry' === $item->get_meta( '_astro96_state' ) ) {
				self::start( $order, $item, $attempt + 1 );
				continue;
			}
			$job = Astro96_Client::request( 'GET', 'jobs/' . rawurlencode( (string) $item->get_meta( '_astro96_job' ) ) );
			if ( is_wp_error( $job ) ) {
				continue; // A network problem: try again on the next run.
			}
			if ( 'succeeded' === $job['status'] && ! empty( $job['download_url'] ) ) {
				self::deliver( $order, $item, $job );
			} elseif ( in_array( $job['status'], array( 'failed', 'expired' ), true ) ) {
				if ( $attempt < self::MAX_ATTEMPT ) {
					$item->delete_meta_data( '_astro96_job' );
					$item->save();
					self::start( $order, $item, $attempt + 1 );
				} else {
					self::fail( $order, $item, isset( $job['error']['message'] ) ? $job['error']['message'] : __( 'The report could not be made.', 'astro96-api' ) );
				}
			}
		}
	}

	/** The protected folder the finished files are kept in (no directory listing, no direct access). */
	private static function folder() {
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . self::DIR;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $dir . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return $dir;
	}

	/**
	 * Keep the file, email the buyer and note the order.
	 *
	 * @param WC_Order              $order Order.
	 * @param WC_Order_Item_Product $item  Item.
	 * @param array                 $job   The finished job.
	 */
	private static function deliver( $order, $item, $job ) {
		$bytes = Astro96_Client::download( $job['download_url'] );
		if ( is_wp_error( $bytes ) || '' === $bytes ) {
			return; // Try again on the next run, with a fresh link.
		}
		$ext  = 'audio' === $item->get_meta( '_astro96_kind' ) ? 'mp3' : 'pdf';
		$name = wp_generate_password( 24, false ) . '.' . $ext;
		file_put_contents( self::folder() . '/' . $name, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$item->update_meta_data( '_astro96_file', $name );
		$item->update_meta_data( '_astro96_state', 'ready' );
		$item->save();
		/* translators: %s: product name */
		$order->add_order_note( sprintf( __( '96Astro: %s is ready.', 'astro96-api' ), $item->get_name() ) );
		self::notify( $order, $item );
	}

	/**
	 * Email the buyer their link. The item stays in the pending list until the mailer accepts the email, so a failed send
	 * is retried on later runs (the report itself is never made or charged again); after MAX_MAIL tries the order note
	 * says so and the shop owner is told.
	 *
	 * @param WC_Order              $order Order.
	 * @param WC_Order_Item_Product $item  Item.
	 */
	private static function notify( $order, $item ) {
		if ( 'yes' === $item->get_meta( '_astro96_notified' ) ) {
			self::forget( $order->get_id(), $item->get_id() );
			return;
		}
		$link = self::link( $order, $item );
		/* translators: %s: product name */
		$subject = sprintf( __( 'Your %s is ready', 'astro96-api' ), $item->get_name() );
		/* translators: 1: buyer first name, 2: product name, 3: link */
		$message = sprintf( __( "Hello %1\$s,\n\nYour %2\$s is ready. Download it here:\n%3\$s\n\nThe link is personal to your order. You can also find it in your order details.", 'astro96-api' ), $order->get_billing_first_name(), $item->get_name(), $link );
		if ( wp_mail( $order->get_billing_email(), $subject, $message ) ) {
			$item->update_meta_data( '_astro96_notified', 'yes' );
			$item->save();
			self::forget( $order->get_id(), $item->get_id() );
			/* translators: %s: product name */
			$order->add_order_note( sprintf( __( '96Astro: the buyer was emailed the link to %s.', 'astro96-api' ), $item->get_name() ) );
			return;
		}
		$tries = (int) $item->get_meta( '_astro96_mail_tries' ) + 1;
		$item->update_meta_data( '_astro96_mail_tries', $tries );
		$item->save();
		if ( $tries >= self::MAX_MAIL ) {
			self::forget( $order->get_id(), $item->get_id() );
			/* translators: 1: product name, 2: number of tries */
			$order->add_order_note( sprintf( __( '96Astro: %1$s is ready, but the email to the buyer failed %2$d times. The download link is in their order details.', 'astro96-api' ), $item->get_name(), $tries ) );
			/* translators: %d: order number */
			wp_mail( get_option( 'admin_email' ), sprintf( __( 'The report email for order #%d could not be sent', 'astro96-api' ), $order->get_id() ), $order->get_edit_order_url() );
			return;
		}
		self::remember( $order->get_id(), $item->get_id() ); // keep polling: the next run tries the email again
	}

	/**
	 * Give up on an item: note the order and tell the shop owner.
	 *
	 * @param WC_Order              $order  Order.
	 * @param WC_Order_Item_Product $item   Item.
	 * @param string                $reason Why.
	 */
	private static function fail( $order, $item, $reason ) {
		$item->update_meta_data( '_astro96_state', 'failed' );
		$item->save();
		self::forget( $order->get_id(), $item->get_id() );
		/* translators: 1: product name, 2: reason */
		$order->add_order_note( sprintf( __( '96Astro: %1$s could not be made: %2$s Nothing was charged by 96Astro for the failed job.', 'astro96-api' ), $item->get_name(), $reason ) );
		/* translators: %d: order number */
		wp_mail( get_option( 'admin_email' ), sprintf( __( 'A report for order #%d could not be made', 'astro96-api' ), $order->get_id() ), $reason . "\n\n" . $order->get_edit_order_url() );
	}

	/* ── Download ─────────────────────────────────────────────────────────────────────────────────── */

	/**
	 * The signature over an order item: only this order's buyer has it.
	 *
	 * @param WC_Order              $order Order.
	 * @param WC_Order_Item_Product $item  Item.
	 * @return string
	 */
	private static function token( $order, $item ) {
		return hash_hmac( 'sha256', $order->get_id() . '|' . $item->get_id() . '|' . $order->get_order_key(), wp_salt( 'auth' ) );
	}

	/**
	 * @param WC_Order              $order Order.
	 * @param WC_Order_Item_Product $item  Item.
	 * @return string
	 */
	private static function link( $order, $item ) {
		return add_query_arg( array( 'astro96_report' => $item->get_id(), 'order' => $order->get_id(), 'token' => self::token( $order, $item ) ), home_url( '/' ) );
	}

	/**
	 * In the order details (thank-you page, My Account, emails): the download link once ready.
	 *
	 * @param int                   $item_id Item id.
	 * @param WC_Order_Item_Product $item    Item.
	 * @param WC_Order              $order   Order.
	 */
	public static function download_link_in_order( $item_id, $item, $order ) {
		if ( 'ready' === $item->get_meta( '_astro96_state' ) ) {
			printf( '<p><a href="%s">%s</a></p>', esc_url( self::link( $order, $item ) ), esc_html__( 'Download your report', 'astro96-api' ) );
		} elseif ( $item->get_meta( '_astro96_birth' ) && 'failed' !== $item->get_meta( '_astro96_state' ) && $order->is_paid() ) {
			echo '<p>' . esc_html__( 'Your report is being prepared. We will email you when it is ready.', 'astro96-api' ) . '</p>';
		}
	}

	/** Serve a finished file to whoever holds the order's signed link. */
	public static function serve() {
		if ( empty( $_GET['astro96_report'] ) || empty( $_GET['order'] ) || empty( $_GET['token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- signed link, checked below.
			return;
		}
		$order = wc_get_order( absint( $_GET['order'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$item  = $order ? $order->get_item( absint( $_GET['astro96_report'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token = sanitize_text_field( wp_unslash( $_GET['token'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $item || ! hash_equals( self::token( $order, $item ), $token ) || 'ready' !== $item->get_meta( '_astro96_state' ) ) {
			wp_die( esc_html__( 'This download link is not valid.', 'astro96-api' ), '', array( 'response' => 404 ) );
		}
		$name = basename( (string) $item->get_meta( '_astro96_file' ) );
		$path = self::folder() . '/' . $name;
		if ( '' === $name || ! is_readable( $path ) ) {
			wp_die( esc_html__( 'The file is no longer available. Please contact the shop.', 'astro96-api' ), '', array( 'response' => 410 ) );
		}
		$mp3 = '.mp3' === substr( $name, -4 );
		nocache_headers();
		header( 'Content-Type: ' . ( $mp3 ? 'audio/mpeg' : 'application/pdf' ) );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $item->get_name() ) . ( $mp3 ? '.mp3' : '.pdf' ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}
}
