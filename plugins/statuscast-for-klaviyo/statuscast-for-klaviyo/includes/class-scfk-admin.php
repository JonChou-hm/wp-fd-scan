<?php
/**
 * Settings screen (Marketing > Klaviyo Statuses), test event, and the order action to resend.
 */

defined( 'ABSPATH' ) || exit;

class SCFK_Admin {

	const PAGE = 'scfk-settings';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_scfk_test_event', array( __CLASS__, 'send_test_event' ) );
		add_action( 'admin_notices', array( __CLASS__, 'connection_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SCFK_PLUGIN_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'woocommerce_order_actions', array( __CLASS__, 'order_actions' ), 10, 2 );
		add_action( 'woocommerce_order_action_scfk_resend', array( __CLASS__, 'resend_order' ) );
	}

	public static function page_url() {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	public static function menu() {
		add_submenu_page(
			'woocommerce-marketing',
			__( 'StatusCast for Klaviyo', 'statuscast-for-klaviyo' ),
			__( 'Klaviyo Statuses', 'statuscast-for-klaviyo' ),
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	public static function register() {
		register_setting(
			'scfk',
			SCFK_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'SCFK_Settings', 'sanitize' ),
				'default'           => SCFK_Settings::defaults(),
			)
		);

		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				__( 'StatusCast for Klaviyo', 'statuscast-for-klaviyo' ),
				wp_kses_post(
					wpautop(
						__( 'When the status of your order changes, we may send Klaviyo, our email and SMS provider, your email address, name, order number, order status, order totals and the products you ordered, so we can send you messages about your order. See Klaviyo\'s privacy policy: https://privacy.klaviyo.com/policies/?name=klaviyo-privacy-policy', 'statuscast-for-klaviyo' )
					)
				)
			);
		}
	}

	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'statuscast-for-klaviyo' ) . '</a>',
			'<a href="' . esc_url( self::tab_url( 'guide' ) ) . '">' . esc_html__( 'Guide', 'statuscast-for-klaviyo' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Warns on the Plugins screen when nothing can be sent. The settings page shows the same state in its connection status.
	 */
	public static function connection_notice() {
		if ( SCFK_Klaviyo::mode() || ! current_user_can( 'manage_woocommerce' ) || ! SCFK_Settings::selected_statuses() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'StatusCast for Klaviyo cannot send events: the Klaviyo plugin is not connected to a Klaviyo account and no private key is set.', 'statuscast-for-klaviyo' ),
			esc_url( self::page_url() ),
			esc_html__( 'Open settings', 'statuscast-for-klaviyo' )
		);
	}

	public static function order_actions( $actions, $order = null ) {
		$actions['scfk_resend'] = __( 'Send current status to Klaviyo', 'statuscast-for-klaviyo' );
		return $actions;
	}

	public static function resend_order( $order ) {
		if ( $order instanceof WC_Order ) {
			SCFK_Relay::enqueue( $order->get_id(), '', $order->get_status(), true );
			$order->add_order_note( __( 'Klaviyo: current status queued for sending.', 'statuscast-for-klaviyo' ), 0, true );
		}
	}

	/**
	 * Sends one event to the current user's email so the metric exists in Klaviyo before building flows.
	 */
	public static function send_test_event() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'statuscast-for-klaviyo' ), 403 );
		}
		check_admin_referer( 'scfk_test_event' );

		$user   = wp_get_current_user();
		$result = SCFK_Klaviyo::send_event(
			array(
				'properties' => array(
					'NewStatus'      => 'test',
					'NewStatusLabel' => 'Test',
					'Test'           => true,
					'OrderNumber'    => 'TEST',
					'Source'         => 'StatusCast for Klaviyo',
				),
				'metric'     => array(
					'data' => array(
						'type'       => 'metric',
						'attributes' => array( 'name' => SCFK_Settings::metric_name() ),
					),
				),
				'profile'    => array(
					'data' => array(
						'type'       => 'profile',
						'attributes' => array( 'email' => $user->user_email ),
					),
				),
				'unique_id'  => 'scfk-test-' . wp_generate_uuid4(),
			)
		);

		set_transient(
			'scfk_test_result_' . get_current_user_id(),
			array(
				'ok'      => $result['ok'],
				'message' => $result['code'] ? $result['code'] . ' ' . $result['message'] : $result['message'],
				'email'   => $user->user_email,
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( self::page_url() );
		exit;
	}

	private static function test_result_notice() {
		$key    = 'scfk_test_result_' . get_current_user_id();
		$result = get_transient( $key );
		if ( ! is_array( $result ) ) {
			return;
		}
		delete_transient( $key );

		if ( $result['ok'] ) {
			$class   = 'notice-success';
			$message = sprintf(
				/* translators: 1: metric name, 2: email address. */
				__( 'Test event sent. In Klaviyo, open Analytics > Metrics and look for "%1$s" on the profile %2$s (it can take a minute to appear).', 'statuscast-for-klaviyo' ),
				SCFK_Settings::metric_name(),
				$result['email']
			);
		} else {
			$class = 'notice-error';
			/* translators: %s: error returned by Klaviyo. */
			$message = sprintf( __( 'Test event failed: %s', 'statuscast-for-klaviyo' ), $result['message'] );
		}
		printf( '<div class="notice %s is-dismissible"><p>%s</p></div>', esc_attr( $class ), esc_html( $message ) );
	}

	public static function tabs() {
		return array(
			'settings' => __( 'Settings', 'statuscast-for-klaviyo' ),
			'guide'    => __( 'Guide', 'statuscast-for-klaviyo' ),
			'examples' => __( 'Examples', 'statuscast-for-klaviyo' ),
		);
	}

	public static function current_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab switch.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings';
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'settings';
	}

	public static function tab_url( $tab, $anchor = '' ) {
		$url = 'settings' === $tab ? self::page_url() : add_query_arg( 'tab', $tab, self::page_url() );
		return $anchor ? $url . '#' . $anchor : $url;
	}

	public static function enqueue( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_style( 'scfk-admin', plugins_url( 'assets/css/scfk-admin.css', SCFK_PLUGIN_FILE ), array(), SCFK_VERSION );
	}

	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$current = self::current_tab();
		?>
		<div class="wrap scfk-wrap">
			<h1><?php esc_html_e( 'StatusCast for Klaviyo', 'statuscast-for-klaviyo' ); ?></h1>
			<?php
			self::test_result_notice();
			// Pages outside Settings do not print "Settings saved" by themselves.
			settings_errors();
			?>
			<nav class="nav-tab-wrapper scfk-tabs">
				<?php foreach ( self::tabs() as $tab => $label ) : ?>
					<a href="<?php echo esc_url( self::tab_url( $tab ) ); ?>" class="nav-tab<?php echo $tab === $current ? ' nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			if ( 'guide' === $current ) {
				SCFK_Docs::guide();
			} elseif ( 'examples' === $current ) {
				SCFK_Docs::examples();
			} else {
				self::render_settings();
			}
			?>
		</div>
		<?php
	}

	private static function render_settings() {
		$settings  = SCFK_Settings::get();
		$statuses  = SCFK_Settings::available_statuses();
		$selected  = (array) $settings['statuses'];
		$mode      = SCFK_Klaviyo::mode();
		$option    = SCFK_Settings::OPTION;
		$has_key   = '' !== SCFK_Klaviyo::private_key();
		$key_const = SCFK_Klaviyo::private_key_from_constant();
		?>
		<div class="scfk-start">
			<?php
			printf(
				/* translators: 1: link to the Guide tab, 2: link to the Examples tab. */
				esc_html__( 'New here? Read the %1$s (5 minutes), then pick a ready-made flow in %2$s.', 'statuscast-for-klaviyo' ),
				'<a href="' . esc_url( self::tab_url( 'guide' ) ) . '">' . esc_html__( 'Guide', 'statuscast-for-klaviyo' ) . '</a>',
				'<a href="' . esc_url( self::tab_url( 'examples' ) ) . '">' . esc_html__( 'Examples', 'statuscast-for-klaviyo' ) . '</a>'
			);
			?>
		</div>

			<h2><?php esc_html_e( 'Connection', 'statuscast-for-klaviyo' ); ?></h2>
			<p>
				<?php
				if ( 'private' === $mode ) {
					echo '<span class="dashicons dashicons-yes-alt"></span> ';
					esc_html_e( 'Sending with your private API key, through Klaviyo\'s server-side Events API.', 'statuscast-for-klaviyo' );
				} elseif ( 'public' === $mode ) {
					echo '<span class="dashicons dashicons-yes-alt"></span> ';
					printf(
						/* translators: %s: Klaviyo public API key (company ID). */
						esc_html__( 'Sending with the Klaviyo plugin\'s connection (public API key %s). Nothing else to set up.', 'statuscast-for-klaviyo' ),
						'<code>' . esc_html( SCFK_Klaviyo::public_key() ) . '</code>'
					);
				} else {
					echo '<span class="dashicons dashicons-warning"></span> ';
					printf(
						/* translators: %s: link to the Klaviyo plugin settings. */
						esc_html__( 'Not connected. Connect your Klaviyo account in the %s first, or add a private API key below.', 'statuscast-for-klaviyo' ),
						'<a href="' . esc_url( admin_url( 'admin.php?page=klaviyo_settings' ) ) . '">' . esc_html__( 'Klaviyo plugin settings', 'statuscast-for-klaviyo' ) . '</a>'
					);
				}
				?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( 'scfk' ); ?>

				<h2><?php esc_html_e( 'Statuses to send', 'statuscast-for-klaviyo' ); ?></h2>
				<p><?php esc_html_e( 'Each time an order moves to a checked status, one event is sent to Klaviyo for the customer\'s profile. Statuses added by other plugins appear here automatically.', 'statuscast-for-klaviyo' ); ?></p>

				<table class="widefat striped scfk-statuses">
					<thead>
						<tr>
							<td class="check-column"></td>
							<th scope="col"><?php esc_html_e( 'Status', 'statuscast-for-klaviyo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Value in Klaviyo (NewStatus)', 'statuscast-for-klaviyo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Note', 'statuscast-for-klaviyo' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $statuses as $slug => $label ) : ?>
							<tr>
								<th scope="row" class="check-column">
									<input type="checkbox" id="scfk-status-<?php echo esc_attr( $slug ); ?>" name="<?php echo esc_attr( $option ); ?>[statuses][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $selected, true ) ); ?>>
								</th>
								<td><label for="scfk-status-<?php echo esc_attr( $slug ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label></td>
								<td><code><?php echo esc_html( $slug ); ?></code></td>
								<td>
									<?php
									if ( in_array( $slug, SCFK_Settings::KLAVIYO_COVERED, true ) ) {
										esc_html_e( 'The Klaviyo plugin already sends an event for this status.', 'statuscast-for-klaviyo' );
									}
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="scfk-metric"><?php esc_html_e( 'Metric name', 'statuscast-for-klaviyo' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="scfk-metric" name="<?php echo esc_attr( $option ); ?>[metric_name]" value="<?php echo esc_attr( $settings['metric_name'] ); ?>" placeholder="<?php echo esc_attr( SCFK_Settings::DEFAULT_METRIC ); ?>">
							<p class="description"><?php esc_html_e( 'One metric for all statuses. In a Klaviyo flow, trigger on this metric and add a trigger filter such as "NewStatus equals shipped". Changing the name later starts a new metric in Klaviyo.', 'statuscast-for-klaviyo' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Order notes', 'statuscast-for-klaviyo' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $option ); ?>[order_notes]" value="1" <?php checked( $settings['order_notes'] ); ?>>
								<?php esc_html_e( 'Add a private order note each time an event is sent or fails', 'statuscast-for-klaviyo' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="scfk-key"><?php esc_html_e( 'Private API key (optional)', 'statuscast-for-klaviyo' ); ?></label></th>
						<td>
							<?php if ( $key_const ) : ?>
								<p><?php esc_html_e( 'Set in wp-config.php (SCFK_KLAVIYO_PRIVATE_KEY).', 'statuscast-for-klaviyo' ); ?></p>
							<?php else : ?>
								<input type="password" class="regular-text" id="scfk-key" name="<?php echo esc_attr( $option ); ?>[private_key]" value="" autocomplete="new-password" placeholder="<?php echo $has_key ? esc_attr__( 'Saved (leave blank to keep)', 'statuscast-for-klaviyo' ) : 'pk_...'; ?>">
								<?php if ( $has_key ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( $option ); ?>[clear_private_key]" value="1"> <?php esc_html_e( 'Remove the saved key', 'statuscast-for-klaviyo' ); ?></label>
								<?php endif; ?>
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'Leave empty to use the Klaviyo plugin\'s connection. A private key (Klaviyo > Settings > API keys, with Events: Full Access) sends through Klaviyo\'s server-side Events API instead, which Klaviyo recommends for events sent from a server.', 'statuscast-for-klaviyo' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Uninstall', 'statuscast-for-klaviyo' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $option ); ?>[remove_data]" value="1" <?php checked( $settings['remove_data'] ); ?>>
								<?php esc_html_e( 'Delete these settings when the plugin is deleted', 'statuscast-for-klaviyo' ); ?>
							</label>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Test', 'statuscast-for-klaviyo' ); ?></h2>
			<p><?php esc_html_e( 'Sends one test event to your own email address. Do it once before building flows: Klaviyo only lists a metric after it receives its first event.', 'statuscast-for-klaviyo' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="scfk_test_event">
				<?php wp_nonce_field( 'scfk_test_event' ); ?>
				<?php submit_button( __( 'Send test event', 'statuscast-for-klaviyo' ), 'secondary', 'submit', false, $mode ? array() : array( 'disabled' => 'disabled' ) ); ?>
			</form>
		<?php
	}
}
