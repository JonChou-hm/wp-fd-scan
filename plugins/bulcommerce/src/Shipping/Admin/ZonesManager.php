<?php
/**
 * Shipping zones for one courier, managed in a pop-up on the couriers screen
 * instead of WooCommerce's zone pages: add the courier's methods to a country
 * (its zone is created when there is none) or to any zone, switch a method on
 * or off, change its price and title, remove it, or delete a zone.
 *
 * Everything goes through WooCommerce's own zone and method objects.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Admin;

use BulCommerce\Admin\AdminApp;
use BulCommerce\Admin\SetupWizard;
use BulCommerce\Shipping\CourierProfile;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\Methods\ProfileMethod;
use BulCommerce\Shipping\ShipmentRequest;

final class ZonesManager {

	public const ACTION = 'bulcom_courier_zones';

	/** Courier settings tab the pop-up was opened from, to return to it. */
	private static string $tab = '';

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	public static function modal_id( CourierProfile $profile ): string {
		return 'bulcom-zones-' . $profile->id();
	}

	/** Zones of the shop, "everywhere else" last. @return \WC_Shipping_Zone[] */
	private static function zones(): array {
		$zones = array();
		// Zones are WooCommerce's own; a shop without it has none, and the screen shows no zone row.
		if ( ! class_exists( '\WC_Shipping_Zones' ) ) {
			return $zones;
		}
		foreach ( \WC_Shipping_Zones::get_zones() as $data ) {
			$zones[] = new \WC_Shipping_Zone( (int) $data['zone_id'] );
		}
		$zones[] = new \WC_Shipping_Zone( 0 );
		return $zones;
	}

	/** @return ProfileMethod[] this courier's methods in the zone, enabled or not */
	private static function methods_in( \WC_Shipping_Zone $zone, CourierProfile $profile ): array {
		return array_values( array_filter( $zone->get_shipping_methods( false ), static fn( $m ) => str_starts_with( (string) $m->id, 'bulcom_' . $profile->id() . '_' ) ) );
	}

	private static function type_label( \WC_Shipping_Method $method, CourierProfile $profile ): string {
		if ( $method instanceof \BulCommerce\Shipping\Methods\OfficeMethod ) {
			return match ( $method->points() ) {
				\BulCommerce\Shipping\Methods\OfficeMethod::POINTS_LOCKERS => __( 'Parcel locker', 'bulcommerce' ),
				\BulCommerce\Shipping\Methods\OfficeMethod::POINTS_BOTH    => __( 'Office and parcel locker', 'bulcommerce' ),
				default                                                        => __( 'Office', 'bulcommerce' ),
			};
		}
		return __( 'Address', 'bulcommerce' );
	}

	private static function form_open( string $do, CourierProfile $profile, string $class = '' ): void {
		printf( '<form method="post" action="%1$s" class="%2$s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr( $class ) );
		wp_nonce_field( self::ACTION . '_' . $profile->id() );
		printf( '<input type="hidden" name="action" value="%1$s"><input type="hidden" name="do" value="%2$s"><input type="hidden" name="courier" value="%3$s"><input type="hidden" name="tab" value="%4$s">', esc_attr( self::ACTION ), esc_attr( $do ), esc_attr( $profile->id() ), esc_attr( self::$tab ) );
	}

	/** The pop-up; open straight away after one of its own actions. */
	public static function render( CourierProfile $profile, bool $open = false, string $tab = '' ): void {
		self::$tab = $tab;
		$countries = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_shipping_countries() : array();
		$edit      = $open ? absint( wp_unslash( $_GET['edit'] ?? 0 ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which method form to show.
		?>
		<div class="bulcom-modal bulcom-zones" id="<?php echo esc_attr( self::modal_id( $profile ) ); ?>" <?php echo $open ? '' : 'hidden'; ?> data-bulcom-modal>
			<div class="bulcom-modal__box bulcom-zones__box" role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr( self::modal_id( $profile ) ); ?>-title">
				<div class="bulcom-modal__head bulcom-zones__head">
					<div>
						<h2 id="<?php echo esc_attr( self::modal_id( $profile ) ); ?>-title"><?php echo esc_html( sprintf( /* translators: %s: courier */ __( 'Shipping zones - %s', 'bulcommerce' ), $profile->name() ) ); ?></h2>
						<p class="bulcom-muted" style="margin-top:4px"><?php esc_html_e( 'Where this courier is offered at the checkout, and at what price.', 'bulcommerce' ); ?></p>
					</div>
					<button type="button" class="bulcom-link-btn" data-bulcom-close aria-label="<?php esc_attr_e( 'Close', 'bulcommerce' ); ?>"><?php echo \BulCommerce\Admin\Icon::svg( 'x', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></button>
				</div>
				<div class="bulcom-modal__body">
					<section class="bulcom-zones__add">
						<h3><?php esc_html_e( 'Add to a country', 'bulcommerce' ); ?></h3>
						<p class="bulcom-muted"><?php esc_html_e( 'The zone for the country is used, or created when there is none, and the courier\'s delivery methods are added to it.', 'bulcommerce' ); ?></p>
						<?php self::form_open( 'add_country', $profile, 'bulcom-zones__add-form' ); ?>
							<label class="screen-reader-text" for="<?php echo esc_attr( self::modal_id( $profile ) ); ?>-country"><?php esc_html_e( 'Country', 'bulcommerce' ); ?></label>
							<select id="<?php echo esc_attr( self::modal_id( $profile ) ); ?>-country" name="country" required data-bulcom-combobox data-placeholder="<?php esc_attr_e( 'Search for a country…', 'bulcommerce' ); ?>" data-empty="<?php esc_attr_e( 'No country matches', 'bulcommerce' ); ?>">
								<option value=""><?php esc_html_e( '- choose a country -', 'bulcommerce' ); ?></option>
								<?php foreach ( $countries as $code => $country ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( html_entity_decode( $country, ENT_QUOTES, 'UTF-8' ) ); ?></option>
								<?php endforeach; ?>
							</select>
							<button class="bulcom-btn"><?php esc_html_e( '+ Add', 'bulcommerce' ); ?></button>
						</form>
					</section>

					<h3 class="bulcom-zones__title"><?php esc_html_e( 'Shipping zones', 'bulcommerce' ); ?></h3>
					<?php foreach ( self::zones() as $zone ) : ?>
						<?php
						$methods = self::methods_in( $zone, $profile );
						$id      = (int) $zone->get_id();
						?>
						<section class="bulcom-zone<?php echo $methods ? ' has-courier' : ''; ?>">
							<div class="bulcom-zone__head">
								<div style="min-width:0">
									<strong><?php echo esc_html( 0 === $id ? __( 'Everywhere else', 'bulcommerce' ) : $zone->get_zone_name() ); ?></strong>
									<span class="bulcom-muted"><?php echo esc_html( 0 === $id ? __( 'Places no other zone covers', 'bulcommerce' ) : wp_strip_all_tags( $zone->get_formatted_location() ) ); ?></span>
								</div>
								<span class="bulcom-badge <?php echo $methods ? 'bulcom-badge--green' : ''; ?>"><?php echo esc_html( $methods ? sprintf( /* translators: %d: methods */ _n( '%d method', '%d methods', count( $methods ), 'bulcommerce' ), count( $methods ) ) : __( 'Not offered here', 'bulcommerce' ) ); ?></span>
							</div>
							<?php foreach ( $methods as $method ) : ?>
								<?php $on = 'yes' === $method->enabled; ?>
								<div class="bulcom-zone__method<?php echo $on ? '' : ' is-off'; ?>">
									<div class="bulcom-zone__method-row">
										<div style="min-width:0;flex:1 1 auto">
											<strong><?php echo esc_html( $method->get_title() ); ?></strong>
											<span class="bulcom-chip"><?php echo esc_html( self::type_label( $method, $profile ) ); ?></span>
											<?php $hidden = $on && method_exists( $method, 'not_offered_because' ) ? $method->not_offered_because() : ''; ?>
											<?php if ( '' !== $hidden ) : ?>
												<span class="bulcom-chip bulcom-chip--warn" style="white-space:normal"><?php echo esc_html( $hidden ); ?></span>
											<?php endif; ?>
										</div>
										<?php self::form_open( 'toggle', $profile ); ?>
											<input type="hidden" name="instance" value="<?php echo esc_attr( (string) $method->get_instance_id() ); ?>">
											<button class="bulcom-btn bulcom-btn--small <?php echo $on ? 'bulcom-zone__on' : 'bulcom-btn--ghost'; ?>" title="<?php echo esc_attr( $on ? __( 'Switch off', 'bulcommerce' ) : __( 'Switch on', 'bulcommerce' ) ); ?>"><?php echo esc_html( $on ? __( 'Switched on', 'bulcommerce' ) : __( 'Switched off', 'bulcommerce' ) ); ?></button>
										</form>
										<button type="button" class="bulcom-btn bulcom-btn--soft bulcom-btn--small" data-bulcom-toggle-edit aria-expanded="<?php echo $edit === $method->get_instance_id() ? 'true' : 'false'; ?>"><?php esc_html_e( 'Edit', 'bulcommerce' ); ?></button>
										<?php self::form_open( 'remove', $profile ); ?>
											<input type="hidden" name="instance" value="<?php echo esc_attr( (string) $method->get_instance_id() ); ?>">
											<button class="bulcom-btn bulcom-btn--danger bulcom-btn--small" onclick="return confirm(this.dataset.confirm)" data-confirm="<?php echo esc_attr( sprintf( /* translators: 1: method, 2: zone */ __( 'Remove "%1$s" from %2$s?', 'bulcommerce' ), $method->get_title(), 0 === $id ? __( 'Everywhere else', 'bulcommerce' ) : $zone->get_zone_name() ) ); ?>"><?php esc_html_e( 'Remove', 'bulcommerce' ); ?></button>
										</form>
									</div>
									<div class="bulcom-zone__edit" <?php echo $edit === $method->get_instance_id() ? '' : 'hidden'; ?>>
										<?php self::form_open( 'save_method', $profile ); ?>
											<input type="hidden" name="instance_id" value="<?php echo esc_attr( (string) $method->get_instance_id() ); ?>">
											<table class="form-table"><?php echo $method->generate_settings_html( $method->get_instance_form_fields(), false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce's settings API escapes each field. ?></table>
											<p style="display:flex;gap:8px;justify-content:flex-end;margin:8px 0 0">
												<button type="button" class="bulcom-btn bulcom-btn--ghost bulcom-btn--small" data-bulcom-toggle-edit><?php esc_html_e( 'Cancel', 'bulcommerce' ); ?></button>
												<button class="bulcom-btn bulcom-btn--small"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button>
											</p>
										</form>
									</div>
								</div>
							<?php endforeach; ?>
							<div class="bulcom-zone__foot">
								<?php if ( array_diff( SetupWizard::method_ids( $profile ), array_map( static fn( $m ) => (string) $m->id, $methods ) ) ) : ?>
									<?php self::form_open( 'add_to_zone', $profile ); ?>
										<input type="hidden" name="zone" value="<?php echo esc_attr( (string) $id ); ?>">
										<button class="bulcom-btn bulcom-btn--soft bulcom-btn--small"><?php echo esc_html( $methods ? __( '+ Add the missing methods', 'bulcommerce' ) : __( '+ Offer this courier here', 'bulcommerce' ) ); ?></button>
									</form>
								<?php endif; ?>
								<?php if ( 0 !== $id ) : ?>
									<?php self::form_open( 'delete_zone', $profile ); ?>
										<input type="hidden" name="zone" value="<?php echo esc_attr( (string) $id ); ?>">
										<button class="bulcom-btn bulcom-btn--danger bulcom-btn--small" onclick="return confirm(this.dataset.confirm)" data-confirm="<?php echo esc_attr( sprintf( /* translators: %s: zone */ __( 'Delete the zone "%s" with all its delivery methods, including other couriers\' and WooCommerce\'s?', 'bulcommerce' ), $zone->get_zone_name() ) ); ?>"><?php esc_html_e( 'Delete zone', 'bulcommerce' ); ?></button>
									</form>
								<?php endif; ?>
							</div>
						</section>
					<?php endforeach; ?>
				</div>
				<div class="bulcom-zones__footer">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ); ?>"><?php esc_html_e( 'WooCommerce shipping zones →', 'bulcommerce' ); ?></a>
					<button type="button" class="bulcom-btn bulcom-btn--ghost" data-bulcom-close><?php esc_html_e( 'Done', 'bulcommerce' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}

	public function handle(): void {
		$courier = sanitize_key( wp_unslash( $_REQUEST['courier'] ?? '' ) );
		$profile = CourierProfiles::all()[ $courier ] ?? null;
		if ( ! $profile ) {
			wp_die( esc_html__( 'Unknown courier.', 'bulcommerce' ), 404 );
		}
		check_admin_referer( self::ACTION . '_' . $profile->id() );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
		$do   = sanitize_key( wp_unslash( $_REQUEST['do'] ?? '' ) );
		$back = array( 'zones' => $profile->id() );
		try {
			$message = match ( $do ) {
				'add_country' => self::add_country( $profile, strtoupper( sanitize_text_field( wp_unslash( $_POST['country'] ?? '' ) ) ) ),
				'add_to_zone' => self::add_to( new \WC_Shipping_Zone( absint( $_POST['zone'] ?? 0 ) ), $profile ),
				'toggle'      => self::toggle( $profile, absint( $_POST['instance'] ?? 0 ) ),
				'remove'      => self::remove( $profile, absint( $_POST['instance'] ?? 0 ) ),
				'save_method' => self::save_method( $profile, absint( $_POST['instance_id'] ?? 0 ) ), // WooCommerce's settings API checks "instance_id"
				'delete_zone' => self::delete_zone( absint( $_POST['zone'] ?? 0 ) ),
				default       => throw new \InvalidArgumentException( __( 'Unknown action.', 'bulcommerce' ) ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- messages are escaped where they are displayed.
			};
			AdminApp::notice( 'success', $message );
		} catch ( \Throwable $e ) {
			AdminApp::notice( 'error', $e->getMessage() );
		}
		$tab = sanitize_key( wp_unslash( $_REQUEST['tab'] ?? '' ) );
		wp_safe_redirect( AdminApp::url( CourierSettingsPage::SLUG, $back + ( '' !== $tab ? array( 'tab' => $tab ) : array() ) ) );
		exit;
	}

	/** A method of this courier, by its instance. */
	private static function method( CourierProfile $profile, int $instance ): \WC_Shipping_Method {
		$method = $instance ? \WC_Shipping_Zones::get_shipping_method( $instance ) : false;
		if ( ! $method instanceof \WC_Shipping_Method || ! str_starts_with( (string) $method->id, 'bulcom_' . $profile->id() . '_' ) ) {
			throw new \InvalidArgumentException( __( 'That delivery method no longer exists.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- messages are escaped where they are displayed.
		}
		return $method;
	}

	public static function add_country( CourierProfile $profile, string $country ): string {
		$countries = WC()->countries->get_shipping_countries();
		if ( ! isset( $countries[ $country ] ) ) {
			throw new \InvalidArgumentException( __( 'Choose a country the shop ships to.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- messages are escaped where they are displayed.
		}
		$zone = null;
		foreach ( \WC_Shipping_Zones::get_zones() as $data ) {
			$locations = (array) ( $data['zone_locations'] ?? array() );
			if ( 1 === count( $locations ) && 'country' === $locations[0]->type && $country === $locations[0]->code ) {
				$zone = new \WC_Shipping_Zone( (int) $data['zone_id'] );
				break;
			}
		}
		if ( ! $zone ) {
			$zone = new \WC_Shipping_Zone();
			$zone->set_zone_name( html_entity_decode( $countries[ $country ], ENT_QUOTES, 'UTF-8' ) );
			$zone->add_location( $country, 'country' );
			$zone->save();
		}
		return self::add_to( $zone, $profile );
	}

	public static function add_to( \WC_Shipping_Zone $zone, CourierProfile $profile ): string {
		if ( $zone->get_id() && '' === $zone->get_zone_name() ) {
			throw new \InvalidArgumentException( __( 'That zone no longer exists.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- messages are escaped where they are displayed.
		}
		$present = array_map( static fn( $m ) => (string) $m->id, $zone->get_shipping_methods() );
		$added   = 0;
		foreach ( SetupWizard::method_ids( $profile ) as $id ) {
			$instance = ! in_array( $id, $present, true ) ? (int) $zone->add_shipping_method( $id ) : 0;
			if ( $instance ) {
				++$added;
				self::title_method( $instance, $profile, $id );
				if ( str_ends_with( $id, '_locker' ) ) {
					self::separate_lockers( $zone, $profile );
				}
			}
		}
		$name = $zone->get_id() ? $zone->get_zone_name() : __( 'Everywhere else', 'bulcommerce' );
		return $added
			? sprintf( /* translators: 1: number of methods, 2: zone */ _n( '%1$d delivery method added to %2$s.', '%1$d delivery methods added to %2$s.', $added, 'bulcommerce' ), $added, $name )
			: sprintf( /* translators: %s: zone */ __( '%s already offers all of this courier\'s methods.', 'bulcommerce' ), $name );
	}

	/** A new method is titled with the courier's name as buyers see it, when the merchant set one. */
	public static function title_method( int $instance, CourierProfile $profile, string $method_id ): void {
		if ( '' === trim( $profile->get( 'display_name' ) ) ) {
			return;
		}
		$type     = str_ends_with( $method_id, '_locker' ) ? __( 'to a parcel locker', 'bulcommerce' ) : ( str_ends_with( $method_id, '_office' ) ? __( 'to an office', 'bulcommerce' ) : __( 'to an address', 'bulcommerce' ) );
		$key      = 'woocommerce_' . $method_id . '_' . $instance . '_settings';
		$settings = get_option( $key, array() );
		$settings = is_array( $settings ) ? $settings : array();
		$settings['title'] = $profile->display_name() . ' - ' . $type;
		update_option( $key, $settings, 'yes' );
	}

	/**
	 * With its own "to parcel locker" method in the zone, the courier's "to office" method
	 * offers offices only, so lockers are not listed twice at different prices.
	 */
	public static function separate_lockers( \WC_Shipping_Zone $zone, CourierProfile $profile ): void {
		foreach ( ( new \WC_Shipping_Zone( $zone->get_id() ) )->get_shipping_methods() as $method ) {
			if ( $method instanceof \BulCommerce\Shipping\Methods\OfficeMethod && ! $method instanceof \BulCommerce\Shipping\Methods\LockerMethod && str_starts_with( (string) $method->id, 'bulcom_' . $profile->id() . '_' ) ) {
				$settings            = get_option( $method->get_instance_option_key(), array() );
				$settings            = is_array( $settings ) ? $settings : array();
				$settings['lockers'] = 'no';
				update_option( $method->get_instance_option_key(), $settings, 'yes' );
			}
		}
		\WC_Cache_Helper::get_transient_version( 'shipping', true );
	}

	public static function toggle( CourierProfile $profile, int $instance ): string {
		global $wpdb;
		$method = self::method( $profile, $instance );
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT zone_id, is_enabled FROM {$wpdb->prefix}woocommerce_shipping_zone_methods WHERE instance_id = %d", $instance ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce's zone methods table has no API for the switch.
		$on     = ! (int) ( $row->is_enabled ?? 0 );
		// The same change WooCommerce's zone screen saves.
		$ok = $wpdb->update( "{$wpdb->prefix}woocommerce_shipping_zone_methods", array( 'is_enabled' => $on ? 1 : 0 ), array( 'instance_id' => $instance ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- as above.
		if ( false === $ok ) {
			// Don't tell the merchant it switched when the write failed — the UI would diverge from reality.
			return __( 'The method could not be switched. Please try again.', 'bulcommerce' );
		}
		$zone_id = (int) ( $row->zone_id ?? 0 );
		do_action( 'woocommerce_shipping_zone_method_status_toggled', $instance, $method->id, $zone_id, $on ? 1 : 0 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
		\WC_Cache_Helper::get_transient_version( 'shipping', true );
		return sprintf( $on ? /* translators: %s: method */ __( '"%s" is switched on.', 'bulcommerce' ) : /* translators: %s: method */ __( '"%s" is switched off.', 'bulcommerce' ), $method->get_title() );
	}

	public static function remove( CourierProfile $profile, int $instance ): string {
		global $wpdb;
		$method  = self::method( $profile, $instance );
		$zone_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT zone_id FROM {$wpdb->prefix}woocommerce_shipping_zone_methods WHERE instance_id = %d", $instance ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce's zone methods table; which zone holds the method.
		( new \WC_Shipping_Zone( $zone_id ) )->delete_shipping_method( $instance );
		\WC_Cache_Helper::get_transient_version( 'shipping', true );
		return sprintf( /* translators: %s: method */ __( '"%s" removed.', 'bulcommerce' ), $method->get_title() );
	}

	public static function save_method( CourierProfile $profile, int $instance ): string {
		$method = self::method( $profile, $instance );
		$method->process_admin_options(); // reads the posted woocommerce_{method}_{field} values through WooCommerce's settings API
		\WC_Cache_Helper::get_transient_version( 'shipping', true );
		$errors = $method->get_errors();
		if ( $errors ) {
			throw new \InvalidArgumentException( wp_strip_all_tags( implode( ' ', $errors ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- messages are escaped where they are displayed.
		}
		$fresh = \WC_Shipping_Zones::get_shipping_method( $instance );
		return sprintf( /* translators: %s: method */ __( '"%s" saved.', 'bulcommerce' ), $fresh ? $fresh->get_title() : $method->get_title() );
	}

	public static function delete_zone( int $zone_id ): string {
		$zone = new \WC_Shipping_Zone( $zone_id );
		if ( ! $zone_id || '' === $zone->get_zone_name() ) {
			throw new \InvalidArgumentException( __( 'That zone no longer exists.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- messages are escaped where they are displayed.
		}
		$name = $zone->get_zone_name();
		\WC_Shipping_Zones::delete_zone( $zone_id );
		return sprintf( /* translators: %s: zone */ __( 'Zone "%s" deleted.', 'bulcommerce' ), $name );
	}
}
