<?php
/**
 * The settings page: connect the account, see the plan and its usage, add
 * widgets and copy their shortcodes.
 *
 * @package MyNaturevista
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'MyNaturevista_Admin' ) ) {

	/**
	 * myNaturevista in the WordPress admin.
	 */
	class MyNaturevista_Admin {

		const PAGE   = 'mynaturevista';
		const ACTION = 'mynaturevista_action';

		/**
		 * The review request: { ready_at, later_until, done }.
		 */
		const OPTION_REVIEW = 'mynaturevista_review';

		/**
		 * Views in a month after which the plugin asks for a review once.
		 */
		const REVIEW_VIEWS = 100;

		/**
		 * Days "Maybe later" puts the request off.
		 */
		const REVIEW_LATER_DAYS = 30;

		/**
		 * Hooks.
		 */
		public static function boot() {
			add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
			add_action( 'admin_init', array( __CLASS__, 'handle_return' ) );
			add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_action' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
			add_action( 'admin_notices', array( __CLASS__, 'review_notice' ) );
			foreach ( MyNaturevista_Plugin::listings() as $listing ) {
				add_filter( 'plugin_action_links_' . plugin_basename( $listing['file'] ), array( __CLASS__, 'action_links' ) );
			}
		}

		/**
		 * The menu entry.
		 */
		public static function menu() {
			add_menu_page(
				'myNaturevista',
				'myNaturevista',
				'manage_options',
				self::PAGE,
				array( __CLASS__, 'render' ),
				'dashicons-screenoptions',
				58
			);
		}

		/**
		 * "Settings" next to the plugin in the plugins list.
		 *
		 * @param array $links The plugin's links.
		 * @return array
		 */
		public static function action_links( $links ) {
			array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'mynaturevista-business-pages' ) . '</a>' );
			return $links;
		}

		/**
		 * The page's styles, on this page only.
		 *
		 * @param string $hook The current admin page.
		 */
		public static function assets( $hook ) {
			if ( 'toplevel_page_' . self::PAGE !== $hook ) {
				return;
			}
			$primary = MyNaturevista_Plugin::primary();
			wp_enqueue_style( 'mynaturevista-admin', plugins_url( 'assets/admin.css', $primary['file'] ), array(), $primary['version'] );
		}

		/**
		 * The page's address.
		 *
		 * @return string
		 */
		private static function url() {
			return admin_url( 'admin.php?page=' . self::PAGE );
		}

		/**
		 * A link or form target that runs one of the page's actions.
		 *
		 * @param string $do   The action.
		 * @param array  $args Extra query arguments.
		 * @return string
		 */
		private static function action_url( $do, $args = array() ) {
			return wp_nonce_url(
				add_query_arg( array_merge( array( 'action' => self::ACTION, 'do' => $do ), $args ), admin_url( 'admin-post.php' ) ),
				self::ACTION . '_' . $do
			);
		}

		/**
		 * Leaves a message for the next page load and goes back to the page.
		 *
		 * @param string $type    'success' or 'error'.
		 * @param string $message The message.
		 */
		private static function back( $type, $message ) {
			set_transient(
				'mynaturevista_notice_' . get_current_user_id(),
				array(
					'type'    => $type,
					'message' => $message,
				),
				60
			);
			wp_safe_redirect( self::url() );
			exit;
		}

		/**
		 * Back from the sign-in at myNaturevista, with a code or a refusal.
		 */
		public static function handle_return() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- an OAuth redirect carries no nonce; its "state" is checked instead.
			if ( ! isset( $_GET['page'] ) || self::PAGE !== $_GET['page'] || ! isset( $_GET['state'] ) ) {
				return;
			}
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$state = sanitize_text_field( wp_unslash( $_GET['state'] ) );

			if ( isset( $_GET['error'] ) ) {
				delete_transient( MyNaturevista_API::TRANSIENT_FLOW . $state );
				self::back( 'error', __( 'The connection was not allowed, so nothing changed.', 'mynaturevista-business-pages' ) );
			}
			if ( ! isset( $_GET['code'] ) ) {
				return;
			}
			$code = sanitize_text_field( wp_unslash( $_GET['code'] ) );
			// phpcs:enable WordPress.Security.NonceVerification.Recommended

			$done = MyNaturevista_API::finish_authorization( $code, $state );
			if ( is_wp_error( $done ) ) {
				self::back( 'error', $done->get_error_message() );
			}
			self::after_connecting();
		}

		/**
		 * Links the site and adds the first widgets, then says what happened.
		 */
		private static function after_connecting() {
			$answer = MyNaturevista_Plugin::connect_site( true );
			if ( is_wp_error( $answer ) ) {
				// The account is connected; the site is what failed. The page explains it.
				self::back( 'error', $answer->get_error_message() );
			}
			$first = isset( $answer['first_widget'] ) ? $answer['first_widget'] : array();
			if ( ! empty( $first['instance_id'] ) ) {
				self::back(
					'success',
					sprintf(
						/* translators: %s: shortcode. */
						__( 'Connected. Your first widget is ready: add the "myNaturevista Widget" block to a page, or paste %s.', 'mynaturevista-business-pages' ),
						'[mynaturevista id="' . (int) $first['instance_id'] . '"]'
					)
				);
			}
			self::back( 'success', __( 'Connected. Add a widget below to get started.', 'mynaturevista-business-pages' ) );
		}

		/**
		 * The page's buttons and forms.
		 */
		public static function handle_action() {
			$do = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : '';
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You are not allowed to do this.', 'mynaturevista-business-pages' ), 403 );
			}
			check_admin_referer( self::ACTION . '_' . $do );

			switch ( $do ) {
				case 'connect':
					$url = MyNaturevista_API::authorize_url();
					if ( is_wp_error( $url ) ) {
						self::back( 'error', $url->get_error_message() );
					}
					// The service's own sign-in page: not a local address, so not wp_safe_redirect.
					wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
					exit;

				case 'token':
					$token = isset( $_POST['mynaturevista_token'] ) ? sanitize_text_field( wp_unslash( $_POST['mynaturevista_token'] ) ) : '';
					$done  = MyNaturevista_API::connect_with_token( $token );
					if ( is_wp_error( $done ) ) {
						self::back( 'error', $done->get_error_message() );
					}
					self::after_connecting();
					break;

				case 'refresh':
					$site = MyNaturevista_Plugin::connect_site();
					if ( is_wp_error( $site ) ) {
						self::back( 'error', $site->get_error_message() );
					}
					self::back( 'success', __( 'Widgets and plan updated.', 'mynaturevista-business-pages' ) );
					break;

				case 'add':
					self::add_widget( isset( $_POST['mynaturevista_widget'] ) ? sanitize_key( wp_unslash( $_POST['mynaturevista_widget'] ) ) : '' );
					break;

				case 'open':
					self::open_dashboard(
						isset( $_GET['to'] ) ? sanitize_key( wp_unslash( $_GET['to'] ) ) : 'dashboard',
						isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0
					);
					break;

				case 'review':
					self::review_set( array( 'done' => true ) );
					// WordPress.org's own review form: not a local address, so not wp_safe_redirect.
					wp_redirect( self::review_url() ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
					exit;

				case 'review_later':
					self::review_set( array( 'later_until' => time() + self::REVIEW_LATER_DAYS * DAY_IN_SECONDS ) );
					wp_safe_redirect( wp_get_referer() ? wp_get_referer() : self::url() );
					exit;

				case 'review_never':
					self::review_set( array( 'done' => true ) );
					wp_safe_redirect( wp_get_referer() ? wp_get_referer() : self::url() );
					exit;

				case 'disconnect':
					// Told to the service first, while the token still works. The widgets stay in the account.
					MyNaturevista_API::request(
						'POST',
						'/api/integrations/disconnect',
						array(
							'platform' => 'wordpress',
							'site_url' => home_url(),
						)
					);
					MyNaturevista_API::forget();
					self::back( 'success', __( 'Disconnected. Your widgets are still in your myNaturevista account.', 'mynaturevista-business-pages' ) );
					break;
			}
			self::back( 'error', __( 'Unknown action.', 'mynaturevista-business-pages' ) );
		}

		/**
		 * Adds a widget of the chosen kind, with example content, so it shows something at once.
		 *
		 * @param string $widget_id The kind of widget.
		 */
		private static function add_widget( $widget_id ) {
			$offered = MyNaturevista_Plugin::offered_widgets();
			$site    = MyNaturevista_Plugin::site();
			if ( ! isset( $offered[ $widget_id ] ) || empty( $site['api_key_id'] ) ) {
				self::back( 'error', __( 'Choose a widget to add.', 'mynaturevista-business-pages' ) );
			}

			// One of each kind per site: a second click on "Add widget", or a
			// page left open, would otherwise add a duplicate. Copies with other
			// settings are made from "Edit".
			$current = MyNaturevista_Plugin::refresh_widgets();
			if ( ! is_wp_error( $current ) ) {
				foreach ( $current as $existing ) {
					if ( $existing['widget_id'] === $widget_id ) {
						self::back( 'error', sprintf(
							/* translators: %s: widget name. */
							__( '%s is already on this site. To show it again with other settings, make a copy from "Edit".', 'mynaturevista-business-pages' ),
							$offered[ $widget_id ]
						) );
					}
				}
			}

			$answer = MyNaturevista_API::request(
				'POST',
				'/api/widgets/instances',
				array(
					'widget_id'      => $widget_id,
					'api_key_id'     => (int) $site['api_key_id'],
					'via'            => 'wordpress',
					'sample_content' => true,
				)
			);
			if ( is_wp_error( $answer ) ) {
				self::back( 'error', $answer->get_error_message() );
			}
			MyNaturevista_Plugin::refresh_widgets();
			delete_transient( MyNaturevista_Plugin::TRANSIENT_STATUS );

			$id = isset( $answer['instance']['id'] ) ? (int) $answer['instance']['id'] : 0;
			self::back(
				'success',
				sprintf(
					/* translators: 1: widget name, 2: shortcode. */
					__( '%1$s added with example content. Place it with the "myNaturevista Widget" block or %2$s, then make it yours with "Edit".', 'mynaturevista-business-pages' ),
					$offered[ $widget_id ],
					'[mynaturevista id="' . $id . '"]'
				)
			);
		}

		/**
		 * Opens the myNaturevista dashboard, signed in, on a widget or a page.
		 *
		 * @param string $page        dashboard, plan, customize or content.
		 * @param int    $instance_id The widget, for customize and content.
		 */
		private static function open_dashboard( $page, $instance_id ) {
			$body = array( 'page' => in_array( $page, array( 'dashboard', 'widgets', 'plan', 'customize', 'content' ), true ) ? $page : 'dashboard' );
			if ( $instance_id ) {
				$body['instance_id'] = $instance_id;
			}
			$answer = MyNaturevista_API::request( 'POST', '/api/integrations/dashboard-link', $body );
			if ( is_wp_error( $answer ) || empty( $answer['url'] ) ) {
				self::back( 'error', is_wp_error( $answer ) ? $answer->get_error_message() : __( 'The dashboard could not be opened.', 'mynaturevista-business-pages' ) );
			}
			// The link must be the service's own.
			if ( 0 !== strpos( $answer['url'], MyNaturevista_API::base() . '/' ) ) {
				self::back( 'error', __( 'The dashboard could not be opened.', 'mynaturevista-business-pages' ) );
			}
			wp_redirect( $answer['url'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			exit;
		}

		// ─── The review request ────────────────────────────────────────────
		//
		// Asked once, after a success: when the account's widgets pass
		// REVIEW_VIEWS views in a month (views on local sites are not
		// counted). Shown on this plugin's page and on the Dashboard only,
		// to whoever manages the site, and never again once answered.
		// Nothing extra is sent anywhere: the views come from the status this
		// page already reads.

		/**
		 * The review request's state.
		 *
		 * @return array
		 */
		private static function review_state() {
			$state = get_option( self::OPTION_REVIEW, array() );
			return is_array( $state ) ? $state : array();
		}

		/**
		 * Changes the review request's state.
		 *
		 * @param array $changes The fields to change.
		 */
		private static function review_set( $changes ) {
			update_option( self::OPTION_REVIEW, array_merge( self::review_state(), $changes ), false );
		}

		/**
		 * Remembers the first time the views passed the threshold: the request
		 * stays due after the month's count starts again.
		 *
		 * @param array $status The account's status.
		 */
		private static function note_views( $status ) {
			$state = self::review_state();
			if ( ! empty( $state['ready_at'] ) || ! empty( $state['done'] ) ) {
				return;
			}
			$used = isset( $status['monthly_views']['used'] ) ? (int) $status['monthly_views']['used'] : 0;
			if ( $used >= self::REVIEW_VIEWS ) {
				self::review_set( array( 'ready_at' => time() ) );
			}
		}

		/**
		 * Whether the request should show now.
		 *
		 * @return bool
		 */
		private static function review_due() {
			if ( ! current_user_can( 'manage_options' ) || ! MyNaturevista_API::is_connected() ) {
				return false;
			}
			$state = self::review_state();
			return ! empty( $state['ready_at'] ) && empty( $state['done'] )
				&& ( empty( $state['later_until'] ) || time() >= (int) $state['later_until'] );
		}

		/**
		 * The installed listing most of the site's widgets belong to.
		 *
		 * @return array
		 */
		private static function review_listing() {
			$listings = MyNaturevista_Plugin::listings();
			$best     = MyNaturevista_Plugin::primary();
			$most     = 0;
			foreach ( $listings as $listing ) {
				$count = 0;
				foreach ( MyNaturevista_Plugin::widgets() as $widget ) {
					if ( isset( $listing['widgets'][ $widget['widget_id'] ] ) ) {
						++$count;
					}
				}
				if ( $count > $most ) {
					$most = $count;
					$best = $listing;
				}
			}
			return $best;
		}

		/**
		 * WordPress.org's review form of that listing.
		 *
		 * @return string
		 */
		private static function review_url() {
			$listing = self::review_listing();
			return 'https://wordpress.org/support/plugin/' . rawurlencode( $listing['slug'] ) . '/reviews/#new-post';
		}

		/**
		 * The request, on the Dashboard and on this plugin's page.
		 */
		public static function review_notice() {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'toplevel_page_' . self::PAGE ), true ) || ! self::review_due() ) {
				return;
			}
			?>
			<div class="notice notice-info mynaturevista-review">
				<p>
					<strong><?php esc_html_e( 'Your myNaturevista widgets have passed 100 views.', 'mynaturevista-business-pages' ); ?></strong>
					<?php esc_html_e( 'If the plugin is useful to you, a short review on WordPress.org helps other site owners find it. It takes a minute.', 'mynaturevista-business-pages' ); ?>
				</p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( self::action_url( 'review' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Leave a review', 'mynaturevista-business-pages' ); ?></a>
					<a class="button" href="<?php echo esc_url( self::action_url( 'review_later' ) ); ?>"><?php esc_html_e( 'Maybe later', 'mynaturevista-business-pages' ); ?></a>
					<a class="button-link" href="<?php echo esc_url( self::action_url( 'review_never' ) ); ?>"><?php esc_html_e( 'Do not ask again', 'mynaturevista-business-pages' ); ?></a>
				</p>
			</div>
			<?php
		}

		// ─── The page ──────────────────────────────────────────────────────

		/**
		 * Prints the page.
		 */
		public static function render() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			echo '<div class="wrap mynaturevista-wrap"><h1>myNaturevista</h1>';

			$notice = get_transient( 'mynaturevista_notice_' . get_current_user_id() );
			if ( is_array( $notice ) ) {
				delete_transient( 'mynaturevista_notice_' . get_current_user_id() );
				printf(
					'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
					'success' === $notice['type'] ? 'success' : 'error',
					esc_html( $notice['message'] )
				);
			}

			if ( MyNaturevista_API::is_connected() ) {
				self::render_connected();
			} else {
				self::render_welcome();
			}
			echo '</div>';
		}

		/**
		 * Before connecting: what the plugin does and what connecting sends.
		 */
		private static function render_welcome() {
			$offered = MyNaturevista_Plugin::offered_widgets();
			?>
			<div class="mynaturevista-card mynaturevista-welcome">
				<h2><?php esc_html_e( 'Connect your account to add your first widget', 'mynaturevista-business-pages' ); ?></h2>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: list of widget names. */
							__( 'This plugin shows myNaturevista widgets on your site: %s. They are designed in your myNaturevista account and appear here with a block or a shortcode.', 'mynaturevista-business-pages' ),
							implode( ', ', array_slice( array_values( $offered ), 0, 8 ) )
						)
					);
					?>
				</p>
				<ol>
					<li><?php esc_html_e( 'Connect: sign in or create a free account. No card needed.', 'mynaturevista-business-pages' ); ?></li>
					<li><?php esc_html_e( 'Your first widget is created for you, with example content.', 'mynaturevista-business-pages' ); ?></li>
					<li><?php esc_html_e( 'Add the "myNaturevista Widget" block to a page and publish.', 'mynaturevista-business-pages' ); ?></li>
				</ol>
				<p>
					<a class="button button-primary button-hero" href="<?php echo esc_url( self::action_url( 'connect' ) ); ?>">
						<?php esc_html_e( 'Connect with myNaturevista', 'mynaturevista-business-pages' ); ?>
					</a>
				</p>
				<p class="description">
					<?php
					printf(
						wp_kses(
							/* translators: 1: terms URL, 2: privacy policy URL. */
							__( 'myNaturevista is an external service. Connecting sends it this site\'s address, and the widgets are loaded from it when a visitor opens a page that shows one. Nothing is sent before you connect. <a href="%1$s" target="_blank" rel="noopener">Terms of service</a> · <a href="%2$s" target="_blank" rel="noopener">Privacy policy</a>', 'mynaturevista-business-pages' ),
							array(
								'a' => array(
									'href'   => array(),
									'target' => array(),
									'rel'    => array(),
								),
							)
						),
						esc_url( 'https://mynaturevista.com/terms-of-service.html' ),
						esc_url( 'https://mynaturevista.com/privacy-policy.html' )
					);
					?>
				</p>

				<details class="mynaturevista-token">
					<summary><?php esc_html_e( 'Connect with an access token instead', 'mynaturevista-business-pages' ); ?></summary>
					<p><?php esc_html_e( 'If the button above cannot be used on your server, create an access token in your myNaturevista dashboard (Account → AI access) and paste it here.', 'mynaturevista-business-pages' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
						<input type="hidden" name="do" value="token">
						<?php wp_nonce_field( self::ACTION . '_token' ); ?>
						<input type="password" name="mynaturevista_token" class="regular-text" autocomplete="off" placeholder="mnv_pat_…">
						<?php submit_button( __( 'Connect', 'mynaturevista-business-pages' ), 'secondary', 'submit', false ); ?>
					</form>
				</details>
			</div>
			<?php
		}

		/**
		 * Connected: notices, plan, widgets.
		 */
		private static function render_connected() {
			$status = MyNaturevista_Plugin::status();
			if ( is_wp_error( $status ) ) {
				printf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( $status->get_error_message() ) );
				$needs_reconnect = 'mynaturevista_reconnect' === $status->get_error_code();
				echo '<div class="mynaturevista-card"><p>';
				if ( $needs_reconnect ) {
					printf( '<a class="button button-primary" href="%s">%s</a> ', esc_url( self::action_url( 'connect' ) ), esc_html__( 'Connect again', 'mynaturevista-business-pages' ) );
				} else {
					printf( '<a class="button" href="%s">%s</a> ', esc_url( self::action_url( 'refresh' ) ), esc_html__( 'Try again', 'mynaturevista-business-pages' ) );
				}
				echo '</p></div>';
				self::render_disconnect();
				return;
			}

			foreach ( isset( $status['notices'] ) ? $status['notices'] : array() as $notice ) {
				$level = isset( $notice['level'] ) ? $notice['level'] : 'info';
				printf(
					'<div class="notice notice-%s inline"><p>%s%s</p></div>',
					esc_attr( 'error' === $level ? 'error' : ( 'warning' === $level ? 'warning' : 'info' ) ),
					esc_html( $notice['message'] ),
					'error' === $level || 'warning' === $level
						? ' <a href="' . esc_url( self::action_url( 'open', array( 'to' => 'plan' ) ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open myNaturevista', 'mynaturevista-business-pages' ) . '</a>'
						: ''
				);
			}

			self::note_views( $status );
			self::render_plan( $status );
			self::render_widgets();
			self::render_disconnect( isset( $status['account']['email'] ) ? $status['account']['email'] : '' );
		}

		/**
		 * Plan and usage.
		 *
		 * @param array $status The account's status.
		 */
		private static function render_plan( $status ) {
			$views   = isset( $status['monthly_views'] ) ? $status['monthly_views'] : array( 'used' => 0, 'limit' => 0, 'percent' => 0 );
			$widgets = isset( $status['live_widgets'] ) ? $status['live_widgets'] : array( 'used' => 0, 'limit' => null );
			$percent = min( 100, max( 0, (int) $views['percent'] ) );
			?>
			<div class="mynaturevista-card">
				<h2>
					<?php
					/* translators: %s: plan name. */
					echo esc_html( sprintf( __( '%s plan', 'mynaturevista-business-pages' ), isset( $status['plan']['name'] ) ? $status['plan']['name'] : '' ) );
					?>
				</h2>
				<div class="mynaturevista-meter" role="img" aria-label="<?php echo esc_attr( $percent . '%' ); ?>">
					<span class="<?php echo esc_attr( $percent >= 100 ? 'is-over' : ( $percent >= 80 ? 'is-warn' : '' ) ); ?>" style="width:<?php echo esc_attr( $percent ); ?>%"></span>
				</div>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: views used, 2: views included. */
							__( '%1$s of %2$s views this month', 'mynaturevista-business-pages' ),
							number_format_i18n( (int) $views['used'] ),
							number_format_i18n( (int) $views['limit'] )
						)
					);
					echo ' · ';
					echo esc_html(
						null === $widgets['limit']
							/* translators: %s: number of widgets. */
							? sprintf( __( '%s live widgets', 'mynaturevista-business-pages' ), number_format_i18n( (int) $widgets['used'] ) )
							/* translators: 1: live widgets, 2: widgets the plan shows. */
							: sprintf( __( '%1$s of %2$s live widgets', 'mynaturevista-business-pages' ), number_format_i18n( (int) $widgets['used'] ), number_format_i18n( (int) $widgets['limit'] ) )
					);
					?>
				</p>
				<p>
					<a class="button" href="<?php echo esc_url( self::action_url( 'open', array( 'to' => 'plan' ) ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See plans', 'mynaturevista-business-pages' ); ?></a>
					<a class="button" href="<?php echo esc_url( self::action_url( 'refresh' ) ); ?>"><?php esc_html_e( 'Refresh', 'mynaturevista-business-pages' ); ?></a>
				</p>
			</div>
			<?php
		}

		/**
		 * The site's widgets and the form to add one.
		 */
		private static function render_widgets() {
			// Read again on every visit: a widget removed or hidden in the
			// dashboard must not linger here with a shortcode that shows nothing.
			$widgets = MyNaturevista_Plugin::refresh_widgets();
			if ( is_wp_error( $widgets ) ) {
				$widgets = MyNaturevista_Plugin::widgets();
			}
			// Kinds already on the site are not offered again.
			$offered = MyNaturevista_Plugin::offered_widgets();
			foreach ( $widgets as $widget ) {
				unset( $offered[ $widget['widget_id'] ] );
			}
			?>
			<div class="mynaturevista-card">
				<h2><?php esc_html_e( 'Widgets on this site', 'mynaturevista-business-pages' ); ?></h2>
				<?php if ( $widgets ) : ?>
					<p class="description"><?php esc_html_e( 'Place a widget with the "myNaturevista Widget" block, or paste its shortcode in any page, post or text widget.', 'mynaturevista-business-pages' ); ?></p>
					<table class="widefat striped mynaturevista-widgets">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Widget', 'mynaturevista-business-pages' ); ?></th>
								<th><?php esc_html_e( 'Shortcode', 'mynaturevista-business-pages' ); ?></th>
								<th></th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $widgets as $id => $widget ) : ?>
							<tr>
								<td>
									<strong><?php echo esc_html( $widget['name'] ? $widget['name'] : $widget['widget_name'] ); ?></strong>
									<?php if ( $widget['name'] && $widget['name'] !== $widget['widget_name'] ) : ?>
										<br><span class="description"><?php echo esc_html( $widget['widget_name'] ); ?></span>
									<?php endif; ?>
									<?php if ( $widget['hidden'] ) : ?>
										<br><span class="description"><?php esc_html_e( 'Hidden in your dashboard: it does not show on the site.', 'mynaturevista-business-pages' ); ?></span>
									<?php endif; ?>
								</td>
								<td><input type="text" readonly class="code" value="<?php echo esc_attr( '[mynaturevista id="' . (int) $id . '"]' ); ?>" onfocus="this.select()" size="28"></td>
								<td>
									<a class="button" href="<?php echo esc_url( self::action_url( 'open', array( 'to' => 'customize', 'id' => (int) $id ) ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Edit', 'mynaturevista-business-pages' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php else : ?>
					<p><?php esc_html_e( 'No widgets yet. Add your first one:', 'mynaturevista-business-pages' ); ?></p>
				<?php endif; ?>

				<?php if ( ! $offered ) : ?>
					<p class="description"><?php esc_html_e( 'Every widget of this plugin is on the site. To show one again with other settings, make a copy from "Edit".', 'mynaturevista-business-pages' ); ?></p>
				<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mynaturevista-add">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
					<input type="hidden" name="do" value="add">
					<?php wp_nonce_field( self::ACTION . '_add' ); ?>
					<label for="mynaturevista_widget" class="screen-reader-text"><?php esc_html_e( 'Widget to add', 'mynaturevista-business-pages' ); ?></label>
					<select name="mynaturevista_widget" id="mynaturevista_widget">
						<?php foreach ( $offered as $widget_id => $name ) : ?>
							<option value="<?php echo esc_attr( $widget_id ); ?>"><?php echo esc_html( $name ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php submit_button( __( 'Add widget', 'mynaturevista-business-pages' ), 'primary', 'submit', false ); ?>
				</form>
				<?php endif; ?>
			</div>
			<?php
		}

		/**
		 * The account in use and the way out.
		 *
		 * @param string $email The connected account.
		 */
		private static function render_disconnect( $email = '' ) {
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mynaturevista-disconnect">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<input type="hidden" name="do" value="disconnect">
				<?php wp_nonce_field( self::ACTION . '_disconnect' ); ?>
				<p class="description">
					<?php
					if ( $email ) {
						/* translators: %s: email address. */
						echo esc_html( sprintf( __( 'Connected as %s.', 'mynaturevista-business-pages' ), $email ) ) . ' ';
					}
					?>
					<button type="submit" class="button-link"><?php esc_html_e( 'Disconnect', 'mynaturevista-business-pages' ); ?></button>
				</p>
			</form>
			<?php
		}
	}
}
