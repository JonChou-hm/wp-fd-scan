<?php
/**
 * Import / Export of the whole BulCommerce configuration.
 *
 * Transfers: the plugin settings (bulcom_settings), each courier's credentials
 * and options (bulcom_courier_<id>), the cash-on-delivery gateway settings, the
 * add-on options, and the BulCommerce delivery methods in the WooCommerce
 * shipping zones. Not transferred: locality lists, orders, documents and the
 * runtime cache (all re-fetched or rebuilt).
 *
 * The export is a JSON file. Credentials (API usernames, passwords, keys and
 * secrets) are included only when the merchant asks; otherwise the sensitive
 * fields are stripped. On import, options are merged over what is there, so an
 * export made without credentials never wipes the credentials already saved.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

final class ImportExport {

	/** The couriers currently registered — free ones, plus euShipments when the paid edition adds it.
	 * Read live rather than a fixed list, so a courier added or removed later is never stale here. */
	private static function courier_ids(): array {
		return array_keys( \BulCommerce\Shipping\CourierProfiles::all() );
	}

	/** Whole-array config options that are transferred. */
	private const OPTIONS = array( 'bulcom_settings', 'woocommerce_cod_settings', 'bulcom_risk', 'bulcom_guard', 'bulcom_abroad', 'bulcom_cod_rules', 'bulcom_min_order', 'bulcom_accountant', 'bulcom_store_pickup' );

	/** Options that are a secret in their entirety — only with "include credentials". */
	private const SECRET_OPTIONS = array( 'bulcom_boxnow_webhook_key' );

	/** Field-name fragments treated as credentials and stripped when they are not included. */
	private const SENSITIVE = array( 'username', 'password', 'api_key', 'client_secret', 'secret', 'token', 'webhook_key' );

	public function register(): void {
		add_action( 'admin_post_bulcom_config_export', array( $this, 'export' ) );
		add_action( 'admin_post_bulcom_config_import', array( $this, 'import' ) );
	}

	/* ------------------------------------------------------------------ export */

	public function export(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_config_export' );
		$credentials = ! empty( $_POST['credentials'] );
		$json        = (string) wp_json_encode( self::collect( $credentials ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="bulcommerce-config-' . gmdate( 'Ymd-His' ) . '.json"' );
		header( 'Content-Length: ' . strlen( $json ) );
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download.
		exit;
	}

	/** @return array<string,mixed> the whole exported bundle */
	public static function collect( bool $credentials ): array {
		$options = array();
		foreach ( self::OPTIONS as $key ) {
			$value = get_option( $key, null );
			if ( null !== $value ) {
				// The risk and Guard options carry API keys in fields of their own; those go only with credentials.
				$options[ $key ] = ( is_array( $value ) && ! $credentials ) ? self::strip( $value ) : $value;
			}
		}
		foreach ( self::courier_ids() as $id ) {
			$value = get_option( 'bulcom_courier_' . $id, null );
			if ( null !== $value ) {
				$options[ 'bulcom_courier_' . $id ] = ( is_array( $value ) && ! $credentials ) ? self::strip( $value ) : $value;
			}
		}
		if ( $credentials ) {
			foreach ( self::SECRET_OPTIONS as $key ) {
				$value = get_option( $key, null );
				if ( null !== $value ) {
					$options[ $key ] = $value;
				}
			}
		}
		return array(
			'plugin'      => 'bulcommerce',
			'version'     => BULCOMMERCE_VERSION,
			'exported_at' => gmdate( 'c' ),
			'site'        => home_url(),
			'credentials' => $credentials,
			'options'     => $options,
			'zones'       => self::collect_zones(),
		);
	}

	/** Remove every credential field from a courier's option array. */
	private static function strip( array $option ): array {
		foreach ( array_keys( $option ) as $key ) {
			foreach ( self::SENSITIVE as $needle ) {
				if ( false !== stripos( (string) $key, $needle ) ) {
					unset( $option[ $key ] );
					break;
				}
			}
		}
		return $option;
	}

	/** The BulCommerce delivery methods in each shipping zone, with their settings. */
	private static function collect_zones(): array {
		if ( ! class_exists( '\WC_Shipping_Zones' ) ) {
			return array();
		}
		$zones   = array_map( static fn( $d ) => new \WC_Shipping_Zone( (int) $d['zone_id'] ), \WC_Shipping_Zones::get_zones() );
		$zones[] = new \WC_Shipping_Zone( 0 ); // "Rest of the world"
		$out     = array();
		foreach ( $zones as $zone ) {
			$methods = array();
			foreach ( $zone->get_shipping_methods() as $method ) {
				if ( ! str_starts_with( (string) $method->id, 'bulcom_' ) ) {
					continue;
				}
				$methods[] = array(
					'method_id' => (string) $method->id,
					'enabled'   => 'yes' === $method->enabled,
					'settings'  => is_array( $method->instance_settings ) ? $method->instance_settings : array(),
				);
			}
			if ( $methods ) {
				$out[] = array( 'zone_id' => $zone->get_id(), 'zone_name' => $zone->get_zone_name(), 'methods' => $methods );
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ import */

	public function import(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_config_import' );
		$file = isset( $_FILES['file']['tmp_name'] ) && is_uploaded_file( sanitize_text_field( wp_unslash( $_FILES['file']['tmp_name'] ) ) ) ? sanitize_text_field( wp_unslash( $_FILES['file']['tmp_name'] ) ) : '';
		$data = '' !== $file ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a just-uploaded local temp file.
		if ( ! is_array( $data ) || 'bulcommerce' !== ( $data['plugin'] ?? '' ) ) {
			AdminApp::notice( 'error', __( 'That is not a BulCommerce configuration file.', 'bulcommerce' ) );
			AdminApp::back( AddonsPage::SETTINGS_SLUG, array( 'addon' => 'import_export' ) );
		}
		$options = self::apply_options( is_array( $data['options'] ?? null ) ? $data['options'] : array() );
		$methods = self::apply_zones( is_array( $data['zones'] ?? null ) ? $data['zones'] : array() );
		\BulCommerce\Settings::bump_cache_version();
		AdminApp::notice( 'success', sprintf( /* translators: 1: options, 2: delivery methods */ __( 'Applied: %1$d settings groups and %2$d delivery methods. Check the couriers and the checkout to confirm everything came across.', 'bulcommerce' ), $options, $methods ) );
		AdminApp::back( AddonsPage::SETTINGS_SLUG, array( 'addon' => 'import_export' ) );
	}

	/** Only options the export writes may be imported. */
	private static function allowed( string $key ): bool {
		return in_array( $key, self::OPTIONS, true )
			|| in_array( $key, self::SECRET_OPTIONS, true )
			|| ( str_starts_with( $key, 'bulcom_courier_' ) && in_array( substr( $key, strlen( 'bulcom_courier_' ) ), self::courier_ids(), true ) );
	}

	/** Merge each option over what is stored, so absent (stripped) credentials survive. @return int applied */
	public static function apply_options( array $options ): int {
		$count = 0;
		foreach ( $options as $key => $value ) {
			$key = (string) $key;
			if ( ! self::allowed( $key ) ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$existing = get_option( $key, array() );
				// A courier option passes through CourierSettingsPage::sanitize on save; without a __fields
				// marker its "settings form" branch would restore the credentials from what is stored (empty
				// on a fresh site) and drop the imported ones. Mark every imported field as present, exactly as
				// the settings form's own save does, so the imported account (credentials included) is applied.
				if ( str_starts_with( $key, 'bulcom_courier_' ) ) {
					$value['__fields'] = implode( ',', array_keys( $value ) );
				}
				update_option( $key, array_merge( is_array( $existing ) ? $existing : array(), $value ) );
			} else {
				update_option( $key, $value );
			}
			++$count;
		}
		return $count;
	}

	/** Recreate the delivery methods in the matching zones. @return int applied */
	public static function apply_zones( array $zones ): int {
		if ( ! class_exists( '\WC_Shipping_Zones' ) ) {
			return 0;
		}
		global $wpdb;
		$count = 0;
		foreach ( $zones as $z ) {
			$zone = self::find_zone( (int) ( $z['zone_id'] ?? -1 ), (string) ( $z['zone_name'] ?? '' ) );
			if ( ! $zone instanceof \WC_Shipping_Zone ) {
				continue;
			}
			$existing = array();
			foreach ( $zone->get_shipping_methods() as $method ) {
				// Each instance of a method is kept, so several instances of the same method in one zone are
				// matched one-to-one instead of all collapsing onto the first.
				$existing[ (string) $method->id ][] = (int) $method->get_instance_id();
			}
			foreach ( (array) ( $z['methods'] ?? array() ) as $m ) {
				$method_id = (string) ( $m['method_id'] ?? '' );
				if ( ! str_starts_with( $method_id, 'bulcom_' ) ) {
					continue;
				}
				$instance = ! empty( $existing[ $method_id ] ) ? (int) array_shift( $existing[ $method_id ] ) : (int) $zone->add_shipping_method( $method_id );
				if ( ! $instance ) {
					continue;
				}
				// Merge over the instance's current settings, so a field added since the snapshot is kept
				// (as the restore UI promises), not wiped by a wholesale replace.
				$option   = 'woocommerce_' . $method_id . '_' . $instance . '_settings';
				$current  = get_option( $option, array() );
				$imported = is_array( $m['settings'] ?? null ) ? $m['settings'] : array();
				update_option( $option, array_merge( is_array( $current ) ? $current : array(), $imported ) );
				$wpdb->update( "{$wpdb->prefix}woocommerce_shipping_zone_methods", array( 'is_enabled' => empty( $m['enabled'] ) ? 0 : 1 ), array( 'instance_id' => $instance ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WooCommerce's own table; there is no API to set is_enabled.
				++$count;
			}
		}
		// The shipping methods changed: let WooCommerce rebuild its cached rates.
		if ( function_exists( 'WC' ) && WC()->shipping() ) {
			WC()->shipping()->load_shipping_methods();
		}
		\WC_Cache_Helper::get_transient_version( 'shipping', true );
		return $count;
	}

	/** The target zone: the same name first (portable across sites), then the same id. */
	private static function find_zone( int $id, string $name ): ?\WC_Shipping_Zone {
		if ( 0 === $id ) {
			return new \WC_Shipping_Zone( 0 ); // "Rest of the world"
		}
		if ( '' !== $name ) {
			foreach ( \WC_Shipping_Zones::get_zones() as $d ) {
				if ( 0 === strcasecmp( (string) $d['zone_name'], $name ) ) {
					return new \WC_Shipping_Zone( (int) $d['zone_id'] );
				}
			}
		}
		if ( $id > 0 ) {
			$zone = new \WC_Shipping_Zone( $id );
			if ( $zone->get_id() === $id ) {
				return $zone;
			}
		}
		return null;
	}

	/* ------------------------------------------------------------------ settings screen */

	public static function render(): void {
		$export = admin_url( 'admin-post.php' );
		?>
		<div class="bulcom-intro" style="align-items:center;margin-bottom:6px">
			<div>
				<h2 style="font-size:17px;display:flex;align-items:center;gap:9px;margin:0"><span style="color:#2563eb;display:inline-flex" aria-hidden="true"><?php echo Icon::svg( 'export', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php esc_html_e( 'Import / Export', 'bulcommerce' ); ?></h2>
				<p class="bulcom-muted" style="margin-top:10px;line-height:1.6"><?php esc_html_e( 'Transfer the complete configuration. This transfers BulCommerce settings, courier credentials, courier options, cash-on-delivery settings, and BulCommerce delivery methods in shipping zones. Locality lists, orders, documents and runtime cache are not transferred.', 'bulcommerce' ); ?></p>
			</div>
		</div>

		<p class="bulcom-eyebrow" style="margin:18px 0 10px"><?php esc_html_e( 'Export', 'bulcommerce' ); ?></p>
		<form method="post" action="<?php echo esc_url( $export ); ?>" class="bulcom-addon-form">
			<?php wp_nonce_field( 'bulcom_config_export' ); ?>
			<input type="hidden" name="action" value="bulcom_config_export">
			<label class="bulcom-inline-toggle" style="align-items:flex-start;background:#f8fafc;border:1px solid var(--bulcom-line-2);border-radius:10px;padding:12px 14px">
				<span><strong style="display:block;font-size:13px"><?php esc_html_e( 'Include courier credentials (API usernames, passwords, keys and secrets)', 'bulcommerce' ); ?></strong><span class="bulcom-muted" style="display:block;margin-top:2px"><?php esc_html_e( 'Credentials are sensitive. The export file can contain API usernames, passwords, keys and secrets when this is on. Keep the downloaded file private and delete it after use.', 'bulcommerce' ); ?></span></span>
				<input type="checkbox" class="bulcom-switch" name="credentials" value="1" style="flex:0 0 auto">
			</label>
			<div class="bulcom-savebar"><button class="bulcom-btn"><?php echo Icon::svg( 'download', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?><?php esc_html_e( 'Download the configuration', 'bulcommerce' ); ?></button></div>
		</form>

		<p class="bulcom-eyebrow" style="margin:24px 0 10px"><?php esc_html_e( 'Import', 'bulcommerce' ); ?></p>
		<form method="post" action="<?php echo esc_url( $export ); ?>" enctype="multipart/form-data" class="bulcom-addon-form">
			<?php wp_nonce_field( 'bulcom_config_import' ); ?>
			<input type="hidden" name="action" value="bulcom_config_import">
			<input type="file" name="file" accept="application/json,.json" required>
			<p class="bulcom-muted" style="margin-top:10px"><?php esc_html_e( 'The settings in the file are merged over what is here - an export made without credentials never wipes the credentials already saved. Delivery methods are added to the zone with the same name.', 'bulcommerce' ); ?></p>
			<div class="bulcom-savebar"><button class="bulcom-btn bulcom-btn--ghost"><?php esc_html_e( 'Import the configuration', 'bulcommerce' ); ?></button></div>
		</form>
		<?php
		// Coming from another plugin: its settings are read where it keeps them.
		PluginImport::render();
	}
}
