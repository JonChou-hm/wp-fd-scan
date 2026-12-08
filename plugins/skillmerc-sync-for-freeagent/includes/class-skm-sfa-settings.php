<?php
/**
 * Settings tab under WooCommerce > Settings > FreeAgent Sync.
 *
 * @package SKM_SFA
 */

defined( 'ABSPATH' ) || exit;

/**
 * Connection, bank account and income categories, and sync options.
 */
class SKM_SFA_Settings {

	const TAB = 'skm_sfa';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_settings_tabs_array', array( __CLASS__, 'add_tab' ), 60 );
		add_action( 'woocommerce_settings_' . self::TAB, array( __CLASS__, 'output' ) );
		add_action( 'woocommerce_settings_save_' . self::TAB, array( __CLASS__, 'save' ) );
		add_action( 'woocommerce_admin_field_skm_sfa_connect', array( __CLASS__, 'field_connect' ) );
		add_action( 'woocommerce_admin_field_skm_sfa_secret', array( __CLASS__, 'field_secret' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_skm_sfa_client_secret', array( __CLASS__, 'sanitize_secret' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
	}

	/**
	 * Add the tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function add_tab( $tabs ) {
		$tabs[ self::TAB ] = __( 'FreeAgent Sync', 'skillmerc-sync-for-freeagent' );
		return $tabs;
	}

	/**
	 * Render the tab.
	 */
	public static function output() {
		WC_Admin_Settings::output_fields( self::fields() );
	}

	/**
	 * Save the tab.
	 */
	public static function save() {
		WC_Admin_Settings::save_fields( self::fields() );
	}

	/**
	 * Keep the stored secret when the field is left empty.
	 *
	 * @param mixed $value     Sanitised value.
	 * @param array $option    Field.
	 * @param mixed $raw_value Raw value.
	 * @return string|null Null keeps the current value.
	 */
	public static function sanitize_secret( $value, $option, $raw_value ) {
		$raw_value = is_string( $raw_value ) ? trim( $raw_value ) : '';
		if ( '' === $raw_value ) {
			return null;
		}
		return sanitize_text_field( $raw_value );
	}

	/**
	 * Lists from FreeAgent for the dropdowns, cached for 12 hours.
	 *
	 * @param bool $refresh Ignore the cache.
	 * @return array|WP_Error Keys: banks, categories (url => label).
	 */
	public static function lists( $refresh = false ) {
		$cached = get_transient( 'skm_sfa_lists' );
		if ( ! $refresh && is_array( $cached ) ) {
			return $cached;
		}
		$banks = SKM_SFA_API::request( 'GET', '/bank_accounts', null, array( 'per_page' => '100' ) );
		if ( is_wp_error( $banks ) ) {
			return $banks;
		}
		$cats = SKM_SFA_API::request( 'GET', '/categories' );
		if ( is_wp_error( $cats ) ) {
			return $cats;
		}
		$data = array(
			'banks'      => array(),
			'categories' => array(),
		);
		foreach ( isset( $banks['bank_accounts'] ) && is_array( $banks['bank_accounts'] ) ? $banks['bank_accounts'] : array() as $b ) {
			if ( isset( $b['url'] ) ) {
				$label = isset( $b['name'] ) ? (string) $b['name'] : (string) $b['url'];
				if ( ! empty( $b['currency'] ) ) {
					$label .= ' (' . $b['currency'] . ')';
				}
				$data['banks'][ (string) $b['url'] ] = $label;
			}
		}
		foreach ( isset( $cats['income_categories'] ) && is_array( $cats['income_categories'] ) ? $cats['income_categories'] : array() as $c ) {
			if ( isset( $c['url'] ) ) {
				$data['categories'][ (string) $c['url'] ] = trim( ( isset( $c['nominal_code'] ) ? $c['nominal_code'] . ' ' : '' ) . ( isset( $c['description'] ) ? $c['description'] : '' ) );
			}
		}
		set_transient( 'skm_sfa_lists', $data, 12 * HOUR_IN_SECONDS );
		return $data;
	}

	/**
	 * First key whose label starts with a prefix, else the first key.
	 *
	 * @param array  $options url => label.
	 * @param string $prefix  Label prefix.
	 * @return string
	 */
	public static function guess( $options, $prefix ) {
		foreach ( $options as $id => $label ) {
			if ( 0 === strpos( $label, $prefix ) ) {
				return (string) $id;
			}
		}
		return $options ? (string) key( $options ) : '';
	}

	/**
	 * Field definitions.
	 *
	 * @return array
	 */
	public static function fields() {
		$fields = array(
			array(
				'title' => __( 'Connect to FreeAgent', 'skillmerc-sync-for-freeagent' ),
				'type'  => 'title',
				'id'    => 'skm_sfa_connection',
				'desc'  => sprintf(
					/* translators: 1: FreeAgent developer dashboard URL, 2: redirect URI */
					__( 'Create a free app in the FreeAgent Developer Dashboard at %1$s. Add this OAuth redirect URI to the app: %2$s . Paste the app\'s OAuth identifier (Client ID) and OAuth secret below, save, then click Connect.', 'skillmerc-sync-for-freeagent' ),
					'<a href="https://dev.freeagent.com/" target="_blank" rel="noopener noreferrer">dev.freeagent.com</a>',
					'<code>' . esc_html( SKM_SFA_OAuth::redirect_uri() ) . '</code>'
				),
			),
			array(
				'title'    => __( 'Client ID', 'skillmerc-sync-for-freeagent' ),
				'id'       => 'skm_sfa_client_id',
				'type'     => 'text',
				'default'  => '',
				'autoload' => false,
			),
			array(
				'title'    => __( 'Client Secret', 'skillmerc-sync-for-freeagent' ),
				'id'       => 'skm_sfa_client_secret',
				'type'     => 'skm_sfa_secret',
				'default'  => '',
				'autoload' => false,
			),
			array(
				'title'   => __( 'Sandbox', 'skillmerc-sync-for-freeagent' ),
				'id'      => 'skm_sfa_sandbox',
				'type'    => 'checkbox',
				'desc'    => __( 'Use the FreeAgent sandbox (api.sandbox.freeagent.com) for testing. Changing this disconnects.', 'skillmerc-sync-for-freeagent' ),
				'default' => 'no',
			),
			array(
				'title' => __( 'Connection', 'skillmerc-sync-for-freeagent' ),
				'id'    => 'skm_sfa_connect_button',
				'type'  => 'skm_sfa_connect',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'skm_sfa_connection',
			),
		);

		if ( SKM_SFA_OAuth::is_connected() ) {
			$lists = self::lists();
			if ( is_wp_error( $lists ) ) {
				$fields[] = array(
					'title' => __( 'Bank account and categories', 'skillmerc-sync-for-freeagent' ),
					'type'  => 'title',
					'id'    => 'skm_sfa_accounts',
					/* translators: %s: error message */
					'desc'  => esc_html( sprintf( __( 'Could not load your FreeAgent accounts: %s', 'skillmerc-sync-for-freeagent' ), $lists->get_error_message() ) ),
				);
				$fields[] = array(
					'type' => 'sectionend',
					'id'   => 'skm_sfa_accounts',
				);
			} else {
				$fields = array_merge( $fields, self::account_fields( $lists ) );
			}
		}

		$statuses = array();
		foreach ( wc_get_order_statuses() as $key => $label ) {
			$status              = 0 === strpos( $key, 'wc-' ) ? substr( $key, 3 ) : $key;
			$statuses[ $status ] = $label;
		}
		$fields[] = array(
			'title' => __( 'Sync', 'skillmerc-sync-for-freeagent' ),
			'type'  => 'title',
			'id'    => 'skm_sfa_sync',
			'desc'  => __( 'Orders are sent in the background a few seconds after they reach one of these statuses. Failed sends retry up to 5 times (5 minutes, 30 minutes, 2 hours, 6 hours). Each order also gets a "Sync to FreeAgent now" order action.', 'skillmerc-sync-for-freeagent' ),
		);
		$fields[] = array(
			'title'   => __( 'Send orders when status is', 'skillmerc-sync-for-freeagent' ),
			'id'      => 'skm_sfa_statuses',
			'type'    => 'multiselect',
			'class'   => 'wc-enhanced-select',
			'options' => $statuses,
			'default' => array( 'processing', 'completed' ),
		);
		$fields[] = array(
			'title'   => __( 'Record the payment', 'skillmerc-sync-for-freeagent' ),
			'id'      => 'skm_sfa_record_payment',
			'type'    => 'checkbox',
			'desc'    => __( 'Explain a payment in the bank account above, so the invoice shows as paid.', 'skillmerc-sync-for-freeagent' ),
			'default' => 'yes',
		);
		$fields[] = array(
			'title'   => __( 'Debug log', 'skillmerc-sync-for-freeagent' ),
			'id'      => 'skm_sfa_debug',
			'type'    => 'checkbox',
			/* translators: %s: log source name */
			'desc'    => sprintf( __( 'Write extra detail to WooCommerce > Status > Logs (source: %s). Errors are always logged.', 'skillmerc-sync-for-freeagent' ), SKM_SFA_Logger::SOURCE ),
			'default' => 'no',
		);
		$fields[] = array(
			'type' => 'sectionend',
			'id'   => 'skm_sfa_sync',
		);
		return $fields;
	}

	/**
	 * Bank account and income category fields once connected.
	 *
	 * @param array $lists FreeAgent lists.
	 * @return array
	 */
	public static function account_fields( $lists ) {
		$none = array( '' => __( 'Choose...', 'skillmerc-sync-for-freeagent' ) );
		return array(
			array(
				'title' => __( 'Bank account and categories', 'skillmerc-sync-for-freeagent' ),
				'type'  => 'title',
				'id'    => 'skm_sfa_accounts',
				'desc'  => 'yes' === get_option( 'skm_sfa_vat_registered', 'yes' )
					? __( 'Your FreeAgent company is VAT registered, so each invoice line gets the VAT rate WooCommerce charged on it.', 'skillmerc-sync-for-freeagent' )
					: __( 'Your FreeAgent company is not VAT registered, so invoice lines are sent without a VAT rate.', 'skillmerc-sync-for-freeagent' ),
			),
			array(
				'title'    => __( 'Bank account for payments', 'skillmerc-sync-for-freeagent' ),
				'id'       => 'skm_sfa_bank_account',
				'type'     => 'select',
				'class'    => 'wc-enhanced-select',
				'options'  => $none + $lists['banks'],
				'default'  => '',
				'desc_tip' => __( 'Where the payment is explained, for example the account your payment gateway pays out to, or a PayPal or Stripe account in FreeAgent.', 'skillmerc-sync-for-freeagent' ),
			),
			array(
				'title'   => __( 'Income category for products and fees', 'skillmerc-sync-for-freeagent' ),
				'id'      => 'skm_sfa_sales_category',
				'type'    => 'select',
				'class'   => 'wc-enhanced-select',
				'options' => $lists['categories'],
				'default' => self::guess( $lists['categories'], '001' ),
			),
			array(
				'title'   => __( 'Income category for shipping', 'skillmerc-sync-for-freeagent' ),
				'id'      => 'skm_sfa_shipping_category',
				'type'    => 'select',
				'class'   => 'wc-enhanced-select',
				'options' => $lists['categories'],
				'default' => self::guess( $lists['categories'], '001' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'skm_sfa_accounts',
			),
		);
	}

	/**
	 * Secret field that never prints the stored value.
	 *
	 * @param array $field Field.
	 */
	public static function field_secret( $field ) {
		$has = '' !== (string) get_option( 'skm_sfa_client_secret', '' );
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><label for="skm_sfa_client_secret"><?php echo esc_html( $field['title'] ); ?></label></th>
			<td class="forminp">
				<input type="password" name="skm_sfa_client_secret" id="skm_sfa_client_secret" value="" autocomplete="new-password" class="regular-input" placeholder="<?php echo esc_attr( $has ? __( 'Saved. Leave empty to keep it.', 'skillmerc-sync-for-freeagent' ) : '' ); ?>" />
			</td>
		</tr>
		<?php
	}

	/**
	 * Connect or disconnect button with the connected company name.
	 *
	 * @param array $field Field.
	 */
	public static function field_connect( $field ) {
		$connected = SKM_SFA_OAuth::is_connected();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html( $field['title'] ); ?></th>
			<td class="forminp">
				<?php if ( $connected ) : ?>
					<p>
						<?php
						/* translators: %s: FreeAgent company name */
						echo esc_html( sprintf( __( 'Connected to %s.', 'skillmerc-sync-for-freeagent' ), (string) get_option( 'skm_sfa_company_name', '' ) ) );
						if ( SKM_SFA_OAuth::is_sandbox() ) {
							echo ' ' . esc_html__( '(sandbox)', 'skillmerc-sync-for-freeagent' );
						}
						?>
					</p>
					<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=skm_sfa_disconnect' ), 'skm_sfa_disconnect' ) ); ?>"><?php esc_html_e( 'Disconnect', 'skillmerc-sync-for-freeagent' ); ?></a></p>
				<?php elseif ( '' === (string) get_option( 'skm_sfa_client_id', '' ) || '' === (string) get_option( 'skm_sfa_client_secret', '' ) ) : ?>
					<p><?php esc_html_e( 'Save your Client ID and Client Secret first.', 'skillmerc-sync-for-freeagent' ); ?></p>
				<?php else : ?>
					<p><a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=skm_sfa_connect' ), 'skm_sfa_connect' ) ); ?>"><?php esc_html_e( 'Connect to FreeAgent', 'skillmerc-sync-for-freeagent' ); ?></a></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Result message after connect or disconnect.
	 */
	public static function notices() {
		// Read-only display of a message key set by our own redirect.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg = isset( $_GET['skm_sfa_msg'] ) ? sanitize_key( wp_unslash( $_GET['skm_sfa_msg'] ) ) : '';
		if ( '' === $msg || ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
			return;
		}
		$messages = array(
			'connected'      => array( 'success', __( 'Connected to FreeAgent. Choose the bank account and income categories below, then save.', 'skillmerc-sync-for-freeagent' ) ),
			'disconnected'   => array( 'success', __( 'Disconnected from FreeAgent.', 'skillmerc-sync-for-freeagent' ) ),
			'refused'        => array( 'warning', __( 'FreeAgent did not authorise the connection.', 'skillmerc-sync-for-freeagent' ) ),
			'connect_failed' => array( 'error', __( 'Connecting to FreeAgent failed. Check the Client ID, Client Secret, redirect URI and the Sandbox setting, then see WooCommerce > Status > Logs.', 'skillmerc-sync-for-freeagent' ) ),
			'no_client'      => array( 'error', __( 'Save your Client ID and Client Secret first.', 'skillmerc-sync-for-freeagent' ) ),
		);
		if ( ! isset( $messages[ $msg ] ) ) {
			return;
		}
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $msg ][0] ), esc_html( $messages[ $msg ][1] ) );
	}
}
