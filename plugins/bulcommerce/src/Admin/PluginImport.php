<?php
/**
 * Import of the configuration of another Bulgarian WooCommerce plugin.
 *
 * A shop that already runs another plugin for couriers and invoices has typed
 * its company details, its courier access and its delivery prices once. This
 * reads them where the other plugin keeps them and writes them here, so moving
 * over is one button instead of an afternoon of retyping.
 *
 * Three rules hold for every source:
 *
 * 1. Nothing already set here is overwritten. A setting is filled only while it
 *    is empty, and a courier login is written whole or not at all, so a half
 *    login can never reach a courier.
 * 2. Nothing of the other plugin is deleted. Its settings, its documents and
 *    its order data stay where they are, so the shop can go back.
 * 3. Its delivery methods in the shipping zones are switched off as ours are
 *    added in their place, because two plugins offering the same courier would
 *    show the buyer every option twice.
 *
 * The document numbering continues after the numbers the other plugin gave out,
 * so the series has no gap and no repeat. That is allowed only while we have
 * issued nothing yet; otherwise the import says so and leaves the series alone.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Documents\DocumentRepository;
use BulCommerce\Documents\DocumentType;
use BulCommerce\Settings;
use BulCommerce\Shipping\Admin\CourierSettingsPage;
use BulCommerce\Shipping\CourierProfiles;

final class PluginImport {

	public const ACTION  = 'bulcom_plugin_import';
	public const DISMISS = 'bulcom_plugin_import_dismiss';

	/** Sources already imported (slug => time), so the notice stops offering them. */
	private const DONE = 'bulcom_plugin_import_done';

	/** The merchant closed the offer. */
	private const DISMISSED = 'bulcom_plugin_import_dismissed';

	/** The report of the last run, shown once on the screen it returns to. */
	private const REPORT = 'bulcom_plugin_import_report';

	/**
	 * Plugins we can read: slug => name and the options that prove it has data here.
	 *
	 * @var array<string,array{name:string,options:string[]}>
	 */
	private const SOURCES = array(
		'nashenski' => array(
			'name'    => 'Nashenski Commerce',
			'options' => array( 'nashenski_store', 'nashenski_documents', 'nashenski_courier_econt', 'nashenski_courier_speedy' ),
		),
	);

	/** Its delivery method and type => our courier and method id. */
	private const NASHENSKI_METHODS = array(
		'nashenski_econt'  => array(
			'office'  => 'bulcom_econt_office',
			'automat' => 'bulcom_econt_locker',
			'address' => 'bulcom_econt_address',
		),
		'nashenski_speedy' => array(
			'office'  => 'bulcom_speedy_office',
			'automat' => 'bulcom_speedy_locker',
			'address' => 'bulcom_speedy_address',
		),
		'nashenski_pigeon' => array(
			'office'  => 'bulcom_pigeon_office',
			'locker'  => 'bulcom_pigeon_locker',
			'address' => 'bulcom_pigeon_address',
		),
		'nashenski_boxnow' => array(
			''        => 'bulcom_boxnow_locker',
			'locker'  => 'bulcom_boxnow_locker',
			'address' => 'bulcom_boxnow_address',
		),
	);

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'run' ) );
		add_action( 'admin_post_' . self::DISMISS, array( $this, 'dismiss' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	/**
	 * The offer, on the plugin's own screens: a shop that has just installed us while another plugin
	 * is still configured would otherwise never find the import, which lives under Help.
	 */
	public function notice(): void {
		if ( ! current_user_can( AdminApp::CAPABILITY ) || ! self::offered() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! str_contains( (string) $screen->id, 'bulcom' ) || str_contains( (string) $screen->id, 'bulcom-addon' ) ) {
			return;
		}
		$names = implode( ', ', self::available() );
		?>
		<div class="notice notice-info">
			<p>
				<?php
				/* translators: %s: the names of the plugins found */
				echo esc_html( sprintf( __( '%s is configured on this site. BulCommerce can take over its company details, courier access and delivery prices.', 'bulcommerce' ), $names ) );
				?>
				<a href="<?php echo esc_url( AdminApp::url( AddonsPage::SETTINGS_SLUG, array( 'addon' => 'import_export' ) ) ); ?>"><?php esc_html_e( 'See the import', 'bulcommerce' ); ?></a>
				<?php // Said once and put away for good: the offer is only useful until it is taken or refused. ?>
				<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DISMISS ), self::DISMISS ) ); ?>" style="margin-left:8px"><?php esc_html_e( 'Dismiss', 'bulcommerce' ); ?></a>
			</p>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ what is there */

	/**
	 * Sources that have data on this site and have not been imported yet.
	 *
	 * @return array<string,string> slug => name
	 */
	public static function available(): array {
		$done  = is_array( get_option( self::DONE, array() ) ) ? get_option( self::DONE, array() ) : array();
		$found = array();
		foreach ( self::SOURCES as $slug => $source ) {
			if ( isset( $done[ $slug ] ) ) {
				continue;
			}
			foreach ( $source['options'] as $option ) {
				if ( is_array( get_option( $option, null ) ) ) {
					$found[ $slug ] = $source['name'];
					break;
				}
			}
		}
		return $found;
	}

	/** Whether the offer may be shown at all (not closed by the merchant). */
	public static function offered(): bool {
		return ! get_option( self::DISMISSED ) && (bool) self::available();
	}

	/* ------------------------------------------------------------------ the run */

	public function run(): void {
		AdminApp::guard();
		check_admin_referer( self::ACTION );
		$slug = sanitize_key( wp_unslash( $_POST['source'] ?? '' ) );
		if ( ! isset( self::SOURCES[ $slug ] ) ) {
			AdminApp::notice( 'error', __( 'Unknown plugin to import from.', 'bulcommerce' ) );
			$this->back();
		}

		$report = self::import( $slug );
		set_transient( self::REPORT . '_' . get_current_user_id(), $report, 300 );

		$done          = is_array( get_option( self::DONE, array() ) ) ? get_option( self::DONE, array() ) : array();
		$done[ $slug ] = time();
		update_option( self::DONE, $done, false );

		$this->back();
	}

	public function dismiss(): void {
		AdminApp::guard();
		check_admin_referer( self::DISMISS );
		update_option( self::DISMISSED, 'yes', false );
		$this->back();
	}

	private function back(): void {
		wp_safe_redirect( AdminApp::url( AddonsPage::SETTINGS_SLUG, array( 'addon' => 'import_export' ) ) );
		exit;
	}

	/**
	 * Reads one source and returns what it did: the counters the screen prints, plus "notes" for what
	 * the merchant has to look at himself.
	 *
	 * @return array<string,mixed>
	 */
	public static function import( string $slug ): array {
		$report = self::blank( $slug );
		if ( 'nashenski' === $slug ) {
			self::nashenski( $report );
		}
		return $report;
	}

	/**
	 * An empty report.
	 *
	 * @return array<string,mixed>
	 */
	private static function blank( string $slug ): array {
		return array(
			'name'     => self::SOURCES[ $slug ]['name'] ?? $slug,
			'settings' => 0,
			'kept'     => 0,
			'couriers' => array(),
			'zones'    => 0,
			'cod'      => 0,
			'numbers'  => array(),
			'notes'    => array(),
		);
	}

	/* ------------------------------------------------------------------ Nashenski Commerce */

	/**
	 * Its settings live in one array option per area (nashenski_{area}), its courier access in
	 * nashenski_courier_{courier}, its delivery methods in the WooCommerce zones as
	 * nashenski_{courier} with a "delivery" setting, and its document numbers in two counters.
	 *
	 * @param array<string,mixed> $report Counters and notes of the report, added to.
	 */
	private static function nashenski( array &$report ): void {
		// Both running means both issuing: its numbering continues in ours from here, so if it keeps
		// handing out numbers of its own the two series meet. Said plainly, and the merchant decides -
		// nothing of his is switched off for him.
		if ( function_exists( 'is_plugin_active' ) && is_plugin_active( 'nashenski-commerce/nashenski-commerce.php' ) ) {
			$report['notes'][] = __( 'Nashenski Commerce is still running. Switch it off once you have checked the import: while both are on, both issue documents and both number them from the series this import has just continued.', 'bulcommerce' );
		}
		self::nashenski_settings( $report );
		self::nashenski_nra( $report );
		$pays  = self::nashenski_couriers( $report );
		$moved = self::nashenski_zones( $report, $pays );
		self::nashenski_cod( $report, $moved );
		self::nashenski_numbers( $report );
	}

	/** Its company, document and accountant settings. */
	/**
	 * @param array<string,mixed> $report Counters and notes of the report, added to.
	 */
	private static function nashenski_settings( array &$report ): void {
		$store     = self::area( 'store' );
		$documents = self::area( 'documents' );
		$modules   = self::area( 'modules' );
		$nra       = self::area( 'nra' );
		$changes   = array();
		// What the shop itself has saved, not the merged defaults: a setting whose default is "no" or
		// "yes" would otherwise read as already answered and never be taken over.
		$saved     = is_array( get_option( Settings::OPTION, array() ) ) ? get_option( Settings::OPTION, array() ) : array();

		$map = array(
			'seller_name'         => $store['company_name'] ?? '',
			'seller_eik'          => $store['company_id'] ?? '',
			'seller_mol'          => $store['manager'] ?? '',
			'seller_vat_number'   => $store['vat_number'] ?? '',
			'seller_city'         => $store['town'] ?? '',
			'seller_address'      => $store['address'] ?? '',
			'seller_phone'        => $store['phone'] ?? '',
			'seller_email'        => $store['email'] ?? '',
			'vat_number_required' => $store['vat_number_required'] ?? '',
			'document_author'     => $documents['author'] ?? '',
			'document_id_code'    => $documents['author_code'] ?? '',
			'document_footer'     => $documents['footer'] ?? '',
			'document_logo'       => $documents['pdf_logo'] ?? '',
			'amount_in_words'     => $documents['amount_words'] ?? '',
			'payment_due_days'    => preg_replace( '/\D/', '', (string) ( $documents['due_days'] ?? '' ) ),
			'nra_audit'           => $nra['audit_file'] ?? '',
		);

		// It marks a shop that is not VAT registered with the exemption of Art. 113(9); we keep the
		// plain question instead, so the mark becomes its answer.
		if ( isset( $store['vat_exempt_113_9'] ) ) {
			$map['seller_vat_registered'] = 'yes' === $store['vat_exempt_113_9'] ? 'no' : 'yes';
		}
		// When the sales document is issued: it has its own two names for the same two moments.
		$issue = array(
			'order_created'   => 'placed',
			'order_completed' => 'completed',
		);
		if ( isset( $issue[ (string) ( $documents['issue_on'] ?? '' ) ] ) ) {
			$map['issue_on_status'] = $issue[ (string) $documents['issue_on'] ];
		}
		// Documents on at all: its own switch for the whole feature.
		if ( 'yes' === ( $modules['documents'] ?? '' ) ) {
			$map['documents'] = 'yes';
		}

		foreach ( $map as $key => $value ) {
			$value = is_scalar( $value ) ? trim( (string) $value ) : '';
			if ( '' === $value ) {
				continue;
			}
			if ( '' !== trim( (string) ( $saved[ $key ] ?? '' ) ) ) {
				++$report['kept'];
				continue;
			}
			$changes[ $key ] = $value;
		}

		if ( $changes ) {
			// Through the shop's own saver: it names the settings it writes, leaves the rest alone, and
			// runs the settings validation itself where WordPress has not registered it - the import also
			// runs from WP-CLI and from cron, where a plain update_option would store whatever it was
			// handed, the "__fields" marker included.
			CheckoutTemplatesPage::save_settings( $changes );
			$report['settings'] += count( $changes );
		}

		// The accountant's copies are a separate option here.
		$email = trim( (string) ( $documents['accountant_email'] ?? '' ) );
		if ( '' !== $email ) {
			$ours = is_array( get_option( 'bulcom_accountant', array() ) ) ? get_option( 'bulcom_accountant', array() ) : array();
			if ( '' === trim( (string) ( $ours['emails'] ?? '' ) ) ) {
				$ours['emails']  = $email;
				$ours['enabled'] = 'yes';
				if ( 'yes' === ( $documents['copies'] ?? '' ) ) {
					$ours['copy_invoice']     = 'yes';
					$ours['copy_credit_note'] = 'yes';
				}
				if ( 'yes' === ( $nra['monthly_email'] ?? '' ) ) {
					$ours['nra'] = 'yes';
				}
				update_option( 'bulcom_accountant', $ours );
				++$report['settings'];
			} else {
				++$report['kept'];
			}
		}
	}

	/** Its e-shop number, domain and payment codes of the NRA audit file. */
	/**
	 * @param array<string,mixed> $report Counters and notes of the report, added to.
	 */
	private static function nashenski_nra( array &$report ): void {
		$store = self::area( 'store' );
		$their = self::area( 'nra' );
		$ours  = is_array( get_option( 'bulcom_nra', array() ) ) ? get_option( 'bulcom_nra', array() ) : array();
		$before = $ours;

		foreach ( array( 'e_shop_n' => 'nra_shop_number', 'domain_name' => 'domain' ) as $our_key => $their_key ) {
			$value = trim( (string) ( $store[ $their_key ] ?? '' ) );
			if ( '' !== $value && '' === trim( (string) ( $ours[ $our_key ] ?? '' ) ) ) {
				$ours[ $our_key ] = $value;
			} elseif ( '' !== $value ) {
				++$report['kept'];
			}
		}

		// Its codes are one setting per gateway and field (payment_cod, pos_cod, provider_cod).
		$gateways = is_array( $ours['gateways'] ?? null ) ? $ours['gateways'] : array();
		foreach ( $their as $key => $value ) {
			foreach ( array( 'payment_' => 'paym', 'pos_' => 'pos_n', 'provider_' => 'proc_id' ) as $prefix => $field ) {
				if ( ! str_starts_with( (string) $key, $prefix ) ) {
					continue;
				}
				$gateway = substr( (string) $key, strlen( $prefix ) );
				$value   = is_scalar( $value ) ? trim( (string) $value ) : '';
				if ( '' === $gateway || '' === $value ) {
					continue;
				}
				if ( '' === trim( (string) ( $gateways[ $gateway ][ $field ] ?? '' ) ) ) {
					$gateways[ $gateway ][ $field ] = 'paym' === $field ? (int) $value : $value;
				} else {
					++$report['kept'];
				}
			}
		}
		// Only when something was read: assigning an empty list where the key never existed would make
		// the option differ from itself, write it for nothing and count a setting that did not come over.
		if ( $gateways ) {
			$ours['gateways'] = $gateways;
		}

		if ( $ours !== $before ) {
			update_option( 'bulcom_nra', $ours );
			++$report['settings'];
		}
	}

	/**
	 * Its courier access and sender, for the couriers we have too. Returns, per courier, whether who
	 * pays the courier is still unanswered here and may be taken from it.
	 *
	 * @param array<string,mixed> $report Counters and notes of the report, added to.
	 * @return array<string,bool> courier => the payer is ours to decide
	 */
	private static function nashenski_couriers( array &$report ): array {
		$pays    = array();
		$modules = self::area( 'modules' );

		foreach ( array( 'econt', 'speedy', 'boxnow', 'pigeon' ) as $courier ) {
			$their = self::area( 'courier_' . $courier );
			if ( ! $their || ! isset( CourierProfiles::all()[ $courier ] ) ) {
				continue;
			}
			$profile = CourierProfiles::get( $courier );
			$stored  = is_array( get_option( $profile->option(), array() ) ) ? get_option( $profile->option(), array() ) : array();
			$get     = static function ( string $key ) use ( $their ): string {
				return is_scalar( $their[ $key ] ?? null ) ? trim( (string) $their[ $key ] ) : '';
			};
			$yes     = static function ( string $key ) use ( $get ): string {
				return 'yes' === $get( $key ) ? 'yes' : 'no';
			};
			// Its selects carry the id with a prefix ("officeID-1234"), ours the bare id.
			$id      = static function ( string $key, string $prefix ) use ( $get ): string {
				$value = $get( $key );
				return str_starts_with( $value, $prefix ) ? substr( $value, strlen( $prefix ) ) : '';
			};

			$shared = array(
				'sender_name'         => $get( 'sender_name' ),
				'sender_phone'        => $get( 'sender_phone' ),
				'origin_type'         => in_array( $get( 'sender_kind' ), array( 'office', 'address' ), true ) ? $get( 'sender_kind' ) : '',
				'sender_office_code'  => $id( 'sender_office', 'officeID-' ),
				'variant_attributes'  => $yes( 'variations_in_contents' ),
				'auto_create_status'  => 'yes' === $get( 'auto_waybill' ) ? 'placed' : '',
				'auto_dimensions'     => $yes( 'locker_size' ),
				'declared_value'      => 'yes' === $get( 'insure' ) ? 'cod' : '',
			);

			// Switched on here because it was switched on there: our methods are added to the zones and
			// its own are switched off, and a courier that is off is never offered (CourierProfile::ready()),
			// so without this the import would leave the checkout with no delivery at all. Only when the
			// shop has not answered it here, like every other setting.
			if ( 'yes' === ( $modules[ $courier ] ?? '' ) && '' === trim( (string) ( $stored['enabled'] ?? '' ) ) ) {
				$shared['enabled'] = 'yes';
			}

			switch ( $courier ) {
				case 'econt':
					$login = array(
						'username' => $get( 'account_user' ),
						'password' => $get( 'account_password' ),
					);
					$extra = array(
						'environment'           => 'live' === $get( 'mode' ) ? 'production' : 'demo',
						'sender_payment_method' => $get( 'sender_pay_method' ),
						'cod_payout_template'   => 'no' === $get( 'cod_agreement' ) ? '' : $get( 'cod_agreement' ),
					);
					break;

				case 'speedy':
					$login = array(
						'username' => $get( 'account_user' ),
						'password' => $get( 'account_password' ),
					);
					$extra = array(
						'cod_processing'     => 'yes' === $get( 'cod_postal_transfer' ) ? 'POSTAL_MONEY_TRANSFER' : '',
						'cod_fiscal_receipt' => $yes( 'cod_cash_receipt' ),
					);
					break;

				case 'boxnow':
					$login = array(
						'client_id'     => $get( 'account_id' ),
						'client_secret' => $get( 'account_secret' ),
					);
					$extra = array(
						'environment'        => 'live' === $get( 'mode' ) ? 'production' : 'stage',
						'sender_email'       => $get( 'sender_email' ),
						'origin_location_id' => $id( 'sender_locker', 'originID-' ),
						// Ours allows returns unless told otherwise, so only its "off" is worth writing,
						// and only when it actually answered the question.
						'allow_return'       => array_key_exists( 'returns', $their ) && 'yes' !== $get( 'returns' ) ? 'no' : '',
					);
					break;

				default:
					$login = array(
						'api_key'    => $get( 'account_key' ),
						'api_secret' => $get( 'account_secret' ),
					);
					$extra = array(
						'base_url'            => 'sandbox' === $get( 'mode' ) ? \BulCommerce\Couriers\Pigeon\PigeonProfile::DEMO : \BulCommerce\Couriers\Pigeon\PigeonProfile::PRODUCTION,
						'sender_city_id'      => $id( 'sender_town', 'cityID-' ),
						'sender_address_line' => $get( 'sender_address' ),
						'declared_value'      => 'yes' === $get( 'service_insure' ) ? 'cod' : '',
					);
			}

			// The access is written whole or not at all: half a login would make every request fail.
			$changes = array();
			$filled  = array_filter( $login, static fn( $value ) => '' !== $value );
			$ours    = array_filter(
				array_map( static fn( $key ) => trim( (string) ( $stored[ $key ] ?? '' ) ), array_keys( $login ) ),
				static fn( $value ) => '' !== $value
			);
			if ( count( $filled ) === count( $login ) && ! $ours ) {
				$changes = $login;
			} elseif ( $filled ) {
				++$report['kept'];
			}

			foreach ( array_merge( $shared, $extra ) as $key => $value ) {
				// An empty value says nothing. "no" is written only where our own default is "yes"
				// (returns at BOX NOW); everywhere else it is already the default.
				if ( '' === $value || ( 'no' === $value && ! in_array( $key, array( 'allow_return', 'enabled' ), true ) ) ) {
					continue;
				}
				if ( '' !== trim( (string) ( $stored[ $key ] ?? '' ) ) ) {
					++$report['kept'];
					continue;
				}
				$changes[ $key ] = $value;
			}

			if ( $changes ) {
				CourierSettingsPage::store( $profile, $changes );
				$report['settings'] += count( $changes );
				$report['couriers'][] = $profile->name();
			}

			// Who pays the courier is settled in nashenski_zones(), where its per-method choice is read.
			// Whether we may settle it at all has to be noted now, before the write above fills every
			// key of the option with its default.
			$pays[ $courier ] = '' === trim( (string) ( $stored['payer'] ?? '' ) );
		}

		return $pays;
	}

	/**
	 * Our delivery methods beside its own, in every zone where it has one enabled: the name the buyer
	 * sees, free delivery over an amount and the ceiling on what the buyer pays. Its method is then
	 * switched off, so the checkout does not show the same courier twice.
	 *
	 * @param array<string,bool> $pays Courier => who pays the courier is ours to decide.
	 * @param array<string,mixed> $report Counters and notes of the report, added to.
	 * @return array<string,string> its method and instance => ours, for the cash on delivery list
	 */
	private static function nashenski_zones( array &$report, array $pays ): array {
		global $wpdb;
		$moved          = array();
		$moved_couriers = array();
		$buyer_pays     = array();

		if ( ! class_exists( '\WC_Shipping_Zone' ) ) {
			return $moved;
		}
		$table = $wpdb->prefix . 'woocommerce_shipping_zone_methods';

		foreach ( self::NASHENSKI_METHODS as $their_id => $types ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a one-time import; no WordPress API lists zone methods by id.
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT zone_id, instance_id FROM %i WHERE method_id = %s AND is_enabled = 1', $table, $their_id ), ARRAY_A );

			foreach ( $rows as $row ) {
				$instance = (int) $row['instance_id'];
				$their    = get_option( 'woocommerce_' . $their_id . '_' . $instance . '_settings', array() );
				$their    = is_array( $their ) ? $their : array();
				$type     = is_scalar( $their['delivery'] ?? null ) ? (string) $their['delivery'] : '';
				$our_id   = $types[ $type ] ?? '';
				if ( '' === $our_id ) {
					continue;
				}
				$courier = str_replace( 'nashenski_', '', $their_id );
				$zone    = new \WC_Shipping_Zone( (int) $row['zone_id'] );
				// This zone may already offer ours: a shop that set BulCommerce up beside the other plugin
				// has its own name and prices on that method. A second copy of it would show the buyer the
				// same courier twice, which is the one thing switching its method off is for, so the method
				// that is there is kept exactly as it is and only switched on if it was off.
				$have = 0;
				foreach ( $zone->get_shipping_methods() as $mine ) {
					if ( $our_id === (string) $mine->id ) {
						$have = (int) $mine->get_instance_id();
						break;
					}
				}
				if ( $have ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce has no API for is_enabled.
					$wpdb->update( $table, array( 'is_enabled' => 1 ), array( 'instance_id' => $have ) );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- its method is switched off, never deleted.
					$wpdb->update( $table, array( 'is_enabled' => 0 ), array( 'instance_id' => $instance ) );
					$moved[ $their_id . ':' . $instance ] = $our_id . ':' . $have;
					$moved_couriers[ $courier ]           = true;
					++$report['kept'];
					++$report['zones'];
					if ( ! empty( $their['customer_pays'] ) ) {
						$buyer_pays[ $courier ] = true;
					}
					continue;
				}
				$new = (int) $zone->add_shipping_method( $our_id );
				if ( ! $new ) {
					continue;
				}

				$settings = get_option( 'woocommerce_' . $our_id . '_' . $new . '_settings', array() );
				$settings = is_array( $settings ) ? $settings : array();
				$title    = is_scalar( $their['title'] ?? null ) ? trim( (string) $their['title'] ) : '';
				if ( '' !== $title ) {
					$settings['title'] = $title;
				}
				foreach ( array( 'free_over' => 'free_over', 'price_cap' => 'flat_price' ) as $our_key => $their_key ) {
					$amount = str_replace( ',', '.', is_scalar( $their[ $their_key ] ?? null ) ? trim( (string) $their[ $their_key ] ) : '' );
					if ( is_numeric( $amount ) && (float) $amount > 0 ) {
						$settings[ $our_key ] = $amount;
					}
				}
				// It asks the courier for the real price on every method; so do we.
				$settings['live_quote'] = 'yes';
				update_option( 'woocommerce_' . $our_id . '_' . $new . '_settings', $settings );

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- its method is switched off, never deleted.
				$wpdb->update( $table, array( 'is_enabled' => 0 ), array( 'instance_id' => $instance ) );

				$moved[ $their_id . ':' . $instance ] = $our_id . ':' . $new;
				$moved_couriers[ $courier ]           = true;
				++$report['zones'];

				// Who pays the courier was a per-method choice there and a per-courier one here.
				if ( ! empty( $their['customer_pays'] ) ) {
					$buyer_pays[ $courier ] = true;
				}
			}
		}

		// There it was a choice per delivery method and here it is one per courier: the buyer pays the
		// courier when any of its methods said so, and otherwise the shop does. It is written only
		// while the shop has not answered it here, and only for a courier whose methods came over,
		// because our own default (the buyer pays) would otherwise contradict the shop it came from.
		foreach ( $pays as $courier => $ours_to_decide ) {
			if ( ! $ours_to_decide || ! isset( $moved_couriers[ $courier ] ) || ! isset( CourierProfiles::all()[ $courier ] ) ) {
				continue;
			}
			CourierSettingsPage::store(
				CourierProfiles::get( $courier ),
				array( 'payer' => empty( $buyer_pays[ $courier ] ) ? 'sender' : 'receiver' )
			);
			++$report['settings'];
		}

		if ( $report['zones'] ) {
			if ( function_exists( 'WC' ) && WC()->shipping() ) {
				WC()->shipping()->load_shipping_methods();
			}
			\WC_Cache_Helper::get_transient_version( 'shipping', true );
			$report['notes'][] = __( 'Its delivery methods in the shipping zones are switched off and ours are in their place, with the same name, the same free delivery threshold and the courier asked for its real price. Check the price of each one before you sell.', 'bulcommerce' );
		}

		return $moved;
	}

	/**
	 * Cash on delivery allowed only for some of its methods is allowed for ours that replace them.
	 *
	 * @param array<string,mixed>  $report Counters and notes of the report, added to.
	 * @param array<string,string> $moved  Its method and instance => ours.
	 */
	private static function nashenski_cod( array &$report, array $moved ): void {
		$cod = get_option( 'woocommerce_cod_settings' );
		if ( ! $moved || ! is_array( $cod ) || empty( $cod['enable_for_methods'] ) || ! is_array( $cod['enable_for_methods'] ) ) {
			return;
		}

		$methods = array();
		foreach ( $cod['enable_for_methods'] as $method ) {
			$method = (string) $method;
			$ours   = isset( $moved[ $method ] ) ? array( $moved[ $method ] ) : array();
			// A bare method id means "any instance of it": every one of ours that replaced one of
			// its instances takes its place, because our bare id would also allow the courier's
			// other delivery types.
			if ( ! str_contains( $method, ':' ) ) {
				foreach ( $moved as $their => $our ) {
					if ( str_starts_with( $their, $method . ':' ) ) {
						$ours[] = $our;
					}
				}
				// And its own id stays: an instance of its own that we did not replace (one with no
				// delivery type chosen) is still offered, and would otherwise lose cash on delivery.
				// Its switched-off instances offer nothing, so naming them allows nothing.
				if ( $ours ) {
					$ours[] = $method;
				}
			}
			$methods = array_merge( $methods, $ours ? $ours : array( $method ) );
		}
		$methods = array_values( array_unique( $methods ) );

		if ( $methods !== $cod['enable_for_methods'] ) {
			$cod['enable_for_methods'] = $methods;
			update_option( 'woocommerce_cod_settings', $cod );
			$report['cod'] = count( $methods );
		}
	}

	/**
	 * Our numbering continues after the numbers it gave out. Its sales documents are our receipt
	 * series and its invoices our invoice series; each counter is the higher of the next number it
	 * kept and the highest number actually on an order.
	 *
	 * @param array<string,mixed> $report Counters and notes of the report, added to.
	 */
	private static function nashenski_numbers( array &$report ): void {
		$series = array(
			DocumentType::RECEIPT => array( 'nashenski_counter_invoice', '_nashenski_receipt_number' ),
			DocumentType::INVOICE => array( 'nashenski_counter_receipt', '_nashenski_invoice_number' ),
		);
		$repository = new DocumentRepository();

		foreach ( $series as $name => list( $counter, $meta ) ) {
			$next = max( (int) get_option( $counter, 0 ), self::highest_meta( $meta ) + 1 );
			if ( $next < 2 ) {
				continue;
			}
			try {
				$repository->set_start( $name, $next );
				$report['numbers'][] = sprintf(
					/* translators: 1: document series name, 2: the next number */
					__( '%1$s: the next number is %2$s', 'bulcommerce' ),
					DocumentType::label( $name ),
					number_format_i18n( $next )
				);
			} catch ( \Throwable $e ) {
				// The reason comes from the numbering itself: documents already issued here is the usual
				// one, but a number out of range or a database error must not be reported as that.
				$report['notes'][] = sprintf(
					/* translators: 1: document series name, 2: the reason, 3: the number its plugin reached */
					__( '%1$s: the numbering was left as it is. %2$s Its next number there was %3$s; set it by hand in the settings if the series must continue after it.', 'bulcommerce' ),
					DocumentType::label( $name ),
					$e->getMessage(),
					number_format_i18n( $next )
				);
			}
		}
	}

	/** The highest number saved under an order meta key, 0 when there is none. */
	private static function highest_meta( string $key ): int {
		global $wpdb;
		$tables = array( $wpdb->postmeta );
		$orders = $wpdb->prefix . 'wc_orders_meta';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the table exists only with high performance order storage on.
		if ( (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $orders ) ) === $orders ) {
			$tables[] = $orders;
		}
		$highest = 0;
		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- an aggregate over meta values; no WordPress API returns one.
			$highest = max( $highest, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(CAST(meta_value AS UNSIGNED)) FROM %i WHERE meta_key = %s', $table, $key ) ) );
		}
		return $highest;
	}

	/**
	 * One area of its settings.
	 *
	 * @return array<string,mixed>
	 */
	private static function area( string $area ): array {
		$values = get_option( 'nashenski_' . $area, array() );
		return is_array( $values ) ? $values : array();
	}

	/* ------------------------------------------------------------------ screen */

	/** The offer and the report, printed inside the Import / Export screen. */
	public static function render(): void {
		$report = get_transient( self::REPORT . '_' . get_current_user_id() );
		if ( is_array( $report ) ) {
			delete_transient( self::REPORT . '_' . get_current_user_id() );
			self::render_report( $report );
		}

		$available = self::available();
		if ( ! $available || get_option( self::DISMISSED ) ) {
			return;
		}
		$post = admin_url( 'admin-post.php' );
		?>
		<p class="bulcom-eyebrow" style="margin:24px 0 10px"><?php esc_html_e( 'Import from another plugin', 'bulcommerce' ); ?></p>
		<?php foreach ( $available as $slug => $name ) : ?>
			<form method="post" action="<?php echo esc_url( $post ); ?>" class="bulcom-addon-form">
				<?php wp_nonce_field( self::ACTION ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<input type="hidden" name="source" value="<?php echo esc_attr( $slug ); ?>">
				<p style="margin:0 0 6px"><strong><?php echo esc_html( $name ); ?></strong> <?php esc_html_e( 'has settings on this site.', 'bulcommerce' ); ?></p>
				<p class="bulcom-muted" style="margin:0;line-height:1.6"><?php esc_html_e( 'Takes over its company details, its document settings, its courier access and sender, and its delivery methods in the shipping zones, and continues its document numbering. Nothing already filled in here is changed and nothing of the other plugin is deleted. Its delivery methods are switched off, so the checkout does not offer the same courier twice.', 'bulcommerce' ); ?></p>
				<div class="bulcom-savebar">
					<button class="bulcom-btn"><?php esc_html_e( 'Import the settings', 'bulcommerce' ); ?></button>
				</div>
			</form>
		<?php endforeach; ?>
		<form method="post" action="<?php echo esc_url( $post ); ?>" style="margin-top:-6px">
			<?php wp_nonce_field( self::DISMISS ); ?>
			<input type="hidden" name="action" value="<?php echo esc_attr( self::DISMISS ); ?>">
			<button class="bulcom-link-btn bulcom-muted" style="background:none;border:0;padding:0;cursor:pointer;text-decoration:underline"><?php esc_html_e( 'Do not offer this again', 'bulcommerce' ); ?></button>
		</form>
		<?php
	}

	/** @param array<string,mixed> $report */
	private static function render_report( array $report ): void {
		$lines = array();
		if ( (int) $report['settings'] ) {
			/* translators: %s: how many settings */
			$lines[] = sprintf( _n( '%s setting taken over', '%s settings taken over', (int) $report['settings'], 'bulcommerce' ), number_format_i18n( (int) $report['settings'] ) );
		}
		if ( $report['couriers'] ) {
			/* translators: %s: courier names */
			$lines[] = sprintf( __( 'Courier access: %s', 'bulcommerce' ), implode( ', ', (array) $report['couriers'] ) );
		}
		if ( (int) $report['zones'] ) {
			/* translators: %s: how many delivery methods */
			$lines[] = sprintf( _n( '%s delivery method in the shipping zones', '%s delivery methods in the shipping zones', (int) $report['zones'], 'bulcommerce' ), number_format_i18n( (int) $report['zones'] ) );
		}
		if ( (int) $report['cod'] ) {
			$lines[] = __( 'Cash on delivery is allowed for the new delivery methods', 'bulcommerce' );
		}
		foreach ( (array) $report['numbers'] as $line ) {
			$lines[] = $line;
		}
		if ( (int) $report['kept'] ) {
			/* translators: %s: how many settings */
			$lines[] = sprintf( _n( '%s setting of its own was already filled in here and was kept', '%s settings of its own were already filled in here and were kept', (int) $report['kept'], 'bulcommerce' ), number_format_i18n( (int) $report['kept'] ) );
		}
		if ( ! $lines ) {
			$lines[] = __( 'There was nothing to take over.', 'bulcommerce' );
		}
		?>
		<div class="bulcom-info" style="margin:0 0 16px;display:block">
			<?php /* translators: %s: the name of the plugin imported from */ ?>
			<p style="margin:0 0 6px"><strong><?php echo esc_html( sprintf( __( 'Imported from %s', 'bulcommerce' ), (string) $report['name'] ) ); ?></strong></p>
			<ul style="margin:0 0 0 18px;list-style:disc">
				<?php foreach ( $lines as $line ) : ?>
					<li><?php echo esc_html( $line ); ?></li>
				<?php endforeach; ?>
			</ul>
			<?php if ( ! empty( $report['notes'] ) ) : ?>
				<ul style="margin:8px 0 0 18px;list-style:disc">
					<?php foreach ( (array) $report['notes'] as $note ) : ?>
						<li><?php echo esc_html( $note ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}
}
