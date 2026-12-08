<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Shipping_Message {

	const COUNTDOWN_WINDOW = 28800;

	public static function init() {

		add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_shipping_message_cutoff', array( __CLASS__, 'sanitize_cutoff' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_shipping_message_same_day_cutoff', array( __CLASS__, 'sanitize_same_day_cutoff' ) );

		add_action( 'woocommerce_admin_field_hupiko_closed_days', array( __CLASS__, 'render_closed_days_field' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_shipping_message_closed_days', array( __CLASS__, 'sanitize_closed_days' ), 10, 3 );

		if ( ! hupiko_on( 'hupiko_shipping_message_enabled' ) ) {
			return;
		}
		add_shortcode( 'hupiko-shippingmessage', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ), 99999 );

		if ( hupiko_on( 'hupiko_shipping_message_product_page' ) ) {

			add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'product_page' ), 35 );

			add_action( 'woocommerce_after_add_to_cart_form', array( __CLASS__, 'product_page' ), 5 );
		}
	}

	public static function normalize_cutoff( $cutoff ) {
		$cutoff = str_replace( array( '.', ',' ), ':', trim( (string) $cutoff ) );
		if ( preg_match( '/^(\d{1,2}):(\d{1,2})$/', $cutoff, $m ) && (int) $m[1] <= 23 && (int) $m[2] <= 59 ) {
			return sprintf( '%02d:%02d', (int) $m[1], (int) $m[2] );
		}
		return '';
	}

	public static function sanitize_cutoff( $value ) {
		$normalized = self::normalize_cutoff( $value );
		if ( '' !== $normalized ) {
			return $normalized;
		}
		if ( class_exists( 'WC_Admin_Settings' ) ) {
			WC_Admin_Settings::add_error( __( 'Cutoff time must be in "HH:MM" format (e.g. 18:00). The invalid value was not saved; the previous value was kept.', 'hupiko' ) );
		}
		$current = self::normalize_cutoff( get_option( 'hupiko_shipping_message_cutoff', '18:00' ) );
		return '' !== $current ? $current : '18:00';
	}

	public static function sanitize_same_day_cutoff( $value ) {
		$normalized = self::normalize_cutoff( $value );
		if ( '' !== $normalized ) {
			return $normalized;
		}
		if ( class_exists( 'WC_Admin_Settings' ) ) {
			WC_Admin_Settings::add_error( __( 'Cutoff time must be in "HH:MM" format (e.g. 18:00). The invalid value was not saved; the previous value was kept.', 'hupiko' ) );
		}
		$current = self::normalize_cutoff( get_option( 'hupiko_shipping_message_same_day_cutoff', '12:00' ) );
		return '' !== $current ? $current : '12:00';
	}

	public static function parse_holidays( $raw ) {
		$list = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $raw ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || 0 === strpos( $line, '#' ) ) {
				continue;
			}
			$date = trim( strtok( $line, '|' ) );

			if ( preg_match( '/^(\d{2})-(\d{2})-(\d{4})$/', $date, $m ) ) {
				$list[ $m[3] . '-' . $m[2] . '-' . $m[1] ] = true;
			} elseif ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				$list[ $date ] = true;
			}
		}
		return $list;
	}

	public static function national_holidays() {
		return array(
			'01-01' => __( 'January 1 - New Year', 'hupiko' ),
			'04-23' => __( 'April 23 - National Sovereignty and Children\'s Day', 'hupiko' ),
			'05-01' => __( 'May 1 - Labour and Solidarity Day', 'hupiko' ),
			'05-19' => __( 'May 19 - Commemoration of Ataturk, Youth and Sports Day', 'hupiko' ),
			'07-15' => __( 'July 15 - Democracy and National Unity Day', 'hupiko' ),
			'08-30' => __( 'August 30 - Victory Day', 'hupiko' ),
			'10-29' => __( 'October 29 - Republic Day', 'hupiko' ),
		);
	}

	public static function closed_day_options() {
		return array(
			'saturday' => __( 'No Saturday shipping', 'hupiko' ),
			'sunday'   => __( 'No Sunday shipping', 'hupiko' ),
		) + self::national_holidays();
	}

	public static function selected_closed_days() {
		$opt = get_option( 'hupiko_shipping_message_closed_days', false );
		if ( false === $opt ) {
			return array_keys( self::closed_day_options() );
		}
		return array_values( array_intersect( (array) $opt, array_keys( self::closed_day_options() ) ) );
	}

	public static function saturday_closed() {
		return in_array( 'saturday', self::selected_closed_days(), true );
	}

	public static function sunday_closed() {
		return in_array( 'sunday', self::selected_closed_days(), true );
	}

	public static function national_holiday_dates( DateTime $now ) {
		$mds   = array_intersect( self::selected_closed_days(), array_keys( self::national_holidays() ) );
		$dates = array();
		$years = array( (int) $now->format( 'Y' ), (int) $now->format( 'Y' ) + 1 );
		foreach ( $mds as $md ) {
			foreach ( $years as $y ) {
				$dates[ $y . '-' . $md ] = true;
			}
		}
		return $dates;
	}

	public static function next_shipping_day( DateTime $after, array $holidays, $sat_closed, $sun_closed ) {
		$day = ( clone $after )->modify( '+1 day' )->setTime( 0, 0, 0 );
		for ( $i = 0; $i < 60; $i++ ) {
			$dow  = (int) $day->format( 'N' );
			$date = $day->format( 'Y-m-d' );
			if ( ( 6 === $dow && $sat_closed ) || ( 7 === $dow && $sun_closed ) || isset( $holidays[ $date ] ) ) {
				$day->modify( '+1 day' );
				continue;
			}
			break;
		}
		return $day;
	}

	public static function compute( DateTime $now, $cutoff, array $holidays, $sat_closed, $sun_closed, $same_day = false, $same_day_cutoff = '' ) {
		if ( ! preg_match( '/^(\d{1,2}):(\d{2})$/', trim( (string) $cutoff ), $m ) ) {
			return null;
		}
		$hour   = min( 23, (int) $m[1] );
		$minute = min( 59, (int) $m[2] );

		if ( $same_day && preg_match( '/^(\d{1,2}):(\d{2})$/', trim( (string) $same_day_cutoff ), $sm ) ) {
			$dow  = (int) $now->format( 'N' );
			$date = $now->format( 'Y-m-d' );
			$today_open = ! ( ( 6 === $dow && $sat_closed ) || ( 7 === $dow && $sun_closed ) || isset( $holidays[ $date ] ) );
			if ( $today_open ) {
				$sd_hour   = min( 23, (int) $sm[1] );
				$sd_minute = min( 59, (int) $sm[2] );
				$sd_last   = ( clone $now )->setTime( $sd_hour, $sd_minute, 0 );
				if ( $sd_last > $now ) {
					return array(
						'ship_day'   => ( clone $now )->setTime( 0, 0, 0 ),
						'last_order' => $sd_last,
						'cutoff'     => sprintf( '%02d:%02d', $sd_hour, $sd_minute ),
						'same_day'   => true,
					);
				}
			}
		}

		$start = clone $now;
		for ( $i = 0; $i < 60; $i++ ) {
			$ship_day   = self::next_shipping_day( $start, $holidays, $sat_closed, $sun_closed );
			$last_order = ( clone $ship_day )->modify( '-1 day' )->setTime( $hour, $minute, 0 );
			if ( $last_order > $now ) {
				return array(
					'ship_day'   => $ship_day,
					'last_order' => $last_order,
					'cutoff'     => sprintf( '%02d:%02d', $hour, $minute ),
				);
			}
			$start = clone $ship_day;
		}
		return null;
	}

	public static function day_name_tr( DateTime $dt ) {
		$days = array(
			1 => __( 'Monday', 'hupiko' ),
			__( 'Tuesday', 'hupiko' ),
			__( 'Wednesday', 'hupiko' ),
			__( 'Thursday', 'hupiko' ),
			__( 'Friday', 'hupiko' ),
			__( 'Saturday', 'hupiko' ),
			__( 'Sunday', 'hupiko' ),
		);
		return $days[ (int) $dt->format( 'N' ) ];
	}

	public static function date_tr( DateTime $dt ) {
		$months = array(
			1 => __( 'January', 'hupiko' ),
			__( 'February', 'hupiko' ),
			__( 'March', 'hupiko' ),
			__( 'April', 'hupiko' ),
			__( 'May', 'hupiko' ),
			__( 'June', 'hupiko' ),
			__( 'July', 'hupiko' ),
			__( 'August', 'hupiko' ),
			__( 'September', 'hupiko' ),
			__( 'October', 'hupiko' ),
			__( 'November', 'hupiko' ),
			__( 'December', 'hupiko' ),
		);
		return $dt->format( 'j' ) . ' ' . $months[ (int) $dt->format( 'n' ) ];
	}

	public static function build_message( $cutoff = '', ?DateTime $now = null ) {

		$cutoff = self::normalize_cutoff( $cutoff );
		if ( '' === $cutoff ) {
			$cutoff = self::normalize_cutoff( get_option( 'hupiko_shipping_message_cutoff', '18:00' ) );
		}
		if ( '' === $cutoff ) {
			$cutoff = '18:00';
		}
		$now = $now ? $now : new DateTime( 'now', wp_timezone() );

		$same_day_cutoff = self::normalize_cutoff( get_option( 'hupiko_shipping_message_same_day_cutoff', '12:00' ) );
		if ( '' === $same_day_cutoff ) {
			$same_day_cutoff = '12:00';
		}

		$holidays = self::parse_holidays( get_option( 'hupiko_shipping_message_holidays', '' ) )
			+ self::national_holiday_dates( $now );
		$result = self::compute(
			$now,
			$cutoff,
			$holidays,
			self::saturday_closed(),
			self::sunday_closed(),
			hupiko_on( 'hupiko_shipping_message_same_day' ),
			$same_day_cutoff
		);
		if ( ! $result ) {
			return '';
		}

		$message = self::window_text( $result, $now, false );

		$future    = array();
		$probe     = clone $result['last_order'];
		$same_day  = hupiko_on( 'hupiko_shipping_message_same_day' );
		for ( $i = 0; $i < 2; $i++ ) {
			$probe = ( clone $probe )->modify( '+1 minute' );
			$next  = self::compute( $probe, $cutoff, $holidays, self::saturday_closed(), self::sunday_closed(), $same_day, $same_day_cutoff );
			if ( ! $next ) {
				break;
			}
			$future[] = array(
				'd' => $next['last_order']->getTimestamp(),
				'h' => self::window_text( $next, $probe, true ),
			);
			$probe = clone $next['last_order'];
		}

		return '<div class="hupiko-shipmsg" data-deadline="' . esc_attr( $result['last_order']->getTimestamp() ) . '"'
			. ( $future ? ' data-windows="' . esc_attr( wp_json_encode( $future ) ) . '"' : '' ) . '>'
			. '<span class="hupiko-shipmsg-icon" aria-hidden="true">🚚</span>'
			. '<span class="hupiko-shipmsg-text">' . $message . '</span>'
			. '</div>';
	}

	private static function window_text( array $result, DateTime $now, $absolute ) {
		$ship_day   = $result['ship_day'];
		$last_order = $result['last_order'];
		$cutoff_str = $result['cutoff'];

		$today    = $now->format( 'Y-m-d' );
		$tomorrow = ( clone $now )->modify( '+1 day' )->format( 'Y-m-d' );
		$ship_str = $ship_day->format( 'Y-m-d' );
		$last_str = $last_order->format( 'Y-m-d' );

		if ( ! $absolute && $ship_str === $today ) {
			$ship_label = __( 'today', 'hupiko' );
		} elseif ( ! $absolute && $ship_str === $tomorrow ) {
			$ship_label = __( 'tomorrow', 'hupiko' );
		} else {
			/* translators: %1$s: date (e.g. 3 January), %2$s: day name (e.g. Saturday) */
			$ship_label = sprintf( __( '%2$s, %1$s', 'hupiko' ), self::date_tr( $ship_day ), self::day_name_tr( $ship_day ) );
		}

		$remaining = $last_order->getTimestamp() - $now->getTimestamp();

		if ( ! $absolute && $last_str === $today ) {

			$deadline_part = ( $remaining <= self::COUNTDOWN_WINDOW )
				/* translators: %s: cutoff time (e.g. 16:00) */
				? '<strong><span class="hupiko-shipmsg-countdown">' . sprintf( esc_html__( 'by %s today', 'hupiko' ), esc_html( $cutoff_str ) ) . '</span></strong>'
				/* translators: %s: cutoff time (e.g. 16:00) */
				: sprintf( __( 'by <strong>%s</strong> today', 'hupiko' ), esc_html( $cutoff_str ) );
		} else {
			/* translators: %1$s: date (e.g. 3 January), %2$s: day name (e.g. Saturday) */
			$last_label    = sprintf( __( '%2$s, %1$s', 'hupiko' ), self::date_tr( $last_order ), self::day_name_tr( $last_order ) );
			/* translators: %1$s: last order date with day name, %2$s: cutoff time (e.g. 16:00) */
			$deadline_part = sprintf( __( 'by <strong>%2$s</strong> on <strong>%1$s</strong>', 'hupiko' ), esc_html( $last_label ), esc_html( $cutoff_str ) );
		}

		/* translators: %1$s: order deadline phrase (may contain HTML), %2$s: shipping day (e.g. tomorrow) */
		return sprintf( __( 'If you order %1$s, it ships <strong>%2$s</strong>!', 'hupiko' ), $deadline_part, esc_html( $ship_label ) );
	}

	public static function shortcode( $atts ) {
		$atts   = shortcode_atts( array( 'cutoff' => '', 'saat' => '' ), $atts, 'hupiko-shippingmessage' );
		$cutoff = '' !== $atts['cutoff'] ? $atts['cutoff'] : $atts['saat'];
		$html   = self::build_message( $cutoff );
		if ( '' === $html ) {
			return '';
		}
		self::enqueue_style();
		$js = self::countdown_js();
		return ( '' !== $js ? wp_get_inline_script_tag( $js ) : '' ) . wp_kses_post( $html );
	}

	public static function product_page() {
		global $product;

		static $rendered = false;
		if ( $rendered || ! $product instanceof WC_Product || ! $product->is_in_stock() || ! $product->needs_shipping() ) {
			return;
		}

		if ( class_exists( 'Hupiko_Catalog_Mode' ) && Hupiko_Catalog_Mode::applies( $product ) ) {
			return;
		}
		$rendered = true;
		$html     = self::build_message();
		if ( '' === $html ) {
			return;
		}
		self::enqueue_style();
		$js = self::countdown_js();
		if ( '' !== $js ) {
			wp_print_inline_script_tag( $js );
		}
		echo wp_kses_post( $html );
	}

	public static function enqueue_style() {
		if ( ! wp_style_is( 'hupiko-shipping-message', 'registered' ) ) {
			wp_register_style( 'hupiko-shipping-message', HUPIKO_URL . 'assets/shipping-message.css', array(), HUPIKO_VERSION );
		}
		wp_enqueue_style( 'hupiko-shipping-message' );
	}

	public static function enqueue_assets() {
		self::enqueue_style();
	}

	private static function countdown_js() {
		static $done = false;
		if ( $done ) {
			return '';
		}
		$done = true;
		return '
(function(){function init(){document.querySelectorAll(".hupiko-shipmsg[data-deadline]").forEach(function(box){
var deadline=parseInt(box.dataset.deadline,10)*1000;if(!deadline)return;
var text=box.querySelector(".hupiko-shipmsg-text"),span=box.querySelector(".hupiko-shipmsg-countdown"),timer=null;
var windows=[];try{windows=JSON.parse(box.dataset.windows||"[]");}catch(e){}
function roll(){if(timer){clearInterval(timer);timer=null;}
var w=null;for(var i=0;i<windows.length;i++){if(windows[i].d*1000>Date.now()){w=windows[i];break;}}
if(!w||!text){box.style.display="none";return;}
deadline=w.d*1000;text.innerHTML=w.h;span=null;schedule();}
function tick(){var left=Math.floor((deadline-Date.now())/1000);
if(left<=0){roll();return;}
if(span){var h=Math.floor(left/3600),m=Math.ceil((left-h*3600)/60);
if(m===60){h++;m=0;}
span.textContent=(h>0?h+" ' . esc_js( _x( 'hr', 'shipping countdown', 'hupiko' ) ) . ' ":"")+m+" ' . esc_js( _x( 'min left', 'shipping countdown', 'hupiko' ) ) . '";}}
function schedule(){if(span){timer=setInterval(tick,1000);}
else{var left=deadline-Date.now();if(left>0){setTimeout(tick,Math.min(left+1000,2147483647));}}
tick();}
schedule();});}
if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",init);}else{init();}
})();';
	}

	public static function settings_fields() {
		if ( 'message' !== Hupiko_Settings::current_section() ) {
			return array();
		}
		return array(
			array(
				'title' => __( 'Shipping Message', 'hupiko' ),
				'type'  => 'title',
				'desc'  => __( 'Shows visitors a "If you order by 16:00 today, it ships tomorrow!" box. Shortcode: <code>[hupiko-shippingmessage]</code>, page-specific cutoff time: <code>[hupiko-shippingmessage cutoff="14:00"]</code>.', 'hupiko' ),
				'id'    => 'hupiko_shipping_message_section',
				'hupiko_preview' => 'shipping-message.webp',
			),

			array(
				'title'    => __( 'Shipping message', 'hupiko' ),
				'desc'     => __( 'Enable', 'hupiko' ),
				'desc_tip' => __( 'Shows the shipping message box on the site.', 'hupiko' ),
				'hupiko_more' => __( 'It switches to a live countdown in the last 8 hours; when time runs out the message rolls over to the next shipping window (no stale promise is shown even on cached pages).', 'hupiko' ),
				'id'       => 'hupiko_shipping_message_enabled',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'    => __( 'Show on product page', 'hupiko' ),
				'desc'     => __( 'Show automatically above the add to cart button', 'hupiko' ),
				'desc_tip' => __( 'Only shown for in-stock products that need shipping.', 'hupiko' ),
				'hupiko_more' => __( 'Turn it off to place the box yourself with the [hupiko-shippingmessage] shortcode.', 'hupiko' ),
				'id'       => 'hupiko_shipping_message_product_page',
				'type'     => 'checkbox',
				'default'  => 'no',
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_shipping_message_enabled' ),
			),

			array(
				'title'    => __( 'Same-day shipping', 'hupiko' ),
				'desc'     => __( 'Enable', 'hupiko' ),
				'id'       => 'hupiko_shipping_message_same_day',
				'type'     => 'checkbox',
				'default'  => 'no',
				'desc_tip' => false,
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_shipping_message_enabled' ),
			),
			array(
				'title'       => __( 'Same-day order deadline', 'hupiko' ),
				'desc'        => __( 'Orders placed by this time ship the same day ("ships today").', 'hupiko' ),
				'hupiko_more' => __( 'Orders placed by this time are shipped the same day and the message says "ships today"; after it, the message switches to the next-day logic (the daily cutoff time setting). Example: with 12:00, an order at 10:00 shows "today", one at 14:00 shows "tomorrow" per the cutoff time. Only applies while "Same-day shipping" is on.', 'hupiko' ),
				'id'          => 'hupiko_shipping_message_same_day_cutoff',
				'type'        => 'text',
				'default'     => '12:00',
				'css'         => 'width:80px;',
				'placeholder' => '12:00',
				'desc_tip'    => false,
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_shipping_message_same_day' ),
			),
			array(
				'title'    => __( 'Cutoff time', 'hupiko' ),
				'desc'     => __( 'The daily order deadline.', 'hupiko' ),
				'hupiko_more' => __( 'Orders placed by this time reach the nearest shipping day; later orders roll over to the next shipping day. The "ships tomorrow" promise to the customer is based on this time. Example: with an 18:00 cutoff, an order at 17:00 shows "tomorrow", while one at 19:00 shows the day after. This is also the time shown in the message on the product page.', 'hupiko' ),
				'id'       => 'hupiko_shipping_message_cutoff',
				'type'     => 'text',
				'default'  => '18:00',
				'css'      => 'width:80px;',
				'placeholder' => '18:00',
				'desc_tip' => false,
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_shipping_message_enabled' ),
			),
			array(
				'title'             => __( 'Holiday days', 'hupiko' ),
				'desc'              => __( 'Days you check are treated as closed and are skipped when the shipping day is calculated.', 'hupiko' ),
				'hupiko_more'       => __( 'Weekends and Turkey\'s fixed public holidays are ready in the list, so just tick the ones you want. Religious holidays whose dates shift every year (Ramadan, Sacrifice Feast) and any other store-specific closed days are added by hand in the Custom holidays box.', 'hupiko' ),
				'id'                => 'hupiko_shipping_message_closed_days',
				'type'              => 'hupiko_closed_days',
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_shipping_message_enabled' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_shipping_message_section',
			),
		);
	}

	public static function render_closed_days_field( $value ) {
		$id       = esc_attr( $value['id'] );
		$selected = array_flip( self::selected_closed_days() );
		$extra    = get_option( 'hupiko_shipping_message_holidays', '' );
		$requires = isset( $value['custom_attributes']['data-hupiko-requires'] )
			? (string) $value['custom_attributes']['data-hupiko-requires']
			: '';
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html( $value['title'] ); ?></th>
			<td class="forminp">
				<?php if ( ! empty( $value['desc'] ) ) : ?>
					<p class="description" style="margin:0 0 12px;"><?php echo wp_kses_post( $value['desc'] );  ?></p>
				<?php endif; ?>
				<fieldset class="hupiko-holiday-grid"<?php echo '' !== $requires ? ' data-hupiko-requires="' . esc_attr( $requires ) . '"' : ''; ?>>
					<?php foreach ( self::closed_day_options() as $key => $label ) : ?>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $id ); ?>[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( isset( $selected[ $key ] ) ); ?>>
							<span><?php echo esc_html( $label ); ?></span>
						</label>
					<?php endforeach; ?>
				</fieldset>
				<h4 class="hupiko-holiday-subhead" style="margin:20px 0 8px;font-size:13px;font-weight:600;"><?php echo esc_html__( 'Custom holidays', 'hupiko' ); ?></h4>
				<textarea name="hupiko_shipping_message_holidays" rows="5" class="hupiko-closed-extra" style="min-width:400px;height:110px;font-family:monospace;" placeholder="<?php echo esc_attr( __( "20-03-2026 | Religious Holiday\n27-05-2026 | Sacrifice Feast", 'hupiko' ) ); ?>"><?php echo esc_textarea( $extra ); ?></textarea>
				<p class="description"><?php echo esc_html__( 'Extra closed dates, one per line: DD-MM-YYYY or DD-MM-YYYY | Description. Lines starting with # are comments.', 'hupiko' ); ?></p>
			</td>
		</tr>
		<?php
	}

	public static function sanitize_closed_days( $value, $option, $raw_value ) {

		if ( isset( $_POST['hupiko_shipping_message_holidays'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			update_option( 'hupiko_shipping_message_holidays', sanitize_textarea_field( wp_unslash( $_POST['hupiko_shipping_message_holidays'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}

		$valid = self::closed_day_options();
		$clean = array();
		if ( is_array( $raw_value ) ) {
			foreach ( $raw_value as $k ) {
				if ( isset( $valid[ $k ] ) && ! in_array( $k, $clean, true ) ) {
					$clean[] = $k;
				}
			}
		}
		return $clean;
	}
}
