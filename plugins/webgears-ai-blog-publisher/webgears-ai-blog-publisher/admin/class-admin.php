<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens.
 *  - Main page (page=webgears-ai-blog-publisher): tabs Overview, Topics, Links, Schedule, History.
 *  - Settings  (page=webgears-ai-blog-publisher-settings): tabs AI & Writing, Images, Help.
 * Tabs switch without a reload; the URL hash (#tab or #tab/field-id) remembers the tab.
 */
class WGBP_Admin {

	const MAIN_SLUG     = 'webgears-ai-blog-publisher';
	const SETTINGS_SLUG = 'webgears-ai-blog-publisher-settings';
	const OLD_TOPICS    = 'webgears-ai-blog-publisher-topics';
	const PRO_URL       = 'https://webgears.net/en/ai-blog-publisher/';

	/** Kept for code that still uses the 1.1.0 name. */
	const POSTS_SLUG = self::MAIN_SLUG;

	private static $main_hook     = 'toplevel_page_webgears-ai-blog-publisher';
	private static $settings_hook = '';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . WGBP_PLUGIN_BASENAME, array( __CLASS__, 'add_settings_link' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_redirects' ) );
		add_action( 'admin_post_wgbp_clean_history', array( __CLASS__, 'handle_clean_history' ) );
	}

	/**
	 * Tabs of the main page.
	 *
	 * @return array key => array( label, dashicon )
	 */
	public static function main_tabs() {
		return array(
			'overview' => array( __( 'Overview', 'webgears-ai-blog-publisher' ), 'dashicons-dashboard' ),
			'topics'   => array( __( 'Topics', 'webgears-ai-blog-publisher' ), 'dashicons-list-view' ),
			'links'    => array( __( 'Links', 'webgears-ai-blog-publisher' ), 'dashicons-admin-links' ),
			'schedule' => array( __( 'Schedule', 'webgears-ai-blog-publisher' ), 'dashicons-calendar-alt' ),
			'history'  => array( __( 'History', 'webgears-ai-blog-publisher' ), 'dashicons-backup' ),
		);
	}

	/**
	 * URL of the main page, optionally opened on a tab (and a field inside it).
	 *
	 * @param string $tab   overview | topics | links | schedule | history.
	 * @param string $focus Optional field ID to highlight.
	 * @param array  $args  Extra query args.
	 */
	public static function main_url( $tab = '', $focus = '', $args = array() ) {
		$url = add_query_arg( $args, admin_url( 'admin.php?page=' . self::MAIN_SLUG ) );
		if ( $tab ) {
			$url .= '#' . $tab . ( $focus ? '/' . $focus : '' );
		}
		return $url;
	}

	/** @deprecated 1.2.0 Use main_url(). */
	public static function posts_url( $args = array() ) {
		return self::main_url( '', '', $args );
	}

	/**
	 * URL of the Settings page. Tabs that live on the main page (e.g. 'publish' from 1.1.0)
	 * are sent there, so older links keep working.
	 *
	 * @param string $tab   ai | images | help (or rss when Pro adds it).
	 * @param string $focus Optional field ID to highlight.
	 */
	public static function settings_url( $tab = '', $focus = '' ) {
		$moved = array(
			'publish'    => 'schedule',
			'scheduling' => 'schedule',
		);
		if ( isset( $moved[ $tab ] ) || isset( self::main_tabs()[ $tab ] ) ) {
			return self::main_url( $moved[ $tab ] ?? $tab, $focus );
		}
		$url = admin_url( 'admin.php?page=' . self::SETTINGS_SLUG );
		if ( $tab ) {
			$url .= '#' . $tab . ( $focus ? '/' . $focus : '' );
		}
		return $url;
	}

	public static function pro_url() {
		return apply_filters( 'wgbp_pro_url', self::PRO_URL );
	}

	/**
	 * A URL field with a "…or pick a page" list of this site's pages under it.
	 * The list fills the field (assets/js/topics.js, .wgbp-page-pick).
	 *
	 * @param string $id    Input ID.
	 * @param string $name  Input name ('' for a field that is sent by JavaScript).
	 * @param string $value Current value.
	 */
	public static function render_page_picker( $id, $name, $value = '' ) {
		static $pages = null;
		if ( null === $pages ) {
			// WooCommerce shop and account pages are pages too.
			$pages = get_pages(
				array(
					'sort_column' => 'menu_order,post_title',
					'number'      => 200,
				)
			);
		}
		?>
		<input type="text" id="<?php echo esc_attr( $id ); ?>"<?php echo $name ? ' name="' . esc_attr( $name ) . '"' : ''; ?> value="<?php echo esc_attr( $value ); ?>" class="regular-text" placeholder="<?php echo esc_attr( home_url( '/shop/' ) ); ?>" spellcheck="false">
		<?php if ( $pages ) : ?>
		<select class="wgbp-ml-pick wgbp-page-pick" data-target="<?php echo esc_attr( $id ); ?>" aria-label="<?php echo esc_attr__( 'Pick a page', 'webgears-ai-blog-publisher' ); ?>">
			<option value=""><?php echo esc_html__( '…or pick a page', 'webgears-ai-blog-publisher' ); ?></option>
			<?php foreach ( $pages as $page ) : ?>
			<option value="<?php echo esc_url( get_permalink( $page ) ); ?>"><?php echo esc_html( $page->post_title ? $page->post_title : '#' . $page->ID ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php endif; ?>
		<?php
	}

	/**
	 * Is a written post still there?
	 *
	 * @param int $post_id Post ID from the topics or log table.
	 * @return string 'ok', 'trash', 'deleted', or '' when there is no post ID.
	 */
	public static function post_state( $post_id ) {
		$post_id = (int) $post_id;
		if ( ! $post_id ) {
			return '';
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return 'deleted';
		}
		return 'trash' === $post->post_status ? 'trash' : 'ok';
	}

	/**
	 * History tab: remove the entries whose post was deleted or moved to the trash.
	 * Only the log entries are removed; posts are never touched.
	 */
	public static function handle_clean_history() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'webgears-ai-blog-publisher' ) );
		}
		check_admin_referer( 'wgbp_clean_history' );

		global $wpdb;
		$log_table = $wpdb->prefix . 'wgbp_publish_log';
		$post_ids  = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT post_id FROM %i WHERE post_id > 0', $log_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.

		$removed = 0;
		foreach ( $post_ids as $post_id ) {
			if ( 'ok' !== self::post_state( $post_id ) ) {
				$removed += (int) $wpdb->delete( $log_table, array( 'post_id' => (int) $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			}
		}

		add_settings_error(
			'wgbp_settings',
			'wgbp_history_cleaned',
			/* translators: %d: number of removed history entries */
			sprintf( _n( '%d entry removed from the history.', '%d entries removed from the history.', $removed, 'webgears-ai-blog-publisher' ), $removed ),
			'success'
		);
		self::stash_notices();

		wp_safe_redirect( self::main_url( 'history' ) );
		exit;
	}

	/**
	 * Keep the notices of an admin-post action for the page it redirects to (one minute, per user).
	 */
	public static function stash_notices() {
		set_transient( 'wgbp_notices_' . get_current_user_id(), get_settings_errors(), MINUTE_IN_SECONDS );
	}

	/**
	 * Show the notices kept by stash_notices(). Called by the plugin pages before settings_errors().
	 */
	public static function restore_notices() {
		$key     = 'wgbp_notices_' . get_current_user_id();
		$notices = get_transient( $key );
		if ( ! is_array( $notices ) ) {
			return;
		}
		delete_transient( $key );
		foreach ( $notices as $notice ) {
			if ( isset( $notice['setting'], $notice['code'], $notice['message'] ) ) {
				add_settings_error( $notice['setting'], $notice['code'], $notice['message'], $notice['type'] ?? 'error' );
			}
		}
	}

	public static function handle_redirects() {
		if ( get_transient( 'wgbp_activation_redirect' ) ) {
			delete_transient( 'wgbp_activation_redirect' );
			if ( ! wp_doing_ajax() && ! isset( $_GET['activate-multi'] ) && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				wp_safe_redirect( self::main_url( 'overview' ) );
				exit;
			}
		}

		// The Topics page became a tab of the main page in 1.1.0. Keep old links working.
		if ( isset( $_GET['page'] ) && self::OLD_TOPICS === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wp_safe_redirect( self::main_url( 'topics' ) );
			exit;
		}
	}

	public static function register_menus() {
		self::$main_hook = add_menu_page(
			__( 'AI Blog Publisher', 'webgears-ai-blog-publisher' ),
			__( 'AI Blog Publisher', 'webgears-ai-blog-publisher' ),
			'manage_options',
			self::MAIN_SLUG,
			array( __CLASS__, 'render_main_page' ),
			'dashicons-edit-large',
			30
		);

		add_submenu_page(
			self::MAIN_SLUG,
			__( 'AI Blog Publisher', 'webgears-ai-blog-publisher' ),
			__( 'Topics', 'webgears-ai-blog-publisher' ),
			'manage_options',
			self::MAIN_SLUG,
			array( __CLASS__, 'render_main_page' )
		);

		self::$settings_hook = add_submenu_page(
			self::MAIN_SLUG,
			__( 'Settings', 'webgears-ai-blog-publisher' ),
			__( 'Settings', 'webgears-ai-blog-publisher' ),
			'manage_options',
			self::SETTINGS_SLUG,
			array( __CLASS__, 'render_settings_page' )
		);
	}

	public static function render_main_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'webgears-ai-blog-publisher' ) );
		}
		include WGBP_PLUGIN_DIR . 'admin/views/main-page.php';
	}

	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'webgears-ai-blog-publisher' ) );
		}
		include WGBP_PLUGIN_DIR . 'admin/views/settings-page.php';
	}

	/**
	 * Shared header: logo, title, the main tabs, and Help + Settings icons on the right.
	 *
	 * @param string $page   'main' or 'settings'.
	 * @param string $active Active main tab (main page only; JS updates it).
	 */
	public static function render_header( $page, $active = 'overview' ) {
		$is_pro  = WGBP_Addons::is_pro_active();
		$is_main = 'main' === $page;
		?>
		<div class="wgbp-brandhead">
			<img src="<?php echo esc_url( WGBP_PLUGIN_URL . 'assets/img/webgears-icon.png' ); ?>" alt="" width="44" height="44">
			<div class="wgbp-grow">
				<h1>
					<?php echo esc_html__( 'AI Blog Publisher', 'webgears-ai-blog-publisher' ); ?>
					<span class="wgbp-ver">v<?php echo esc_html( WGBP_VERSION ); ?></span>
					<?php if ( $is_pro ) : ?>
						<span class="wgbp-badge wgbp-badge-pro">PRO</span>
					<?php endif; ?>
				</h1>
				<p class="wgbp-lead"><?php echo esc_html__( 'Turn a list of topics into finished, illustrated blog posts — on your schedule.', 'webgears-ai-blog-publisher' ); ?></p>
			</div>
			<a class="wgbp-by" href="https://webgears.net/en/" target="_blank" rel="noopener"><?php echo esc_html_x( 'by', 'made by', 'webgears-ai-blog-publisher' ); ?> <img src="<?php echo esc_url( WGBP_PLUGIN_URL . 'assets/img/webgears-logo.png' ); ?>" alt="WebGears" height="20"></a>
		</div>

		<nav class="nav-tab-wrapper wgbp-nav">
			<?php foreach ( self::main_tabs() as $key => $tab ) : ?>
				<a href="<?php echo esc_url( $is_main ? '#' . $key : self::main_url( $key ) ); ?>"
					class="nav-tab<?php echo $is_main && $key === $active ? ' nav-tab-active' : ''; ?>"
					data-tab="<?php echo esc_attr( $key ); ?>">
					<span class="dashicons <?php echo esc_attr( $tab[1] ); ?>"></span><?php echo esc_html( $tab[0] ); ?>
				</a>
			<?php endforeach; ?>
			<span class="wgbp-nav-right">
				<a href="<?php echo esc_url( self::settings_url( 'help' ) ); ?>" class="wgbp-nav-icon" title="<?php echo esc_attr__( 'Help', 'webgears-ai-blog-publisher' ); ?>">
					<span class="dashicons dashicons-editor-help"></span><span class="wgbp-nav-icon-label"><?php echo esc_html__( 'Help', 'webgears-ai-blog-publisher' ); ?></span>
				</a>
				<a href="<?php echo esc_url( self::settings_url() ); ?>" class="wgbp-nav-icon<?php echo $is_main ? '' : ' is-active'; ?>" title="<?php echo esc_attr__( 'Settings', 'webgears-ai-blog-publisher' ); ?>">
					<span class="dashicons dashicons-admin-generic"></span><span class="wgbp-nav-icon-label"><?php echo esc_html__( 'Settings', 'webgears-ai-blog-publisher' ); ?></span>
				</a>
			</span>
		</nav>
		<?php
	}

	/**
	 * Footer of a locked Pro card in the free plugin. Free only describes what Pro adds;
	 * it never contains the Pro code itself.
	 *
	 * @param string $example One sentence with a concrete example.
	 */
	public static function render_lock_cta( $example ) {
		if ( WGBP_Addons::is_pro_active() ) {
			return;
		}
		?>
		<div class="wgbp-lock-cta">
			<span class="dashicons dashicons-lock"></span>
			<span><?php echo esc_html( $example ); ?></span>
			<a href="<?php echo esc_url( self::pro_url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html__( 'Get Pro →', 'webgears-ai-blog-publisher' ); ?></a>
		</div>
		<?php
	}

	public static function enqueue_assets( $hook ) {
		$is_main     = $hook === self::$main_hook;
		$is_settings = '' !== self::$settings_hook && $hook === self::$settings_hook;

		if ( ! $is_main && ! $is_settings ) {
			return;
		}

		wp_enqueue_style( 'wgbp-admin', WGBP_PLUGIN_URL . 'assets/css/admin.css', array( 'dashicons' ), self::asset_version( 'assets/css/admin.css' ) );
		wp_enqueue_script( 'wgbp-admin', WGBP_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery' ), self::asset_version( 'assets/js/admin.js' ), true );

		wp_localize_script(
			'wgbp-admin',
			'wgbpData',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'wgbp_nonce' ),
				'mainUrl' => self::main_url(),
				'strings' => array(
					'generating'   => __( 'Writing the post… this can take a minute.', 'webgears-ai-blog-publisher' ),
					'generated'    => __( 'Draft created.', 'webgears-ai-blog-publisher' ),
					'error'        => __( 'An error occurred. Please try again.', 'webgears-ai-blog-publisher' ),
					'confirm_del'  => __( 'Delete this topic?', 'webgears-ai-blog-publisher' ),
					/* translators: %d: number of selected topics */
					'confirm_bulk' => __( 'Delete %d selected topics?', 'webgears-ai-blog-publisher' ),
					'select_some'  => __( 'Select at least one topic first.', 'webgears-ai-blog-publisher' ),
					'view_post'    => __( 'View', 'webgears-ai-blog-publisher' ),
					'edit_post'    => __( 'Edit draft', 'webgears-ai-blog-publisher' ),
					'used'         => __( 'Written', 'webgears-ai-blog-publisher' ),
					'failed'       => __( 'Failed', 'webgears-ai-blog-publisher' ),
					'no_topics'    => __( 'Enter at least one topic.', 'webgears-ai-blog-publisher' ),
					'waiting'      => __( 'Waiting for the current post…', 'webgears-ai-blog-publisher' ),
					'show'         => __( 'Show', 'webgears-ai-blog-publisher' ),
					'hide'         => __( 'Hide', 'webgears-ai-blog-publisher' ),
					'unsaved'      => __( 'You have unsaved changes', 'webgears-ai-blog-publisher' ),
					'url_own_site' => __( 'Use a page of your own site.', 'webgears-ai-blog-publisher' ),
				),
				'ownHosts' => WGBP_Main_Link::own_hosts(),
			)
		);

		if ( $is_settings ) {
			wp_enqueue_script( 'wgbp-settings', WGBP_PLUGIN_URL . 'assets/js/settings.js', array( 'jquery', 'wgbp-admin' ), self::asset_version( 'assets/js/settings.js' ), true );
		}
		if ( $is_main ) {
			wp_enqueue_script( 'wgbp-main', WGBP_PLUGIN_URL . 'assets/js/topics.js', array( 'jquery', 'wgbp-admin' ), self::asset_version( 'assets/js/topics.js' ), true );
		}
	}

	/**
	 * Version for a CSS/JS file: the plugin version plus the file's change time, so the
	 * browser loads the new file after every update, even when the version number is the same.
	 *
	 * @param string $file Path relative to the plugin folder.
	 * @return string
	 */
	public static function asset_version( $file ) {
		$time = @filemtime( WGBP_PLUGIN_DIR . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return $time ? WGBP_VERSION . '.' . $time : WGBP_VERSION;
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function add_settings_link( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( self::settings_url() ) . '">' . esc_html__( 'Settings', 'webgears-ai-blog-publisher' ) . '</a>'
		);
		return $links;
	}
}
