<?php
/**
 * The plugin page under the admin menu: connect / disconnect, the state of
 * the bridge, the llms.txt switch. Nothing editorial lives here.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Falco_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'settings' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
	}

	public static function menu() {
		add_menu_page(
			__( 'Falco', 'askfalco' ),
			__( 'Falco', 'askfalco' ),
			'manage_options',
			'falco',
			array( __CLASS__, 'render' ),
			// The Falco "F" (same path as the panel's favicon.svg), as a base64 SVG:
			// WordPress recolours it to match the admin colour scheme.
			'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAzMiAzMiI+PHBhdGggZmlsbD0iYmxhY2siIGQ9Ik02IDQgTDMwIDQgTDIyIDEwIEwxMyAxMCBMMTMgMTQgTDI0IDE0IEwxOCAyMCBMMTMgMjAgTDEzIDMwIEw2IDMwIFoiLz48L3N2Zz4=',
			58
		);
	}

	public static function settings() {
		register_setting( 'falco', 'falco_llms_enabled', array(
			'type'              => 'string',
			'sanitize_callback' => function ( $v ) { return $v ? '1' : '0'; },
			'default'           => '1',
		) );
	}

	/** Messages after connect / disconnect, keyed by ?falco=... */
	public static function notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status flag after a redirect
		if ( ! isset( $_GET['page'], $_GET['falco'] ) || 'falco' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}
		$flag = sanitize_key( wp_unslash( $_GET['falco'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$map  = array(
			'connected'         => array( 'success', __( 'Site connected to Falco. Authors, topics and schedules are managed in the Falco panel.', 'askfalco' ) ),
			'plain-permalinks'  => array( 'error', __( 'Falco publishes through the WordPress REST API, which needs pretty permalinks. Go to Settings → Permalinks, choose any option other than "Plain", save, then connect again.', 'askfalco' ) ),
			'already-connected' => array( 'info', __( 'This site is already connected to Falco. To connect it to another agent, disconnect first.', 'askfalco' ) ),
			'disconnected'      => array( 'info', __( 'Site disconnected. Falco can no longer publish on it.', 'askfalco' ) ),
			'no-ssl'            => array( 'error', __( 'Falco only connects over HTTPS. Enable HTTPS on this site, then connect again.', 'askfalco' ) ),
			'bad-user'          => array( 'error', __( 'The chosen user cannot publish for Falco: it must not be an administrator, and it needs to publish and edit posts and pages, upload media and manage categories (the Editor role).', 'askfalco' ) ),
		);
		if ( ! isset( $map[ $flag ] ) ) {
			return;
		}
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $map[ $flag ][0] ),
			esc_html( $map[ $flag ][1] )
		);
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$connected = Falco_Connection::is_connected();
		$agent     = Falco_Connection::agent();
		$status    = $connected ? Falco_Connection::status() : null;
		?>
		<div class="wrap">
			<h1>Falco</h1>
			<p><?php esc_html_e( 'Falco is the AI newsroom by Kaimakiweb: AI authors with a mandate, primary sources in every article, a human editor in the loop. This plugin connects your site to it.', 'askfalco' ); ?></p>

			<h2><?php esc_html_e( 'Connection', 'askfalco' ); ?></h2>
			<?php if ( ! $connected ) : ?>
				<p><?php esc_html_e( 'Press the button, log in to your Falco account, choose the agent that publishes on this site, and you are done. Everything else is configured in the Falco panel.', 'askfalco' ); ?></p>
				<?php $users = Falco_Connection::eligible_users(); ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'falco_connect' ); ?>
					<input type="hidden" name="action" value="falco_connect" />
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="falco_user"><?php esc_html_e( 'Publish as', 'askfalco' ); ?></label></th>
							<td>
								<?php if ( $users ) : ?>
									<select name="falco_user" id="falco_user">
										<?php foreach ( $users as $u ) : ?>
											<?php $falco_role = Falco_Connection::role_label( $u ); ?>
											<option value="<?php echo esc_attr( $u->ID ); ?>"><?php echo esc_html( $u->display_name . ' (' . $u->user_login . ')' . ( $falco_role ? ' – ' . $falco_role : '' ) ); ?></option>
										<?php endforeach; ?>
									</select>
								<?php else : ?>
									<p><strong><?php esc_html_e( 'No eligible user yet. Create a dedicated user with the Editor role, then reload this page.', 'askfalco' ); ?></strong></p>
									<?php if ( current_user_can( 'create_users' ) ) : ?>
										<p><a class="button" href="<?php echo esc_url( admin_url( 'user-new.php' ) ); ?>"><?php esc_html_e( 'Add a new user', 'askfalco' ); ?></a></p>
									<?php endif; ?>
								<?php endif; ?>
								<p class="description"><?php esc_html_e( 'Falco publishes as this user, on this site only and without any WordPress password: it reads, creates and edits posts, pages, media and categories, and nothing else. Administrators are never listed and cannot be used, and Falco can never manage plugins, themes, users or settings. Only users who can publish and edit posts and pages, upload media and manage categories are listed: a dedicated user with the Editor role is the right choice.', 'askfalco' ); ?></p>
								<p class="description"><?php esc_html_e( 'Falco adds structured data (JSON-LD) inside each article. WordPress keeps it only for users allowed to post unfiltered HTML: on a single site Editors are, unless the site disables it; on a multisite network only super admins are, so there the articles go out without it.', 'askfalco' ); ?></p>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Connect to Falco', 'askfalco' ), 'primary', 'submit', false, $users ? array() : array( 'disabled' => 'disabled' ) ); ?>
				</form>
				<p class="description">
					<?php
					printf(
						/* translators: %s: link to the Falco sign-up page (app.askfalco.com) */
						esc_html__( 'No Falco account yet? Create one at %s, add your site as an agent, then come back here.', 'askfalco' ),
						'<a href="' . esc_url( FALCO_PANEL_URL . '/register' ) . '" target="_blank" rel="noopener">app.askfalco.com</a>'
					);
					?>
				</p>
			<?php else : ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Status', 'askfalco' ); ?></th>
						<td>
							<?php if ( is_array( $status ) && ! empty( $status['ok'] ) ) : ?>
								<span style="color:#00a878;font-weight:600">&#9679; <?php esc_html_e( 'Connected', 'askfalco' ); ?></span>
							<?php elseif ( is_array( $status ) && isset( $status['error'] ) && 'unauthorized' === $status['error'] ) : ?>
								<span style="color:#b32d2e;font-weight:600">&#9679; <?php esc_html_e( 'Falco no longer recognises this site. Disconnect and connect again.', 'askfalco' ); ?></span>
							<?php else : ?>
								<span style="color:#646970;font-weight:600">&#9679; <?php esc_html_e( 'Connected, Falco not reachable right now.', 'askfalco' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Agent', 'askfalco' ); ?></th>
						<td>
							<?php echo esc_html( ! empty( $agent['name'] ) ? $agent['name'] : ( ! empty( $agent['slug'] ) ? $agent['slug'] : '—' ) ); ?>
							&nbsp;<a href="<?php echo esc_url( Falco_Connection::panel_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open in the Falco panel', 'askfalco' ); ?> &rarr;</a>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Connected since', 'askfalco' ); ?></th>
						<td><?php echo ! empty( $agent['connected_at'] ) ? esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $agent['connected_at'] ) ) : '—'; ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Publishes as', 'askfalco' ); ?></th>
						<td>
							<?php
							$u = ! empty( $agent['user_id'] ) ? get_userdata( (int) $agent['user_id'] ) : null;
							echo $u ? esc_html( $u->display_name . ' (' . $u->user_login . ')' ) : '—';
							?>
							<?php if ( Falco_Connection::connected_user_problem() ) : ?>
								<p><strong style="color:#b32d2e"><?php esc_html_e( 'Falco cannot publish: this user is now an administrator, was removed, or can no longer publish posts and pages. Its requests are refused. Disconnect, then connect again with an Editor.', 'askfalco' ); ?></strong></p>
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'Falco publishes as this user, without any WordPress password. Articles carry the AI author\'s name in the text; the WordPress author is this user.', 'askfalco' ); ?></p>
						</td>
					</tr>
				</table>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Disconnect this site from Falco? Published articles stay. Falco will no longer be able to publish here.', 'askfalco' ) ); ?>');">
					<?php wp_nonce_field( 'falco_disconnect' ); ?>
					<input type="hidden" name="action" value="falco_disconnect" />
					<?php submit_button( __( 'Disconnect', 'askfalco' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php endif; ?>

			<h2><?php esc_html_e( 'llms.txt', 'askfalco' ); ?></h2>
			<form method="post" action="options.php">
				<?php settings_fields( 'falco' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Serve llms.txt at the site root', 'askfalco' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="falco_llms_enabled" value="1" <?php checked( '1', get_option( 'falco_llms_enabled', '1' ) ); ?> />
								<?php esc_html_e( 'Serve /llms.txt and /llms-full.txt from the pages Falco maintains (slugs llms-txt and full-llms-txt).', 'askfalco' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'AI crawlers look for llms.txt at the root of the domain. Falco keeps two pages up to date at every publication; this switch serves them as plain text at the root.', 'askfalco' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Where things are configured', 'askfalco' ); ?></h2>
			<p><?php esc_html_e( 'Authors, topics, sources, languages, publication days and times, quality thresholds and approval by email: all in the Falco panel. This plugin only keeps the connection and the llms.txt switch.', 'askfalco' ); ?></p>

			<?php if ( $connected ) : ?>
				<p class="description">
					<?php esc_html_e( 'Does AskFalco work well for you? A review on WordPress.org helps other site owners find it.', 'askfalco' ); ?>
					<a href="<?php echo esc_url( FALCO_REVIEW_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Leave a review', 'askfalco' ); ?></a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}
}
