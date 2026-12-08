<?php
/**
 * WooCommerce's own "Cash on delivery" payment method, managed from the plugin:
 * cash on delivery is how most Bulgarian orders are paid, its texts are what the
 * buyer reads at the checkout, and which delivery methods accept it decides
 * whether the courier rows can be paid at all.
 *
 * The settings are WooCommerce's (`woocommerce_cod_settings`) — the same screen
 * under WooCommerce → Payments, written here so the merchant does not have to
 * look for it, and read back on every screen that shows it.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Checkout;

use BulCommerce\Admin\AdminApp;

final class CodGateway {

	public const OPTION = 'woocommerce_cod_settings';

	public const ACTION = 'bulcom_cod_gateway_save';

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Watch for a courier method being added to a zone. Registered on its own in every context
	 * (the admin screen saves through AJAX or the REST API, where the admin-screen controllers do
	 * not load), so a newly set-up courier takes cash on delivery without the shop having to tick
	 * it by hand. The hook fires only when a method is added to a zone, so it costs nothing elsewhere.
	 */
	public static function watch(): void {
		add_action( 'woocommerce_shipping_zone_method_added', array( self::class, 'allow_courier_method' ), 10, 3 );
	}

	/**
	 * The cash-on-delivery whitelist after a courier method is added to a zone, or null to leave it
	 * untouched. Pure, so the decision is tested without WooCommerce.
	 *
	 * @param string[] $whitelist the methods currently allowed (empty means every method)
	 * @return string[]|null the new whitelist, or null when nothing should change
	 */
	public static function with_courier_method( array $whitelist, string $type, int $instance_id, bool $no_cash ): ?array {
		// An empty list already allows every method; a locker that takes no cash is left out; only our
		// couriers apply.
		if ( ! $whitelist || $no_cash || ! str_starts_with( $type, 'bulcom_' ) ) {
			return null;
		}
		$rate = $type . ':' . $instance_id;
		if ( in_array( $rate, $whitelist, true ) ) {
			return null;
		}
		return array_values( array_unique( array_merge( $whitelist, array( $rate ) ) ) );
	}

	/**
	 * Whether a method must be kept out of the cash-on-delivery whitelist: only a locker-only method
	 * whose courier does not collect cash at its lockers. Pure, so the decision is tested without
	 * WooCommerce. Anything else (an address or mixed method, or one we could not identify) returns
	 * false and keeps cash on delivery; the per-order locker gate hides it where it does not belong.
	 */
	public static function locker_method_without_cash( bool $is_locker_only, bool $cod_at_lockers ): bool {
		return $is_locker_only && ! $cod_at_lockers;
	}

	/**
	 * Add a BulCommerce courier method just added to a zone to the cash-on-delivery whitelist.
	 *
	 * @param int    $instance_id the method's zone instance
	 * @param string $type        the shipping method id, e.g. bulcom_sameday_address
	 */
	public static function allow_courier_method( int $instance_id, string $type, int $zone_id ): void {
		unset( $zone_id );
		if ( ! self::enabled() ) {
			return;
		}
		$method = class_exists( '\WC_Shipping_Zones' ) ? \WC_Shipping_Zones::get_shipping_method( $instance_id ) : null;
		// "No cash" means the method delivers only to parcel lockers AND the courier does not collect at
		// them (the cod_at_lockers switch, card on the machine). A method that mixes offices and lockers,
		// or one we cannot positively identify as a locker-only method, keeps cash on delivery: the
		// per-order locker gate (LockerPayment) still hides it where a chosen locker takes no cash, so
		// including such a method is always safe, and never wrongly excluding it is what matters here.
		$is_locker_only = $method instanceof \BulCommerce\Shipping\Methods\OfficeMethod && \BulCommerce\Shipping\Methods\OfficeMethod::POINTS_LOCKERS === $method->points();
		$cod_at_lockers = $method instanceof \BulCommerce\Shipping\Methods\OfficeMethod && $method->profile()->cod_at_lockers();
		$no_cash        = self::locker_method_without_cash( $is_locker_only, $cod_at_lockers );
		$new       = self::with_courier_method( self::all()['enable_for_methods'], $type, $instance_id, $no_cash );
		if ( null === $new ) {
			return;
		}
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$stored['enable_for_methods'] = $new;
		update_option( self::OPTION, $stored );
	}

	/**
	 * The method's settings as WooCommerce keeps them.
	 *
	 * @return array{enabled:string,title:string,description:string,instructions:string,enable_for_methods:string[],enable_for_virtual:string}
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$text   = static fn( string $key ): string => is_scalar( $stored[ $key ] ?? null ) ? trim( (string) $stored[ $key ] ) : '';
		return array(
			'enabled'            => 'yes' === ( $stored['enabled'] ?? '' ) ? 'yes' : 'no',
			'title'              => $text( 'title' ),
			'description'        => $text( 'description' ),
			'instructions'       => $text( 'instructions' ),
			'enable_for_methods' => array_values( array_filter( array_map( 'strval', (array) ( $stored['enable_for_methods'] ?? array() ) ) ) ),
			'enable_for_virtual' => 'yes' === ( $stored['enable_for_virtual'] ?? '' ) ? 'yes' : 'no',
		);
	}

	public static function enabled(): bool {
		return 'yes' === self::all()['enabled'];
	}

	/** Whether WooCommerce still offers the method at all (it can be removed by another plugin). */
	public static function available(): bool {
		return class_exists( '\WC_Gateway_COD' );
	}

	/**
	 * Texts offered when the shop has none: what a buyer in Bulgaria expects to read.
	 *
	 * @return array{title:string,description:string,instructions:string}
	 */
	public static function suggested(): array {
		return array(
			'title'        => __( 'Cash on delivery', 'bulcommerce' ),
			'description'  => __( 'You pay the courier when the parcel is handed to you.', 'bulcommerce' ),
			'instructions' => __( 'Pay the courier when you receive the parcel. The cash-on-delivery fee is charged by the courier.', 'bulcommerce' ),
		);
	}

	/** The settings with the suggested texts filling in fields that were never saved, for the form. */
	public static function for_form(): array {
		$s      = self::all();
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		foreach ( self::suggested() as $key => $text ) {
			// A text cleared on purpose stays cleared; the title is never left empty.
			if ( '' === $s[ $key ] && ( 'title' === $key || ! array_key_exists( $key, $stored ) ) ) {
				$s[ $key ] = $text;
			}
		}
		return $s;
	}

	/**
	 * Delivery methods cash on delivery can be limited to, grouped by zone, in
	 * the `id:instance` form WooCommerce matches at the checkout.
	 *
	 * @return array<string,array<string,string>> zone name => value => label
	 */
	public static function shipping_methods(): array {
		if ( ! class_exists( '\WC_Shipping_Zones' ) ) {
			return array();
		}
		$zones = array();
		foreach ( \WC_Shipping_Zones::get_zones() as $data ) {
			$zones[] = new \WC_Shipping_Zone( (int) ( $data['zone_id'] ?? 0 ) );
		}
		$zones[] = new \WC_Shipping_Zone( 0 );

		$out = array();
		foreach ( $zones as $zone ) {
			$name = $zone->get_id() ? $zone->get_zone_name() : __( 'Everywhere else', 'bulcommerce' );
			foreach ( $zone->get_shipping_methods( false ) as $method ) {
				$out[ $name ][ $method->id . ':' . $method->get_instance_id() ] = wp_strip_all_tags( (string) ( $method->get_title() ?: $method->get_method_title() ) );
			}
		}
		return array_filter( $out );
	}

	/** Methods that are chosen but no longer exist (a zone or a method was deleted). */
	public static function stale_methods(): array {
		$known = array();
		foreach ( self::shipping_methods() as $methods ) {
			$known = array_merge( $known, array_keys( $methods ) );
		}
		return array_values( array_diff( self::all()['enable_for_methods'], $known ) );
	}

	/**
	 * Save what the form posted. Only the keys given are written; everything else
	 * WooCommerce keeps in the option (fees of other plugins, its own flags) stays.
	 *
	 * @param array<string,mixed> $input
	 */
	public static function save( array $input ): void {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$values = array(
			'enabled'            => ! empty( $input['enabled'] ) ? 'yes' : 'no',
			'title'              => sanitize_text_field( (string) ( $input['title'] ?? '' ) ),
			'description'        => sanitize_textarea_field( (string) ( $input['description'] ?? '' ) ),
			'instructions'       => sanitize_textarea_field( (string) ( $input['instructions'] ?? '' ) ),
			'enable_for_virtual' => ! empty( $input['enable_for_virtual'] ) ? 'yes' : 'no',
		);
		// The form marks that it asked about the methods: with none ticked nothing is posted,
		// and that means "every delivery method", not "keep what was there".
		if ( isset( $input['enable_for_methods'] ) || ! empty( $input['__methods'] ) ) {
			$chosen                       = array_map( 'sanitize_text_field', array_map( 'strval', (array) ( $input['enable_for_methods'] ?? array() ) ) );
			$values['enable_for_methods'] = array_values( array_unique( array_filter( $chosen ) ) );
		}
		$title = trim( $values['title'] );
		if ( '' === $title ) {
			$values['title'] = self::suggested()['title'];
		}
		update_option( self::OPTION, array_merge( $stored, $values ) );
	}

	public function handle(): void {
		AdminApp::guard();
		check_admin_referer( self::ACTION );
		$posted = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is sanitized in save().
		self::save( is_array( $posted['cod'] ?? null ) ? $posted['cod'] : array() );
		AdminApp::notice( 'success', __( 'Cash on delivery saved.', 'bulcommerce' ) );
		AdminApp::back( \BulCommerce\Admin\SettingsPage::SLUG, array( 'open' => 'payment' ) );
	}

	/**
	 * The form itself, used by the settings screen and the setup wizard. The wizard
	 * posts it with its own step, so it only asks for the fields.
	 */
	public static function fields( array $s ): void {
		$methods = self::shipping_methods();
		$stale   = self::stale_methods();
		?>
		<label class="bulcom-toggle">
			<span class="bulcom-toggle__text">
				<span class="bulcom-toggle__title"><?php esc_html_e( 'Offer cash on delivery', 'bulcommerce' ); ?></span>
				<span class="bulcom-toggle__help"><?php esc_html_e( 'The buyer pays the courier on delivery. Without it the checkout needs another payment method, or the order cannot be placed.', 'bulcommerce' ); ?></span>
			</span>
			<input type="checkbox" class="bulcom-switch" name="cod[enabled]" value="yes" <?php checked( 'yes', $s['enabled'] ); ?>>
		</label>
		<div class="bulcom-fields" style="margin-top:14px">
			<div class="bulcom-field bulcom-field--wide">
				<label for="bulcom-cod-title"><?php esc_html_e( 'Name at the checkout', 'bulcommerce' ); ?></label>
				<input type="text" id="bulcom-cod-title" name="cod[title]" value="<?php echo esc_attr( $s['title'] ); ?>">
				<span class="bulcom-muted"><?php esc_html_e( 'What the buyer reads next to the radio button of the payment method.', 'bulcommerce' ); ?></span>
			</div>
			<div class="bulcom-field bulcom-field--wide">
				<label for="bulcom-cod-description"><?php esc_html_e( 'Description at the checkout', 'bulcommerce' ); ?></label>
				<textarea id="bulcom-cod-description" name="cod[description]" rows="2"><?php echo esc_textarea( $s['description'] ); ?></textarea>
				<span class="bulcom-muted"><?php esc_html_e( 'Shown under the name when the buyer picks it. Say plainly that the money is paid to the courier.', 'bulcommerce' ); ?></span>
			</div>
			<div class="bulcom-field bulcom-field--wide">
				<label for="bulcom-cod-instructions"><?php esc_html_e( 'Instructions after the order', 'bulcommerce' ); ?></label>
				<textarea id="bulcom-cod-instructions" name="cod[instructions]" rows="2"><?php echo esc_textarea( $s['instructions'] ); ?></textarea>
				<span class="bulcom-muted"><?php esc_html_e( 'Added to the thank-you page and the order e-mail.', 'bulcommerce' ); ?></span>
			</div>
		</div>
		<div class="bulcom-field bulcom-field--wide" style="margin-top:14px">
			<input type="hidden" name="cod[__methods]" value="1">
			<span class="bulcom-field__label"><?php esc_html_e( 'Delivery methods that accept it', 'bulcommerce' ); ?></span>
			<span class="bulcom-muted"><?php esc_html_e( 'Nothing ticked means every delivery method, which is what most shops want. Tick methods only to limit it - for example to leave it out of a pickup point that cannot take money.', 'bulcommerce' ); ?></span>
			<?php if ( ! $methods ) : ?>
				<p class="bulcom-muted"><?php esc_html_e( 'There are no delivery methods yet. Add the couriers to a zone first.', 'bulcommerce' ); ?></p>
			<?php else : ?>
				<div class="bulcom-cod-methods">
					<?php foreach ( $methods as $zone => $rows ) : ?>
						<fieldset>
							<legend><?php echo esc_html( $zone ); ?></legend>
							<?php foreach ( $rows as $value => $label ) : ?>
								<label>
									<input type="checkbox" name="cod[enable_for_methods][]" value="<?php echo esc_attr( $value ); ?>" <?php checked( in_array( $value, $s['enable_for_methods'], true ) ); ?>>
									<span><?php echo esc_html( $label ); ?></span>
								</label>
							<?php endforeach; ?>
						</fieldset>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<?php foreach ( $stale as $value ) : ?>
				<input type="hidden" name="cod[enable_for_methods][]" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>
			<?php if ( $stale ) : ?>
				<?php
				// An internal method id means nothing to a shop, so say what it stands for instead: how many
				// ticks are being held, and for which couriers where that can still be told from the id. They
				// are kept in the hidden fields above, so re-adding the method brings the tick back.
				$stale_names = array();
				foreach ( $stale as $value ) {
					$stale_courier = preg_match( '/^bulcom_([a-z0-9]+)_/', (string) $value, $m ) ? $m[1] : '';
					$stale_profile = '' !== $stale_courier ? ( \BulCommerce\Shipping\CourierProfiles::all()[ $stale_courier ] ?? null ) : null;
					if ( $stale_profile ) {
						$stale_names[ $stale_courier ] = $stale_profile->name();
					}
				}
				$stale_text = sprintf(
					/* translators: %d: how many ticks are held */
					_n(
						'%d tick is held for a delivery method that no longer exists. It does nothing until that method is added back.',
						'%d ticks are held for delivery methods that no longer exist. They do nothing until those methods are added back.',
						count( $stale ),
						'bulcommerce'
					),
					count( $stale )
				);
				?>
				<span class="bulcom-muted"><?php echo esc_html( $stale_names ? $stale_text . ' (' . implode( ', ', $stale_names ) . ')' : $stale_text ); ?></span>
			<?php endif; ?>
		</div>
		<div class="bulcom-toggles" style="margin-top:14px">
			<label class="bulcom-toggle">
				<span class="bulcom-toggle__text">
					<span class="bulcom-toggle__title"><?php esc_html_e( 'Also for orders without delivery', 'bulcommerce' ); ?></span>
					<span class="bulcom-toggle__help"><?php esc_html_e( 'Virtual orders (files, services) have no courier to pay, so this is normally off.', 'bulcommerce' ); ?></span>
				</span>
				<input type="checkbox" class="bulcom-switch" name="cod[enable_for_virtual]" value="yes" <?php checked( 'yes', $s['enable_for_virtual'] ); ?>>
			</label>
		</div>
		<?php
	}

	/** The whole section with its own form, for the settings screen. */
	public static function render_settings(): void {
		if ( ! self::available() ) {
			echo '<p class="bulcom-muted">' . esc_html__( 'WooCommerce does not offer the cash on delivery method on this site.', 'bulcommerce' ) . '</p>';
			return;
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( self::ACTION ); ?>
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
			<p class="bulcom-muted"><?php esc_html_e( 'These are WooCommerce\'s own settings of the method (WooCommerce → Payments → Cash on delivery); saved here, they take effect at the checkout at once.', 'bulcommerce' ); ?></p>
			<?php self::fields( self::for_form() ); ?>
			<div class="bulcom-savebar">
				<button class="bulcom-btn"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button>
				<a class="bulcom-btn bulcom-btn--ghost" href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout' ) ); ?>"><?php esc_html_e( 'All payment methods', 'bulcommerce' ); ?></a>
			</div>
		</form>
		<?php
	}
}
