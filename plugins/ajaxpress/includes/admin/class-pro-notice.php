<?php
/**
 * AjaxPress Pro migration notice.
 *
 * Pro features are moving out of this plugin into AjaxPress Pro. Until
 * AjaxPress 2.4.4 they still run from here, so nothing breaks in the meantime;
 * this notice asks licensed sites to install Pro before then, and gives them a
 * one-click download of it tied to their own license.
 *
 * Shown to administrators of sites with an active license while AjaxPress Pro
 * is not running. If it is installed but inactive, the notice asks to activate
 * it instead of downloading it. Gone as soon as Pro is active. Dismissible; a dismissed notice
 * returns once in the final week before 2.4.4.
 *
 * Two faces, one set of rules: a standard WordPress notice on the Dashboard and
 * Plugins screens, and a banner inside the AjaxPress settings app, which gets
 * the same data through ajaxpress_admin_vars.pro_notice (see app_data()).
 *
 * The download only happens when the admin clicks it: the plugin asks PackEdge
 * for the current AjaxPress Pro package for this license and hands the browser
 * the file. It never installs anything itself.
 *
 * @package AjaxPress
 */

namespace AjaxPress\Admin;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

if ( ! class_exists( __NAMESPACE__ . '\\Pro_Notice' ) ) {

	/**
	 * AjaxPress Pro migration notice.
	 */
	class Pro_Notice {

		/**
		 * AjaxPress 2.4.4, which no longer carries the Pro features, ships on this date.
		 */
		const CUTOFF_DATE = '2026-10-15';

		const PRO_FILE     = 'ajaxpress-pro/ajaxpress-pro.php';
		const PRO_SLUG     = 'ajaxpress-pro';
		const DISMISS_META = 'ajaxpress_pro_notice_dismissed';
		const ACCOUNT_URL  = 'https://arraystory.com/account/';

		/**
		 * Constructor.
		 */
		public function __construct() {
			add_action( 'admin_notices', array( $this, 'maybe_render' ) );
			add_action( 'admin_post_ajaxpress_download_pro', array( $this, 'download' ) );
			add_action( 'admin_post_ajaxpress_dismiss_pro_notice', array( $this, 'dismiss' ) );
			add_action( 'rest_api_init', array( $this, 'register_route' ) );
		}

		/**
		 * Whether the site holds an active license.
		 *
		 * @return bool
		 */
		public static function has_active_license(): bool {
			$license = get_option( 'ajaxpress_license', array() );
			return ! empty( $license['key'] ) && 'active' === ( isset( $license['status'] ) ? $license['status'] : '' );
		}

		/**
		 * Whether the notice applies to this site at all, whatever the screen.
		 *
		 * @return bool
		 */
		public static function is_needed(): bool {
			// AjaxPress Pro announces itself when it is running.
			return self::is_bridge_version() && ! apply_filters( 'ajaxpress_pro_active', false ) && self::has_active_license();
		}

		/**
		 * Whether this AjaxPress still carries the Pro features, so the notice
		 * belongs to it: before 2.4.4, which removes them.
		 *
		 * @param string|null $version AjaxPress version; the running one by default.
		 * @return bool
		 */
		public static function is_bridge_version( $version = null ): bool {
			$version = null === $version ? ( defined( 'AJAXPRESS_VERSION' ) ? AJAXPRESS_VERSION : '0' ) : $version;
			return version_compare( $version, '2.4.4', '<' );
		}

		/**
		 * Whether this user should see the notice, on whichever screen.
		 *
		 * @return bool
		 */
		public static function is_visible_for_user(): bool {
			if ( ! self::is_needed() || ! current_user_can( 'manage_options' ) ) {
				return false;
			}

			$dismissed = (int) get_user_meta( get_current_user_id(), self::DISMISS_META, true );
			if ( ! $dismissed ) {
				return true;
			}

			// A dismissal made before the final week does not cover the final week.
			$final_week = strtotime( self::CUTOFF_DATE . ' 00:00:00 UTC' ) - WEEK_IN_SECONDS;
			return time() >= $final_week && $dismissed < $final_week;
		}

		/**
		 * Whether the WordPress notice shows on this request: Dashboard and
		 * Plugins only. The AjaxPress settings app shows its own banner.
		 *
		 * @return bool
		 */
		public function should_show(): bool {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
				return false;
			}

			return self::is_visible_for_user();
		}

		/**
		 * What the settings app needs to render its banner, or null to render none.
		 *
		 * @return array|null
		 */
		public static function app_data() {
			if ( ! self::is_visible_for_user() ) {
				return null;
			}

			$action = self::action();

			return array(
				'installed'    => $action['installed'],
				'action_url'   => $action['url'],
				'action_label' => $action['label'],
				'steps'        => $action['steps'],
				'cutoff'       => self::cutoff_label(),
				'account_url'  => self::ACCOUNT_URL,
				'failed'       => self::download_failed(),
			);
		}

		/**
		 * The one thing to do next: download Pro, or activate it if it is already here.
		 *
		 * @return array { installed: bool, url: string, label: string, steps: string }
		 */
		private static function action(): array {
			if ( file_exists( WP_PLUGIN_DIR . '/' . self::PRO_FILE ) ) {
				return array(
					'installed' => true,
					// Built unescaped (wp_nonce_url() returns &amp;): the settings app
					// uses it as a raw URL, and the notice escapes it on output.
					'url'       => add_query_arg( '_wpnonce', wp_create_nonce( 'activate-plugin_' . self::PRO_FILE ), self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( self::PRO_FILE ) ) ),
					'label'     => __( 'Activate AjaxPress Pro', 'ajaxpress' ),
					'steps'     => __( 'AjaxPress Pro is already installed. Activate it and you are done: your license and settings carry over.', 'ajaxpress' ),
				);
			}

			return array(
				'installed' => false,
				'url'       => add_query_arg( '_wpnonce', wp_create_nonce( 'ajaxpress_download_pro' ), admin_url( 'admin-post.php?action=ajaxpress_download_pro' ) ),
				'label'     => __( 'Download AjaxPress Pro', 'ajaxpress' ),
				'steps'     => __( 'Download it, then go to Plugins → Add New → Upload Plugin and activate it. Your license and settings carry over, with nothing to enter.', 'ajaxpress' ),
			);
		}

		/**
		 * Whether the page was reached from a download that could not start.
		 *
		 * @return bool
		 */
		private static function download_failed(): bool {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag set by our own redirect.
			return isset( $_GET['ajaxpress_pro_download'] ) && 'failed' === sanitize_key( wp_unslash( $_GET['ajaxpress_pro_download'] ) );
		}

		/**
		 * The cutoff date, in the site's date format.
		 *
		 * @return string
		 */
		private static function cutoff_label(): string {
			return date_i18n( get_option( 'date_format', 'F j, Y' ), strtotime( self::CUTOFF_DATE . ' 12:00:00 UTC' ) );
		}

		/**
		 * Render the notice.
		 *
		 * @return void
		 */
		public function maybe_render(): void {
			if ( ! $this->should_show() ) {
				return;
			}

			$action  = self::action();
			$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=ajaxpress_dismiss_pro_notice' ), 'ajaxpress_dismiss_pro_notice' );
			?>
			<div class="notice notice-warning ajaxpress-pro-notice" style="padding: 12px 14px;">
				<p style="margin: 0 0 6px; font-size: 14px;">
					<strong><?php esc_html_e( 'Install AjaxPress Pro to keep your Pro features', 'ajaxpress' ); ?></strong>
				</p>
				<p style="margin: 0 0 6px;">
					<?php
					printf(
						/* translators: %s: date AjaxPress 2.4.4 is released. */
						esc_html__( 'From AjaxPress 2.4.4, releasing on %s, Pro features need the separate AjaxPress Pro plugin, installed and activated. Until then they keep working here as they do now.', 'ajaxpress' ),
						'<strong>' . esc_html( self::cutoff_label() ) . '</strong>'
					);
					?>
				</p>
				<p style="margin: 0 0 10px;"><?php echo esc_html( $action['steps'] ); ?></p>
				<?php if ( self::download_failed() ) : ?>
					<p style="margin: 0 0 10px; color: #b32d2e;">
						<?php
						printf(
							/* translators: %s: link to the ArrayStory account page. */
							esc_html__( 'The download could not be started. Get AjaxPress Pro from your account at %s, or contact support.', 'ajaxpress' ),
							'<a href="' . esc_url( self::ACCOUNT_URL ) . '" target="_blank" rel="noopener noreferrer">arraystory.com/account</a>'
						);
						?>
					</p>
				<?php endif; ?>
				<p style="margin: 0;">
					<a class="button button-primary" href="<?php echo esc_url( $action['url'] ); ?>"><?php echo esc_html( $action['label'] ); ?></a>
					<a class="button-link" style="margin-left: 12px;" href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Remind me later', 'ajaxpress' ); ?></a>
				</p>
			</div>
			<?php
		}

		/**
		 * Send the browser to this license's AjaxPress Pro download.
		 *
		 * PackEdge only serves the package to an active license, and names the
		 * current release, so the link never goes stale.
		 *
		 * @return void
		 */
		public function download(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'ajaxpress' ), 403 );
			}
			check_admin_referer( 'ajaxpress_download_pro' );

			$license = get_option( 'ajaxpress_license', array() );
			$package = '';

			if ( ! empty( $license['key'] ) ) {
				$response = wp_remote_get(
					add_query_arg(
						array(
							'slug'        => self::PRO_SLUG,
							'license_key' => $license['key'],
							'site'        => site_url(),
						),
						AJAXPRESS_PACKEDGE_API . '/public/v1/wp/update-check'
					),
					array(
						'timeout' => 10,
						'headers' => array( 'X-Public-Key' => AJAXPRESS_PACKEDGE_LICENSE_KEY ),
					)
				);

				if ( ! is_wp_error( $response ) ) {
					$data    = json_decode( wp_remote_retrieve_body( $response ), true );
					$package = is_array( $data ) && ! empty( $data['package'] ) ? (string) $data['package'] : '';
				}
			}

			if ( '' === $package ) {
				$back = wp_get_referer() ? wp_get_referer() : admin_url();
				wp_safe_redirect( add_query_arg( 'ajaxpress_pro_download', 'failed', $back ) );
				exit;
			}

			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- PackEdge's download host, returned by PackEdge itself.
			wp_redirect( $package );
			exit;
		}

		/**
		 * REST route the settings app dismisses its banner through, so the app
		 * does not have to reload.
		 *
		 * @return void
		 */
		public function register_route(): void {
			register_rest_route(
				'ajaxpress',
				'pro-notice/dismiss',
				array(
					'methods'             => 'POST',
					'permission_callback' => function () {
						return current_user_can( 'manage_options' );
					},
					'callback'            => function () {
						update_user_meta( get_current_user_id(), self::DISMISS_META, time() );
						return rest_ensure_response( array( 'success' => true ) );
					},
				)
			);
		}

		/**
		 * Hide the notice for this user.
		 *
		 * @return void
		 */
		public function dismiss(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'ajaxpress' ), 403 );
			}
			check_admin_referer( 'ajaxpress_dismiss_pro_notice' );

			update_user_meta( get_current_user_id(), self::DISMISS_META, time() );

			wp_safe_redirect( remove_query_arg( 'ajaxpress_pro_download', wp_get_referer() ? wp_get_referer() : admin_url() ) );
			exit;
		}
	}

	new Pro_Notice();
}
