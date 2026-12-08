<?php
/**
 * TagDuck top-level menu and the page that hosts the React admin (Review screen).
 *
 * @package TagDuck
 */

namespace TagDuck\Admin;

use TagDuck\Access;

defined( 'ABSPATH' ) || exit;

/**
 * Owns the top-level "TagDuck" menu (capability Access::CAP). The
 * "Settings" submenu is added by SettingsPage (capability `manage_options`).
 */
class QueuePage {

	public const SLUG = 'tagduck';

	/**
	 * Hook suffix of the page (set when the menu is added).
	 *
	 * @var string
	 */
	private string $hook = '';

	/**
	 * Whether the compiled app was found when the page was prepared.
	 *
	 * @var bool
	 */
	private bool $built = true;

	/**
	 * Hooks. The menu is added before the submenus (priority 9 < 10).
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 9 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * URL of the page.
	 *
	 * @return string
	 */
	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	/**
	 * URL of the Review view.
	 *
	 * @return string
	 */
	public static function review_url(): string {
		return add_query_arg( 'view', 'review', self::url() );
	}

	/**
	 * Menu icon: the monochrome duck (assets/images/menu-icon.svg) as a base64 SVG data URI, which WordPress
	 * recolours for every admin colour scheme and the hover/current states (wp-admin svg-painter rewrites the
	 * `fill` attributes, so the file must keep plain `fill="…"` attributes). Read once and cached.
	 *
	 * @return string Data URI, or the `dashicons-tag` icon when the file cannot be read.
	 */
	public static function menu_icon(): string {
		static $icon = null;
		if ( null === $icon ) {
			$icon = 'dashicons-tag';
			$file = TAGDUCK_DIR . 'assets/images/menu-icon.svg';
			if ( is_readable( $file ) ) {
				$svg = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file, not a remote URL.
				if ( is_string( $svg ) && '' !== trim( $svg ) ) {
					$icon = 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- WordPress requires a base64 SVG data URI for menu icons.
				}
			}
		}

		return $icon;
	}

	/**
	 * Adds the top-level menu.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		$hook       = add_menu_page(
			__( 'TagDuck', 'tagduck' ),
			__( 'TagDuck', 'tagduck' ),
			Access::CAP,
			self::SLUG,
			array( $this, 'render' ),
			self::menu_icon(),
			81
		);
		$this->hook = $hook;
	}

	/**
	 * Loads the React app on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( '' === $this->hook || $hook_suffix !== $this->hook || ! current_user_can( Access::CAP ) ) {
			return;
		}
		wp_enqueue_style( 'tagduck-admin', TAGDUCK_URL . 'assets/css/admin.css', array(), TAGDUCK_VERSION );
		$this->built = Assets::enqueue( 'index', array( 'wp-components' ) );
	}

	/**
	 * Renders the mount point for the React app (everything else is drawn by it). Contains
	 * nothing sensitive: no key, and key problems are only described to users who may manage settings.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( Access::CAP ) ) {
			return;
		}
		?>
		<div class="wrap tagduck-wrap">
			<div id="tagduck-app" class="tagduck-app">
				<noscript><p><?php esc_html_e( 'TagDuck needs JavaScript to review suggestions.', 'tagduck' ); ?></p></noscript>
				<?php if ( ! $this->built ) : ?>
					<div class="notice notice-error inline"><p>
						<?php
						echo esc_html(
							current_user_can( 'manage_options' )
								? __( 'The TagDuck admin files are missing from this installation (build/). Reinstall the plugin, or run "npm run build" in a development checkout.', 'tagduck' )
								: __( 'TagDuck is not available right now. Ask a site administrator.', 'tagduck' )
						);
						?>
					</p></div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
