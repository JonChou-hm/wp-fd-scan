<?php
/**
 * "Add images with TagDuck" submenu: the page that hosts the Import app.
 *
 * @package TagDuck
 */

namespace TagDuck\Admin;

use TagDuck\Access;

defined( 'ABSPATH' ) || exit;

/**
 * Submenu between the main TagDuck page and Settings. Needs `tagduck_use` and `upload_files`.
 */
class ImportPage {

	public const SLUG = 'tagduck-import';

	/*
	 * The Media entry is labelled "Add with TagDuck" on purpose (that menu is narrow and "images" is implied there);
	 * the page title, the TagDuck submenu, buttons and nudges keep label().
	 */

	/**
	 * Hook suffixes of the page (one per menu it is added to: TagDuck and Media).
	 *
	 * @var list<string>
	 */
	private array $hooks = array();

	/**
	 * Whether the compiled app was found.
	 *
	 * @var bool
	 */
	private bool $built = true;

	/**
	 * Hooks. Priority 9 keeps the order: TagDuck page (8 → menu at 9), this page, then Settings.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 9 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'parent_file', array( $this, 'filter_parent_file' ) );
		add_filter( 'submenu_file', array( $this, 'filter_submenu_file' ) );
	}

	/**
	 * Name of the import entry point everywhere it appears (submenu, page title, buttons, links).
	 *
	 * @return string
	 */
	public static function label(): string {
		return __( 'Add images with TagDuck', 'tagduck' );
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
	 * Adds the submenu under TagDuck and a second entry under Media, directly below "Add New Media File". Both
	 * entries share the slug and the callback, so there is one page; WordPress links the Media one as
	 * `upload.php?page=tagduck-import`.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}
		$this->hooks = array();
		$hook        = add_submenu_page(
			QueuePage::SLUG,
			self::label(),
			self::label(),
			Access::CAP,
			self::SLUG,
			array( $this, 'render' )
		);
		if ( is_string( $hook ) && '' !== $hook ) {
			$this->hooks[] = $hook;
		}

		global $submenu;
		$media_hook = add_submenu_page(
			'upload.php',
			self::label(),
			__( 'Add with TagDuck', 'tagduck' ),
			Access::CAP,
			self::SLUG,
			array( $this, 'render' ),
			self::position_after_add_new( is_array( $submenu ) && isset( $submenu['upload.php'] ) && is_array( $submenu['upload.php'] ) ? $submenu['upload.php'] : array() )
		);
		if ( is_string( $media_hook ) && '' !== $media_hook ) {
			$this->hooks[] = $media_hook;
		}
	}

	/**
	 * Insert position that puts an item directly below "Add New Media File" (`media-new.php`).
	 *
	 * @param array<int|string,mixed> $items Items of the Media submenu (`[ title, capability, slug, ... ]` each).
	 * @return int|null Index to insert at; null (append) when that item is not there.
	 */
	public static function position_after_add_new( array $items ): ?int {
		$index = 0;
		foreach ( $items as $item ) {
			++$index;
			if ( is_array( $item ) && isset( $item[2] ) && 'media-new.php' === $item[2] ) {
				return $index;
			}
		}

		return null;
	}

	/**
	 * Whether the current screen is this page (either menu).
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return bool
	 */
	private function is_this_page( string $hook_suffix ): bool {
		return '' !== $hook_suffix && in_array( $hook_suffix, $this->hooks, true );
	}

	/**
	 * Which top-level menu is open on this page: Media when the page was opened from Media
	 * (`upload.php?page=tagduck-import`), TagDuck otherwise (`admin.php?page=tagduck-import`).
	 * WordPress alone would pick the first menu that lists the slug (Media) in both cases.
	 *
	 * @param string $parent_file Parent file WordPress resolved.
	 * @param string $pagenow     Script of the request (`admin.php`, `upload.php`).
	 * @param string $plugin_page The `page` query value.
	 * @return string
	 */
	public static function resolve_parent_file( string $parent_file, string $pagenow, string $plugin_page ): string {
		if ( self::SLUG !== $plugin_page ) {
			return $parent_file;
		}

		return 'upload.php' === $pagenow ? 'upload.php' : QueuePage::SLUG;
	}

	/**
	 * `parent_file` filter.
	 *
	 * @param mixed $parent_file Parent file.
	 * @return mixed
	 */
	public function filter_parent_file( $parent_file ) {
		global $pagenow, $plugin_page;
		if ( ! is_string( $parent_file ) || ! is_string( $pagenow ) || ! is_string( $plugin_page ) ) {
			return $parent_file;
		}

		return self::resolve_parent_file( $parent_file, $pagenow, $plugin_page );
	}

	/**
	 * `submenu_file` filter: the item of the open menu is current (never "Library" or another TagDuck page).
	 *
	 * @param mixed $submenu_file Submenu file.
	 * @return mixed
	 */
	public function filter_submenu_file( $submenu_file ) {
		global $plugin_page;

		return is_string( $plugin_page ) && self::SLUG === $plugin_page ? self::SLUG : $submenu_file;
	}

	/**
	 * Loads the Import app on this page only (opened from either menu).
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( ! $this->is_this_page( $hook_suffix ) || ! current_user_can( Access::CAP ) || ! current_user_can( 'upload_files' ) ) {
			return;
		}
		wp_enqueue_style( 'tagduck-admin', TAGDUCK_URL . 'assets/css/admin.css', array(), TAGDUCK_VERSION );
		wp_enqueue_style( 'tagduck-filename-builder', TAGDUCK_URL . 'assets/css/filename-builder.css', array(), TAGDUCK_VERSION );
		// The shared admin styles (header, tabs, tiles, pagination) are shared by the Review and Import bundles, so webpack
		// emits them once, in `style-index.css`; the Import bundle's own sheet only holds its additions.
		$deps   = array( 'wp-components' );
		$shared = TAGDUCK_DIR . 'build/style-index.css';
		if ( is_readable( $shared ) ) {
			wp_enqueue_style( 'tagduck-shared', TAGDUCK_URL . 'build/style-index.css', array( 'wp-components' ), (string) filemtime( $shared ) );
			$deps[] = 'tagduck-shared';
		}
		$this->built = Assets::enqueue( 'import', $deps );
	}

	/**
	 * Renders the mount point.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( Access::CAP ) || ! current_user_can( 'upload_files' ) ) {
			return;
		}
		?>
		<div class="wrap tagduck-wrap">
			<div id="tagduck-import" class="tagduck-app">
				<noscript><p><?php esc_html_e( 'TagDuck needs JavaScript to import photos.', 'tagduck' ); ?></p></noscript>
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
