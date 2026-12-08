<?php
/**
 * The AI Connector page under the WooCommerce menu.
 *
 * @package Solution25\AiConnector
 */

namespace Solution25\AiConnector;

defined( 'ABSPATH' ) || exit;

/**
 * Admin page: only shop managers and administrators can open it or send its forms.
 *
 * It has three screens: the overview with the code field and the connected
 * assistants, the review of a pasted code, and the screen of one connection.
 *
 * @phpstan-import-type Connection from Connections
 * @phpstan-import-type Pending from Connector
 */
final class Admin_Page {

	public const SLUG = 's25-ai-connector';

	public const CAPABILITY = 'manage_woocommerce';

	public const CONNECT_ACTION = 's25_aic_connect';

	public const APPROVE_ACTION = 's25_aic_approve';

	public const CANCEL_ACTION = 's25_aic_cancel';

	public const PERMISSIONS_ACTION = 's25_aic_permissions';

	public const DISCONNECT_ACTION = 's25_aic_disconnect';

	private const CODE_FIELD = 's25_aic_code';

	private const PERMISSIONS_FIELD = 's25_aic_permissions';

	private const CONNECTION_FIELD = 'connection';

	private const REQUEST_FIELD = 's25_aic_request';

	private const NOTICE_PREFIX = 's25_aic_notice_';

	private const NOTICE_LIFETIME = MINUTE_IN_SECONDS;

	private const CODE_MAX_LENGTH = 32;

	private const LOCAL_HOSTS = array( 'localhost', '127.0.0.1' );

	/**
	 * Screen id WordPress gives the page.
	 *
	 * @var string
	 */
	private static string $hook_suffix = '';

	/**
	 * Hooks the page, its form handlers and the Settings link on the Plugins screen.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_styles' ) );
		add_action( 'admin_post_' . self::CONNECT_ACTION, array( self::class, 'handle_connect' ) );
		add_action( 'admin_post_' . self::APPROVE_ACTION, array( self::class, 'handle_approve' ) );
		add_action( 'admin_post_' . self::CANCEL_ACTION, array( self::class, 'handle_cancel' ) );
		add_action( 'admin_post_' . self::PERMISSIONS_ACTION, array( self::class, 'handle_permissions' ) );
		add_action( 'admin_post_' . self::DISCONNECT_ACTION, array( self::class, 'handle_disconnect' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( S25_AIC_FILE ), array( self::class, 'add_settings_link' ) );
	}

	/**
	 * Address of the page, or of one connection on it.
	 *
	 * @param string $connection_id Connection to show, or empty for the overview.
	 */
	public static function url( string $connection_id = '' ): string {
		$url = admin_url( 'admin.php?page=' . self::SLUG );

		return '' === $connection_id ? $url : add_query_arg( self::CONNECTION_FIELD, rawurlencode( $connection_id ), $url );
	}

