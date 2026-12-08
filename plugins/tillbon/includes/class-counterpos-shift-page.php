<?php
/**
 * The day close screen.
 *
 * @package CounterPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the day close page and loads its assets.
 */
class CounterPOS_Shift_Page {

	const SLUG = 'counter-pos-shift';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Load the assets on this screen only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}

		wp_enqueue_style( 'counter-pos', COUNTERPOS_URL . 'assets/counterpos.css', array(), COUNTERPOS_VERSION );
		wp_enqueue_script( 'counter-pos-shift', COUNTERPOS_URL . 'assets/counterpos-shift.js', array(), COUNTERPOS_VERSION, true );

		wp_localize_script(
			'counter-pos-shift',
			'counterPOSShift',
			array(
				'root'        => esc_url_raw( rest_url( CounterPOS_REST::NS ) ),
				'nonce'       => wp_create_nonce( 'wp_rest' ),
				'currency'    => html_entity_decode( get_woocommerce_currency_symbol() ),
				'decimals'    => wc_get_price_decimals(),
				'decimalSep'  => wc_get_price_decimal_separator(),
				'thousandSep' => wc_get_price_thousand_separator(),
				'canManage'   => current_user_can( 'manage_woocommerce' ),
				'i18n'        => array(
					'loading'      => __( 'One moment...', 'tillbon' ),
					'failed'       => __( 'Something went wrong. Nothing has been changed.', 'tillbon' ),
					'closedShift'  => __( 'The till is closed.', 'tillbon' ),
					'openedAt'     => __( 'Open since', 'tillbon' ),
					'sales'        => __( 'Sales', 'tillbon' ),
					'turnover'     => __( 'Turnover', 'tillbon' ),
					'refunded'     => __( 'Refunded', 'tillbon' ),
					'float'        => __( 'Opening float', 'tillbon' ),
					'method'       => __( 'Payment method', 'tillbon' ),
					'count'        => __( 'Sales', 'tillbon' ),
					'amount'       => __( 'Amount', 'tillbon' ),
					'expected'     => __( 'Should be in the drawer', 'tillbon' ),
					'noCash'       => __( 'No cash method is set, so the drawer cannot be checked. Pick one in the settings.', 'tillbon' ),
					'difference'   => __( 'Difference', 'tillbon' ),
					'short'        => __( 'short', 'tillbon' ),
					'over'         => __( 'over', 'tillbon' ),
					'spotOn'       => __( 'spot on', 'tillbon' ),
					'confirmClose' => __( 'Tap again to close the till', 'tillbon' ),
					'closeNow'     => __( 'Close the till', 'tillbon' ),
					'closedOk'     => __( 'The till is closed.', 'tillbon' ),
					'noHistory'    => __( 'No day closes yet.', 'tillbon' ),
					'edit'         => __( 'Edit', 'tillbon' ),
					'remove'       => __( 'Delete', 'tillbon' ),
					'confirmRemove' => __( 'Tap again to delete this day close', 'tillbon' ),
					'countedLabel' => __( 'Counted in the drawer', 'tillbon' ),
					'countedShort' => __( 'Counted', 'tillbon' ),
					'note'         => __( 'Note', 'tillbon' ),
					'save'         => __( 'Save', 'tillbon' ),
					'cancel'       => __( 'Cancel', 'tillbon' ),
					'mail'         => __( 'E-mail report', 'tillbon' ),
					/* translators: %s: e-mail addresses. */
					'mailed'       => __( 'Sent to %s', 'tillbon' ),
					'editHint'     => __( 'What should have been in the drawer is worked out again from the sales. Deleting a day close leaves its sales untouched.', 'tillbon' ),
				),
			)
		);
	}

	/**
	 * The page.
	 */
	public static function render() {
		if ( ! counterpos_can_use() ) {
			wp_die( esc_html__( 'You are not allowed to use the till.', 'tillbon' ) );
		}
		?>
		<div class="wrap cp-wrap">
			<?php // Notices from other plugins go above this line instead of inside our header. ?>
			<hr class="wp-header-end">
			<div class="cp-top">
				<h1 class="cp-title"><?php esc_html_e( 'Day close', 'tillbon' ); ?></h1>
			</div>

			<section id="cpf-open" class="cp-view" hidden>
				<div class="cp-cards cp-cards--one">
					<div class="cp-card">
						<span class="cp-card-icon" aria-hidden="true">&#9679;</span>
						<span class="cp-card-title"><?php esc_html_e( 'The till is closed', 'tillbon' ); ?></span>
						<span class="cp-card-sub"><?php esc_html_e( 'Open it at the start of the day and put in the cash you start with, so the drawer can be checked tonight.', 'tillbon' ); ?></span>
					</div>
				</div>
				<div class="cp-shiftform">
					<label class="cp-field">
						<span><?php esc_html_e( 'Opening float', 'tillbon' ); ?></span>
						<input type="number" id="cpf-float" min="0" step="0.01" value="0" class="cp-input">
					</label>
					<button type="button" class="button button-primary button-hero" id="cpf-openbtn">
						<?php esc_html_e( 'Open the till', 'tillbon' ); ?>
					</button>
				</div>
			</section>

			<section id="cpf-current" class="cp-view" hidden>
				<div class="cp-grid">
					<div class="cp-left">
						<div class="cp-today" id="cpf-stats"></div>
						<h2 class="cp-subtitle"><?php esc_html_e( 'Taken per payment method', 'tillbon' ); ?></h2>
						<table class="cp-lines widefat">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Payment method', 'tillbon' ); ?></th>
									<th class="cp-col-num"><?php esc_html_e( 'Sales', 'tillbon' ); ?></th>
									<th class="cp-col-num"><?php esc_html_e( 'Refunded', 'tillbon' ); ?></th>
									<th class="cp-col-num"><?php esc_html_e( 'Amount', 'tillbon' ); ?></th>
								</tr>
							</thead>
							<tbody id="cpf-methods"></tbody>
						</table>
						<div id="cpf-breakdowns"></div>
					</div>

					<div class="cp-right">
						<div class="cp-total">
							<span><?php esc_html_e( 'Should be in the drawer', 'tillbon' ); ?></span>
							<strong id="cpf-expected">&mdash;</strong>
						</div>
						<label class="cp-field">
							<span><?php esc_html_e( 'Counted in the drawer', 'tillbon' ); ?></span>
							<input type="number" id="cpf-counted" min="0" step="0.01" class="cp-input">
						</label>
						<div id="cpf-diff" class="cp-diff" hidden></div>
						<label class="cp-field">
							<span><?php esc_html_e( 'Note', 'tillbon' ); ?></span>
							<textarea id="cpf-note" rows="2" class="cp-input"></textarea>
						</label>
						<button type="button" class="button button-primary button-hero cp-pay" id="cpf-close">
							<?php esc_html_e( 'Close the till', 'tillbon' ); ?>
						</button>
					</div>
				</div>
			</section>

			<div id="cpf-done" class="cp-done" hidden></div>

			<h2 class="cp-subtitle"><?php esc_html_e( 'Earlier day closes', 'tillbon' ); ?></h2>
			<div id="cpf-history" class="cp-order-list"></div>
		</div>
		<?php
	}
}
