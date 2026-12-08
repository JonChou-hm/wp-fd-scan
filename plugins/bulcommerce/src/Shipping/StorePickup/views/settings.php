<?php
/**
 * Settings screen for the "Pickup from the shop" module — same visual as a courier's detail page in
 * BulCommerce → Shipping methods (header card with logo + status chips, then labelled sections), full
 * width. The free edition shows ONE pickup location (a simple form); the paid edition draws a multi-row
 * shops table in its place through the `bulcommerce_store_pickup_editor` action (its code ships only in
 * `pro/`). Own delivery to the address is offered in both.
 *
 * @package BulCommerce
 * @var array $s the module settings from StorePickup::all()
 */

use BulCommerce\Admin\AdminApp;
use BulCommerce\Shipping\Admin\CourierSettingsPage;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\Checkout\CourierBrand;
use BulCommerce\Shipping\StorePickup\StorePickup;
use BulCommerce\Support\Links;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$multi = StorePickup::multi();
$store = StorePickup::store();
$logo  = CourierBrand::pickup_logo() ?? array( 'url' => '', 'text' => '🏬', 'color' => '#1f2937' );

/** A field in the single-location form. */
$field = static function ( string $key, string $label, string $placeholder, array $store, bool $wide = false ): void {
	printf(
		'<div class="bulcom-field%1$s"><label for="bulcom-store-%2$s">%3$s</label><input type="text" id="bulcom-store-%2$s" name="stores[0][%2$s]" value="%4$s" placeholder="%5$s"></div>',
		$wide ? ' bulcom-field--wide' : '',
		esc_attr( $key ),
		esc_html( $label ),
		esc_attr( (string) ( $store[ $key ] ?? '' ) ),
		esc_attr( $placeholder )
	);
};
?>

<div class="bulcom-toolbar">
	<a class="bulcom-seg" href="<?php echo esc_url( AdminApp::url( CourierSettingsPage::SLUG ) ); ?>">← <?php esc_html_e( 'All couriers', 'bulcommerce' ); ?></a>
	<div class="bulcom-seg-group">
		<?php foreach ( CourierProfiles::couriers_enabled() as $courier_id => $courier ) : ?>
			<a class="bulcom-seg" href="<?php echo esc_url( AdminApp::url( CourierSettingsPage::SLUG, array( 'tab' => $courier_id ) ) ); ?>"><?php echo esc_html( $courier->name() ); ?></a>
		<?php endforeach; ?>
		<a class="bulcom-seg is-active" href="<?php echo esc_url( StorePickup::url() ); ?>"><?php esc_html_e( 'Pickup from the shop', 'bulcommerce' ); ?></a>
	</div>
