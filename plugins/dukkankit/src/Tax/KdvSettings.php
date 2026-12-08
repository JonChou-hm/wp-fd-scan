<?php
/**
 * Türkiye KDV admin settings and apply action.
 *
 * @package DukkanKit
 */

namespace DukkanKit\Tax;

use Throwable;
use WC_Admin_Settings;
use DukkanKit\Admin\SettingsPage;

final class KdvSettings {
	private const MANAGED_IDS_OPTION = 'wctt_kdv_managed_rate_ids';

	public function register(): void {
		add_action( 'woocommerce_settings_tabs_dukkankit', array( $this, 'render_settings' ), 30 );
		add_action( 'dukkankit_save_section_kdv', array( $this, 'save_settings' ) );
		add_action( 'woocommerce_update_options_dukkankit', array( $this, 'save_settings' ), 30 );
		add_action( 'woocommerce_admin_field_dukkankit_kdv_apply', array( $this, 'render_apply_control' ) );
		add_action( 'woocommerce_settings_start', array( $this, 'add_result_notice' ) );
		add_action( 'admin_init', array( $this, 'handle_apply' ) );
	}

	public function render_settings(): void {
		if ( SettingsPage::is_standalone() && ! SettingsPage::is_current( 'kdv' ) ) {
			return;
		}
		SettingsPage::open_panel( SettingsPage::KDV );
		WC_Admin_Settings::output_fields( $this->settings() );
		SettingsPage::close_panel();
	}

	public function save_settings(): void {
		WC_Admin_Settings::save_fields( $this->settings() );
	}

	public function render_apply_control(): void {
		?>
		<tr valign="top">
			<th scope="row"><?php echo esc_html__( 'Apply configuration', 'dukkankit' ); ?></th>
			<td class="forminp">
				<?php wp_nonce_field( 'dukkankit_apply_kdv', 'dukkankit_kdv_nonce' ); ?>
				<button type="submit" class="button button-primary" name="dukkankit_apply_kdv" value="yes"><?php echo esc_html__( 'Apply KDV configuration', 'dukkankit' ); ?></button>
				<p class="description"><?php echo esc_html__( 'Enables WooCommerce taxes and creates or updates only the KDV rates managed by DükkanKit. Existing merchant rates are preserved.', 'dukkankit' ); ?></p>
			</td>
		</tr>
		<?php
	}

