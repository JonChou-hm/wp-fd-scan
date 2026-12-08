<?php
/**
 * Admin menu and the till screen itself.
 *
 * @package CounterPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin wiring.
 */
class CounterPOS_Admin {

	const SLUG = 'counter-pos';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( COUNTERPOS_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Add the menu entries.
	 */
	public static function menu() {
		if ( ! counterpos_can_use() ) {
			return;
		}

		add_menu_page(
			__( 'Tillbon', 'tillbon' ),
			__( 'Till', 'tillbon' ),
			'manage_woocommerce',
			self::SLUG,
			array( __CLASS__, 'render_till' ),
			'dashicons-store',
			56
		);

		add_submenu_page(
			self::SLUG,
			__( 'Till', 'tillbon' ),
			__( 'Till', 'tillbon' ),
			'manage_woocommerce',
			self::SLUG,
			array( __CLASS__, 'render_till' )
		);

		add_submenu_page(
			self::SLUG,
			__( 'Day close', 'tillbon' ),
			__( 'Day close', 'tillbon' ),
			'manage_woocommerce',
			CounterPOS_Shift_Page::SLUG,
			array( 'CounterPOS_Shift_Page', 'render' )
		);

		/**
		 * Room for the Pro add-on to hang its own screens here, between the
		 * day close and the reports, where they belong.
		 *
		 * @param string $parent The parent menu slug.
		 */
		do_action( 'counterpos_admin_menu', self::SLUG );

		add_submenu_page(
			self::SLUG,
			__( 'Stock reports', 'tillbon' ),
			__( 'Reports', 'tillbon' ),
			'manage_woocommerce',
			CounterPOS_Reports_Page::SLUG,
			array( 'CounterPOS_Reports_Page', 'render' )
		);

		add_submenu_page(
			self::SLUG,
			__( 'Test your scanner', 'tillbon' ),
			__( 'Scanner', 'tillbon' ),
			'manage_woocommerce',
			CounterPOS_Scanner_Page::SLUG,
			array( 'CounterPOS_Scanner_Page', 'render' )
		);

		add_submenu_page(
			self::SLUG,
			__( 'Tillbon manual', 'tillbon' ),
			__( 'Manual', 'tillbon' ),
			'manage_woocommerce',
			CounterPOS_Help::SLUG,
			array( 'CounterPOS_Help', 'page' )
		);

		add_submenu_page(
			self::SLUG,
			__( 'Tillbon settings', 'tillbon' ),
			__( 'Settings', 'tillbon' ),
			'manage_woocommerce',
			self::SLUG . '-settings',
			array( 'CounterPOS_Settings', 'render_page' )
		);
	}

	/**
	 * Quick link from the plugin list.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-settings' ) ) . '">' . esc_html__( 'Settings', 'tillbon' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Open till', 'tillbon' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Load the till assets, on the till screen only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style( 'counter-pos', COUNTERPOS_URL . 'assets/counterpos.css', array(), COUNTERPOS_VERSION );
		wp_enqueue_script( 'counter-pos-scan', COUNTERPOS_URL . 'assets/counterpos-scan.js', array(), COUNTERPOS_VERSION, true );
		wp_enqueue_script( 'counter-pos-offline', COUNTERPOS_URL . 'assets/counterpos-offline.js', array(), COUNTERPOS_VERSION, true );
		wp_enqueue_script( 'counter-pos', COUNTERPOS_URL . 'assets/counterpos.js', array( 'counter-pos-scan', 'counter-pos-offline' ), COUNTERPOS_VERSION, true );

		$settings = CounterPOS_Settings::all();

		wp_localize_script(
			'counter-pos',
			'counterPOS',
			array(
				'root'        => esc_url_raw( rest_url( CounterPOS_REST::NS ) ),
				'nonce'       => wp_create_nonce( 'wp_rest' ),
				'gap'         => (int) $settings['scan_gap'],
				'chunk'       => (int) $settings['chunk_length'],
				'layout'      => (string) $settings['keyboard_layout'],
				'allowAttach' => (bool) $settings['allow_attach'],
				'status'      => $settings['order_status'],
				'currency'    => html_entity_decode( get_woocommerce_currency_symbol() ),
				'decimals'    => wc_get_price_decimals(),
				'decimalSep'  => wc_get_price_decimal_separator(),
				'thousandSep' => wc_get_price_thousand_separator(),
				'i18n'        => array(
					'notFound'          => __( 'Unknown barcode', 'tillbon' ),
					'added'             => __( 'Added', 'tillbon' ),
					'failed'            => __( 'Something went wrong. Nothing has been booked.', 'tillbon' ),
					'confirmVoid'       => __( 'Tap again to clear', 'tillbon' ),
					'clearBasket'       => __( 'Clear basket', 'tillbon' ),
					'newSale'           => __( 'New sale', 'tillbon' ),
					'attached'          => __( 'Barcode attached:', 'tillbon' ),
					'inStock'           => __( 'in stock', 'tillbon' ),
					'scanFirst'         => __( 'Scan the first article.', 'tillbon' ),
					'remove'            => __( 'Remove this line', 'tillbon' ),
					'searchPlaceholder' => __( 'Search by name or SKU', 'tillbon' ),
					/* translators: %s: the scanned barcode. */
					'attachLabel'       => __( 'Also attach barcode %s to the product I pick', 'tillbon' ),
					'searching'         => __( 'Searching...', 'tillbon' ),
					'noResults'         => __( 'Nothing found.', 'tillbon' ),
					'checkingOut'       => __( 'Saving...', 'tillbon' ),
					'checkout'          => __( 'Check out', 'tillbon' ),
					/* translators: 1: order number, 2: order total. */
					'orderSaved'        => __( 'Order %1$s saved, %2$s', 'tillbon' ),
					'openReceipt'       => __( 'Print receipt', 'tillbon' ),
					'openOrder'         => __( 'Open the order', 'tillbon' ),
					'guest'             => __( 'Guest', 'tillbon' ),
					'customerFound'     => __( 'Customer', 'tillbon' ),
					'customerSearch'    => __( 'Search by name, email or phone', 'tillbon' ),
					'noCustomers'       => __( 'No customer found.', 'tillbon' ),
					'guestNoAccount'    => __( 'guest, no account', 'tillbon' ),
					'cardUnknown'       => __( 'Unknown card', 'tillbon' ),
					'cardLinked'        => __( 'Card handed out:', 'tillbon' ),
					/* translators: %s: the scanned card code. */
					'cardLinkLabel'     => __( 'Also hand card %s to the customer I pick', 'tillbon' ),
					'noOrders'          => __( 'No sales at this till yet.', 'tillbon' ),
					'back'              => __( 'Back', 'tillbon' ),
					'reprint'           => __( 'Receipt', 'tillbon' ),
					'change'            => __( 'Change', 'tillbon' ),
					'saveChanges'       => __( 'Save changes', 'tillbon' ),
					'confirmSave'       => __( 'Tap again to overwrite the sale', 'tillbon' ),
					/* translators: %s: order number. */
					'editing'           => __( 'You are changing sale %s. Saving overwrites the lines of that sale.', 'tillbon' ),
					'saved'             => __( 'Sale updated', 'tillbon' ),
					'items'             => __( 'articles', 'tillbon' ),
					'refund'            => __( 'Take back', 'tillbon' ),
					/* translators: %s: order number. */
					'refundTitle'       => __( 'Taking goods back from sale %s', 'tillbon' ),
					'confirmRefund'     => __( 'Tap again to pay back', 'tillbon' ),
					'payBack'           => __( 'Pay back', 'tillbon' ),
					/* translators: 1: amount, 2: order number. */
					'refunded'          => __( '%1$s paid back on sale %2$s', 'tillbon' ),
					'alreadyBack'       => __( 'already back', 'tillbon' ),
					'syncing'           => __( 'Downloading the catalogue...', 'tillbon' ),
					/* translators: %d: how many articles have been stored so far. */
					'syncProgress'      => __( '%d articles stored...', 'tillbon' ),
					/* translators: 1: number of articles, 2: when it was last updated. */
					'offlineReady'      => __( 'Offline copy: %1$d articles, updated %2$s', 'tillbon' ),
					'offlineEmpty'      => __( 'No offline copy yet. Update it once so the till keeps working when the connection drops.', 'tillbon' ),
					'offlineFailed'     => __( 'The offline copy could not be built.', 'tillbon' ),
					'offlineScan'       => __( 'Offline: taken from the local copy, stock may be out of date', 'tillbon' ),
					'offlineQueued'     => __( 'No connection. The sale is parked and will be sent automatically.', 'tillbon' ),
					/* translators: %d: number of sales waiting. */
					'queueWaiting'      => __( '%d sales waiting', 'tillbon' ),
					/* translators: %d: number of sales sent. */
					'queueSent'         => __( '%d parked sales sent', 'tillbon' ),
					'queueFailed'       => __( 'Some parked sales were refused. Open them to see why.', 'tillbon' ),
					'offlineNoSearch'   => __( 'Searching by name needs a connection.', 'tillbon' ),
					'offlineNoCustomer' => __( 'Customers need a connection.', 'tillbon' ),
					'never'             => __( 'never', 'tillbon' ),
					'onHold'            => __( 'Sale put on hold. Find it on the start screen.', 'tillbon' ),
					'resume'            => __( 'Pick up', 'tillbon' ),
					'confirmDrop'       => __( 'Tap again to throw away', 'tillbon' ),
					'drop'              => __( 'Remove', 'tillbon' ),
					'holdOffline'       => __( 'Putting a sale on hold needs a connection.', 'tillbon' ),
					'basketBusy'        => __( 'There is still something in the basket. Check that out or put it on hold first.', 'tillbon' ),
					'pieces'            => __( 'pcs', 'tillbon' ),
					'noReturnMatch'     => __( 'No till sale found for that.', 'tillbon' ),
					/* translators: %s: product name. */
					'returnFor'         => __( 'Recent sales with %s:', 'tillbon' ),
					'returnOffline'     => __( 'Taking goods back needs a connection.', 'tillbon' ),
					'paidBack'          => __( 'paid back', 'tillbon' ),
					'newCustomer'       => __( '+ New customer', 'tillbon' ),
					'firstName'         => __( 'First name', 'tillbon' ),
					'lastName'          => __( 'Last name', 'tillbon' ),
					'email'             => __( 'E-mail', 'tillbon' ),
					'sendWelcome'       => __( 'Send the customer an e-mail to set a password for their account', 'tillbon' ),
					'addCustomer'       => __( 'Add customer', 'tillbon' ),
					'customerAdded'     => __( 'Customer added', 'tillbon' ),
					'customerExisted'   => __( 'Already a customer', 'tillbon' ),
				),
				'cardPrefix'  => (string) $settings['card_prefix'],
				'allowCard'   => (bool) $settings['allow_card_link'],
			)
		);
	}

	/**
	 * The till screen. Everything on it is driven by counterpos.js.
	 */
	public static function render_till() {
		if ( ! counterpos_can_use() ) {
			wp_die( esc_html__( 'You are not allowed to use the till.', 'tillbon' ) );
		}

		$status = CounterPOS_Settings::get( 'order_status' );
		?>
		<div class="wrap cp-wrap">
			<?php // Notices from other plugins go above this line instead of inside our header. ?>
			<hr class="wp-header-end">
			<div class="cp-top">
				<h1 class="cp-title"><?php esc_html_e( 'Till', 'tillbon' ); ?></h1>
				<span class="cp-pill cp-pill--offline" id="cp-offline" hidden><?php esc_html_e( 'Offline', 'tillbon' ); ?></span>
				<button type="button" class="cp-pill cp-pill--queue" id="cp-queue" hidden></button>
				<?php
				/**
				 * Room in the till's top bar for add-ons.
				 */
				do_action( 'counterpos_till_top' );
				?>
				<span class="cp-status cp-status--<?php echo esc_attr( $status ); ?>">
					<?php
					printf(
						/* translators: %s: order status name. */
						esc_html__( 'Orders are saved as: %s', 'tillbon' ),
						esc_html( wc_get_order_status_name( $status ) )
					);
					?>
				</span>
			</div>

			<section id="cp-view-start" class="cp-view">
				<div class="cp-today">
					<div class="cp-today-cell">
						<span class="cp-today-label"><?php esc_html_e( 'Sales today', 'tillbon' ); ?></span>
						<strong id="cp-today-count" class="cp-today-value">&mdash;</strong>
					</div>
					<div class="cp-today-cell">
						<span class="cp-today-label"><?php esc_html_e( 'Taken today', 'tillbon' ); ?></span>
						<strong id="cp-today-total" class="cp-today-value">&mdash;</strong>
					</div>
				</div>

				<div class="cp-offlinebar">
					<span id="cp-offline-state" class="cp-offline-state">&mdash;</span>
					<button type="button" class="button" id="cp-sync"><?php esc_html_e( 'Update the offline copy', 'tillbon' ); ?></button>
				</div>

				<div id="cp-parked" class="cp-parked" hidden>
					<h2 class="cp-subtitle"><?php esc_html_e( 'Sales on hold', 'tillbon' ); ?></h2>
					<div id="cp-parked-list" class="cp-order-list"></div>
				</div>

				<div class="cp-cards">
					<button type="button" class="cp-card cp-card--primary" id="cp-start-new">
						<span class="cp-card-icon" aria-hidden="true">+</span>
						<span class="cp-card-title"><?php esc_html_e( 'New sale', 'tillbon' ); ?></span>
						<span class="cp-card-sub"><?php esc_html_e( 'Scan the articles and check out', 'tillbon' ); ?></span>
					</button>
					<button type="button" class="cp-card" id="cp-start-edit">
						<span class="cp-card-icon" aria-hidden="true">&#8634;</span>
						<span class="cp-card-title"><?php esc_html_e( 'Change a sale', 'tillbon' ); ?></span>
						<span class="cp-card-sub"><?php esc_html_e( 'Correct an earlier sale, or print its receipt again', 'tillbon' ); ?></span>
					</button>
					<button type="button" class="cp-card" id="cp-start-return">
						<span class="cp-card-icon" aria-hidden="true">&#8617;</span>
						<span class="cp-card-title"><?php esc_html_e( 'Take goods back', 'tillbon' ); ?></span>
						<span class="cp-card-sub"><?php esc_html_e( 'Scan the receipt, or the article if the receipt is lost', 'tillbon' ); ?></span>
					</button>
				</div>
			</section>

			<section id="cp-view-orders" class="cp-view" hidden>
				<button type="button" class="button cp-back"><?php esc_html_e( 'Back', 'tillbon' ); ?></button>
				<h2 class="cp-subtitle"><?php esc_html_e( 'Recent sales at this till', 'tillbon' ); ?></h2>
				<div id="cp-order-list" class="cp-order-list"></div>
			</section>

			<section id="cp-view-return" class="cp-view" hidden>
				<button type="button" class="button cp-back"><?php esc_html_e( 'Back', 'tillbon' ); ?></button>
				<h2 class="cp-subtitle"><?php esc_html_e( 'Take goods back', 'tillbon' ); ?></h2>
				<p class="cp-return-help"><?php esc_html_e( 'Scan the barcode at the bottom of the receipt and the sale opens straight away. No receipt? Scan the article instead and pick the sale from the list, or type the sale number.', 'tillbon' ); ?></p>
				<div class="cp-scanbar">
					<input type="text" id="cp-return-code" class="cp-input" autocomplete="off" spellcheck="false" inputmode="numeric"
						placeholder="<?php esc_attr_e( 'Sale number', 'tillbon' ); ?>">
					<button type="button" class="button" id="cp-return-find"><?php esc_html_e( 'Find', 'tillbon' ); ?></button>
				</div>
				<div id="cp-return-list" class="cp-order-list"></div>
			</section>

			<section id="cp-view-refund" class="cp-view" hidden>
				<button type="button" class="button cp-back"><?php esc_html_e( 'Back', 'tillbon' ); ?></button>
				<h2 class="cp-subtitle" id="cp-refund-title"></h2>
				<div class="cp-grid">
					<div class="cp-left">
						<table class="cp-lines widefat">
							<thead>
								<tr>
									<th class="cp-col-qty"><?php esc_html_e( 'Take back', 'tillbon' ); ?></th>
									<th><?php esc_html_e( 'Product', 'tillbon' ); ?></th>
									<th class="cp-col-num"><?php esc_html_e( 'Sold', 'tillbon' ); ?></th>
									<th class="cp-col-num"><?php esc_html_e( 'Line', 'tillbon' ); ?></th>
								</tr>
							</thead>
							<tbody id="cp-refund-body"></tbody>
						</table>
					</div>
					<div class="cp-right">
						<div class="cp-total">
							<span><?php esc_html_e( 'To pay back', 'tillbon' ); ?></span>
							<strong id="cp-refund-total">&mdash;</strong>
						</div>
						<label class="cp-field">
							<span><?php esc_html_e( 'Reason', 'tillbon' ); ?></span>
							<input type="text" id="cp-refund-reason" class="cp-input">
						</label>
						<label class="cp-check">
							<input type="checkbox" id="cp-refund-restock" checked>
							<?php esc_html_e( 'Put the articles back in stock', 'tillbon' ); ?>
						</label>
						<button type="button" class="button button-primary button-hero cp-pay" id="cp-refund-go" disabled>
							<?php esc_html_e( 'Pay back', 'tillbon' ); ?>
						</button>
						<div id="cp-refund-done" class="cp-done" hidden></div>
					</div>
				</div>
			</section>

			<section id="cp-view-sale" class="cp-view" hidden>
			<button type="button" class="button cp-back"><?php esc_html_e( 'Back', 'tillbon' ); ?></button>
			<div id="cp-editing" class="cp-editing" hidden></div>

			<div class="cp-grid">
				<div class="cp-left">
					<div class="cp-scanbar">
						<input type="text" id="cp-scan" class="cp-scan" autocomplete="off" spellcheck="false"
							placeholder="<?php esc_attr_e( 'Scan a barcode, or type one and press Enter', 'tillbon' ); ?>">
						<button type="button" class="button" id="cp-find"><?php esc_html_e( 'Search by name', 'tillbon' ); ?></button>
					</div>

					<div id="cp-message" class="cp-message" hidden></div>
					<div id="cp-search" class="cp-search" hidden></div>

					<table class="cp-lines widefat">
						<thead>
							<tr>
								<th class="cp-col-qty"><?php esc_html_e( 'Qty', 'tillbon' ); ?></th>
								<th><?php esc_html_e( 'Product', 'tillbon' ); ?></th>
								<th class="cp-col-num"><?php esc_html_e( 'Price', 'tillbon' ); ?></th>
								<th class="cp-col-num"><?php esc_html_e( 'Line', 'tillbon' ); ?></th>
								<th class="cp-col-act"></th>
							</tr>
						</thead>
						<tbody id="cp-body">
							<tr class="cp-empty"><td colspan="5"><?php esc_html_e( 'Scan the first article.', 'tillbon' ); ?></td></tr>
						</tbody>
					</table>
				</div>

				<div class="cp-right">
					<div class="cp-customer">
						<span class="cp-customer-head"><?php esc_html_e( 'Customer', 'tillbon' ); ?></span>
						<div class="cp-customer-row">
							<span id="cp-customer-name" class="cp-customer-name"><?php esc_html_e( 'Guest', 'tillbon' ); ?></span>
							<button type="button" class="button-link cp-customer-clear" id="cp-customer-clear" hidden>&times;</button>
						</div>
						<button type="button" class="button cp-customer-find" id="cp-customer-find"><?php esc_html_e( 'Find customer', 'tillbon' ); ?></button>
					</div>

					<div id="cp-customer-search" class="cp-search cp-search--customer" hidden></div>

					<div class="cp-total">
						<span><?php esc_html_e( 'Total', 'tillbon' ); ?></span>
						<strong id="cp-total">&mdash;</strong>
					</div>

					<div class="cp-field">
						<span><?php esc_html_e( 'Discount', 'tillbon' ); ?></span>
						<div class="cp-discount">
							<input type="number" id="cp-discount" min="0" step="0.01" value="0" class="cp-input">
							<div class="cp-toggle" role="group">
								<button type="button" id="cp-disc-percent" class="cp-toggle-btn is-on">%</button>
								<button type="button" id="cp-disc-amount" class="cp-toggle-btn"><?php echo esc_html( html_entity_decode( get_woocommerce_currency_symbol() ) ); ?></button>
							</div>
						</div>
						<small class="cp-field-note"><?php esc_html_e( 'An amount is what comes off the total the customer pays, VAT included.', 'tillbon' ); ?></small>
					</div>

					<div class="cp-field">
						<span><?php esc_html_e( 'Paid with', 'tillbon' ); ?></span>
						<div class="cp-pays" id="cp-pays">
							<?php foreach ( CounterPOS_Settings::payment_methods() as $i => $wijze ) : ?>
								<button type="button" class="cp-pay-btn<?php echo 0 === $i ? ' is-on' : ''; ?>" data-pay="<?php echo esc_attr( $wijze ); ?>"><?php echo esc_html( $wijze ); ?></button>
							<?php endforeach; ?>
						</div>
					</div>

					<label class="cp-field">
						<span><?php esc_html_e( 'Note on the order', 'tillbon' ); ?></span>
						<textarea id="cp-note" rows="2" class="cp-input"></textarea>
					</label>

					<button type="button" class="button button-primary button-hero cp-pay" id="cp-pay" disabled>
						<?php esc_html_e( 'Check out', 'tillbon' ); ?>
					</button>
					<button type="button" class="button cp-hold" id="cp-hold" disabled>
						<?php esc_html_e( 'Put on hold', 'tillbon' ); ?>
					</button>
					<button type="button" class="button cp-void" id="cp-void">
						<?php esc_html_e( 'Clear basket', 'tillbon' ); ?>
					</button>

					<div id="cp-done" class="cp-done" hidden></div>

					<p class="cp-hint">
						<?php esc_html_e( 'Keep scanning without clicking anywhere: the till listens to the scanner wherever your cursor is. F2 jumps to the search box.', 'tillbon' ); ?>
					</p>
				</div>
			</div>
			</section>
		</div>
		<?php
	}
}