</div>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bulcom-addon-form bulcom-form-settings bulcom-store-form">
	<?php wp_nonce_field( 'bulcom_store_pickup_save' ); ?>
	<input type="hidden" name="action" value="bulcom_store_pickup_save">

	<section class="bulcom-card bulcom-courier-head">
		<span class="bulcom-courier-head__logo" aria-hidden="true">
			<?php if ( '' !== (string) $logo['url'] ) : ?>
				<img src="<?php echo esc_url( (string) $logo['url'] ); ?>" alt="">
			<?php else : ?>
				<span style="color:<?php echo esc_attr( (string) $logo['color'] ); ?>"><?php echo esc_html( (string) $logo['text'] ); ?></span>
			<?php endif; ?>
		</span>
		<div class="bulcom-courier-head__main">
			<h2><?php esc_html_e( 'Pickup from the shop', 'bulcommerce' ); ?></h2>
			<div class="bulcom-courier__chips">
				<?php $on = StorePickup::enabled(); ?>
				<span class="bulcom-chip bulcom-chip--<?php echo $on ? 'ok' : 'off'; ?>"><?php echo esc_html( $on ? __( 'Active', 'bulcommerce' ) : __( 'Disabled', 'bulcommerce' ) ); ?></span>
				<?php if ( ! $multi ) : ?>
					<span class="bulcom-chip"><?php esc_html_e( 'Free edition · one location', 'bulcommerce' ); ?></span>
				<?php endif; ?>
			</div>
			<p class="bulcom-muted" style="margin:6px 0 0"><?php esc_html_e( 'Let buyers collect from your shop, or have you deliver to their address yourself - no courier. Each option can be switched on or off on its own.', 'bulcommerce' ); ?></p>
		</div>
		<div class="bulcom-courier-head__actions">
			<label class="bulcom-toggle bulcom-toggle--compact">
				<span class="bulcom-toggle__text"><span class="bulcom-toggle__title"><?php esc_html_e( 'Module on', 'bulcommerce' ); ?></span></span>
				<input type="checkbox" class="bulcom-switch" name="enabled" value="1" <?php checked( 'yes', $s['enabled'] ); ?>>
			</label>
		</div>
	</section>

	<section class="bulcom-settings-section">
		<h2><?php echo esc_html( $multi ? __( 'Your shops', 'bulcommerce' ) : __( 'Your pickup location', 'bulcommerce' ) ); ?></h2>
		<p class="bulcom-muted"><?php echo esc_html( $multi ? __( 'Every shop where buyers can collect - several in the same town are fine, each is offered as its own office at the checkout.', 'bulcommerce' ) : __( 'The place customers pick their order up from - your shop, office or warehouse. Its address is shown to them at the checkout.', 'bulcommerce' ) ); ?></p>

		<?php
		// How many shops this form carries, said by the form rather than worked out again when it comes
		// back: a licence that turns between the drawing and the Save must not make a single-shop form
		// speak for shops it never showed.
		printf( '<input type="hidden" name="stores_form" value="%s">', $multi ? 'all' : 'one' );
		if ( $multi ) {
			// The paid edition draws the multi-row shops table (its code ships only in pro/).
			do_action( 'bulcommerce_store_pickup_editor', $s );
		} else {
			?>
			<div class="bulcom-fields" style="margin-top:12px">
				<?php
				$field( 'name', __( 'Shop name', 'bulcommerce' ), __( 'e.g. Central store', 'bulcommerce' ), $store );
				$field( 'city', __( 'Town', 'bulcommerce' ), __( 'e.g. Sofia', 'bulcommerce' ), $store );
				$field( 'address', __( 'Address', 'bulcommerce' ), __( 'street, number, floor', 'bulcommerce' ), $store, true );
				$field( 'hours', __( 'Working hours', 'bulcommerce' ), __( 'e.g. Mon-Fri 10-19', 'bulcommerce' ), $store );
				$field( 'phone', __( 'Phone', 'bulcommerce' ), __( 'optional', 'bulcommerce' ), $store );
				printf(
					'<div class="bulcom-field"><label for="bulcom-store-coords">%1$s</label><input type="text" id="bulcom-store-coords" name="stores[0][coords]" value="%2$s" placeholder="%3$s"><span class="bulcom-muted">%4$s</span></div>',
					esc_html__( 'Coordinates', 'bulcommerce' ),
					esc_attr( StorePickup::store_coords( $store ) ),
					esc_attr__( 'e.g. 42.1354, 24.7453', 'bulcommerce' ),
					esc_html__( 'Optional. Right-click the shop on a map and copy the pair. With them the buyer gets a pin instead of an address search.', 'bulcommerce' )
				);
				?>
			</div>
			<div class="bulcom-upsell" style="margin:14px 0 0">
				<span class="bulcom-badge"><?php esc_html_e( 'Pro', 'bulcommerce' ); ?></span>
				<span>
				<?php
				printf(
					/* translators: %s: link to the BulCommerce Pro page */
					esc_html__( 'Offer pickup from several towns and shops, with a town → shop picker at the checkout, with %s.', 'bulcommerce' ),
					'<a href="' . esc_url( Links::PRODUCT ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'BulCommerce Pro', 'bulcommerce' ) . '</a>'
				);
				?>
				</span>
			</div>
			<?php
		}
		?>
	</section>

	<div class="bulcom-store-grid">
		<section class="bulcom-settings-section">
			<h2><?php esc_html_e( 'Pickup option', 'bulcommerce' ); ?></h2>
			<p class="bulcom-muted"><?php esc_html_e( 'How pickup from the shop is offered at the checkout.', 'bulcommerce' ); ?></p>
			<div class="bulcom-toggles">
				<label class="bulcom-toggle"><span class="bulcom-toggle__text"><span class="bulcom-toggle__title"><?php esc_html_e( 'Offer pickup from the shop', 'bulcommerce' ); ?></span><span class="bulcom-toggle__help"><?php esc_html_e( 'The buyer picks up the order from your shop.', 'bulcommerce' ); ?></span></span><input type="checkbox" class="bulcom-switch" name="pickup_enabled" value="1" <?php checked( 'yes', $s['pickup_enabled'] ); ?>></label>
				<label class="bulcom-toggle"><span class="bulcom-toggle__text"><span class="bulcom-toggle__title"><?php esc_html_e( 'Also use WooCommerce\'s own "Local pickup"', 'bulcommerce' ); ?></span><span class="bulcom-toggle__help"><?php esc_html_e( 'Switches WooCommerce\'s built-in Local pickup on everywhere, free (it appears in the block checkout\'s own Pickup tab). Separate from the pickup above; set its name, price and zones in WooCommerce. Switching this off switches it off.', 'bulcommerce' ); ?></span></span><input type="checkbox" class="bulcom-switch" name="wc_local_pickup" value="1" <?php checked( true, \BulCommerce\Shipping\Admin\CourierSettingsPage::local_pickup_on() ); ?>></label>
			</div>
			<div class="bulcom-fields" style="margin-top:14px">
				<div class="bulcom-field">
					<label for="bulcom-pickup-title"><?php esc_html_e( 'Option name at the checkout', 'bulcommerce' ); ?></label>
					<input type="text" id="bulcom-pickup-title" name="pickup_title" value="<?php echo esc_attr( $s['pickup_title'] ); ?>" placeholder="<?php echo esc_attr( StorePickup::default_pickup_title() ); ?>">
				</div>
				<div class="bulcom-field">
					<label for="bulcom-pickup-cost"><?php esc_html_e( 'Pickup price', 'bulcommerce' ); ?></label>
					<input type="text" id="bulcom-pickup-cost" name="pickup_cost" value="<?php echo esc_attr( $s['pickup_cost'] ); ?>" placeholder="<?php esc_attr_e( 'empty = free', 'bulcommerce' ); ?>">
					<span class="bulcom-muted"><?php esc_html_e( 'Leave empty for free pickup.', 'bulcommerce' ); ?></span>
				</div>
				<div class="bulcom-field bulcom-field--wide">
					<label for="bulcom-pickup-note"><?php esc_html_e( 'Line under the option', 'bulcommerce' ); ?></label>
					<input type="text" id="bulcom-pickup-note" name="pickup_note" value="<?php echo esc_attr( $s['pickup_note'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Ready within an hour, ask for it at the counter', 'bulcommerce' ); ?>">
					<span class="bulcom-muted"><?php esc_html_e( 'Shown to the buyer under the option. With one shop and nothing typed here, its address and hours are shown instead, with a link to the map.', 'bulcommerce' ); ?></span>
				</div>
			</div>
		</section>

		<section class="bulcom-settings-section">
			<h2><?php esc_html_e( 'Own delivery', 'bulcommerce' ); ?></h2>
			<p class="bulcom-muted"><?php esc_html_e( 'You deliver the order yourself to the address the buyer enters.', 'bulcommerce' ); ?></p>
			<div class="bulcom-toggles">
				<label class="bulcom-toggle"><span class="bulcom-toggle__text"><span class="bulcom-toggle__title"><?php esc_html_e( 'Offer delivery to the buyer\'s address', 'bulcommerce' ); ?></span><span class="bulcom-toggle__help"><?php esc_html_e( 'Your own delivery - no courier. Priced by weight, with optional free shipping.', 'bulcommerce' ); ?></span></span><input type="checkbox" class="bulcom-switch" name="delivery_enabled" value="1" <?php checked( 'yes', $s['delivery_enabled'] ); ?>></label>
			</div>
			<div class="bulcom-fields" style="margin-top:14px">
				<div class="bulcom-field">
					<label for="bulcom-delivery-title"><?php esc_html_e( 'Option name at the checkout', 'bulcommerce' ); ?></label>
					<input type="text" id="bulcom-delivery-title" name="delivery_title" value="<?php echo esc_attr( $s['delivery_title'] ); ?>" placeholder="<?php echo esc_attr( StorePickup::default_delivery_title() ); ?>">
				</div>
				<div class="bulcom-field">
					<label for="bulcom-delivery-free"><?php esc_html_e( 'Free delivery from', 'bulcommerce' ); ?></label>
					<input type="text" id="bulcom-delivery-free" name="delivery_free_over" value="<?php echo esc_attr( $s['delivery_free_over'] ); ?>" placeholder="<?php esc_attr_e( 'empty = never', 'bulcommerce' ); ?>">
					<span class="bulcom-muted"><?php esc_html_e( 'Cart total (incl. VAT) from which delivery is free.', 'bulcommerce' ); ?></span>
				</div>
				<div class="bulcom-field bulcom-field--wide">
					<label for="bulcom-delivery-note"><?php esc_html_e( 'Line under the option', 'bulcommerce' ); ?></label>
					<input type="text" id="bulcom-delivery-note" name="delivery_note" value="<?php echo esc_attr( $s['delivery_note'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. We deliver the same day for orders before 14:00', 'bulcommerce' ); ?>">
					<span class="bulcom-muted"><?php esc_html_e( 'Shown to the buyer under the option at the checkout.', 'bulcommerce' ); ?></span>
				</div>
				<div class="bulcom-field bulcom-field--wide">
					<label for="bulcom-delivery-areas"><?php esc_html_e( 'Delivered to', 'bulcommerce' ); ?></label>
					<textarea id="bulcom-delivery-areas" name="delivery_areas" rows="3" placeholder="<?php esc_attr_e( "Plovdiv\n4000\nAsenovgrad", 'bulcommerce' ); ?>"><?php echo esc_textarea( $s['delivery_areas'] ); ?></textarea>
					<span class="bulcom-muted"><?php esc_html_e( 'Towns and/or post codes you deliver to yourself, one per line. Buyers elsewhere are not offered this option. Leave empty to deliver everywhere.', 'bulcommerce' ); ?></span>
				</div>
				<div class="bulcom-field bulcom-field--wide">
					<label for="bulcom-delivery-prices"><?php esc_html_e( 'Prices by weight', 'bulcommerce' ); ?></label>
					<textarea id="bulcom-delivery-prices" class="bulcom-pricetable" name="delivery_prices" rows="4" style="font-family:monospace" placeholder="2=4.50&#10;5=6.00&#10;20=9.90"><?php echo esc_textarea( $s['delivery_prices'] ); ?></textarea>
					<span class="bulcom-muted"><?php esc_html_e( 'One tier per line as "up to kg=price", e.g. 2=4.50. A single tier (e.g. 50=5.00) is a flat price. Parcels heavier than the last tier are not offered.', 'bulcommerce' ); ?></span>
				</div>
			</div>
		</section>
	</div>

	<div class="bulcom-savebar"><button class="bulcom-btn"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button></div>
</form>