	public function handle_apply(): void {
		if ( ! isset( $_POST['dukkankit_apply_kdv'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage WooCommerce tax settings.', 'dukkankit' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'dukkankit_apply_kdv', 'dukkankit_kdv_nonce' );
		$this->save_settings();
		$result = 'success';
		try {
			$manager = new KdvRateManager( new WooCommerceTaxRateRepository() );
			$manager->apply(
				$this->configuration(),
				$this->managed_ids(),
				static function ( array $ids ): void {
					update_option( self::MANAGED_IDS_OPTION, $ids, false );
				}
			);
			$this->log( 'kdv.configuration_applied', 'notice' );
		} catch ( Throwable $exception ) {
			$result = 'error';
			$this->log( 'kdv.configuration_failed', 'error' );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=dukkankit-kdv&dukkankit_kdv_result=' . $result ) );
		exit;
	}

	/** @return array<int, array<string, mixed>> */
	private function settings(): array {
		$settings = array(
			array(
				'title' => __( 'Türkiye KDV setup', 'dukkankit' ),
				'type'  => 'title',
				'desc'  => __( 'Configure common Türkiye KDV rates. Confirm the correct tax treatment for your products with a qualified tax professional.', 'dukkankit' ),
				'id'    => 'dukkankit_kdv_options',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'dukkankit_kdv_options',
			),
		);
		foreach ( KdvConfiguration::defaults() as $key => $definition ) {
			$class_label = 'standard' === $definition['class'] ? __( 'Standard', 'dukkankit' ) : $definition['class_name'];
			$settings[]  = array(
				'title' => sprintf( /* translators: 1: default KDV percentage, 2: WooCommerce tax class name. */ __( '%1$s%% KDV — %2$s class', 'dukkankit' ), $key, $class_label ),
				'type'  => 'title',
				'desc'  => sprintf( /* translators: %s: WooCommerce product tax class name. */ __( 'Assign the %s tax class to products that use this rate.', 'dukkankit' ), $class_label ),
				'id'    => "dukkankit_kdv_{$key}_options",
			);
			$settings[]  = array(
				'title'   => __( 'Status', 'dukkankit' ),
				'id'      => "wctt_kdv_{$key}_enabled",
				'default' => 'yes',
				'type'    => 'checkbox',
				'desc'    => __( 'Enable this KDV rate', 'dukkankit' ),
			);
			$settings[]  = array(
				'title'             => __( 'Rate percentage', 'dukkankit' ),
				'id'                => "wctt_kdv_{$key}_rate",
				'default'           => $definition['rate'],
				'type'              => 'number',
				'custom_attributes' => array(
					'min'  => '0',
					'max'  => '100',
					'step' => '0.0001',
				),
			);
			$settings[]  = array(
				'title'             => __( 'Checkout display name', 'dukkankit' ),
				'desc'              => __( 'Shown to customers beside the calculated tax.', 'dukkankit' ),
				'id'                => "wctt_kdv_{$key}_name",
				'default'           => $definition['name'],
				'type'              => 'text',
				'custom_attributes' => array( 'maxlength' => '200' ),
			);
			$settings[]  = array(
				'title'   => __( 'Shipping', 'dukkankit' ),
				'id'      => "wctt_kdv_{$key}_shipping",
				'default' => 'yes',
				'type'    => 'checkbox',
				'desc'    => __( 'Apply this rate to shipping', 'dukkankit' ),
			);
			$settings[]  = array(
				'type' => 'sectionend',
				'id'   => "dukkankit_kdv_{$key}_options",
			);
		}
		$settings[] = array(
			'title' => __( 'Apply KDV settings', 'dukkankit' ),
			'type'  => 'title',
			'id'    => 'dukkankit_kdv_apply_options',
		);
		$settings[] = array(
			'type' => 'dukkankit_kdv_apply',
			'id'   => 'dukkankit_kdv_apply',
		);
		$settings[] = array(
			'type' => 'sectionend',
			'id'   => 'dukkankit_kdv_apply_options',
		);
		return $settings;
	}

	/** @return array<int, array{enabled: bool, rate: string, name: string, shipping: bool, class: string, class_name: string}> */
	private function configuration(): array {
		$settings = array();
		foreach ( array_keys( KdvConfiguration::defaults() ) as $key ) {
			$settings[ $key ] = array(
				'enabled'  => get_option( "wctt_kdv_{$key}_enabled", 'yes' ),
				'rate'     => get_option( "wctt_kdv_{$key}_rate", "{$key}.0000" ),
				'name'     => get_option( "wctt_kdv_{$key}_name", 'KDV' ),
				'shipping' => get_option( "wctt_kdv_{$key}_shipping", 'yes' ),
			);
		}
		return KdvConfiguration::from_settings( $settings );
	}

	/** @return array<int, int> */
	private function managed_ids(): array {
		$ids = get_option( self::MANAGED_IDS_OPTION, array() );
		return is_array( $ids ) ? array_map( 'absint', $ids ) : array();
	}

	public function add_result_notice(): void {
		if ( ! SettingsPage::is_current( 'kdv' ) ) {
			return;
		}
		$result = isset( $_GET['dukkankit_kdv_result'] ) ? sanitize_key( wp_unslash( $_GET['dukkankit_kdv_result'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'success' === $result ) {
			WC_Admin_Settings::add_message( __( 'Türkiye KDV configuration applied successfully.', 'dukkankit' ) );
		} elseif ( 'error' === $result ) {
			WC_Admin_Settings::add_error( __( 'Türkiye KDV configuration could not be applied. Review the WooCommerce logs and try again.', 'dukkankit' ) );
		}
	}

	private function log( string $event, string $level ): void {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->log(
				$level,
				$event,
				array(
					'source'    => 'dukkankit',
					'component' => 'kdv_setup',
				)
			);
		}
	}
}
