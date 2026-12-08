<?php
/**
 * WooCommerce Products settings section.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager\Admin;

use Sanestly\ConditionManager\Condition\ConditionRegistry;
use Sanestly\ConditionManager\Support\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Native WooCommerce settings integration.
 */
final class Settings {

	/** @var ConditionRegistry */
	private $registry;

	/** @var Sanitizer */
	private $sanitizer;

	/**
	 * @param ConditionRegistry $registry Registry.
	 * @param Sanitizer         $sanitizer Sanitizer.
	 */
	public function __construct( ConditionRegistry $registry, Sanitizer $sanitizer ) {
		$this->registry  = $registry;
		$this->sanitizer = $sanitizer;
	}

	/**
	 * @return void
	 */
	public function register() {
		add_filter( 'woocommerce_get_sections_products', array( $this, 'add_section' ) );
		add_filter( 'woocommerce_get_settings_products', array( $this, 'add_settings' ), 10, 2 );
		add_action( 'woocommerce_admin_field_sncm_settings_panel', array( $this, 'render_panel' ) );
		add_action( 'woocommerce_update_options_products_sncm_condition_manager', array( $this, 'save' ) );
		add_filter( 'plugin_action_links_' . SNCM_BASENAME, array( $this, 'plugin_links' ) );
		add_filter( 'debug_information', array( $this, 'site_health_info' ) );
	}

	/**
	 * @param array<string, string> $sections Sections.
	 * @return array<string, string>
	 */
	public function add_section( $sections ) {
		$sections['sncm_condition_manager'] = __( 'Condition Manager', 'sanestly-condition-manager' );
		return $sections;
	}

	/**
	 * @param array<int, array<string, mixed>> $settings Settings.
	 * @param string                           $current_section Section id.
	 * @return array<int, array<string, mixed>>
	 */
	public function add_settings( $settings, $current_section ) {
		if ( 'sncm_condition_manager' !== $current_section ) {
			return $settings;
		}

		return array(
			array(
				'title' => __( 'Condition Manager', 'sanestly-condition-manager' ),
				'type'  => 'title',
				'desc'  => __( 'Set the store-wide product condition default and how conditions appear on product pages. Conditions are also added to WooCommerce Offer structured data when a value is present.', 'sanestly-condition-manager' ),
				'id'    => 'sncm_settings_title',
			),
			array(
				'type' => 'sncm_settings_panel',
				'id'   => 'sncm_settings_panel',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'sncm_settings_end',
			),
			array(
				'title' => __( 'Help', 'sanestly-condition-manager' ),
				'type'  => 'title',
				'desc'  => __( 'Parent products can use the store default, set an explicit condition, or choose “No condition”. Variations can inherit from the parent, override, or choose “No condition”. Open box maps to Schema.org UsedCondition.', 'sanestly-condition-manager' ),
				'id'    => 'sncm_help_title',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'sncm_help_end',
			),
		);
	}

	/**
	 * Render fields for the custom panel type (not auto-saved by Woo).
	 *
	 * @param array<string, mixed> $field Field.
	 * @return void
	 */
	public function render_panel( $field ) {
		unset( $field );
		$stored         = $this->sanitizer->get_settings();
		$global_options = array( 'none' => __( 'No condition', 'sanestly-condition-manager' ) );
		foreach ( $this->registry->all() as $condition ) {
			$global_options[ $condition->key() ] = $condition->label();
		}
		$positions = array(
			'near_price'         => __( 'Near price', 'sanestly-condition-manager' ),
			'before_add_to_cart' => __( 'Before add to cart', 'sanestly-condition-manager' ),
			'after_add_to_cart'  => __( 'After add to cart', 'sanestly-condition-manager' ),
			'product_meta'       => __( 'Product meta area', 'sanestly-condition-manager' ),
		);
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="sncm_global_default"><?php echo esc_html__( 'Store default condition', 'sanestly-condition-manager' ); ?></label>
			</th>
			<td class="forminp forminp-select">
				<select name="sncm_global_default" id="sncm_global_default">
					<?php foreach ( $global_options as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) $stored['global_default'], (string) $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php echo esc_html__( 'Used when a product has no override.', 'sanestly-condition-manager' ); ?></p>
			</td>
		</tr>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="sncm_display_position"><?php echo esc_html__( 'Display position', 'sanestly-condition-manager' ); ?></label>
			</th>
			<td class="forminp forminp-select">
				<select name="sncm_display_position" id="sncm_display_position">
					<?php foreach ( $positions as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) $stored['display_position'], (string) $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="sncm_frontend_label"><?php echo esc_html__( 'Frontend label', 'sanestly-condition-manager' ); ?></label>
			</th>
			<td class="forminp forminp-text">
				<input name="sncm_frontend_label" id="sncm_frontend_label" type="text" value="<?php echo esc_attr( (string) $stored['frontend_label'] ); ?>" class="regular-text" />
				<p class="description"><?php echo esc_html__( 'Plain text only. Leave empty to hide the label and show only the condition value.', 'sanestly-condition-manager' ); ?></p>
			</td>
		</tr>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html__( 'Show condition column in product list', 'sanestly-condition-manager' ); ?></th>
			<td class="forminp forminp-checkbox">
				<label>
					<input name="sncm_show_product_list_column" id="sncm_show_product_list_column" type="checkbox" value="1" <?php checked( ! empty( $stored['show_product_list_column'] ) ); ?> />
					<?php echo esc_html__( 'Optional admin column showing the effective condition. Off by default.', 'sanestly-condition-manager' ); ?>
				</label>
			</td>
		</tr>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html__( 'Delete data on uninstall', 'sanestly-condition-manager' ); ?></th>
			<td class="forminp forminp-checkbox">
				<label>
					<input name="sncm_delete_data_on_uninstall" id="sncm_delete_data_on_uninstall" type="checkbox" value="1" <?php checked( ! empty( $stored['delete_data_on_uninstall'] ) ); ?> />
					<?php echo esc_html__( 'When enabled, uninstalling removes this site’s Condition Manager settings and product condition meta only. Off by default.', 'sanestly-condition-manager' ); ?>
				</label>
			</td>
		</tr>
		<?php
	}

