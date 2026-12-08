<?php
/**
 * Settings page.
 *
 * @package Invoice_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders the plugin settings.
 */
class IFW_Settings {

	const PAGE  = 'invoice-for-woocommerce-settings';
	const GROUP = 'invoice-for-woocommerce';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_ifw_download_eu_rates', array( __CLASS__, 'download_eu_rates' ) );
		add_filter( 'option_page_capability_' . self::GROUP, array( __CLASS__, 'capability' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( IFW_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Capability needed to manage the plugin.
	 *
	 * @return string
	 */
	public static function capability() {
		return apply_filters( 'ifw_settings_capability', 'manage_woocommerce' );
	}

	/**
	 * Text options shown on the "Invoice" tab.
	 *
	 * @return string[]
	 */
	public static function text_fields() {
		return array(
			'field_1', 'field_2', 'field_4', 'field_6', 'field_7', 'field_8', 'field_9', 'field_10', 'field_11', 'field_12',
			'field_13', 'field_14', 'field_49', 'field_15', 'field_16', 'field_17', 'field_18', 'field_19', 'field_20',
			'field_21', 'field_22', 'field_23', 'field_24', 'field_26', 'field_28', 'field_30', 'field_31', 'field_32',
			'field_33', 'field_52', 'field_34', 'field_35', 'field_36', 'field_38', 'field_40', 'field_41', 'field_42',
			'field_43', 'field_44', 'field_45', 'field_46', 'field_47', 'VAT_fields_title', 'ifw_label_discount',
		);
	}

	/**
	 * Register settings with sanitization. Only options that are present in the form are
	 * registered, so saving never wipes other (e.g. premium) options.
	 */
	public static function register() {
		$settings = array();
		foreach ( self::text_fields() as $name ) {
			$settings[ $name ] = array( __CLASS__, 'sanitize_text' );
		}
		$settings['logo_invoice1']           = 'esc_url_raw';
		$settings['countries_flag']          = array( __CLASS__, 'sanitize_flag' );
		$settings['activate_all_VAT_fields'] = array( __CLASS__, 'sanitize_checkbox' );
		$settings['ifw_auto_number']         = array( __CLASS__, 'sanitize_checkbox' );
		$settings['ifw_next_number']         = array( __CLASS__, 'sanitize_number' );
		$settings['ifw_invoice_statuses']    = array( __CLASS__, 'sanitize_statuses' );

		/**
		 * Options saved by the settings form: option name => sanitize callback.
		 */
		$settings = (array) apply_filters( 'ifw_registered_settings', $settings );
		foreach ( $settings as $name => $callback ) {
			register_setting( self::GROUP, $name, array( 'sanitize_callback' => $callback ) );
		}
	}

	/**
	 * Sanitize a multi-line text option.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize_textarea( $value ) {
		return is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : '';
	}

	/**
	 * Settings tabs: id => label.
	 *
	 * @return array<string,string>
	 */
	public static function tabs() {
		$tabs = array(
			'invoice_1' => __( 'Invoice 1', 'invoice-for-woocommerce' ),
			'invoice_3' => __( 'Options', 'invoice-for-woocommerce' ),
			'invoice_6' => __( 'Premium', 'invoice-for-woocommerce' ),
			'invoice_7' => __( 'How to Use', 'invoice-for-woocommerce' ),
		);
		return (array) apply_filters( 'ifw_settings_tabs', $tabs );
	}

	/**
	 * Tabs that contain form fields (show the Save button).
	 *
	 * @return string[]
	 */
	public static function form_tabs() {
		return (array) apply_filters( 'ifw_settings_form_tabs', array( 'invoice_1', 'invoice_3' ) );
	}

	/**
	 * Invoice label rows of the "Invoice" tab.
	 *
	 * Each row: label, help (image number), option, and optionally value_label, value_help,
	 * value_option, class (hide-eu|zero-eu) and type (text|textarea).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function invoice_rows() {
		$r = function ( $label, $help, $option, $value_label = '', $value_help = 0, $value_option = '', $class = '' ) {
			return compact( 'label', 'help', 'option', 'value_label', 'value_help', 'value_option', 'class' );
		};
		$rows = array(
			$r( __( 'Invoice', 'invoice-for-woocommerce' ), 4, 'field_1' ),
			$r( __( 'Original', 'invoice-for-woocommerce' ), 5, 'field_2' ),
			$r( __( 'Invoice Number', 'invoice-for-woocommerce' ), 6, 'field_4' ),
			$r( __( 'Date', 'invoice-for-woocommerce' ), 7, 'field_6' ),
			$r( __( 'Maturity date', 'invoice-for-woocommerce' ), 8, 'field_7' ),
			$r( __( 'Customer', 'invoice-for-woocommerce' ), 9, 'field_8' ),
			$r( __( 'Customer VAT Number', 'invoice-for-woocommerce' ), 10, 'field_9', '', 0, '', 'hide-eu' ),
			$r( __( 'Customer ID Number', 'invoice-for-woocommerce' ), 11, 'field_10', '', 0, '', 'hide-eu' ),
			$r( __( 'Customer City', 'invoice-for-woocommerce' ), 12, 'field_11' ),
			$r( __( 'Customer Address', 'invoice-for-woocommerce' ), 13, 'field_12' ),
			$r( __( 'Customer Accountable', 'invoice-for-woocommerce' ), 14, 'field_13' ),
			$r( __( 'Supplier Name', 'invoice-for-woocommerce' ), 15, 'field_14', __( 'Enter Company Name', 'invoice-for-woocommerce' ), 16, 'field_49' ),
			$r( __( 'Supplier VAT Number', 'invoice-for-woocommerce' ), 17, 'field_15', __( 'Enter VAT Number', 'invoice-for-woocommerce' ), 18, 'field_16', 'hide-eu' ),
			$r( __( 'Supplier ID Number', 'invoice-for-woocommerce' ), 19, 'field_17', __( 'Enter ID No', 'invoice-for-woocommerce' ), 20, 'field_18', 'hide-eu' ),
			$r( __( 'Supplier City', 'invoice-for-woocommerce' ), 21, 'field_19', __( 'Enter City', 'invoice-for-woocommerce' ), 22, 'field_20' ),
			$r( __( 'Supplier Address', 'invoice-for-woocommerce' ), 23, 'field_21', __( 'Enter Address', 'invoice-for-woocommerce' ), 24, 'field_22' ),
			$r( __( 'Supplier Accountable', 'invoice-for-woocommerce' ), 25, 'field_23', __( 'Enter Accountable', 'invoice-for-woocommerce' ), 26, 'field_24' ),
			$r( __( 'Order Number', 'invoice-for-woocommerce' ), 27, 'field_26' ),
			$r( __( 'Name of the good/service', 'invoice-for-woocommerce' ), 28, 'field_28' ),
			$r( __( 'Qty', 'invoice-for-woocommerce' ), 29, 'field_30' ),
			$r( __( 'Unit price', 'invoice-for-woocommerce' ), 30, 'field_31' ),
			$r( __( 'Discount', 'invoice-for-woocommerce' ), 0, 'ifw_label_discount' ),
			$r( __( 'Total amount', 'invoice-for-woocommerce' ), 31, 'field_32' ),
			$r( __( 'Currency', 'invoice-for-woocommerce' ), 32, 'field_33', __( 'Currency symbol (empty = order currency)', 'invoice-for-woocommerce' ), 33, 'field_52' ),
			$r( __( 'Tax base', 'invoice-for-woocommerce' ), 34, 'field_34' ),
			$r( __( 'VAT', 'invoice-for-woocommerce' ), 35, 'field_35' ),
			$r( __( 'Payment amount', 'invoice-for-woocommerce' ), 36, 'field_36' ),
			$r( __( 'Payment method', 'invoice-for-woocommerce' ), 37, 'field_38' ),
			$r( __( 'Date of tax event', 'invoice-for-woocommerce' ), 39, 'field_40' ),
			$r( __( 'Grounds for zero rate if is EU company with VAT number', 'invoice-for-woocommerce' ), 40, 'field_41', __( 'Enter Grounds', 'invoice-for-woocommerce' ), 41, 'field_42', 'zero-eu' ),
			$r( __( 'Description of the operation', 'invoice-for-woocommerce' ), 42, 'field_43', __( 'Enter Description', 'invoice-for-woocommerce' ), 43, 'field_44' ),
			$r( __( 'Place of sale', 'invoice-for-woocommerce' ), 44, 'field_45' ),
			$r( __( 'Receiver', 'invoice-for-woocommerce' ), 45, 'field_46' ),
			$r( __( 'Compiler', 'invoice-for-woocommerce' ), 46, 'field_47' ),
		);
		return (array) apply_filters( 'ifw_settings_invoice_rows', $rows );
	}

	/**
	 * Print the invoice label rows. With a suffix (e.g. "_lang1") the same rows edit the second-language options.
	 *
	 * @param string $suffix Option name suffix.
	 */
	public static function render_invoice_rows( $suffix = '' ) {
		$vat_on  = (bool) get_option( 'activate_all_VAT_fields' );
		$zero_on = (bool) get_option( 'activate_grounds_for_zero' );
		foreach ( self::invoice_rows() as $row ) {
			$row  = wp_parse_args( $row, array( 'value_label' => '', 'value_help' => 0, 'value_option' => '', 'class' => '', 'type' => 'text' ) );
			$hide = ( 'hide-eu' === $row['class'] && ! $vat_on ) || ( 'zero-eu' === $row['class'] && ! $zero_on );
			$name = function ( $option ) use ( $suffix ) {
				return ( '' !== $suffix && 0 === strpos( $option, 'field_' ) ) ? $option . $suffix : $option;
			};
			if ( '' !== $suffix && 0 !== strpos( $row['option'], 'field_' ) ) {
				continue; // Only invoice labels have a second-language version.
			}
			?>
			<tr <?php echo $hide ? 'style="display:none;"' : ''; ?>>
				<th scope="row"><?php echo esc_html( $row['label'] ); ?></th>
				<td>
					<?php
					if ( $row['help'] ) {
						self::help( $row['help'] );
					}
					if ( 'textarea' === $row['type'] ) {
						echo '<textarea style="width:300px; height:100px;" name="' . esc_attr( $name( $row['option'] ) ) . '">' . esc_textarea( (string) get_option( $name( $row['option'] ), '' ) ) . '</textarea>';
					} else {
						self::input( $name( $row['option'] ) );
					}
					if ( '' !== $row['value_option'] ) {
						echo ' ' . esc_html( $row['value_label'] ) . ' ';
						if ( $row['value_help'] ) {
							self::help( $row['value_help'] );
						}
						self::input( $name( $row['value_option'] ) );
					}
					?>
				</td>
			</tr>
			<?php
		}
	}

	/**
	 * Sanitize a text option.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize_text( $value ) {
		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}

	/**
	 * Sanitize a checkbox.
	 *
	 * @param mixed $value Value.
	 * @return string "1" or "".
	 */
	public static function sanitize_checkbox( $value ) {
		return ! empty( $value ) ? '1' : '';
	}

	/**
	 * Sanitize the invoice number counter.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize_number( $value ) {
		$value = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
		return substr( preg_replace( '/[^A-Za-z0-9\-\/_.]/', '', $value ), 0, 50 );
	}

	/**
	 * Sanitize the flag country.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize_flag( $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		return in_array( $value, ifw_flag_countries(), true ) ? $value : '';
	}

	/**
	 * Sanitize the allowed order statuses.
	 *
	 * @param mixed $value Value.
	 * @return string[]
	 */
	public static function sanitize_statuses( $value ) {
		$valid = array_map(
			function ( $status ) {
				return 0 === strpos( $status, 'wc-' ) ? substr( $status, 3 ) : $status;
			},
			array_keys( wc_get_order_statuses() )
		);
		$value = array_values( array_intersect( array_map( 'sanitize_key', (array) $value ), $valid ) );
		return $value ? $value : array( 'completed' );
	}

	/**
	 * Admin menu.
	 */
	public static function menu() {
		add_menu_page(
			__( 'Invoice for WooCommerce', 'invoice-for-woocommerce' ),
			__( 'Invoice', 'invoice-for-woocommerce' ),
			self::capability(),
			self::PAGE,
			array( __CLASS__, 'render' ),
			IFW_URL . 'assets/images/icon.gif',
			56
		);
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'invoice-for-woocommerce' ) . '</a>' );
		return $links;
	}

	/**
	 * Admin scripts and styles - only where they are needed.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		wp_enqueue_style( 'ifw-admin', IFW_URL . 'assets/css/admin.css', array(), IFW_VERSION );
		if ( 'toplevel_page_' . self::PAGE === $hook ) {
			wp_enqueue_media();
			wp_enqueue_script( 'ifw-admin', IFW_URL . 'assets/js/admin.js', array( 'jquery' ), IFW_VERSION, true );
		}
	}

	/**
	 * Current settings tab.
	 *
	 * @return string
	 */
	public static function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'invoice_1'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'invoice_1';
	}

	/**
	 * Render the settings page.
	 */
	public static function render() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'invoice-for-woocommerce' ) );
		}
		$active_tab = self::current_tab();
		include IFW_DIR . 'views/settings-page.php';
	}

	/**
	 * Help icon with the hover image.
	 *
	 * @param int $n Help image number.
	 */
	public static function help( $n ) {
		echo '<a class="ifw-help">?<img class="help-image" alt="" src="' . esc_url( IFW_URL . 'assets/images/help_' . absint( $n ) . '.gif' ) . '"></a>';
	}

	/**
	 * Text input bound to an option.
	 *
	 * @param string $name Option name.
	 */
	public static function input( $name ) {
		echo '<input type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) get_option( $name, '' ) ) . '" />';
	}

	/**
	 * Download the EU tax rates CSV.
	 */
	public static function download_eu_rates() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'invoice-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'ifw_download_eu_rates' );
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=tax_rates_eu.csv' );
		readfile( IFW_DIR . 'includes/tax_rates_eu.csv' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}
}
