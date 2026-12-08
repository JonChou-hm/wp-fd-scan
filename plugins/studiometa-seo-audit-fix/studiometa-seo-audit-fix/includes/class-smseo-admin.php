<?php
/**
 * Admin screens and asset loading.
 *
 * Islands, not a single-page app. The shell and every tab are server-rendered
 * PHP — fast first paint, WordPress escaping, WordPress i18n — and only the
 * five genuinely stateful views become components:
 *
 *   audit-table     virtualised, filterable, hundreds of rows
 *   diff-viewer     word-level before/after with an apply button
 *   fix-queue       batch selection and drip scheduling
 *   aeo-radar       citation share over time
 *   editor-sidebar  the pre-publish gate
 *
 * preact/compat is aliased in webpack.config.js, so the framework costs about
 * 4 KB rather than the 140 KB of react + react-dom. The rest of the admin ships
 * no JavaScript framework at all.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Admin {

	const MENU_SLUG = 'smseo';

	/** User meta holding the chosen view: 'simple' or 'full'. */
	const MODE_META = 'smseo_mode';

	/** Screens the simple view leaves out of the menu. They stay one click away from the tasks that use them. */
	const FULL_VIEW_TABS = array( 'improve', 'audit', 'aeo', 'multilingual' );

	/** @var SMSEO_Plugin */
	private $plugin;

	public function __construct( SMSEO_Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Where every Upgrade button goes: the plans on the License tab.
	 *
	 * Not the public pricing page. Buying there issues a new license key,
	 * while buying here upgrades the license this site already uses.
	 *
	 * @param bool $anchor Jump to the plans; off for Stripe return addresses.
	 */
	public static function upgrade_url( $anchor = true ) {
		$url = add_query_arg( array( 'page' => self::MENU_SLUG, 'tab' => 'license' ), admin_url( 'admin.php' ) );
		return $anchor ? $url . '#smseo-plans' : $url;
	}

	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'maybe_switch_mode' ) );
		add_action( 'admin_init', array( $this, 'maybe_hide_voice_card' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor' ) );
		add_filter( 'plugin_action_links_' . SMSEO_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * The view this administrator uses.
	 *
	 * Simple shows what to do and nothing else: Dashboard, Tasks, Settings. Full
	 * shows every screen. A view preference, chosen per person and open to everyone. Until someone
	 * chooses, a site that has already been used (an audit has run, or a change was applied) or is
	 * not connected yet shows the full menu; a newly connected site starts simple.
	 */
	public static function mode() {
		$saved = get_user_meta( get_current_user_id(), self::MODE_META, true );
		if ( in_array( $saved, array( 'simple', 'full' ), true ) ) {
			return $saved;
		}
		$used = ! SMSEO_License::is_connected() || '' !== (string) get_option( 'smseo_last_job_id', '' ) || (bool) SMSEO_DB::recent_applied( 1 );
		return $used ? 'full' : 'simple';
	}

	/**
	 * What is connected to the search engines, for the Dashboard's setup card
	 * and the Connect screen.
	 *
	 * @return array{gsc_ready:bool,gsc_done:bool,bing_done:bool,bing_oauth:array,push_done:bool,needs_setup:bool}
	 */
	public static function setup_state() {
		$status = SMSEO_Plugin::get_instance()->api->get( '/oauth/google/status' );
		$data   = $status['ok'] ? $status['data'] : array();
		$ready  = ! empty( $data['available'] ) && (int) ( $data['limit'] ?? 0 ) > 0;
		$done   = ! empty(
			array_filter(
				(array) ( $data['connections'] ?? array() ),
				function ( $c ) {
					return isset( $c['status'] ) && 'connected' === $c['status'];
				}
			)
		);
		$bing   = SMSEO_Bing::connected();
		$push   = (bool) get_option( 'smseo_indexnow', 0 );
		return array(
			'gsc_ready'   => $ready,
			'gsc_done'    => $done,
			'bing_done'   => $bing,
			'bing_oauth'  => $bing ? array( 'available' => false, 'connected' => true ) : SMSEO_Bing::oauth_status(),
			'push_done'   => $push,
			'needs_setup' => ( $ready && ! $done ) || ! $bing || ! $push,
		);
	}

	/** The link that switches to a view, with its nonce. */
	public static function mode_url( $mode, $tab = 'dashboard' ) {
		return wp_nonce_url(
			add_query_arg(
				array( 'page' => self::MENU_SLUG, 'tab' => $tab, 'smseo_mode' => $mode ),
				admin_url( 'admin.php' )
			),
			'smseo_mode'
		);
	}

	/** Save the choice, then come back to the same screen without the switch in the address. */
	public function maybe_switch_mode() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified just below, with the capability.
		if ( empty( $_GET['smseo_mode'] ) || ! isset( $_GET['page'] ) || self::MENU_SLUG !== $_GET['page'] ) {
			return;
		}
		$mode  = sanitize_key( wp_unslash( $_GET['smseo_mode'] ) );
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		$tab   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard';
		// phpcs:enable
		if ( ! in_array( $mode, array( 'simple', 'full' ), true ) || ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, 'smseo_mode' ) ) {
			return;
		}
		update_user_meta( get_current_user_id(), self::MODE_META, $mode );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=' . $tab ) );
		exit;
	}

	/** User meta: this administrator closed the Voice AI card. */
	const VOICE_CARD_META = 'smseo_hide_voice_card';

	/** Whether the Dashboard shows the Voice AI card to this administrator. */
	public static function show_voice_card() {
		if ( get_user_meta( get_current_user_id(), self::VOICE_CARD_META, true ) ) {
			return false;
		}
		// Installed already, active or not: nothing to tell them.
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( 0 === strpos( $file, 'studiometa-voice-ai/' ) ) {
				return false;
			}
		}
		return true;
	}

	public static function hide_voice_card_url() {
		return wp_nonce_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&smseo_hide_voice=1' ), 'smseo_hide_voice' );
	}

	/** "Hide" on the Voice AI card: remembered for this administrator. */
	public function maybe_hide_voice_card() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified just below.
		if ( empty( $_GET['smseo_hide_voice'] ) || ! isset( $_GET['page'] ) || self::MENU_SLUG !== $_GET['page'] ) {
			return;
		}
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		// phpcs:enable
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, 'smseo_hide_voice' ) ) {
			return;
		}
		update_user_meta( get_current_user_id(), self::VOICE_CARD_META, 1 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG ) );
		exit;
	}

	public function add_menu() {
		add_menu_page(
			__( 'SEO Audit & Fix', 'studiometa-seo-audit-fix' ),
			__( 'SEO Audit & Fix', 'studiometa-seo-audit-fix' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render' ),
			'dashicons-chart-line',
			58
		);
	}

	public function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ) . '">' .
				esc_html__( 'Dashboard', 'studiometa-seo-audit-fix' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Tabs, in the order they appear in the sidebar.
	 *
	 * Languages is left out on a site in one language: the tab only said
	 * "only one language was detected", a menu item with nothing to do.
	 *
	 * Fixes and Links are not in the menu ('hidden'): Tasks lists what is
	 * waiting on them and opens them. They are still screens of their own, so
	 * a link to tab=fixes keeps working.
	 */
	public function tabs() {
		$tabs = array(
			'dashboard'    => array( 'label' => __( 'Dashboard', 'studiometa-seo-audit-fix' ), 'icon' => 'chart' ),
			'tasks'        => array( 'label' => __( 'Tasks', 'studiometa-seo-audit-fix' ), 'icon' => 'check' ),
			'improve'      => array( 'label' => __( 'Improve', 'studiometa-seo-audit-fix' ), 'icon' => 'route' ),
			'audit'        => array( 'label' => __( 'Audit', 'studiometa-seo-audit-fix' ), 'icon' => 'list' ),
			'fixes'        => array( 'label' => __( 'Fixes', 'studiometa-seo-audit-fix' ), 'icon' => 'wand', 'hidden' => true ),
			'aeo'          => array( 'label' => __( 'AI Visibility', 'studiometa-seo-audit-fix' ), 'icon' => 'sparkle' ),
			'multilingual' => array( 'label' => __( 'Languages', 'studiometa-seo-audit-fix' ), 'icon' => 'globe' ),
			'links'        => array( 'label' => __( 'Links', 'studiometa-seo-audit-fix' ), 'icon' => 'link', 'hidden' => true ),
			'settings'     => array( 'label' => __( 'Settings', 'studiometa-seo-audit-fix' ), 'icon' => 'gear' ),
			'license'      => array( 'label' => __( 'License', 'studiometa-seo-audit-fix' ), 'icon' => 'key' ),
			// Opened once, right after "Start free"; the Dashboard's setup card does the same later.
			'connect'      => array( 'label' => __( 'Connect Google and Microsoft', 'studiometa-seo-audit-fix' ), 'icon' => 'link', 'hidden' => true ),
		);
		if ( count( SMSEO_I18n::site_locales() ) < 2 ) {
			unset( $tabs['multilingual'] );
		}
		// The simple view: the same screens, out of the menu. A tab that is
		// hidden still opens (from a task's button, or an old link) and shows
		// the way back to Tasks.
		if ( 'simple' === self::mode() ) {
			// The screen being shown stays in the menu, highlighted: opened from
			// a Dashboard button, Improve had no menu item at all, so the menu
			// gave no sign of where the user was (studiometa.io, 2026-11-19).
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch.
			$smseo_open = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
			foreach ( self::FULL_VIEW_TABS as $slug ) {
				if ( isset( $tabs[ $slug ] ) && $slug !== $smseo_open ) {
					$tabs[ $slug ]['hidden'] = true;
				}
			}
		}
		return $tabs;
	}

	public function current_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		if ( '' === $tab ) {
			// Where the menu item lands. Before the site is connected that is the
			// screen that connects it; every other screen opens from its own link.
			return SMSEO_License::is_connected() ? 'dashboard' : 'license';
		}
		return array_key_exists( $tab, $this->tabs() ) ? $tab : 'dashboard';
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'studiometa-seo-audit-fix' ) );
		}

		// Every screen opens, connected or not. What runs on this site works
		// either way; a part that shows the service's results says so and links
		// to the License screen (smseo_connect_notice).
		$tab = $this->current_tab();

		$plugin = $this->plugin;
		// allow_remote=false: an admin page render must never block on the
		// network. A cold cache renders a skeleton and warms itself.
		// The one exception is the return from Stripe: the cached plan is stale
		// by definition, and the sidebar is drawn before the License view.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag on Stripe's return address.
		$paid   = 'license' === $tab && isset( $_GET['checkout'] ) && 'done' === sanitize_key( wp_unslash( $_GET['checkout'] ) );
		$quota  = $plugin->license->quota( $paid, $paid );
		$tabs   = $this->tabs();

		include SMSEO_PATH . 'admin/views/layout.php';
	}

	/**
	 * Cache-busting version for a hand-written asset.
	 *
	 * These were versioned with SMSEO_VERSION, which does not change between
	 * updates of the same release, so browsers kept serving the old admin.js
	 * after a fix was deployed: the new Search Console button did nothing on
	 * studiometa.io until a hard reload. The file's own modification time
	 * changes whenever the file does.
	 */
	private static function asset_version( $relative ) {
		$mtime = @filemtime( SMSEO_PATH . $relative );
		return $mtime ? SMSEO_VERSION . '.' . $mtime : SMSEO_VERSION;
	}

	public function enqueue( $hook ) {
		if ( false === strpos( (string) $hook, self::MENU_SLUG ) ) {
			return;
		}

		wp_enqueue_style(
			'smseo-admin',
			SMSEO_URL . 'assets/css/admin.css',
			array(),
			self::asset_version( 'assets/css/admin.css' )
		);

		$tab = $this->current_tab();

		// Only the tab being viewed loads its island. Shipping all five on
		// every screen would undo the reason for using islands at all.
		$island = $this->island_for_tab( $tab );
		if ( $island ) {
			$this->enqueue_island( $island );
		}

		wp_enqueue_script(
			'smseo-admin',
			SMSEO_URL . 'assets/js/admin.js',
			array(),
			self::asset_version( 'assets/js/admin.js' ),
			true
		);

		wp_localize_script( 'smseo-admin', 'smseoAdmin', $this->script_data() );
	}

	private function island_for_tab( $tab ) {
		$map = array(
			'improve' => 'improve-pipeline',
			'tasks'   => 'tasks-board',
			'audit'   => 'audit-table',
			'fixes'   => 'fix-queue',
			'aeo'     => 'aeo-radar',
		);
		return isset( $map[ $tab ] ) ? $map[ $tab ] : null;
	}

	/**
	 * Enqueue a built island.
	 *
	 * @wordpress/scripts emits an index.asset.php next to each bundle carrying
	 * its dependency array and a content hash. Reading it means the dependency
	 * list and the cache-busting version are never wrong, which is the thing
	 * hand-maintained enqueues always eventually get wrong.
	 */
	private function enqueue_island( $name ) {
		$asset_file = SMSEO_PATH . 'assets/build/' . $name . '.asset.php';
		$script_url = SMSEO_URL . 'assets/build/' . $name . '.js';

		if ( ! file_exists( $asset_file ) ) {
			// The build was not run. Say so in the console rather than failing
			// with an empty panel and no explanation.
			wp_add_inline_script(
				'smseo-admin',
				'console.warn("SEO Audit & Fix: assets/build is missing. Run `npm run build` in the plugin directory.");'
			);
			return;
		}

		$asset = include $asset_file;
		wp_enqueue_script(
			'smseo-' . $name,
			$script_url,
			isset( $asset['dependencies'] ) ? $asset['dependencies'] : array(),
			isset( $asset['version'] ) ? $asset['version'] : SMSEO_VERSION,
			true
		);
		wp_localize_script( 'smseo-' . $name, 'smseoAdmin', $this->script_data() );

		$style = SMSEO_PATH . 'assets/build/' . $name . '.css';
		if ( file_exists( $style ) ) {
			wp_enqueue_style( 'smseo-' . $name, SMSEO_URL . 'assets/build/' . $name . '.css', array( 'smseo-admin' ), self::asset_version( 'assets/build/' . $name . '.css' ) );
		}
	}

	public function enqueue_editor() {
		if ( ! SMSEO_Gate::is_enabled() ) {
			return;
		}
		$post = get_post();
		if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		$asset_file = SMSEO_PATH . 'assets/build/editor-sidebar.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return;
		}
		$asset = include $asset_file;

		/*
		 * The sidebar reaches wp.plugins, wp.data and wp.editPost through the
		 * window object rather than importing them, so the dependency
		 * extractor cannot see them and emits an empty list. Declared here
		 * instead: without them the script can load before the editor has
		 * registered registerPlugin, and the panel simply never appears.
		 */
		$dependencies = array_unique(
			array_merge(
				isset( $asset['dependencies'] ) ? $asset['dependencies'] : array(),
				array( 'wp-plugins', 'wp-edit-post', 'wp-data', 'wp-element' )
			)
		);

		wp_enqueue_script(
			'smseo-editor-sidebar',
			SMSEO_URL . 'assets/build/editor-sidebar.js',
			$dependencies,
			$asset['version'],
			true
		);
		wp_enqueue_style( 'smseo-admin', SMSEO_URL . 'assets/css/admin.css', array(), self::asset_version( 'assets/css/admin.css' ) );

		wp_localize_script(
			'smseo-editor-sidebar',
			'smseoEditor',
			array(
				'restUrl' => esc_url_raw( rest_url( SMSEO_Rest::NAMESPACE ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'locale'  => SMSEO_I18n::locale_for_post( $post->ID ),
				// The meta description as saved by the SEO plugin; the panel used
				// to send the excerpt, so it asked for one that already existed.
				'metaDescription' => SMSEO_Content_Source::get_meta_description( $post->ID ),
				// Debounce in milliseconds. Long enough that a sentence is
				// finished before it is scored, short enough to feel live.
				'debounce' => 2500,
				'i18n'    => array(
					'panelTitle'  => __( 'SEO Audit & Fix', 'studiometa-seo-audit-fix' ),
					'checking'    => __( 'Checking…', 'studiometa-seo-audit-fix' ),
					'pass'        => __( 'Ready to publish', 'studiometa-seo-audit-fix' ),
					'warn'        => __( 'Could be better', 'studiometa-seo-audit-fix' ),
					'block'       => __( 'Needs attention', 'studiometa-seo-audit-fix' ),
					'unavailable' => __( 'Scoring is unavailable right now.', 'studiometa-seo-audit-fix' ),
					'wordCount'   => __( 'Words', 'studiometa-seo-audit-fix' ),
					'readability' => __( 'Readability', 'studiometa-seo-audit-fix' ),
					'reviewAi'    => __( 'Review with AI', 'studiometa-seo-audit-fix' ),
					'aiUnavailable' => __( 'The AI review is not available right now. Try again later.', 'studiometa-seo-audit-fix' ),
					'quickOnly'   => __( 'These are the quick checks. An AI review reads the whole draft.', 'studiometa-seo-audit-fix' ),
				),
			)
		);
	}

	/**
	 * Data handed to every bundle.
	 *
	 * The i18n map exists because JavaScript replaces button labels after each
	 * request and would otherwise clobber the PHP-rendered translation with an
	 * English string — a real bug in the voice plugin, documented there.
	 */
	private function script_data() {
		$data = array(
			'restUrl'   => esc_url_raw( rest_url( SMSEO_Rest::NAMESPACE ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'adminUrl'  => esc_url_raw( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ),
			'siteUrl'   => home_url(),
			'locale'    => SMSEO_I18n::primary_locale(),
			'isRtl'     => is_rtl(),
			'mode'      => self::mode(),
			'pricingUrl' => self::upgrade_url(),
			'i18n'      => array(
				'runAudit'      => __( 'Run audit', 'studiometa-seo-audit-fix' ),
				'running'       => __( 'Running…', 'studiometa-seo-audit-fix' ),
				'redirecting'   => __( 'Opening Stripe…', 'studiometa-seo-audit-fix' ),
				'noindexAction' => __( 'Hide this page from search (noindex)', 'studiometa-seo-audit-fix' ),
				'noindexDone'   => __( 'Hidden from search', 'studiometa-seo-audit-fix' ),
				'canonicalAction' => __( 'Make this the main page:', 'studiometa-seo-audit-fix' ),
				'canonicalDone'   => __( 'Main page set', 'studiometa-seo-audit-fix' ),
				'headingDone'     => __( 'Main heading set', 'studiometa-seo-audit-fix' ),
				'headingDemote'   => __( 'Keep this as the H1 and make the others H2:', 'studiometa-seo-audit-fix' ),
				'unwrapAction'    => __( 'Remove the pasted page header (<head>, <title>) from the block', 'studiometa-seo-audit-fix' ),
				'unwrapDone'      => __( 'Removed', 'studiometa-seo-audit-fix' ),
				'headingPromote'  => __( 'Make this heading the H1:', 'studiometa-seo-audit-fix' ),
				'headingInsert'   => __( 'Add the page title as the H1:', 'studiometa-seo-audit-fix' ),
				'aeoCitedCount' => __( 'In the latest check, your site was cited in', 'studiometa-seo-audit-fix' ),
				'aeoCountTail'  => __( 'answers. Add more questions for a reliable rate.', 'studiometa-seo-audit-fix' ),
				'apply'         => __( 'Apply', 'studiometa-seo-audit-fix' ),
				'applying'      => __( 'Applying…', 'studiometa-seo-audit-fix' ),
				'applied'       => __( 'Applied', 'studiometa-seo-audit-fix' ),
				'undo'          => __( 'Undo', 'studiometa-seo-audit-fix' ),
				'bingReturn'    => __( 'Sign in with Microsoft in the new tab, then come back to this one.', 'studiometa-seo-audit-fix' ),
				'bingChecking'  => __( 'Checking the connection…', 'studiometa-seo-audit-fix' ),
				'of'            => __( 'of', 'studiometa-seo-audit-fix' ),
				'linksProgressTitle' => __( 'Looking for internal links…', 'studiometa-seo-audit-fix' ),
				'linksDoneTitle' => __( 'Finished looking for internal links', 'studiometa-seo-audit-fix' ),
				'linksStarting' => __( 'Starting. Reading your pages…', 'studiometa-seo-audit-fix' ),
				'linksPagesChecked' => __( 'pages checked', 'studiometa-seo-audit-fix' ),
				'linksFound'    => __( 'new link suggestions found. Loading them now…', 'studiometa-seo-audit-fix' ),
				'linksFoundOne' => __( 'One new link suggestion found. Loading it now…', 'studiometa-seo-audit-fix' ),
				'linksNone'     => __( 'Done. No new links were worth suggesting right now.', 'studiometa-seo-audit-fix' ),
				'linksFailed'   => __( 'The search could not be completed. Nothing was changed; please try again.', 'studiometa-seo-audit-fix' ),
				'generate'      => __( 'Write the fix', 'studiometa-seo-audit-fix' ),
				'generating'    => __( 'Writing…', 'studiometa-seo-audit-fix' ),
				'dismiss'       => __( 'Dismiss', 'studiometa-seo-audit-fix' ),
				'linkTo'        => __( 'Links the highlighted words to', 'studiometa-seo-audit-fix' ),
				'refreshList'   =>__( 'Refresh the list', 'studiometa-seo-audit-fix' ),
				'before'        => __( 'Current', 'studiometa-seo-audit-fix' ),
				'after'         => __( 'Suggested', 'studiometa-seo-audit-fix' ),
				'why'           => __( 'Why this helps', 'studiometa-seo-audit-fix' ),
				'noIssues'      => __( 'Nothing to fix here.', 'studiometa-seo-audit-fix' ),
				'contentChanged' => __( 'This page changed since the suggestion was written. Generate a fresh one.', 'studiometa-seo-audit-fix' ),
				'error'         => __( 'Something went wrong. Please try again.', 'studiometa-seo-audit-fix' ),
				'reportSent'    => __( 'Sent to', 'studiometa-seo-audit-fix' ),
				'gscReturn'     => __( 'Finish connecting in the Google tab, then come back here.', 'studiometa-seo-audit-fix' ),
				'search'        => __( 'Search pages', 'studiometa-seo-audit-fix' ),
				'allLocales'    => __( 'All languages', 'studiometa-seo-audit-fix' ),
				'score'         => __( 'Score', 'studiometa-seo-audit-fix' ),
				'issues'        => __( 'Issues', 'studiometa-seo-audit-fix' ),
				'selected'      => __( 'selected', 'studiometa-seo-audit-fix' ),
				'upgrade'       => __( 'Upgrade', 'studiometa-seo-audit-fix' ),
				'saved'         => __( 'Saved.', 'studiometa-seo-audit-fix' ),
				'retry'         => __( 'Retry', 'studiometa-seo-audit-fix' ),
				'add'           => __( 'Add', 'studiometa-seo-audit-fix' ),
				'page'          => __( 'Page', 'studiometa-seo-audit-fix' ),
				'language'      => __( 'Language', 'studiometa-seo-audit-fix' ),
				'unchanged'     => __( 'unchanged', 'studiometa-seo-audit-fix' ),
				'orphan'        => __( 'orphan', 'studiometa-seo-audit-fix' ),
				'confirmReplace' => __( 'Move the license to this site?', 'studiometa-seo-audit-fix' ),
				'confirmDisconnect' => __( 'Disconnect this site? Your audit history is kept and you can reconnect at any time.', 'studiometa-seo-audit-fix' ),
				/* translators: 1: pages checked, 2: pages unchanged */
				'auditDone' => __( 'Audit done: %1$s pages checked, %2$s of them unchanged since the last audit (they cost nothing).', 'studiometa-seo-audit-fix' ),
				/* translators: %1$s: site score */
				'auditDoneScore' => __( 'Site score: %1$s.', 'studiometa-seo-audit-fix' ),
				'phaseCrawling' => __( 'Crawling', 'studiometa-seo-audit-fix' ),
				'phaseIndexing' => __( 'Indexing', 'studiometa-seo-audit-fix' ),
				'phaseLinking'  => __( 'Mapping links', 'studiometa-seo-audit-fix' ),
				'phaseScoring'  => __( 'Scoring', 'studiometa-seo-audit-fix' ),
				'phaseParity'   => __( 'Comparing languages', 'studiometa-seo-audit-fix' ),
				'fieldTitle'    => __( 'Title', 'studiometa-seo-audit-fix' ),
				'fieldMeta'     => __( 'Meta description', 'studiometa-seo-audit-fix' ),
				'fieldH1'       => __( 'Heading', 'studiometa-seo-audit-fix' ),
				'fieldH1Demote' => __( 'Extra main heading', 'studiometa-seo-audit-fix' ),
				'fieldBody'     => __( 'Body', 'studiometa-seo-audit-fix' ),
				'fieldIntro'    => __( 'Opening paragraph', 'studiometa-seo-audit-fix' ),
				'fieldAlt'      => __( 'Image description', 'studiometa-seo-audit-fix' ),
				'fieldLink'     => __( 'Internal link', 'studiometa-seo-audit-fix' ),
				'riskLow'       => __( 'Low risk', 'studiometa-seo-audit-fix' ),
				'riskHigh'      => __( 'Review carefully', 'studiometa-seo-audit-fix' ),
				'dismissDraft'  => __( 'Not this one', 'studiometa-seo-audit-fix' ),
				'selectLowRisk' => __( 'Select all low-risk', 'studiometa-seo-audit-fix' ),
				'queueEmpty'    => __( 'Nothing waiting', 'studiometa-seo-audit-fix' ),
				'queueEmptyBody' => __( 'After each audit, suggested fixes are written for you and wait here for your approval.', 'studiometa-seo-audit-fix' ),
				'inboxIntroOne' => __( '1 change is ready. Nothing is changed on your site until you approve it, and it can be undone.', 'studiometa-seo-audit-fix' ),
				'inboxIntro'    => __( 'changes are ready. Nothing is changed on your site until you approve it, and every change can be undone.', 'studiometa-seo-audit-fix' ),
				'writingFixes'  => __( 'Writing suggested fixes…', 'studiometa-seo-audit-fix' ),
				'writingFixesHint' => __( 'they appear here as they are ready. More arrive after the next audit.', 'studiometa-seo-audit-fix' ),
				'auditUnreachable' => __( 'The audit could not load any page of your site. Check that the site is online and is not blocking our crawler (a security plugin, a firewall or maintenance mode), then run the audit again. Nothing was changed on your site.', 'studiometa-seo-audit-fix' ),
				'auditPaused'      => __( 'Audits are paused for this site. Contact support to resume them.', 'studiometa-seo-audit-fix' ),
				'auditNoHost'      => __( "The audit could not tell which address is this site's. Check the Site Address in Settings > General, then run the audit again.", 'studiometa-seo-audit-fix' ),
				'auditFailed'   => __( 'The audit could not finish. Nothing was changed on your site. Please run it again; if it fails twice, contact support.', 'studiometa-seo-audit-fix' ),
				'noPages'       => __( 'No pages yet', 'studiometa-seo-audit-fix' ),
				'noPagesBody'   => __( 'Run an audit to populate this table.', 'studiometa-seo-audit-fix' ),
				'quotaTitle'    => __( "You have used this month's rewrites.", 'studiometa-seo-audit-fix' ),
				'quotaBody'     => __( 'Upgrade your plan for more, or wait for your allowance to renew with your next billing period. Everything already written stays available.', 'studiometa-seo-audit-fix' ),
				'question'      => __( 'Question', 'studiometa-seo-audit-fix' ),
				'cited'         => __( 'Cited', 'studiometa-seo-audit-fix' ),
				'words'         => __( 'words', 'studiometa-seo-audit-fix' ),
				'aeoTrendSoon'  => __( 'The trend appears after your second check.', 'studiometa-seo-audit-fix' ),
				'aeoTrendLabel' => __( 'Citation rate over time', 'studiometa-seo-audit-fix' ),
				'aeoPrompts'    => __( 'Questions being tracked', 'studiometa-seo-audit-fix' ),
				'aeoPromptsHelp' => __( 'Write the questions a customer would actually type. These are asked verbatim, so phrase them the way a person would.', 'studiometa-seo-audit-fix' ),
				'aeoWritePage'  => __( 'Write a page', 'studiometa-seo-audit-fix' ),
				'aeoWritePageHelp' => __( 'Writes a first draft of a page that answers this question, and saves it as an unpublished draft.', 'studiometa-seo-audit-fix' ),
				'aeoFailed'     => __( 'The check could not be completed. Nothing was changed; please try again.', 'studiometa-seo-audit-fix' ),
				'aeoIntro'      => __( 'Track whether ChatGPT, Perplexity and Google AI cite this site when asked the questions your customers ask — and see who they cite instead.', 'studiometa-seo-audit-fix' ),
				'aeoShare'      => __( 'How often you are cited', 'studiometa-seo-audit-fix' ),
				'aeoCheckNow'   => __( 'Check now', 'studiometa-seo-audit-fix' ),
				'aeoProgressTitle' => __( 'Asking the answer engines…', 'studiometa-seo-audit-fix' ),
				'aeoAnswers'    => __( 'answers received', 'studiometa-seo-audit-fix' ),
				'aeoStarting'   => __( 'Starting. Your questions are being sent…', 'studiometa-seo-audit-fix' ),
				'aeoProgressHint' => __( 'This takes about a minute. You can stay on this page; results appear here when it is done.', 'studiometa-seo-audit-fix' ),
				'aeoNotRun'     => __( 'Not run', 'studiometa-seo-audit-fix' ),
				'aeoDone'       => __( 'Done', 'studiometa-seo-audit-fix' ),
				'aeoQuestionsChecked' => __( 'questions checked', 'studiometa-seo-audit-fix' ),
				'aeoCitedIn'    => __( 'your site was cited in', 'studiometa-seo-audit-fix' ),
				'aeoRateIs'     => __( 'In the latest check, your site was cited in', 'studiometa-seo-audit-fix' ),
				'aeoRateOf'     => __( 'of the answers.', 'studiometa-seo-audit-fix' ),
				'aeoCompetitors' => __( 'Cited instead of you', 'studiometa-seo-audit-fix' ),
				'aeoDraftingTitle' => __( 'Writing a draft page…', 'studiometa-seo-audit-fix' ),
				'aeoDraftingFor' => __( 'For the question', 'studiometa-seo-audit-fix' ),
				'aeoDraftingHint' => __( 'This takes about 20 seconds. It is saved as an unpublished draft; nothing goes live.', 'studiometa-seo-audit-fix' ),
				'aeoDraftReady' => __( 'Your draft page is ready', 'studiometa-seo-audit-fix' ),
				'aeoDraftSaved' => __( 'Saved as an unpublished draft. Nothing is live until you publish it.', 'studiometa-seo-audit-fix' ),
				'aeoDraftPlaceholderOne' => __( 'One place is marked [ADD: …] and needs a fact only you know (a price, a number) before you publish.', 'studiometa-seo-audit-fix' ),
				'aeoDraftPlaceholders' => __( 'places are marked [ADD: …] and need a fact only you know (a price, a number) before you publish.', 'studiometa-seo-audit-fix' ),
				'aeoOpenDraft'  => __( 'Open the draft in the editor', 'studiometa-seo-audit-fix' ),
			),
		);
		if ( 'improve' === $this->current_tab() ) {
			$data['i18n'] = array_merge( $data['i18n'], $this->improve_strings() );
		}
		if ( 'tasks' === $this->current_tab() ) {
			$data['i18n'] = array_merge( $data['i18n'], $this->tasks_strings() );
		}
		return $data;
	}

	/** The Tasks screen's own words; each task's text comes with it (SMSEO_Tasks::describe). */
	private function tasks_strings() {
		// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- each placeholder is a number, named by its key.
		return array(
			'tasksIntro'          => __( 'Everything worth doing on this site, from the audit, Search Console and the AI answers, with who does it. The plugin never changes the site without your OK.', 'studiometa-seo-audit-fix' ),
			'tasksAll'            => __( 'All', 'studiometa-seo-audit-fix' ),
			'tasksPlugin'         => __( 'The plugin does it', 'studiometa-seo-audit-fix' ),
			'tasksYou'            => __( 'You do it', 'studiometa-seo-audit-fix' ),
			'tasksOutside'        => __( 'Outside the site', 'studiometa-seo-audit-fix' ),
			'tasksPluginHint'     => __( 'Work the plugin does. A fix reaches the site only after you approve it.', 'studiometa-seo-audit-fix' ),
			'tasksYouHint'        => __( 'Only you can do these: a decision, or an edit in WordPress or your theme.', 'studiometa-seo-audit-fix' ),
			'tasksOutsideHint'    => __( 'Work on other sites that Google and AI answers trust.', 'studiometa-seo-audit-fix' ),
			'tasksReady'          => __( 'Waiting for your OK', 'studiometa-seo-audit-fix' ),
			'tasksPoints'         => __( 'about +%s points', 'studiometa-seo-audit-fix' ),
			'tasksMarkDone'       => __( 'I did this', 'studiometa-seo-audit-fix' ),
			'tasksDismiss'        => __( 'Not doing this', 'studiometa-seo-audit-fix' ),
			'tasksReopen'         => __( 'Put it back', 'studiometa-seo-audit-fix' ),
			'tasksDoneLabel'      => __( 'Done', 'studiometa-seo-audit-fix' ),
			'tasksDismissedLabel' => __( 'Set aside', 'studiometa-seo-audit-fix' ),
			'tasksStillFound'     => __( 'You marked this done, but the last check still finds it.', 'studiometa-seo-audit-fix' ),
			'tasksDoneCheck'      => __( 'Marked done. The next check of the site confirms it.', 'studiometa-seo-audit-fix' ),
			'tasksShowPages'      => __( 'Show the pages', 'studiometa-seo-audit-fix' ),
			'tasksHidePages'      => __( 'Hide the pages', 'studiometa-seo-audit-fix' ),
			'tasksMorePages'      => __( 'and %s more', 'studiometa-seo-audit-fix' ),
			'tasksClosed'         => __( 'Done and set aside: %s', 'studiometa-seo-audit-fix' ),
			'tasksNoneOwner'      => __( 'Nothing here right now.', 'studiometa-seo-audit-fix' ),
			'tasksEmpty'          => __( 'Nothing to do right now. The next audit adds anything it finds.', 'studiometa-seo-audit-fix' ),
			'tasksError'          => __( 'The tasks could not be loaded.', 'studiometa-seo-audit-fix' ),
			'tasksRetry'          => __( 'Try again', 'studiometa-seo-audit-fix' ),
			'tasksHow'            => __( 'How', 'studiometa-seo-audit-fix' ),
			'tasksSimpleNote'     => __( 'Start with the first one. The rest can wait.', 'studiometa-seo-audit-fix' ),
			'tasksShowAll'        => __( 'Show all %s tasks', 'studiometa-seo-audit-fix' ),
			'tasksShowTop'        => __( 'Show only the first %s', 'studiometa-seo-audit-fix' ),
			'tasksSourcesStarted' => __( 'Started. The suggestions appear in Fixes in a minute or two.', 'studiometa-seo-audit-fix' ),
			'tasksFixesStarted'   => __( 'Started. The fixes appear in Fixes in a minute or two.', 'studiometa-seo-audit-fix' ),
			'tasksWorking'        => __( 'Working…', 'studiometa-seo-audit-fix' ),
			'tasksOpenFixes'      => __( 'Open Fixes', 'studiometa-seo-audit-fix' ),
		);
		// phpcs:enable
	}

	/**
	 * Strings for the Improve screen, sent only to that tab: the island has more
	 * text than every other screen together, and the other tabs need none of it.
	 * Sentences with numbers are whole templates (%1$s…), because Persian puts
	 * the verb last and a sentence glued from pieces reads backwards.
	 */
	private function improve_strings() {
		// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- each placeholder is a number, named by its key.
		return array(
			'impIntroScan' => __( 'Crawls and scores every page: the same audit as the Audit tab. A recent audit is reused, so no pages are spent twice.', 'studiometa-seo-audit-fix' ),
			'impIntroTopics' => __( 'Finds the searches your site should be the answer to: ones it already shows up for in Search Console without winning, AI questions you track that do not cite it, and searches suggested from what your site offers.', 'studiometa-seo-audit-fix' ),
			'impIntroResearch' => __( 'Asks the AI to outline, from its own knowledge, what a complete page for each search covers: its sections and the questions a reader asks. No website is searched or opened.', 'studiometa-seo-audit-fix' ),
			'impIntroGaps' => __( 'Compares your page with that outline and lists what it covers that your page does not.', 'studiometa-seo-audit-fix' ),
			'impIntroWrite' => __( 'Writes what is missing, in your voice and only from facts on your site: new pages, new sections for pages you have, and the fixes the audit found. A fact it does not have is left as [ADD: …] for you.', 'studiometa-seo-audit-fix' ),
			'impIntroReview' => __( 'Nothing has changed on your site yet. Submit everything now, or review it first.', 'studiometa-seo-audit-fix' ),
			'impIntroReviewEmpty' => __( 'Nothing was written, so there is nothing to submit. Start a new run to try again.', 'studiometa-seo-audit-fix' ),
			'impIntroReviewCancelled' => __( 'This run was cancelled, so there is nothing to submit. Start a new run when you are ready.', 'studiometa-seo-audit-fix' ),
			'impActScan' => __( 'Checking your site…', 'studiometa-seo-audit-fix' ),
			'impActStarting' => __( 'Starting…', 'studiometa-seo-audit-fix' ),
			'impSearchOf' => __( 'Search %1$s of %2$s', 'studiometa-seo-audit-fix' ),
			'impActTopics' => __( 'Finding the searches you should win…', 'studiometa-seo-audit-fix' ),
			'impActResearch' => __( 'Outlining a complete page…', 'studiometa-seo-audit-fix' ),
			'impActGaps' => __( 'Comparing your pages with theirs…', 'studiometa-seo-audit-fix' ),
			'impActWrite' => __( 'Writing the missing content and the fixes…', 'studiometa-seo-audit-fix' ),
			'impPartOf' => __( 'Part %1$s of %2$s', 'studiometa-seo-audit-fix' ),
			'impWorking' => __( 'Working…', 'studiometa-seo-audit-fix' ),
			'impNoteAuditSkipped' => __( 'The month\'s audited pages are used up, so the last audit was used.', 'studiometa-seo-audit-fix' ),
			'impSiteInactive' => __( 'The license for this site is not active.', 'studiometa-seo-audit-fix' ),
			'impStepFailed' => __( 'Something went wrong in this step. Nothing was changed on your site; try it again.', 'studiometa-seo-audit-fix' ),
			'impLogStartedAuto' => __( 'Run started in automatic mode', 'studiometa-seo-audit-fix' ),
			'impLogStartedManual' => __( 'Run started in manual mode', 'studiometa-seo-audit-fix' ),
			'impLogStepStarted' => __( 'started', 'studiometa-seo-audit-fix' ),
			'impLogStepDone' => __( 'done', 'studiometa-seo-audit-fix' ),
			'impLogStepSkipped' => __( 'skipped', 'studiometa-seo-audit-fix' ),
			'impLogStepFailed' => __( 'could not finish', 'studiometa-seo-audit-fix' ),
			'impLogWaiting' => __( 'Waiting for you to continue', 'studiometa-seo-audit-fix' ),
			'impLogContinued' => __( 'You continued to %s', 'studiometa-seo-audit-fix' ),
			'impLogModeAuto' => __( 'Switched to automatic', 'studiometa-seo-audit-fix' ),
			'impLogModeManual' => __( 'Switched to manual', 'studiometa-seo-audit-fix' ),
			'impLogReady' => __( 'Everything is ready for your review', 'studiometa-seo-audit-fix' ),
			'impLogSubmitting' => __( 'Submitting', 'studiometa-seo-audit-fix' ),
			'impDoneMade' => __( 'Submitted: %s changes were made.', 'studiometa-seo-audit-fix' ),
			'impDoneMadeOne' => __( 'Submitted: 1 change was made.', 'studiometa-seo-audit-fix' ),
			'impLogCancelled' => __( 'Run cancelled', 'studiometa-seo-audit-fix' ),
			'impTimeline' => __( 'What happened', 'studiometa-seo-audit-fix' ),
			'impStartTitle' => __( 'Improve your site, step by step', 'studiometa-seo-audit-fix' ),
			'impStartLede' => __( 'SEO Audit & Fix checks your site, finds the searches you should win, outlines what a complete page for each one covers, and writes what your site is missing. Nothing changes on your site until you submit.', 'studiometa-seo-audit-fix' ),
			'impTopicsCount' => __( 'How many searches to work on', 'studiometa-seo-audit-fix' ),
			'impFreshAudit' => __( 'Run a fresh audit even if there is one from the last 24 hours', 'studiometa-seo-audit-fix' ),
			'impCostStart' => __( 'Uses no AI searches, and up to %1$s of your %2$s rewrites.', 'studiometa-seo-audit-fix' ),
			'impCostStartNoResearch' => __( 'Outlining a complete page is part of the paid plans, so this run compares with your own site only. Uses up to %1$s of your %2$s rewrites.', 'studiometa-seo-audit-fix' ),
			'impStarting' => __( 'Starting…', 'studiometa-seo-audit-fix' ),
			'impStart' => __( 'Start', 'studiometa-seo-audit-fix' ),
			'impBackToLast' => __( 'Back to the last run', 'studiometa-seo-audit-fix' ),
			'impCostSearches' => __( 'Outlines each search you chose. Uses no AI searches and no rewrites.', 'studiometa-seo-audit-fix' ),
			'impCostNoResearch' => __( 'Outlining a complete page is part of the paid plans, so this run compares with your own site only.', 'studiometa-seo-audit-fix' ),
			'impCostRewrites' => __( 'Uses up to %1$s of your %2$s rewrites left this month.', 'studiometa-seo-audit-fix' ),
			/* translators: 1: rewrites at most, 2: rewrites left, 3: pages or section sets, 4: audit fixes */
			'impCostRewritesWhy' => __( 'Uses up to %1$s of your %2$s rewrites left this month: one for each page or set of sections (%3$s) and one for each audit fix (%4$s). Only what is actually written is counted.', 'studiometa-seo-audit-fix' ),
			'impCostFree' => __( 'Uses none of your allowance.', 'studiometa-seo-audit-fix' ),
			'impRunTitle' => __( 'Improvement run', 'studiometa-seo-audit-fix' ),
			'impNewRun' => __( 'Start a new run', 'studiometa-seo-audit-fix' ),
			'impCancelledNote' => __( 'This run was cancelled. Nothing it prepared was submitted.', 'studiometa-seo-audit-fix' ),
			'impHintAuto' => __( 'Each step starts the next. It stops before anything changes on your site. You can leave this page; the run goes on.', 'studiometa-seo-audit-fix' ),
			'impHintManual' => __( 'It stops when this step is done so you can see what it found. You can leave this page; the run goes on.', 'studiometa-seo-audit-fix' ),
			'impIsDone' => __( 'is done.', 'studiometa-seo-audit-fix' ),
			'impNext' => __( 'Next', 'studiometa-seo-audit-fix' ),
			'impCancelRun' => __( 'Cancel run', 'studiometa-seo-audit-fix' ),
			'impContinue' => __( 'Continue', 'studiometa-seo-audit-fix' ),
			'impStatePending' => __( 'Not started', 'studiometa-seo-audit-fix' ),
			'impStateRunning' => __( 'Working', 'studiometa-seo-audit-fix' ),
			'impNeedsYou' => __( 'Needs you', 'studiometa-seo-audit-fix' ),
			'impDone' => __( 'Done', 'studiometa-seo-audit-fix' ),
			'impSkippedShort' => __( 'Skipped', 'studiometa-seo-audit-fix' ),
			'impFailedShort' => __( 'Stopped', 'studiometa-seo-audit-fix' ),
			'impIntroReviewDone' => __( 'What this run changed on your site. Each change can be undone.', 'studiometa-seo-audit-fix' ),
			'impStepScan' => __( 'Check the site', 'studiometa-seo-audit-fix' ),
			'impStepTopics' => __( 'Find topics', 'studiometa-seo-audit-fix' ),
			'impStepResearch' => __( 'Outline a complete page', 'studiometa-seo-audit-fix' ),
			'impStepGaps' => __( 'Find the gaps', 'studiometa-seo-audit-fix' ),
			'impStepWrite' => __( 'Write the content', 'studiometa-seo-audit-fix' ),
			'impStepReview' => __( 'Review and submit', 'studiometa-seo-audit-fix' ),
			'impFound' => __( '%s found', 'studiometa-seo-audit-fix' ),
			'impPagesRead' => __( '%s searches outlined', 'studiometa-seo-audit-fix' ),
			'impToWrite' => __( '%s to write', 'studiometa-seo-audit-fix' ),
			'impWritten' => __( '%s written', 'studiometa-seo-audit-fix' ),
			'impSubmitted' => __( 'Submitted', 'studiometa-seo-audit-fix' ),
			'impPipelineLabel' => __( 'Steps of the improvement run', 'studiometa-seo-audit-fix' ),
			'impModeLabel' => __( 'How the run moves', 'studiometa-seo-audit-fix' ),
			'impModeAuto' => __( 'Automatic', 'studiometa-seo-audit-fix' ),
			'impModeManual' => __( 'Manual', 'studiometa-seo-audit-fix' ),
			'impModeAutoHint' => __( 'Runs every step on its own and stops at the end, before anything changes on your site. You submit.', 'studiometa-seo-audit-fix' ),
			'impModeManualHint' => __( 'Stops after every step so you can see what it found and choose what goes on to the next.', 'studiometa-seo-audit-fix' ),
			'impFillHint' => __( 'The AI wrote these sentences but could not find one fact on your site, so it left a gap. For each sentence below, do one of two things: type the missing fact in the box (a few words are enough), or tick "Leave this sentence out". Then press Save changes.', 'studiometa-seo-audit-fix' ),
			'impBlankAsk' => __( 'What goes in the box: %s', 'studiometa-seo-audit-fix' ),
			'impLeftOutHead' => __( 'Left out because your site does not say it (%s)', 'studiometa-seo-audit-fix' ),
			'impLeftOutBody' => __( 'The AI did not guess these. You do not need to do anything about them.', 'studiometa-seo-audit-fix' ),
			'impSubmitWaitsFacts' => __( 'Fill in the blanks above first. Submit turns on once every section has its facts.', 'studiometa-seo-audit-fix' ),
			'impYourFact' => __( 'Your answer', 'studiometa-seo-audit-fix' ),
			'impLeaveOut' => __( 'Leave this sentence out', 'studiometa-seo-audit-fix' ),
			'impSaving' => __( 'Saving…', 'studiometa-seo-audit-fix' ),
			'impSaveEdit' => __( 'Save changes', 'studiometa-seo-audit-fix' ),
			'impCancel' => __( 'Cancel', 'studiometa-seo-audit-fix' ),
			'impBlanksLeft' => __( '%s still open', 'studiometa-seo-audit-fix' ),
			'impNewPage' => __( 'New page', 'studiometa-seo-audit-fix' ),
			'impNewSection' => __( 'New sections', 'studiometa-seo-audit-fix' ),
			'impInclude' => __( 'Include', 'studiometa-seo-audit-fix' ),
			'impForSearch' => __( 'For the search', 'studiometa-seo-audit-fix' ),
			'impFactsToAdd' => __( '%s facts to add', 'studiometa-seo-audit-fix' ),
			'impFillBlanks' => __( 'Fill in the blanks (%s)', 'studiometa-seo-audit-fix' ),
			'impCopied' => __( 'Copied', 'studiometa-seo-audit-fix' ),
			'impCopyText' => __( 'Copy the text', 'studiometa-seo-audit-fix' ),
			'impSectionsFor' => __( 'Sections for', 'studiometa-seo-audit-fix' ),
			'impBodyHint' => __( 'Text. A line starting with ## is a heading; a blank line starts a new paragraph.', 'studiometa-seo-audit-fix' ),
			'impShowLess' => __( 'Show less', 'studiometa-seo-audit-fix' ),
			'impShowAll' => __( 'Show all', 'studiometa-seo-audit-fix' ),
			'impEdit' => __( 'Edit', 'studiometa-seo-audit-fix' ),
			'impNewPages' => __( 'new pages', 'studiometa-seo-audit-fix' ),
			'impNewSections' => __( 'pages with new sections', 'studiometa-seo-audit-fix' ),
			'impFixes' => __( 'fixes', 'studiometa-seo-audit-fix' ),
			'impLinks' => __( 'internal links', 'studiometa-seo-audit-fix' ),
			'impDoneDrafts' => __( 'New pages kept as drafts until you add their facts: %s.', 'studiometa-seo-audit-fix' ),
			'impDoneFailed' => __( '%s could not be made.', 'studiometa-seo-audit-fix' ),
			'impUndoHint' => __( 'Every change can be undone: content here, fixes from the Dashboard.', 'studiometa-seo-audit-fix' ),
			'impRecheckHint' => __( 'The changed pages are checked again in a few minutes, and the Dashboard score follows.', 'studiometa-seo-audit-fix' ),
			'impStatusDraft' => __( 'saved as draft', 'studiometa-seo-audit-fix' ),
			'impStatusLive' => __( 'live', 'studiometa-seo-audit-fix' ),
			'impStatusFailed' => __( 'not made', 'studiometa-seo-audit-fix' ),
			'impStatusUndone' => __( 'undone', 'studiometa-seo-audit-fix' ),
			'impStatusSkipped' => __( 'skipped', 'studiometa-seo-audit-fix' ),
			'impStatusNotSent' => __( 'not submitted', 'studiometa-seo-audit-fix' ),
			'impView' => __( 'View', 'studiometa-seo-audit-fix' ),
			'impSubmitting' => __( 'Submitting…', 'studiometa-seo-audit-fix' ),
			'impSubmittingHint' => __( 'Changes are made one at a time. Stay on this page until it finishes.', 'studiometa-seo-audit-fix' ),
			'impPublishPages' => __( 'Publish the new pages', 'studiometa-seo-audit-fix' ),
			'impStayDraft' => __( '(%s still need your facts and stay drafts)', 'studiometa-seo-audit-fix' ),
			'impNothingToSubmit' => __( 'Nothing is waiting to be submitted. Your site already covers what this run looked at.', 'studiometa-seo-audit-fix' ),
			'impEmptyTitle'      => __( 'This run wrote nothing.', 'studiometa-seo-audit-fix' ),
			'impEmptyRewrites'   => __( "This month's rewrites are used up, so nothing new could be written.", 'studiometa-seo-audit-fix' ),
			'impEmptyNoResearch' => __( 'Outlining a complete page is part of the paid plans, so there was nothing to compare your pages with.', 'studiometa-seo-audit-fix' ),
			'impEmptyNext'       => __( 'The fixes already written for your pages are waiting in Fixes. Nothing on your site was changed.', 'studiometa-seo-audit-fix' ),
			'impEmptyNothingChanged' => __( 'Nothing on your site was changed.', 'studiometa-seo-audit-fix' ),
			'impReviewFixes'     => __( 'Review the fixes', 'studiometa-seo-audit-fix' ),
			'impNoRewritesTitle' => __( "This month's rewrites are used up.", 'studiometa-seo-audit-fix' ),
			'impNoRewritesBody'  => __( 'A run now could not write anything, so it is not started. The fixes already written for your pages are waiting in Fixes; your allowance renews with your next billing period.', 'studiometa-seo-audit-fix' ),
			'impRewritesOutShort' => __( 'Rewrites used up', 'studiometa-seo-audit-fix' ),
			'impNotInPlanShort'  => __( 'Not in your plan', 'studiometa-seo-audit-fix' ),
			'impNewPageOne' => __( 'new page', 'studiometa-seo-audit-fix' ),
			'impNewSectionsOne' => __( 'page with new sections', 'studiometa-seo-audit-fix' ),
			'impFixOne' => __( 'fix', 'studiometa-seo-audit-fix' ),
			'impLinkOne' => __( 'internal link', 'studiometa-seo-audit-fix' ),
			'impFactOne' => __( '%s fact to add', 'studiometa-seo-audit-fix' ),
			'impPagesReadOne' => __( '%s search outlined', 'studiometa-seo-audit-fix' ),
			'impCarefulNote' => __( 'Marked Review carefully: %s.', 'studiometa-seo-audit-fix' ),
			'impFoundEarlier' => __( 'Found earlier', 'studiometa-seo-audit-fix' ),
			'impLinkOn' => __( 'Adds a link on the words', 'studiometa-seo-audit-fix' ),
			'impNeedsSource' => __( 'This one needs the web address of a source you choose. Add it in Fixes, then apply it there.', 'studiometa-seo-audit-fix' ),
			'impOpenFixes' => __( 'Open Fixes', 'studiometa-seo-audit-fix' ),
			'impEarlierFixes' => __( 'Also waiting from before this run: %s. They are not part of Submit all; they are listed unticked in Review.', 'studiometa-seo-audit-fix' ),
			'impOlderFixesHead' => __( 'Found before this run (not ticked)', 'studiometa-seo-audit-fix' ),
			'fieldSource' => __( 'Source to cite', 'studiometa-seo-audit-fix' ),
			'impNeedsFactsFirst' => __( 'Everything written here needs a fact only you have before it can go on your site. Open Review and fill in the blanks.', 'studiometa-seo-audit-fix' ),
			'impSubmitAllTitle' => __( 'Submit everything', 'studiometa-seo-audit-fix' ),
			'impSubmitAllBody' => __( 'Makes every change now, one at a time. Each one can be undone afterwards.', 'studiometa-seo-audit-fix' ),
			'impCarefulCount' => __( '%s of them are marked Review carefully.', 'studiometa-seo-audit-fix' ),
			'impSectionsWait' => __( 'Pages whose new sections wait for you to fill in their blanks: %s.', 'studiometa-seo-audit-fix' ),
			'impSubmitAll' => __( 'Submit all', 'studiometa-seo-audit-fix' ),
			'impReviewTitle' => __( 'Review first, then submit', 'studiometa-seo-audit-fix' ),
			'impReviewBody' => __( 'Read each change, edit the new content, leave out what you do not want, then submit the rest.', 'studiometa-seo-audit-fix' ),
			'impReview' => __( 'Review', 'studiometa-seo-audit-fix' ),
			'impNewContent' => __( 'New content', 'studiometa-seo-audit-fix' ),
			'impFixesHead' => __( 'Fixes from the audit', 'studiometa-seo-audit-fix' ),
			'impLinksHead' => __( 'Internal links', 'studiometa-seo-audit-fix' ),
			'impApproved' => __( '%s changes chosen', 'studiometa-seo-audit-fix' ),
			'impEmptyFailed' => __( 'Writing the new content did not work this time. None of your rewrites were used. Start a new run to try again.', 'studiometa-seo-audit-fix' ),
			'impCancelConfirm' => __( 'Cancel this run? Nothing will be submitted, and what it wrote is discarded.', 'studiometa-seo-audit-fix' ),
			'impApprovedOne' => __( '%s change chosen', 'studiometa-seo-audit-fix' ),
			'impBack' => __( 'Back', 'studiometa-seo-audit-fix' ),
			'impSubmitChosen' => __( 'Submit the chosen changes', 'studiometa-seo-audit-fix' ),
			'impSrcGsc' => __( 'Search Console', 'studiometa-seo-audit-fix' ),
			'impSrcAi' => __( 'AI question', 'studiometa-seo-audit-fix' ),
			'impSrcSite' => __( 'From your site', 'studiometa-seo-audit-fix' ),
			'impSrcYou' => __( 'Added by you', 'studiometa-seo-audit-fix' ),
			'impGscEvidence' => __( '%1$s impressions · position %2$s', 'studiometa-seo-audit-fix' ),
			'impAiEvidence' => __( 'cited in %1$s of %2$s answers', 'studiometa-seo-audit-fix' ),
			'impNotAskedYet' => __( 'not asked yet', 'studiometa-seo-audit-fix' ),
			'impScanReused' => __( 'The audit from the last 24 hours was used, so no pages were spent on a new crawl.', 'studiometa-seo-audit-fix' ),
			'impScanFresh' => __( 'A fresh audit crawled and scored the site.', 'studiometa-seo-audit-fix' ),
			'impPages' => __( 'pages', 'studiometa-seo-audit-fix' ),
			'impCritical' => __( 'critical', 'studiometa-seo-audit-fix' ),
			'impHigh' => __( 'high', 'studiometa-seo-audit-fix' ),
			'impMedium' => __( 'medium', 'studiometa-seo-audit-fix' ),
			'impLow' => __( 'low', 'studiometa-seo-audit-fix' ),
			'impNoGsc' => __( 'Connect Search Console in Settings to get topics from the searches you already show up for.', 'studiometa-seo-audit-fix' ),
			'impPickTopics' => __( 'Choose the searches to outline and compare.', 'studiometa-seo-audit-fix' ),
			'impSelect' => __( 'Select', 'studiometa-seo-audit-fix' ),
			'impTopic' => __( 'Search', 'studiometa-seo-audit-fix' ),
			'impSource' => __( 'Why', 'studiometa-seo-audit-fix' ),
			'impYourPage' => __( 'Your page', 'studiometa-seo-audit-fix' ),
			'impChosen' => __( 'chosen', 'studiometa-seo-audit-fix' ),
			'impRemove' => __( 'Remove', 'studiometa-seo-audit-fix' ),
			'impAddTopicPlaceholder' => __( 'Add a search of your own', 'studiometa-seo-audit-fix' ),
			'impNotePlan' => __( 'Outlining a complete page is part of the paid plans. The run went on with what your own site shows.', 'studiometa-seo-audit-fix' ),
			'impNoteQuota' => __( 'This month\'s AI budget is used up, so some searches were not outlined.', 'studiometa-seo-audit-fix' ),
			'impNoteNoResults' => __( 'No outline could be made for these searches.', 'studiometa-seo-audit-fix' ),
			'impNoteNoTopics' => __( 'No searches were found to work on.', 'studiometa-seo-audit-fix' ),
			'impNoteRewrites' => __( 'This month\'s rewrites ran out, so some content was not written.', 'studiometa-seo-audit-fix' ),
			'impNoPageYet' => __( 'none yet', 'studiometa-seo-audit-fix' ),
			'impNoCompetitors' => __( 'No outline for this search.', 'studiometa-seo-audit-fix' ),
			'impRivalSections' => __( '%s sections', 'studiometa-seo-audit-fix' ),
			'impVerdictNew' => __( 'New page needed', 'studiometa-seo-audit-fix' ),
			'impVerdictExpand' => __( 'Add to your page', 'studiometa-seo-audit-fix' ),
			'impVerdictCovered' => __( 'Already covered', 'studiometa-seo-audit-fix' ),
			'impVerdictNotCompared' => __( 'Not compared', 'studiometa-seo-audit-fix' ),
			'impYou' => __( 'You', 'studiometa-seo-audit-fix' ),
			'impThem' => __( 'Competitors', 'studiometa-seo-audit-fix' ),
			'impWordsAvg' => __( '%s words on average', 'studiometa-seo-audit-fix' ),
			'impSubtopics' => __( 'Subtopics', 'studiometa-seo-audit-fix' ),
			'impSubtopicsVal' => __( 'You %1$s · competitors %2$s on average', 'studiometa-seo-audit-fix' ),
			'impMissing' => __( 'What competitors cover and you do not', 'studiometa-seo-audit-fix' ),
			'impOutlineHead' => __( 'What a complete page covers', 'studiometa-seo-audit-fix' ),
			'impOutlineQuestions' => __( '%s questions a reader asks', 'studiometa-seo-audit-fix' ),
			'impSubtopicsOutline' => __( 'You cover %1$s of %2$s', 'studiometa-seo-audit-fix' ),
			'impMissingOutline' => __( 'What a complete page covers and yours does not', 'studiometa-seo-audit-fix' ),
			'sourceNeeded' => __( 'Needs a source', 'studiometa-seo-audit-fix' ),
			'sourceWords' => __( 'Words to link:', 'studiometa-seo-audit-fix' ),
			'sourceSearchOpen' => __( 'Search for it', 'studiometa-seo-audit-fix' ),
			'sourceSearch' => __( 'Search for a trusted source (an official site, a public body, a recognised study):', 'studiometa-seo-audit-fix' ),
			'sourceUrl' => __( 'Address of the source you chose', 'studiometa-seo-audit-fix' ),
			'sourceSave' => __( 'Use this link', 'studiometa-seo-audit-fix' ),
			'sourceLinkFailed' => __( 'Could not save the link.', 'studiometa-seo-audit-fix' ),
			'saving' => __( 'Saving…', 'studiometa-seo-audit-fix' ),
			'impCoveredBy' => __( '%1$s of %2$s competitors have it', 'studiometa-seo-audit-fix' ),
			'impQuestions' => __( 'Questions to answer', 'studiometa-seo-audit-fix' ),
			'impBuilderNote' => __( 'This page is built with a page builder: the new sections are written for you to copy in.', 'studiometa-seo-audit-fix' ),
			'impNotPostNote' => __( 'This page is not a post or page, so the new sections are written for you to copy in.', 'studiometa-seo-audit-fix' ),
			'impWriteNewPage' => __( 'Write this page', 'studiometa-seo-audit-fix' ),
			'impWriteSections' => __( 'Write the missing sections', 'studiometa-seo-audit-fix' ),
			'impOnpage' => __( 'Also from the audit: %s titles, descriptions or headings to fix. They are written in the next step.', 'studiometa-seo-audit-fix' ),
			'impFixesWaiting' => __( 'fixes waiting', 'studiometa-seo-audit-fix' ),
			'impAltWritten' => __( 'image descriptions', 'studiometa-seo-audit-fix' ),
			'impLinksWritten' => __( 'link suggestions', 'studiometa-seo-audit-fix' ),
		);
		// phpcs:enable
	}
}