	/**
	 * Persist the single sncm_settings array from section fields.
	 *
	 * @return void
	 */
	public function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'woocommerce-settings' ) ) {
			return;
		}
		$raw = array(
			'global_default'           => isset( $_POST['sncm_global_default'] ) ? sanitize_text_field( wp_unslash( $_POST['sncm_global_default'] ) ) : 'none',
			'display_position'         => isset( $_POST['sncm_display_position'] ) ? sanitize_text_field( wp_unslash( $_POST['sncm_display_position'] ) ) : 'before_add_to_cart',
			'frontend_label'           => isset( $_POST['sncm_frontend_label'] ) ? sanitize_text_field( wp_unslash( $_POST['sncm_frontend_label'] ) ) : '',
			'delete_data_on_uninstall' => isset( $_POST['sncm_delete_data_on_uninstall'] ),
			'show_product_list_column' => isset( $_POST['sncm_show_product_list_column'] ),
		);
		$clean = $this->sanitizer->sanitize_settings( $raw );
		update_option( Sanitizer::OPTION_KEY, $clean, false );
	}

	/**
	 * @param array<string, string> $links Links.
	 * @return array<string, string>
	 */
	public function plugin_links( $links ) {
		$url               = admin_url( 'admin.php?page=wc-settings&tab=products&section=sncm_condition_manager' );
		$links['settings'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'sanestly-condition-manager' ) . '</a>';
		return $links;
	}

	/**
	 * Privacy-safe Site Health debug info.
	 *
	 * @param array<string, mixed> $info Info.
	 * @return array<string, mixed>
	 */
	public function site_health_info( $info ) {
		$settings                       = $this->sanitizer->get_settings();
		$info['sncm-condition-manager'] = array(
			'label'  => __( 'Sanestly Condition Manager', 'sanestly-condition-manager' ),
			'fields' => array(
				'version'               => array(
					'label' => __( 'Version', 'sanestly-condition-manager' ),
					'value' => SNCM_VERSION,
				),
				'global_default'        => array(
					'label' => __( 'Store default', 'sanestly-condition-manager' ),
					'value' => (string) $settings['global_default'],
				),
				'display_position'      => array(
					'label' => __( 'Display position', 'sanestly-condition-manager' ),
					'value' => (string) $settings['display_position'],
				),
				'list_column'           => array(
					'label' => __( 'Product list column', 'sanestly-condition-manager' ),
					'value' => ! empty( $settings['show_product_list_column'] ) ? 'enabled' : 'disabled',
				),
				'uninstall_cleanup'     => array(
					'label' => __( 'Delete data on uninstall', 'sanestly-condition-manager' ),
					'value' => ! empty( $settings['delete_data_on_uninstall'] ) ? 'enabled' : 'disabled',
				),
				'registered_conditions' => array(
					'label' => __( 'Registered condition keys', 'sanestly-condition-manager' ),
					'value' => implode( ', ', $this->registry->keys() ),
				),
			),
		);
		return $info;
	}
}