	/**
	 * Adds WooCommerce → AI Connector.
	 */
	public static function add_menu(): void {
		self::$hook_suffix = (string) add_submenu_page(
			'woocommerce',
			__( 'AI Connector', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
			__( 'AI Connector', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
			self::CAPABILITY,
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Loads the page's stylesheet on this page only.
	 *
	 * @param string $hook_suffix Current admin screen.
	 */
	public static function enqueue_styles( string $hook_suffix ): void {
		if ( '' !== self::$hook_suffix && self::$hook_suffix === $hook_suffix ) {
			wp_enqueue_style( 's25-aic-admin', plugins_url( 'assets/admin.css', S25_AIC_FILE ), array(), S25_AIC_VERSION );
		}
	}

	/**
	 * Adds a Settings link next to Deactivate on the Plugins screen.
	 *
	 * @param array<string|int, string> $links Existing links.
	 * @return array<string|int, string>
	 */
	public static function add_settings_link( array $links ): array {
		$settings = sprintf(
			'<a href="%s">%s</a>',
			esc_url( self::url() ),
			esc_html__( 'Settings', 'solution25-mcp-connector-for-claude-and-woocommerce' )
		);
		array_unshift( $links, $settings );

		return $links;
	}

	/**
	 * Shows the screen that fits: review of a pasted code, one connection, or the overview.
	 */
	public static function render(): void {
		self::require_capability();
		$notice  = self::take_notice();
		$pending = Connector::pending();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses which connection to show; every change goes through a form with a nonce.
		$connection_id = isset( $_GET[ self::CONNECTION_FIELD ] ) ? self::connection_id( sanitize_text_field( wp_unslash( $_GET[ self::CONNECTION_FIELD ] ) ) ) : '';
		$connection    = '' === $connection_id ? null : Connections::find( $connection_id );
		?>
		<div class="wrap s25-aic">
			<h1><?php esc_html_e( 'AI Connector', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></h1>

			<?php if ( null !== $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?>">
					<p><?php echo esc_html( $notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<?php
			if ( null !== $pending ) {
				self::render_review( $pending );
			} elseif ( null !== $connection ) {
				self::render_connection( $connection );
			} else {
				self::render_overview();
			}
			?>

			<?php if ( Gateway::is_overridden() ) : ?>
				<p class="description">
					<?php
					printf(
						/* translators: %s: gateway address */
						esc_html__( 'Development gateway: %s', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
						'<code>' . esc_html( Gateway::url() ) . '</code>'
					);
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Handles the connection code form.
	 */
	public static function handle_connect(): void {
		self::require_capability();
		check_admin_referer( self::CONNECT_ACTION );

		$typed = isset( $_POST[ self::CODE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::CODE_FIELD ] ) ) : '';
		$code  = Connection_Code::normalize( substr( $typed, 0, self::CODE_MAX_LENGTH ) );

		if ( ! Connection_Code::is_valid( $code ) ) {
			self::redirect_with_notice(
				array(
					'type'    => 'error',
					'message' => __( 'That is not a connection code. A code looks like S25-7KQM-2XWP.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
				)
			);
		}

		$refusal = Connector::look_up( $code );
		if ( null !== $refusal ) {
			self::redirect_with_notice( $refusal );
		}

		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Handles Approve on the review screen.
	 */
	public static function handle_approve(): void {
		self::require_capability();
		check_admin_referer( self::APPROVE_ACTION );

		$reviewed = isset( $_POST[ self::REQUEST_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::REQUEST_FIELD ] ) ) : '';

		self::redirect_with_notice( Connector::approve( self::posted_permissions(), $reviewed ) );
	}

	/**
	 * Handles Cancel on the review screen. The code stays valid at the gateway.
	 */
	public static function handle_cancel(): void {
		self::require_capability();
		check_admin_referer( self::CANCEL_ACTION );

		Connector::forget_pending();
		self::redirect_with_notice(
			array(
				'type'    => 'info',
				'message' => __( 'Nothing was connected.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
			)
		);
	}

	/**
	 * Handles Save permissions on the screen of one connection.
	 */
	public static function handle_permissions(): void {
		self::require_capability();
		$connection_id = self::posted_connection_id();
		check_admin_referer( self::PERMISSIONS_ACTION . '_' . $connection_id );

		self::redirect_with_notice( Connector::change_permissions( $connection_id, self::posted_permissions() ), $connection_id );
	}

	/**
	 * Handles Disconnect on the screen of one connection.
	 */
	public static function handle_disconnect(): void {
		self::require_capability();
		$connection_id = self::posted_connection_id();
		check_admin_referer( self::DISCONNECT_ACTION . '_' . $connection_id );

		self::redirect_with_notice( Connector::disconnect( $connection_id ) );
	}

	/**
	 * The overview: how to connect, the code field and the connected assistants.
	 */
	private static function render_overview(): void {
		$problem     = Connector::shop_problem();
		$connections = Connections::all();
		?>
		<p><?php esc_html_e( 'Work in your shop from Claude. Claude shows every change first and only makes it after you confirm.', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></p>

		<?php if ( '' !== $problem ) : ?>
			<div class="notice notice-error inline"><p><?php echo esc_html( $problem ); ?></p></div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Connect Claude', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></h2>
		<ol>
			<li>
				<?php esc_html_e( 'In Claude, add a custom connector with this address and sign in:', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?>
				<code class="s25-aic-address"><?php echo esc_html( Gateway::mcp_url() ); ?></code>
			</li>
			<li><?php esc_html_e( 'The sign-in page shows a one-time connection code. It is valid for 30 minutes.', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></li>
			<li><?php esc_html_e( 'Paste the code below. You then see what Claude asks for and approve it.', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></li>
		</ol>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::CONNECT_ACTION ); ?>">
			<?php wp_nonce_field( self::CONNECT_ACTION ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="s25-aic-code"><?php esc_html_e( 'Connection code', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></label>
					</th>
					<td>
						<input
							type="text"
							id="s25-aic-code"
							name="<?php echo esc_attr( self::CODE_FIELD ); ?>"
							class="regular-text code"
							placeholder="S25-XXXX-XXXX"
							maxlength="<?php echo esc_attr( (string) self::CODE_MAX_LENGTH ); ?>"
							autocomplete="off"
							spellcheck="false"
							required
						>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Continue', 'solution25-mcp-connector-for-claude-and-woocommerce' ) ); ?>
		</form>

		<h2><?php esc_html_e( 'Connections', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></h2>
		<?php if ( array() === $connections ) : ?>
			<p><?php esc_html_e( 'Claude is not connected yet.', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></p>
		<?php else : ?>
			<table class="widefat striped s25-aic-connections">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Name', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'May use', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Connected', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $connections as $connection ) : ?>
						<tr>
							<td>
								<strong><?php echo esc_html( $connection['client_name'] ); ?></strong>
								<?php if ( '' !== $connection['verified_client'] ) : ?>
									<br><span class="description"><?php echo esc_html( $connection['verified_client'] ); ?></span>
								<?php endif; ?>
							</td>
							<td>
								<?php echo esc_html( Permissions::describe( $connection['permissions'] ) ); ?>
								<?php if ( null === Api_Keys::find( $connection['key_id'] ) ) : ?>
									<br><span class="s25-aic-problem"><?php esc_html_e( 'Its REST API key was deleted. Disconnect and connect again.', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( self::connected_text( $connection ) ); ?></td>
							<td>
								<a class="button" href="<?php echo esc_url( self::url( $connection['connection_id'] ) ); ?>">
									<?php esc_html_e( 'Manage', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?>
								</a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php
	}

	/**
	 * The review of a pasted code: who asks, for what, and Approve or Cancel.
	 *
	 * @param Pending $pending Request from the gateway.
	 */
	private static function render_review( array $pending ): void {
		?>
		<h2>
			<?php
			/* translators: %s: name of the AI assistant, such as Claude */
			echo esc_html( sprintf( __( 'Connect %s to this shop?', 'solution25-mcp-connector-for-claude-and-woocommerce' ), $pending['client_name'] ) );
			?>
		</h2>

		<div class="notice notice-warning inline">
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: name of the AI assistant, such as Claude */
						__( 'Only approve if you started this connection yourself in %s in the last few minutes. Never approve a code that someone sent you: whoever started the connection gets access to this shop.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
						$pending['client_name']
					)
				);
				?>
			</p>
		</div>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Name', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></th>
				<td>
					<?php
					echo esc_html(
						'' === $pending['verified_client']
							? sprintf(
								/* translators: %s: name of the AI assistant */
								__( '%s (not identified by a web address)', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
								$pending['client_name']
							)
							: sprintf(
								/* translators: 1: name of the AI assistant, 2: its web address, such as claude.ai */
								__( '%1$s, identified as %2$s', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
								$pending['client_name'],
								$pending['verified_client']
							)
					);
					?>
				</td>
			</tr>
			<?php if ( '' !== $pending['return_host'] ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'After you approve', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></th>
					<td>
						<?php
						echo esc_html(
							in_array( $pending['return_host'], self::LOCAL_HOSTS, true )
								? __( 'The sign-in returns to an app on the computer where it was started (localhost).', 'solution25-mcp-connector-for-claude-and-woocommerce' )
								: sprintf(
									/* translators: %s: host name, such as claude.ai */
									__( 'The sign-in returns to %s.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
									$pending['return_host']
								)
						);
						?>
					</td>
				</tr>
			<?php endif; ?>
			<?php if ( $pending['started_at'] > 0 ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Started', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></th>
					<td>
						<?php
						/* translators: %s: time span, such as "3 mins" */
						echo esc_html( sprintf( __( '%s ago', 'solution25-mcp-connector-for-claude-and-woocommerce' ), human_time_diff( $pending['started_at'] ) ) );
						?>
					</td>
				</tr>
			<?php endif; ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Shop key', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></th>
				<td>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: name of the AI assistant, such as Claude */
							__( 'Approving creates a WordPress user for %s that can only do what you allow here and cannot sign in, and a WooCommerce REST API key that acts as that user: read only, or read and write when you allow more than View. You find the key under WooCommerce → Settings → Advanced → REST API. Disconnecting deletes both.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
							$pending['client_name']
						)
					);
					?>
				</td>
			</tr>
		</table>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::APPROVE_ACTION ); ?>">
			<input type="hidden" name="<?php echo esc_attr( self::REQUEST_FIELD ); ?>" value="<?php echo esc_attr( Connector::fingerprint( $pending ) ); ?>">
			<?php wp_nonce_field( self::APPROVE_ACTION ); ?>

			<h3><?php esc_html_e( 'What Claude may do', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></h3>
			<?php if ( array() === $pending['permissions'] ) : ?>
				<p><?php esc_html_e( 'Claude asks for nothing beyond checking the connection.', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'These are the boxes ticked on the sign-in page. Untick anything you do not want to allow.', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></p>
				<?php self::render_permission_grid( $pending['permissions'], $pending['permissions'] ); ?>
			<?php endif; ?>
			<?php if ( $pending['unknown_permissions'] > 0 ) : ?>
				<p class="description"><?php esc_html_e( 'Claude also asked for things this version of the plugin does not know. They are not allowed.', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></p>
			<?php endif; ?>

			<p class="submit">
				<?php submit_button( __( 'Approve and connect', 'solution25-mcp-connector-for-claude-and-woocommerce' ), 'primary', 'submit', false ); ?>
			</p>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::CANCEL_ACTION ); ?>">
			<?php wp_nonce_field( self::CANCEL_ACTION ); ?>
			<?php submit_button( __( 'Cancel', 'solution25-mcp-connector-for-claude-and-woocommerce' ), 'secondary', 'cancel', false ); ?>
		</form>
		<?php
	}

	/**
	 * The screen of one connection: its permissions and Disconnect.
	 *
	 * @param Connection $connection Connection.
	 */
	private static function render_connection( array $connection ): void {
		$key_missing = null === Api_Keys::find( $connection['key_id'] );
		$id          = $connection['connection_id'];
		?>
		<p><a href="<?php echo esc_url( self::url() ); ?>">&larr; <?php esc_html_e( 'All connections', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></a></p>
		<h2><?php echo esc_html( $connection['client_name'] ); ?></h2>
		<p><?php echo esc_html( self::connected_text( $connection ) ); ?></p>

		<?php if ( $connection['disconnecting'] ) : ?>
			<div class="notice notice-error inline"><p><?php echo esc_html( Connector::pending_disconnect( $connection ) ); ?></p></div>
		<?php elseif ( $key_missing || null === Secret_Box::open( $connection['secret'] ) ) : ?>
			<div class="notice notice-error inline"><p><?php echo esc_html( Connector::broken_connection( $connection, $key_missing ) ); ?></p></div>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::PERMISSIONS_ACTION ); ?>">
				<input type="hidden" name="<?php echo esc_attr( self::CONNECTION_FIELD ); ?>" value="<?php echo esc_attr( $id ); ?>">
				<?php wp_nonce_field( self::PERMISSIONS_ACTION . '_' . $id ); ?>
				<h3><?php esc_html_e( 'What Claude may do', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></h3>
				<p><?php esc_html_e( 'Saving changes the shop\'s key and its user first, then tells the gateway. The key keeps acting as Claude\'s own user, whoever saves.', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></p>
				<?php self::render_permission_grid( Permissions::all(), $connection['permissions'] ); ?>
				<?php submit_button( __( 'Save permissions', 'solution25-mcp-connector-for-claude-and-woocommerce' ) ); ?>
			</form>
		<?php endif; ?>

		<h3><?php esc_html_e( 'Disconnect', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></h3>
		<p><?php esc_html_e( 'Deletes the shop\'s key, so Claude loses access right away, and ends the connection at the gateway.', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::DISCONNECT_ACTION ); ?>">
			<input type="hidden" name="<?php echo esc_attr( self::CONNECTION_FIELD ); ?>" value="<?php echo esc_attr( $id ); ?>">
			<?php wp_nonce_field( self::DISCONNECT_ACTION . '_' . $id ); ?>
			<?php submit_button( __( 'Disconnect', 'solution25-mcp-connector-for-claude-and-woocommerce' ), 'delete', 'disconnect', false ); ?>
		</form>
		<?php
	}

	/**
	 * A table of areas and levels with a box for each key on offer.
	 *
	 * Keys the current user may not use in WordPress are shown but cannot be ticked.
	 *
	 * @param list<string> $offered Keys that can be ticked.
	 * @param list<string> $checked Keys ticked now.
	 */
	private static function render_permission_grid( array $offered, array $checked ): void {
		$any_refused = false;
		?>
		<table class="widefat striped s25-aic-permissions">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Area', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?></th>
					<?php foreach ( Permissions::levels() as $level_label ) : ?>
						<th scope="col"><?php echo esc_html( $level_label ); ?></th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( Permissions::areas() as $area => $area_label ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $area_label ); ?></th>
						<?php foreach ( Permissions::levels() as $level => $level_label ) : ?>
							<?php $key = Permissions::key( $area, $level ); ?>
							<td>
								<?php if ( ! in_array( $key, $offered, true ) ) : ?>
									<span aria-hidden="true">&ndash;</span>
								<?php else : ?>
									<?php
									$allowed     = Permissions::current_user_has( $key );
									$any_refused = $any_refused || ! $allowed;
									?>
									<label>
										<input
											type="checkbox"
											name="<?php echo esc_attr( self::PERMISSIONS_FIELD ); ?>[]"
											value="<?php echo esc_attr( $key ); ?>"
											<?php checked( $allowed && in_array( $key, $checked, true ) ); ?>
											<?php disabled( ! $allowed ); ?>
										>
										<span class="screen-reader-text"><?php echo esc_html( $area_label . ': ' . $level_label ); ?></span>
									</label>
								<?php endif; ?>
							</td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description">
			<?php esc_html_e( 'Edit and Delete also need View; Create needs View and Edit. A box without what it needs is left out.', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?>
			<?php if ( $any_refused ) : ?>
				<?php esc_html_e( 'Greyed-out boxes need rights your WordPress user does not have.', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?>
			<?php endif; ?>
			<?php esc_html_e( 'Customers can only be viewed: Claude never creates, changes or deletes user accounts.', 'solution25-mcp-connector-for-claude-and-woocommerce' ); ?>
		</p>
		<?php
	}

	/**
	 * "Connected on 3 November 2026 by Kaltrina".
	 *
	 * @param Connection $connection Connection.
	 */
	private static function connected_text( array $connection ): string {
		$user = get_userdata( $connection['user_id'] );

		return sprintf(
			/* translators: 1: date and time, 2: display name of a user */
			__( 'Connected on %1$s by %2$s', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
			wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $connection['connected_at'] ),
			false === $user ? __( 'a deleted user', 'solution25-mcp-connector-for-claude-and-woocommerce' ) : $user->display_name
		);
	}

	/**
	 * Ticked permission keys of the submitted form.
	 *
	 * @return list<string>
	 */
	private static function posted_permissions(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The calling handler checked the nonce.
		$posted = isset( $_POST[ self::PERMISSIONS_FIELD ] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST[ self::PERMISSIONS_FIELD ] ) ) : array();

		return Permissions::only_known( $posted );
	}

	/**
	 * Connection id of the submitted form, checked before its nonce.
	 */
	private static function posted_connection_id(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read to build the nonce action, which is checked right after.
		return isset( $_POST[ self::CONNECTION_FIELD ] ) ? self::connection_id( sanitize_text_field( wp_unslash( $_POST[ self::CONNECTION_FIELD ] ) ) ) : '';
	}

	/**
	 * A connection id, or an empty string.
	 *
	 * @param mixed $value Submitted value.
	 */
	private static function connection_id( $value ): string {
		return is_string( $value ) && 1 === preg_match( Connections::ID_PATTERN, $value ) ? $value : '';
	}

	/**
	 * Stops with 403 unless the user may manage WooCommerce.
	 */
	private static function require_capability(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to manage the AI connector.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
				'',
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Keeps a message for the next page view and returns to the page.
	 *
	 * @param array{type: string, message: string} $notice        Notice to show.
	 * @param string                               $connection_id Connection screen to return to, or empty for the overview.
	 */
	private static function redirect_with_notice( array $notice, string $connection_id = '' ): never {
		set_transient( self::NOTICE_PREFIX . get_current_user_id(), $notice, self::NOTICE_LIFETIME );
		wp_safe_redirect( self::url( '' !== $connection_id && null !== Connections::find( $connection_id ) ? $connection_id : '' ) );
		exit;
	}

	/**
	 * Returns the message kept for the current user, once.
	 *
	 * @return array{type: string, message: string}|null
	 */
	private static function take_notice(): ?array {
		$key    = self::NOTICE_PREFIX . get_current_user_id();
		$notice = get_transient( $key );
		delete_transient( $key );

		if ( ! is_array( $notice ) || ! isset( $notice['type'], $notice['message'] ) ) {
			return null;
		}

		$type = (string) $notice['type'];

		return array(
			'type'    => in_array( $type, array( 'success', 'info', 'warning', 'error' ), true ) ? $type : 'info',
			'message' => (string) $notice['message'],
		);
	}
}
