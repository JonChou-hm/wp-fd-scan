<?php
/**
 * BulCommerce → Pro version: a free-edition screen that lays out, side by side,
 * what the free core already does and what the paid edition adds. Shown only in
 * the free edition (the paid edition has the Licence tab instead), it is a plain
 * comparison with a link to the product page - it changes no settings.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Support\Links;

final class ProPage {

	public const SLUG = 'bulcom-pro';

	public function register(): void {
		// Only the free edition shows the upgrade comparison; the paid edition has the Licence tab.
		if ( \BulCommerce\Edition::is_pro() ) {
			return;
		}
		add_action( 'admin_menu', array( $this, 'menu' ), 61 );
		add_filter( 'bulcommerce_admin_tabs', array( $this, 'tab' ) );
	}

	public function menu(): void {
		add_submenu_page( AdminApp::PARENT, __( 'Pro version', 'bulcommerce' ), __( 'Pro version', 'bulcommerce' ), AdminApp::CAPABILITY, self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Add the tab after "About", the last of the normal tabs.
	 *
	 * @param array<string,string> $labels
	 * @return array<string,string>
	 */
	public function tab( array $labels ): array {
		return AdminApp::insert_tab( $labels, array( self::SLUG => __( 'Pro version', 'bulcommerce' ) ), AboutPage::SLUG );
	}

	/**
	 * Features in both editions: each is a plain checkmark on both sides.
	 *
	 * This table is read by someone deciding whether to pay, so it is kept true to the release it ships
	 * in rather than to the one it was written for.
	 */
	private static function shared(): array {
		return array(
			__( 'Couriers: Econt, Speedy, BOX NOW and Pigeon Express', 'bulcommerce' ),
			__( 'Cash on delivery, balances and the Guard risk check', 'bulcommerce' ),
			__( 'Invoices, credit notes and sales documents', 'bulcommerce' ),
			__( 'NRA audit file (Ordinance N-18) and Microinvest export', 'bulcommerce' ),
			__( 'Fiscal receipts through ErpNet.FP', 'bulcommerce' ),
			__( 'Card payments with Stripe', 'bulcommerce' ),
			__( 'Prices in euro and leva, and the euro changeover', 'bulcommerce' ),
			__( 'Companies from other EU countries, checked in VIES', 'bulcommerce' ),
			__( 'How delivery looks at the checkout: cards, tiles, rows and the compact layout', 'bulcommerce' ),
			__( 'Checkout form editor, tracking page, withdrawal and minimum order', 'bulcommerce' ),
			__( 'Pickup from your own shop (one shop)', 'bulcommerce' ),
			__( 'The monthly e-mail to the accountant with the documents', 'bulcommerce' ),
		);
	}

	/** What the paid edition adds: locked on the free side, a checkmark on the Pro side. */
	private static function pro_only(): array {
		return array(
			__( 'Sameday: delivery to an address and to an easybox parcel locker', 'bulcommerce' ),
			__( 'euShipments: delivery to customers abroad', 'bulcommerce' ),
			__( 'Card payments: myPOS, Borica and DSK Bank', 'bulcommerce' ),
			__( 'Custom checkout: a full-page checkout, cart, account and order-received page', 'bulcommerce' ),
			__( 'Quick order: a telephone and one click, with no cart and no checkout', 'bulcommerce' ),
			__( 'Bulk waybills and labels for many orders at once', 'bulcommerce' ),
			__( 'Bulk product editing: weight, dimensions and VAT rate on one screen', 'bulcommerce' ),
			__( 'The "By courier" delivery style and delivery as a pop-up', 'bulcommerce' ),
			__( 'Automatic refresh of localities and offices on a schedule', 'bulcommerce' ),
			__( 'Several shops to collect from, or to deliver from yourself', 'bulcommerce' ),
			__( 'Invoicing in an external accounting system', 'bulcommerce' ),
			__( 'Advanced document access: signed, expiring or account-only links', 'bulcommerce' ),
			__( 'Closing an accounting period, and reconciling it against the orders', 'bulcommerce' ),
			__( 'The monthly archive as a signed link when it is too big to e-mail', 'bulcommerce' ),
			__( 'Automatic updates and priority support', 'bulcommerce' ),
		);
	}

	public function render(): void {
		if ( ! current_user_can( AdminApp::CAPABILITY ) ) {
			return;
		}
		AdminApp::open( self::SLUG );
		$check = '<span class="bulcom-compare__yes" aria-label="' . esc_attr__( 'Included', 'bulcommerce' ) . '">' . Icon::svg( 'check', 15 ) . '</span>';
		$lock  = '<span class="bulcom-compare__no" aria-label="' . esc_attr__( 'Pro only', 'bulcommerce' ) . '">' . Icon::svg( 'lock', 14 ) . '</span>';
		?>
		<section class="bulcom-hero">
			<span class="bulcom-hero__mark" aria-hidden="true">BC</span>
			<div class="bulcom-hero__text">
				<h2><?php esc_html_e( 'BulCommerce Pro', 'bulcommerce' ); ?></h2>
				<p><?php esc_html_e( 'Your shop runs on the free edition already. Pro adds card payments through a bank POS, a designed full-page checkout, delivery abroad, the accountant\'s closed month, and the screens that do many orders or many products at once. Here is what each edition includes.', 'bulcommerce' ); ?></p>
			</div>
			<div class="bulcom-hero__actions">
				<a class="bulcom-btn bulcom-btn--white" href="<?php echo esc_url( Links::PRODUCT ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get BulCommerce Pro', 'bulcommerce' ); ?></a>
			</div>
		</section>

		<section class="bulcom-card">
			<table class="bulcom-compare">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Feature', 'bulcommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Free', 'bulcommerce' ); ?></th>
						<th scope="col" class="bulcom-compare__pro"><?php esc_html_e( 'Pro', 'bulcommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr class="bulcom-compare__group"><td colspan="3"><?php esc_html_e( 'In both editions', 'bulcommerce' ); ?></td></tr>
					<?php foreach ( self::shared() as $feature ) : ?>
						<tr>
							<td><?php echo esc_html( $feature ); ?></td>
							<td><?php echo $check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped above. ?></td>
							<td class="bulcom-compare__pro"><?php echo $check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped above. ?></td>
						</tr>
					<?php endforeach; ?>
					<tr class="bulcom-compare__group"><td colspan="3"><?php esc_html_e( 'Only in Pro', 'bulcommerce' ); ?></td></tr>
					<?php foreach ( self::pro_only() as $feature ) : ?>
						<tr class="is-pro">
							<td><?php echo esc_html( $feature ); ?></td>
							<td><?php echo $lock; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped above. ?></td>
							<td class="bulcom-compare__pro"><?php echo $check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped above. ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="bulcom-compare__cta">
				<a class="bulcom-btn" href="<?php echo esc_url( Links::PRODUCT ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get BulCommerce Pro', 'bulcommerce' ); ?></a>
				<span class="bulcom-muted"><?php esc_html_e( 'The free edition keeps working as it is. Nothing here changes your settings.', 'bulcommerce' ); ?></span>
			</p>
		</section>
		<?php
		AdminApp::close();
	}
}
