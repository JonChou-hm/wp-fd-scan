<?php
/**
 * fepo hub: one shared "fepo" admin menu with an overview page for all fepo plugins.
 *
 * Every fepo plugin ships this file unchanged as includes/class-fepo-hub.php. Several
 * copies, possibly of different versions, can be loaded in the same request. The protocol
 * below must stay stable across hub versions:
 *
 * 1. Each copy defines a class whose name carries its version (Fepo_Hub_1_0_1) and offers
 *    itself in $GLOBALS['fepo_hub_versions'][ version ] = class name. A shared class name
 *    would let the first loaded copy win (plugins load in alphabetical order), not the newest.
 * 2. On admin_menu (priority 20) only the newest offered copy builds the menu, exactly once
 *    ($GLOBALS['fepo_hub_built']).
 * 3. Plugins never call the hub class directly. They add their submenu entry through the
 *    filter 'fepo_hub_register' (entry format below), so any hub version can read it.
 * 4. The top-level slug is 'fepo' and its title is the untranslated brand name, so a plugin
 *    page gets the hook suffix 'fepo_page_<page slug>'. Plugins should match the end
 *    '_page_<page slug>' when they enqueue assets: next to a fepo-audit 1.0.16 or older
 *    (which owns the top-level 'fepo' menu itself) the prefix differs.
 * 5. Badge markup: 'awaiting-mod fepo-hub-badge' on the top-level item and
 *    'awaiting-mod fepo-hub-badge-<id>' on the plugin's submenu item.
 *
 * Entry format for the filter 'fepo_hub_register' (append one array per plugin):
 *   'id'         => wordpress.org slug, matches catalog() (for example 'fepo-audit')
 *   'page'       => page slug (for example 'fepo-audit'); 'fepo' and 'fepo-overview' are taken
 *   'title'      => page title, translated by the plugin
 *   'menu_title' => submenu label, translated by the plugin (plain text)
 *   'capability' => capability of the page (default manage_options)
 *   'callback'   => callable that renders the page
 *   'order'      => int, lower comes first (default 50)
 *   'badge'      => int, count bubble on the menu (default 0)
 *   'strings'    => translated hub texts, keys as in default_strings()
 *
 * The hub has no text domain of its own: one shared file cannot carry the text domain of
 * every plugin, and wordpress.org extracts strings per plugin by its literal text domain.
 * Each plugin passes its translations in 'strings'; default_strings() is the English fallback.
 *
 * @package fepo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Fepo_Hub_1_0_1', false ) ) {

	/**
	 * Hub version 1.0.0. Bump VERSION and the class name together.
	 */
	final class Fepo_Hub_1_0_1 {

		const VERSION       = '1.0.1';
		const SLUG          = 'fepo';
		const OVERVIEW_SLUG = 'fepo-overview'; // Overview slug when a pre-hub fepo-audit owns 'fepo'.
		const CAPABILITY    = 'manage_options';
		const POSITION      = 30; // Where fepo-audit has always placed its "fepo" menu.
		const PRIORITY      = 20; // admin_menu priority: after a pre-hub fepo-audit (priority 10).

		/**
		 * Page slug => hook suffix of the pages this copy added.
		 *
		 * @var array<string,string|false>
		 */
		private static $hooks = array();

		/**
		 * Offers this copy. Runs when the file is included.
		 */
		public static function offer() {
			if ( ! isset( $GLOBALS['fepo_hub_versions'] ) || ! is_array( $GLOBALS['fepo_hub_versions'] ) ) {
				$GLOBALS['fepo_hub_versions'] = array();
			}
			$GLOBALS['fepo_hub_versions'][ self::VERSION ] = __CLASS__;
			if ( function_exists( 'is_admin' ) && is_admin() ) {
				add_action( 'admin_menu', array( __CLASS__, 'build_menu' ), self::PRIORITY );
			}
		}

		/**
		 * Class name of the newest offered copy.
		 *
		 * @return string
		 */
		public static function winner() {
			$best  = '';
			$class = '';
			$all   = isset( $GLOBALS['fepo_hub_versions'] ) ? (array) $GLOBALS['fepo_hub_versions'] : array();
			foreach ( $all as $version => $name ) {
				if ( '' === $best || version_compare( (string) $version, $best, '>' ) ) {
					$best  = (string) $version;
					$class = (string) $name;
				}
			}
			return $class;
		}

		/**
		 * Hook suffixes of the pages added by this copy (page slug => hook suffix).
		 *
		 * @return array<string,string|false>
		 */
		public static function hooks() {
			return self::$hooks;
		}

		/**
		 * Builds the menu on admin_menu: only the newest copy, only once per request.
		 */
		public static function build_menu() {
			if ( self::winner() !== __CLASS__ || ! empty( $GLOBALS['fepo_hub_built'] ) ) {
				return;
			}
			$GLOBALS['fepo_hub_built'] = __CLASS__;
			self::$hooks               = array();

			$entries = self::entries();
			$strings = self::strings( $entries );
			$render  = array( __CLASS__, 'render_overview' );

			// fepo-audit 1.0.16 and older add their own top-level menu 'fepo' (audit page) on
			// admin_menu priority 10. Then that menu stays the parent: no second top-level menu.
			$legacy = isset( $GLOBALS['admin_page_hooks'] ) && is_array( $GLOBALS['admin_page_hooks'] ) && isset( $GLOBALS['admin_page_hooks'][ self::SLUG ] );

			if ( $legacy ) {
				// First item = the parent itself, otherwise WordPress adds it with the raw menu label.
				add_submenu_page( self::SLUG, 'fepo Audit', 'Audit', self::CAPABILITY, self::SLUG );
				self::$hooks[ self::OVERVIEW_SLUG ] = add_submenu_page( self::SLUG, $strings['heading'], esc_html( $strings['overview'] ), self::CAPABILITY, self::OVERVIEW_SLUG, $render );
			} else {
				// The brand name stays untranslated: it becomes the hook prefix 'fepo_page_'.
				add_menu_page( 'fepo', 'fepo', self::CAPABILITY, self::SLUG, $render, self::icon(), self::POSITION );
				// Same slug as the parent: renames the first submenu item to "Overview".
				self::$hooks[ self::SLUG ] = add_submenu_page( self::SLUG, $strings['heading'], esc_html( $strings['overview'] ), self::CAPABILITY, self::SLUG, $render );
			}

			$total = 0;
			foreach ( $entries as $entry ) {
				$label = esc_html( $entry['menu_title'] );
				if ( $entry['badge'] > 0 ) {
					$label .= ' ' . self::badge_html( $entry['badge'], 'fepo-hub-badge-' . $entry['id'] );
					$total += $entry['badge'];
				}
				self::$hooks[ $entry['page'] ] = add_submenu_page( self::SLUG, $entry['title'], $label, $entry['capability'], $entry['page'], $entry['callback'] );
			}

			if ( $total > 0 && ! $legacy ) {
				self::add_top_badge( $total );
			}
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_overview_style' ) );
		}

		/**
		 * Two-column grid for the overview cards; one column on narrow screens (WordPress admin breakpoint).
		 *
		 * @param string $hook Admin page hook suffix.
		 */
		public static function enqueue_overview_style( $hook ) {
			$overview = array();
			foreach ( array( self::SLUG, self::OVERVIEW_SLUG ) as $slug ) {
				if ( ! empty( self::$hooks[ $slug ] ) ) {
					$overview[] = self::$hooks[ $slug ];
				}
			}
			if ( ! in_array( $hook, $overview, true ) ) {
				return;
			}
			wp_add_inline_style(
				'common',
				'.fepo-hub-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;max-width:1080px;margin-top:20px}'
				. '.fepo-hub-grid .card{max-width:none;margin:0;display:flex;flex-direction:column}'
				. '.fepo-hub-grid .card p:last-child{margin-top:auto}'
				. '@media (max-width:782px){.fepo-hub-grid{grid-template-columns:1fr}}'
				// "fepo" as the logo like on the plugin pages; "Active" as a badge with the button's metrics. Three classes
				// deep, so the rules win over WordPress' own .wp-core-ui .button (loaded later).
				// #007017 (WordPress green-60): white text reaches 6.3:1, the lighter #00a32a only about 3.3:1.
				. '.fepo-hub-logo{font-size:1.8em;font-weight:700;letter-spacing:-.02em;margin-right:.4rem}'
				. '.fepo-hub-logo-po{color:#ff4900}'
				. '.fepo-hub-actions{display:flex;align-items:center;flex-wrap:wrap;gap:1rem}'
				. '.fepo-hub-status{font-weight:600}'
				. '.fepo-hub .fepo-hub-actions .fepo-hub-status-active{background:#007017;border-color:#007017;color:#fff;cursor:default;pointer-events:none}'
				. '.fepo-hub .fepo-hub-actions .button,.fepo-hub .fepo-hub-grid .card{border-radius:0}'
			);
		}

		/**
		 * Valid entries from the filter 'fepo_hub_register', keyed by id and sorted by order.
		 *
		 * @return array<string,array>
		 */
		public static function entries() {
			$raw = apply_filters( 'fepo_hub_register', array() );
			$out = array();
			if ( ! is_array( $raw ) ) {
				return $out;
			}
			foreach ( $raw as $entry ) {
				if ( ! is_array( $entry ) || empty( $entry['id'] ) || empty( $entry['page'] ) || empty( $entry['callback'] ) || ! is_callable( $entry['callback'] ) ) {
					continue;
				}
				$page = (string) $entry['page'];
				if ( self::SLUG === $page || self::OVERVIEW_SLUG === $page ) {
					continue;
				}
				$id         = (string) $entry['id'];
				$title      = isset( $entry['title'] ) && '' !== (string) $entry['title'] ? (string) $entry['title'] : $id;
				$out[ $id ] = array(
					'id'         => $id,
					'page'       => $page,
					'title'      => $title,
					'menu_title' => isset( $entry['menu_title'] ) && '' !== (string) $entry['menu_title'] ? (string) $entry['menu_title'] : $title,
					'capability' => ! empty( $entry['capability'] ) ? (string) $entry['capability'] : self::CAPABILITY,
					'callback'   => $entry['callback'],
					'order'      => isset( $entry['order'] ) ? (int) $entry['order'] : 50,
					'badge'      => isset( $entry['badge'] ) ? max( 0, (int) $entry['badge'] ) : 0,
					'strings'    => isset( $entry['strings'] ) && is_array( $entry['strings'] ) ? $entry['strings'] : array(),
				);
			}
			uasort(
				$out,
				function ( $a, $b ) {
					if ( $a['order'] === $b['order'] ) {
						return strcmp( $a['id'], $b['id'] );
					}
					return $a['order'] < $b['order'] ? -1 : 1;
				}
			);
			return $out;
		}

		/**
		 * English fallback texts. Plugins pass translations under the same keys.
		 *
		 * @return array<string,string>
		 */
		public static function default_strings() {
			return array(
				'overview'                       => 'Overview',
				'heading'                        => 'fepo plugins',
				'intro'                          => 'All fepo plugins at a glance. Each one works on its own; active plugins appear in this menu.',
				'active'                         => 'Active',
				'inactive'                       => 'Installed, not active',
				'missing'                        => 'Not installed',
				'open'                           => 'Open',
				'activate'                       => 'Activate',
				'plugins'                        => 'Go to Plugins',
				'wporg'                          => 'View on wordpress.org',
				'new_tab'                        => '(opens in a new tab)',
				'desc_fepo-audit'                => 'Audits the performance, AI visibility (GEO) and GDPR compliance of your site, right in the WordPress dashboard.',
				'desc_fepo-gdpr-scanner'         => 'Checks whether your cookie banner actually works: trackers that load before consent.',
				'desc_fepo-image-font-optimizer' => 'Compresses images to AVIF/WebP on your own server (unlimited and free with PHP-Imagick) and serves fonts locally.',
				'desc_fepo-csp-security-headers' => 'Scans your pages, builds one Content-Security-Policy and sends it with the other security headers.',
			);
		}

		/**
		 * Defaults, each replaced by the first translation a registered plugin offers.
		 *
		 * @param array $entries Result of entries().
		 * @return array<string,string>
		 */
		public static function strings( $entries ) {
			$defaults = self::default_strings();
			$strings  = $defaults;
			foreach ( $entries as $entry ) {
				foreach ( $entry['strings'] as $key => $value ) {
					if ( isset( $defaults[ $key ] ) && is_string( $value ) && '' !== $value && $strings[ $key ] === $defaults[ $key ] ) {
						$strings[ $key ] = $value;
					}
				}
			}
			return $strings;
		}

		/**
		 * All fepo plugins. 'wporg' false = not on wordpress.org yet: listed only when installed.
		 *
		 * @return array<int,array{id:string,name:string,file:string,page:string,legacy_page:string,wporg:bool}>
		 */
		public static function catalog() {
			return array(
				array(
					'id'          => 'fepo-audit',
					'name'        => 'fepo Performance & GEO Audit',
					'file'        => 'fepo-audit/fepo.php',
					'page'        => 'fepo-audit',
					'legacy_page' => 'fepo',
					'wporg'       => true,
				),
				array(
					'id'          => 'fepo-gdpr-scanner',
					'name'        => 'fepo GDPR Cookie Scanner',
					'file'        => 'fepo-gdpr-scanner/fepo-gdpr-scanner.php',
					'page'        => 'fepo-gdpr-scanner',
					'legacy_page' => 'fepo-gdpr-scanner',
					'wporg'       => true,
				),
				array(
					'id'          => 'fepo-image-font-optimizer',
					'name'        => 'fepo Image & Font Optimizer',
					'file'        => 'fepo-image-font-optimizer/fepo-image-font-optimizer.php',
					'page'        => 'fepo-image-font-optimizer',
					'legacy_page' => 'fepo-image-font-optimizer',
					'wporg'       => true,
				),
				array(
					'id'          => 'fepo-csp-security-headers',
					'name'        => 'fepo CSP & Security Headers',
					'file'        => 'fepo-csp-security-headers/fepo-csp-security-headers.php',
					'page'        => 'fepo-csp',
					'legacy_page' => 'fepo-csp',
					'wporg'       => true,
				),
			);
		}

		/**
		 * State and link of one catalog plugin, or null when it is not listed.
		 *
		 * @param array $item    Catalog item.
		 * @param array $entries Result of entries().
		 * @param array $strings Result of strings().
		 * @return array{state:string,text:string,url:string,label:string,external:bool}|null
		 */
		public static function status( $item, $entries, $strings ) {
			$id = $item['id'];
			if ( isset( $entries[ $id ] ) ) {
				return array(
					'state'    => 'active',
					'text'     => $strings['active'],
					'url'      => admin_url( 'admin.php?page=' . $entries[ $id ]['page'] ),
					'label'    => $strings['open'],
					'external' => false,
				);
			}
			if ( ! function_exists( 'is_plugin_active' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			if ( function_exists( 'is_plugin_active' ) && is_plugin_active( $item['file'] ) ) {
				// Active, but a version without the hub: it keeps its own page.
				return array(
					'state'    => 'active',
					'text'     => $strings['active'],
					'url'      => admin_url( 'admin.php?page=' . $item['legacy_page'] ),
					'label'    => $strings['open'],
					'external' => false,
				);
			}
			if ( defined( 'WP_PLUGIN_DIR' ) && file_exists( WP_PLUGIN_DIR . '/' . $item['file'] ) ) {
				if ( current_user_can( 'activate_plugins' ) ) {
					$url   = wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $item['file'] ) ), 'activate-plugin_' . $item['file'] );
					$label = $strings['activate'];
				} else {
					$url   = admin_url( 'plugins.php' );
					$label = $strings['plugins'];
				}
				return array(
					'state'    => 'inactive',
					'text'     => $strings['inactive'],
					'url'      => $url,
					'label'    => $label,
					'external' => false,
				);
			}
			if ( empty( $item['wporg'] ) ) {
				return null;
			}
			return array(
				'state'    => 'missing',
				'text'     => $strings['missing'],
				'url'      => 'https://wordpress.org/plugins/' . $id . '/',
				'label'    => $strings['wporg'],
				'external' => true,
			);
		}

		/**
		 * Callback of the overview page.
		 */
		public static function render_overview() {
			if ( ! current_user_can( self::CAPABILITY ) ) {
				return;
			}
			echo wp_kses( self::overview_html(), self::allowed_html() );
		}

		/**
		 * Overview page as a string; every dynamic value is escaped where it is added.
		 *
		 * @return string
		 */
		public static function overview_html() {
			$entries = self::entries();
			$strings = self::strings( $entries );
			$heading = (string) $strings['heading'];
			$html    = '<div class="wrap fepo-hub"><h1 class="fepo-hub-title">'
				. ( 0 === strpos( $heading, 'fepo ' )
					? '<span class="fepo-hub-logo">fe<span class="fepo-hub-logo-po">po</span></span> ' . esc_html( substr( $heading, 5 ) )
					: esc_html( $heading ) )
				. '</h1>'
				. '<p>' . esc_html( $strings['intro'] ) . '</p><div class="fepo-hub-grid">';
			foreach ( self::catalog() as $item ) {
				$status = self::status( $item, $entries, $strings );
				if ( null === $status ) {
					continue;
				}
				$text  = isset( $strings[ 'desc_' . $item['id'] ] ) ? $strings[ 'desc_' . $item['id'] ] : '';
				$link  = '<a class="button' . ( 'active' === $status['state'] ? ' button-primary' : '' ) . '" href="' . esc_url( $status['url'] ) . '"';
				$link .= $status['external'] ? ' target="_blank" rel="noopener noreferrer">' : '>';
				$link .= esc_html( $status['label'] );
				if ( $status['external'] ) {
					$link .= ' <span class="screen-reader-text">' . esc_html( $strings['new_tab'] ) . '</span>';
				}
				$link .= '</a>';
				$html .= '<div class="card fepo-hub-plugin fepo-hub-' . esc_attr( $status['state'] ) . '" id="fepo-hub-' . esc_attr( $item['id'] ) . '">'
					. '<h2 class="title">' . esc_html( $item['name'] ) . '</h2>'
					. '<p>' . esc_html( $text ) . '</p>'
					. '<p class="fepo-hub-actions"><span class="' . ( 'active' === $status['state'] ? 'button fepo-hub-status fepo-hub-status-active' : 'fepo-hub-status' ) . '">' . esc_html( $status['text'] ) . '</span>' . $link . '</p>'
					. '</div>';
			}
			return $html . '</div></div>';
		}

		/**
		 * Allowed HTML for wp_kses() on the overview page.
		 *
		 * @return array<string,array<string,bool>>
		 */
		public static function allowed_html() {
			return array(
				'div'    => array( 'class' => true, 'id' => true ),
				'h1'     => array( 'class' => true ),
				'h2'     => array( 'class' => true ),
				'p'      => array( 'class' => true ),
				'strong' => array( 'class' => true ),
				'span'   => array( 'class' => true ),
				'a'      => array( 'class' => true, 'href' => true, 'target' => true, 'rel' => true ),
			);
		}

		/**
		 * WordPress count bubble.
		 *
		 * @param int    $count Number shown.
		 * @param string $class Extra class.
		 * @return string
		 */
		private static function badge_html( $count, $class ) {
			return '<span class="awaiting-mod ' . esc_attr( $class ) . '"><span class="pending-count">' . (int) $count . '</span></span>';
		}

		/**
		 * Adds the bubble to the top-level label after add_menu_page(). Passing it in the menu
		 * title would change the hook prefix of every submenu page ('fepo-1_page_...').
		 *
		 * @param int $count Sum of all entry badges.
		 */
		private static function add_top_badge( $count ) {
			if ( empty( $GLOBALS['menu'] ) || ! is_array( $GLOBALS['menu'] ) ) {
				return;
			}
			foreach ( $GLOBALS['menu'] as $key => $item ) {
				if ( isset( $item[2] ) && self::SLUG === $item[2] ) {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only the label of our own item gets the count bubble, as core does for Comments.
					$GLOBALS['menu'][ $key ][0] = $item[0] . ' ' . self::badge_html( $count, 'fepo-hub-badge' );
					return;
				}
			}
		}

		/**
		 * Menu icon (the fepo "f" in a ring), inline so the shared file needs no asset.
		 *
		 * @return string
		 */
		public static function icon() {
			return 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="currentColor" d="M10 2a8 8 0 1 0 0 16A8 8 0 0 0 10 2zm0 1.5A6.5 6.5 0 1 1 10 16.5 6.5 6.5 0 0 1 10 3.5zm-.6 2.4c-1.1 0-1.9.7-1.9 2v1.1H6v1.5h1.5V14h1.6V10.5h1.5V9H9.1V8.1c0-.5.2-.7.7-.7h.9V5.9H9.4z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- SVG data URI for the menu icon.
		}
	}
}

Fepo_Hub_1_0_1::offer();
