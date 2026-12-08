<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Native Facebook Pixel / Google Ads support so a merchant doesn't need a
 * separate tracking plugin just to measure funnel performance. Only ever
 * outputs anything on a Quickout step, and only for whichever IDs are
 * actually configured — leaving both blank means this class is a no-op.
 * All script output goes through wp_enqueue_script()/wp_add_inline_script()
 * (no raw <script> tags dumped into the page).
 *
 * Full standard e-commerce event set, all real (none are stubs):
 *  - PageView / gtag `page_view`        — every Quickout step.
 *  - ViewContent / gtag `view_item`     — every Landing step, server-side,
 *                                          with the funnel's real enabled
 *                                          products (ids + value + currency).
 *  - AddToCart / gtag `add_to_cart`     — client-side, from buybox.js on a
 *                                          successful product toggle.
 *  - InitiateCheckout / gtag
 *    `begin_checkout`                   — server-side, alongside ViewContent.
 *                                          Quickout's Landing step already
 *                                          has the Checkout Form live on the
 *                                          same page (no separate "go to
 *                                          checkout" navigation to hook), so
 *                                          this fires the moment the page
 *                                          with a usable checkout form loads
 *                                          — the same convention CartFlows
 *                                          itself uses for single-page funnels.
 *  - Purchase / conversion              — server-side (real order total,
 *                                          currency, order ID) on the Thank
 *                                          You step, piggybacking on the same
 *                                          `woocommerce_thankyou` firing that
 *                                          Quickout_Step_Router already
 *                                          guarantees happens there.
 */
class Quickout_Tracking {

	const OPTION_KEY = 'quickout_tracking';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_save' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_base_pixels' ) );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'render_purchase_event' ), 20 );
	}

	public static function get_settings() {
		return wp_parse_args(
			get_option( self::OPTION_KEY, array() ),
			array(
				'facebook_pixel_id'  => '',
				'google_ads_id'      => '',
				'google_ads_label'   => '',
			)
		);
	}

	public static function register_menu() {
		add_submenu_page(
			'edit.php?post_type=quickout_funnel',
			__( 'Tracking', 'quickout' ),
			__( 'Tracking', 'quickout' ),
			'manage_woocommerce',
			'quickout-tracking',
			array( __CLASS__, 'render_page' )
		);
	}

	public static function handle_save() {
		if ( empty( $_POST['quickout_tracking_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['quickout_tracking_nonce'] ) ), 'quickout_tracking' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		update_option(
			self::OPTION_KEY,
			array(
				'facebook_pixel_id' => sanitize_text_field( wp_unslash( $_POST['quickout_facebook_pixel_id'] ?? '' ) ),
				'google_ads_id'     => sanitize_text_field( wp_unslash( $_POST['quickout_google_ads_id'] ?? '' ) ),
				'google_ads_label'  => sanitize_text_field( wp_unslash( $_POST['quickout_google_ads_label'] ?? '' ) ),
			)
		);

		add_settings_error( 'quickout', 'quickout_tracking_saved', __( 'Tracking settings saved.', 'quickout' ), 'success' );
	}

	private static function is_quickout_step() {
		if ( is_singular( Quickout_Step_CPT::POST_TYPE ) ) {
			return true;
		}
		return class_exists( 'Quickout_Product_Checkout' )
			&& (bool) Quickout_Product_Checkout::get_active_funnel_id_for_current_product();
	}

	/**
	 * Real enabled products for the current step's funnel, in the same shape
	 * both ViewContent/view_item and InitiateCheckout/begin_checkout need:
	 * content_ids + a summed value, using each product's actual live WC price
	 * times its configured qty (same source of truth the Buy Box itself renders
	 * from — Quickout_Funnel_Products::META_KEY).
	 */
	private static function get_current_funnel_contents() {
		$funnel_id = get_post_meta( get_the_ID(), '_quickout_funnel_id', true );
		$products  = $funnel_id ? get_post_meta( $funnel_id, Quickout_Funnel_Products::META_KEY, true ) : array();
		if ( ! is_array( $products ) ) {
			$products = array();
		}

		$content_ids = array();
		$value       = 0.0;
		$currency    = get_woocommerce_currency();

		foreach ( $products as $product_id => $config ) {
			if ( empty( $config['enabled'] ) ) {
				continue;
			}
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				continue;
			}
			$qty          = max( 1, (int) ( $config['qty'] ?? 1 ) );
			$content_ids[] = (string) $product_id;
			$value        += (float) $product->get_price() * $qty;
		}

		return array( 'content_ids' => $content_ids, 'value' => $value, 'currency' => $currency );
	}

	public static function enqueue_base_pixels() {
		if ( ! self::is_quickout_step() ) {
			return;
		}

		$settings = self::get_settings();
		$contents = self::get_current_funnel_contents();

		if ( $settings['facebook_pixel_id'] ) {
			wp_enqueue_script( 'quickout-fbevents', 'https://connect.facebook.net/en_US/fbevents.js', array(), false, true );
			// Stub queue so any fbq() call made before fbevents.js finishes
			// loading (e.g. a fast AddToCart click) still gets captured.
			wp_add_inline_script(
				'quickout-fbevents',
				"window.fbq=window.fbq||function(){(window.fbq.q=window.fbq.q||[]).push(arguments)};",
				'before'
			);
			$events = sprintf( "fbq('init', %s);", wp_json_encode( $settings['facebook_pixel_id'] ) );
			$events .= "fbq('track','PageView');";
			if ( $contents['content_ids'] ) {
				$events .= sprintf(
					"fbq('track','ViewContent',{content_ids:%s,content_type:'product',value:%s,currency:%s});",
					wp_json_encode( $contents['content_ids'] ),
					wp_json_encode( $contents['value'] ),
					wp_json_encode( $contents['currency'] )
				);
				$events .= sprintf(
					"fbq('track','InitiateCheckout',{content_ids:%s,content_type:'product',value:%s,currency:%s,num_items:%d});",
					wp_json_encode( $contents['content_ids'] ),
					wp_json_encode( $contents['value'] ),
					wp_json_encode( $contents['currency'] ),
					count( $contents['content_ids'] )
				);
			}
			wp_add_inline_script( 'quickout-fbevents', $events );
		}

		if ( $settings['google_ads_id'] ) {
			wp_enqueue_script( 'quickout-gtag', 'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode( $settings['google_ads_id'] ), array(), false, true );
			$events = "window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());";
			$events .= sprintf( "gtag('config',%s);", wp_json_encode( $settings['google_ads_id'] ) );
			$events .= "gtag('event','page_view');";
			if ( $contents['content_ids'] ) {
				$events .= sprintf(
					"gtag('event','view_item',{currency:%s,value:%s,items:%s});",
					wp_json_encode( $contents['currency'] ),
					wp_json_encode( $contents['value'] ),
					wp_json_encode( array_map( fn( $id ) => array( 'item_id' => $id ), $contents['content_ids'] ) )
				);
				$events .= sprintf(
					"gtag('event','begin_checkout',{currency:%s,value:%s,items:%s});",
					wp_json_encode( $contents['currency'] ),
					wp_json_encode( $contents['value'] ),
					wp_json_encode( array_map( fn( $id ) => array( 'item_id' => $id ), $contents['content_ids'] ) )
				);
			}
			wp_add_inline_script( 'quickout-gtag', $events );
		}
	}

	/**
	 * Fires once per order, in lockstep with the same `_quickout_thankyou_fired`
	 * guard Quickout_Step_Router uses — a page refresh on the Thank You
	 * step must not double-count a conversion in Ads/Pixel any more than it
	 * should re-fire `woocommerce_thankyou` itself.
	 */
	public static function render_purchase_event( $order_id ) {
		if ( ! self::is_quickout_step() || ! $order_id ) {
			return;
		}

		$settings = self::get_settings();
		if ( ! $settings['facebook_pixel_id'] && ! $settings['google_ads_id'] ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$value       = (float) $order->get_total();
		$currency    = $order->get_currency();
		$content_ids = array();
		foreach ( $order->get_items() as $item ) {
			$content_ids[] = (string) $item->get_product_id();
		}
		if ( ! $content_ids ) {
			$content_ids[] = (string) $order_id;
		}

		if ( $settings['facebook_pixel_id'] && wp_script_is( 'quickout-fbevents', 'enqueued' ) ) {
			wp_add_inline_script(
				'quickout-fbevents',
				sprintf(
					"if(typeof fbq!=='undefined'){fbq('track','Purchase',{value:%s,currency:%s,content_ids:%s,content_type:'product'});}",
					wp_json_encode( $value ),
					wp_json_encode( $currency ),
					wp_json_encode( $content_ids )
				)
			);
		}
		if ( $settings['google_ads_id'] && wp_script_is( 'quickout-gtag', 'enqueued' ) ) {
			wp_add_inline_script(
				'quickout-gtag',
				sprintf(
					"if(typeof gtag!=='undefined'){gtag('event','conversion',{'send_to':%s,'value':%s,'currency':%s,'transaction_id':%s});gtag('event','purchase',{'transaction_id':%s,'value':%s,'currency':%s,'items':%s});}",
					wp_json_encode( $settings['google_ads_id'] . ( $settings['google_ads_label'] ? '/' . $settings['google_ads_label'] : '' ) ),
					wp_json_encode( $value ),
					wp_json_encode( $currency ),
					wp_json_encode( (string) $order_id ),
					wp_json_encode( (string) $order_id ),
					wp_json_encode( $value ),
					wp_json_encode( $currency ),
					wp_json_encode( array_map( fn( $id ) => array( 'item_id' => $id ), $content_ids ) )
				)
			);
		}
	}

	public static function render_page() {
		$settings = self::get_settings();
		settings_errors( 'quickout' );
		?>
		<div class="wrap quickout-wrap">
			<?php
			Quickout_Admin::render_banner(
				'dashicons-chart-area',
				__( 'Tracking', 'quickout' ),
				__( 'Facebook Pixel and Google Ads — fires PageView on every step and a real Purchase/conversion event on the Thank You step.', 'quickout' )
			);
			?>
			<div class="quickout-layout">
				<div>
					<form method="post">
						<?php wp_nonce_field( 'quickout_tracking', 'quickout_tracking_nonce' ); ?>
						<div class="quickout-card">
							<h2>📘 <?php esc_html_e( 'Facebook Pixel', 'quickout' ); ?></h2>
							<p>
								<label for="quickout_facebook_pixel_id"><?php esc_html_e( 'Pixel ID', 'quickout' ); ?></label><br />
								<input type="text" class="regular-text" id="quickout_facebook_pixel_id" name="quickout_facebook_pixel_id" value="<?php echo esc_attr( $settings['facebook_pixel_id'] ); ?>" placeholder="123456789012345" />
							</p>
							<p class="description"><?php esc_html_e( 'Found in Events Manager → Data Sources. Leave blank to disable.', 'quickout' ); ?></p>
						</div>

						<div class="quickout-card">
							<h2>🎯 <?php esc_html_e( 'Google Ads', 'quickout' ); ?></h2>
							<p>
								<label for="quickout_google_ads_id"><?php esc_html_e( 'Conversion ID', 'quickout' ); ?></label><br />
								<input type="text" class="regular-text" id="quickout_google_ads_id" name="quickout_google_ads_id" value="<?php echo esc_attr( $settings['google_ads_id'] ); ?>" placeholder="AW-123456789" />
							</p>
							<p>
								<label for="quickout_google_ads_label"><?php esc_html_e( 'Conversion Label (optional)', 'quickout' ); ?></label><br />
								<input type="text" class="regular-text" id="quickout_google_ads_label" name="quickout_google_ads_label" value="<?php echo esc_attr( $settings['google_ads_label'] ); ?>" placeholder="AbC-D_efG-h12_34-ABC" />
							</p>
							<p class="description"><?php esc_html_e( 'Found in Google Ads → Goals → Conversions. Leave blank to disable.', 'quickout' ); ?></p>
						</div>

						<?php submit_button( __( 'Save Tracking Settings', 'quickout' ) ); ?>
					</form>
				</div>
				<div>
					<?php Quickout_Admin::render_sidebar(); ?>
				</div>
			</div>
		</div>
		<?php
	}
}
