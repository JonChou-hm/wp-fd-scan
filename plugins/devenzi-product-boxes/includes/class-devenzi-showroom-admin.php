<?php
/**
 * Admin app page and the full-screen studio.
 *
 * The studio is a standalone document printed on `load-{hook}`, free of wp-admin chrome and notices.
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

class Devenzi_Showroom_Admin {

	const APP    = 'devenzi-showroom';
	const STUDIO = 'devenzi-showroom-edit';

	/** @var Devenzi_Showroom_Admin|null */
	private static $instance = null;

	/** @var string */
	private $app_hook = '';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_devenzi_showroom_new', array( $this, 'create_layout' ) );
		add_action( 'admin_post_devenzi_showroom_copy', array( $this, 'copy_layout' ) );
		add_action( 'admin_post_devenzi_showroom_trash', array( $this, 'trash_layout' ) );
		add_action( 'admin_post_devenzi_showroom_untrash', array( $this, 'untrash_layout' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'app_assets' ) );
	}

	public function menu() {
		$this->app_hook = add_menu_page(
			__( 'Devenzi Product Boxes', 'devenzi-product-boxes' ),
			__( 'Product Boxes', 'devenzi-product-boxes' ),
			'edit_posts',
			self::APP,
			array( $this, 'app_page' ),
			'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="3"/><path d="M3 10h18M9 10v10"/></svg>' ),
			58
		);
		// Empty parent: reachable by URL only, never listed in the menu.
		$studio_hook = add_submenu_page( '', __( 'Studio', 'devenzi-product-boxes' ), __( 'Studio', 'devenzi-product-boxes' ), 'edit_posts', self::STUDIO, '__return_null' );

		add_action( 'load-' . $studio_hook, array( $this, 'studio_document' ) );
		add_action( 'load-' . $this->app_hook, array( $this, 'quiet_notices' ) );
	}

	/** Foreign plugin notices don't belong on our page. */
	public function quiet_notices() {
		add_action(
			'in_admin_header',
			static function () {
				remove_all_actions( 'admin_notices' );
				remove_all_actions( 'all_admin_notices' );
			},
			1000
		);
	}

	public function app_assets( $hook ) {
		if ( $hook !== $this->app_hook ) {
			return;
		}
		wp_enqueue_style( 'devenzi-showroom-ui', DEVENZI_SHOWROOM_URL . 'assets/css/ui.css', array(), DEVENZI_SHOWROOM_ASSET_VER );
		wp_enqueue_style( 'devenzi-showroom-app', DEVENZI_SHOWROOM_URL . 'assets/css/app.css', array( 'devenzi-showroom-ui' ), DEVENZI_SHOWROOM_ASSET_VER );
		wp_enqueue_script( 'devenzi-showroom-admin-page', DEVENZI_SHOWROOM_URL . 'assets/js/admin-page.js', array(), DEVENZI_SHOWROOM_ASSET_VER, true );

		$tab = self::tab();
		if ( in_array( $tab, self::app_tabs(), true ) && file_exists( DEVENZI_SHOWROOM_DIR . 'build/app.asset.php' ) ) {
			$asset = include DEVENZI_SHOWROOM_DIR . 'build/app.asset.php';
			/**
			 * An app tab opens: Pro adds its parts (e.g. "From feed" on Products, earnings on Statistics), before
			 * the app renders.
			 *
			 * @param string $tab The tab.
			 */
			do_action( 'devenzi_showroom_app_enqueue', $tab );
			wp_enqueue_script( 'devenzi-showroom-app', DEVENZI_SHOWROOM_URL . 'build/app.js', $asset['dependencies'], $asset['version'], true );
			wp_set_script_translations( 'devenzi-showroom-app', 'devenzi-product-boxes', DEVENZI_SHOWROOM_DIR . 'languages' );
			if ( in_array( $tab, array( 'settings', 'setup' ), true ) ) {
				wp_localize_script(
					'devenzi-showroom-app',
					'devenziShowroomSettings',
					array(
						'settings'          => Devenzi_Showroom_Settings::get(),
						'themeColours'      => Devenzi_Showroom_Styles::theme_colours(),
						'defaultDisclosure' => __( 'Affiliate links: we may earn a commission at no extra cost to you.', 'devenzi-product-boxes' ),
						'amazonDisclosure'  => __( 'As an Amazon Associate I earn from qualifying purchases.', 'devenzi-product-boxes' ),
						'adLabel'           => __( 'Ad', 'devenzi-product-boxes' ),
						'amazonApi'         => Devenzi_Showroom_Amazon::public_state(),
						'amazonSync'        => Devenzi_Showroom_Sync::state() + array( 'ready' => Devenzi_Showroom_Sync::ready() ),
						'currencies'        => Devenzi_Showroom_Feed::CURRENCIES,
						'currencyCounts'    => (object) Devenzi_Showroom_Store::currency_counts(),
						// The consent API alone grants everything; it only means something with a consent tool.
						'consentApi'        => function_exists( 'wp_has_consent' ) ? ( function_exists( 'wp_get_consent_type' ) && wp_get_consent_type() ? 'tool' : 'alone' ) : '',
						'privacyUrl'        => admin_url( 'admin.php?page=' . self::APP . '&tab=privacy' ),
						'setupUrl'          => admin_url( 'admin.php?page=' . self::APP . '&tab=setup' ),
						'appUrl'            => admin_url( 'admin.php?page=' . self::APP ),
						'productsUrl'       => admin_url( 'admin.php?page=' . self::APP . '&tab=products' ),
						'newUrl'            => wp_nonce_url( admin_url( 'admin-post.php?action=devenzi_showroom_new' ), 'devenzi_showroom_new' ),
						'exampleUrl'        => self::example_url(),
						'locale'            => determine_locale(),
					)
				);
			} elseif ( 'stats' === $tab ) {
				wp_localize_script(
					'devenzi-showroom-app',
					'devenziShowroomStats',
					array(
						'locale'      => str_replace( '_', '-', determine_locale() ),
						'counting'    => (bool) Devenzi_Showroom_Settings::get( 'countClicks' ),
						'canEarn'     => current_user_can( 'manage_options' ),
						'proUrl'      => self::pro_url(),
						'clicksUrl'   => rest_url( 'devenzi-showroom/v1/clicks' ),
						'settingsUrl' => admin_url( 'admin.php?page=' . self::APP . '&tab=settings' ),
					)
				);
			} elseif ( 'privacy' === $tab ) {
				wp_localize_script( 'devenzi-showroom-app', 'devenziShowroomPrivacy', Devenzi_Showroom_Privacy::boot() );
			} elseif ( isset( self::pro_tabs()[ $tab ] ) ) {
				/**
				 * A tab Pro added is open: its scripts and data.
				 *
				 * @param string $tab The tab.
				 */
				do_action( 'devenzi_showroom_admin_enqueue', $tab );
			} else {
				wp_enqueue_style( 'devenzi-showroom-studio-parts', DEVENZI_SHOWROOM_URL . 'assets/css/studio.css', array( 'devenzi-showroom-ui' ), DEVENZI_SHOWROOM_ASSET_VER );
				wp_localize_script(
					'devenzi-showroom-app',
					'devenziShowroomLibrary',
					array(
						'products'   => Devenzi_Showroom_Store::get_products(),
						'usage'      => (object) Devenzi_Showroom_Store::product_usage(),
						'layouts'    => array_map(
							static function ( $l ) {
								return array(
									'id'     => $l['id'],
									'name'   => $l['name'],
									'format' => $l['format'],
									// Self-filling layouts (shop source or Amazon search) take no manual products.
									'auto'   => Devenzi_Showroom_Store::is_live_list( $l ) ? 'amazon' : ( Devenzi_Showroom_Store::fills_itself( $l ) ? $l['options']['shopSource'] : '' ),
								);
							},
							Devenzi_Showroom_Store::list_layouts( -1 ) // All of them, for filtering and selection.
						),
						'pages'      => (object) Devenzi_Showroom_Store::layout_pages(),
						'direct'     => (object) Devenzi_Showroom_Store::product_pages(),
						'links'      => (object) Devenzi_Showroom_Links::all_status(),
						'offerLinks' => (object) Devenzi_Showroom_Links::all_offer_status(), // Product id => offer id => state.
						'live'       => (object) Devenzi_Showroom_Sync::live_map(),
						'clicks'     => (object) Devenzi_Showroom_Clicks::recent( 'product' ),
						'studioUrl'  => admin_url( 'admin.php?page=' . self::STUDIO . '&layout=' ),
						'locale'     => str_replace( '_', '-', determine_locale() ),
						'feeds'      => self::feed_sheet(),
					)
				);
			}
		}
	}

	/** The open tab of the app page; settings only for admins. */
	private static function tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( in_array( $tab, array( 'settings', 'setup', 'privacy', 'pro' ), true ) && Devenzi_Showroom_Settings::can_manage() ) {
			return $tab;
		}
		if ( isset( self::pro_tabs()[ $tab ] ) ) {
			return $tab;
		}
		return in_array( $tab, array( 'comparisons', 'products', 'stats' ), true ) ? $tab : 'overview';
	}

	/**
	 * Tabs Pro adds, in order: slug => [ label, icon, count (null: none), admin (only for admins), ort (helper place) ].
	 *
	 * @return array
	 */
	public static function pro_tabs() {
		/**
		 * Tabs of the app page that Pro adds.
		 *
		 * @param array $tabs slug => [ 'label' => string, 'icon' => string, 'count' => int|null, 'admin' => bool, 'ort' => string ].
		 */
		$tabs = (array) apply_filters( 'devenzi_showroom_admin_tabs', array() );
		$can  = Devenzi_Showroom_Settings::can_manage();
		return array_filter(
			$tabs,
			static function ( $t ) use ( $can ) {
				return is_array( $t ) && isset( $t['label'], $t['icon'] ) && ( $can || empty( $t['admin'] ) );
			}
		);
	}

	/** Where "Get Pro" leads: Freemius once Pro runs, else the product page. */
	public static function pro_url() {
		/**
		 * Link to Pro.
		 *
		 * @param string $url The "Pro" tab.
		 */
		return (string) apply_filters( 'devenzi_showroom_pro_url', admin_url( 'admin.php?page=' . self::APP . '&tab=pro' ) );
	}

	/** Tabs that run the React app. */
	private static function app_tabs() {
		return array_merge( array( 'settings', 'setup', 'products', 'stats', 'privacy' ), array_keys( self::pro_tabs() ) );
	}

	/** Feed data for the product sheet; without Pro there are no feeds. */
	private static function feed_sheet() {
		/**
		 * Feed data for the product sheet (names, last runs). Pro fills it.
		 *
		 * @param array $sheet No feeds.
		 */
		return apply_filters(
			'devenzi_showroom_feed_sheet',
			array(
				'has'       => false,
				'canManage' => Devenzi_Showroom_Settings::can_manage(),
				'feedsUrl'  => '',
				'names'     => (object) array(),
				'confirmed' => (object) array(),
				'maxAge'    => Devenzi_Showroom_Feed::MAX_AGE,
			)
		);
	}

	public function create_layout() {
		check_admin_referer( 'devenzi_showroom_new' );
		// Like a new post: contributors may edit, but not publish (see Devenzi_Showroom_Rest::can_publish()).
		if ( ! current_user_can( 'publish_posts' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'devenzi-product-boxes' ) );
		}
		$layout = Devenzi_Showroom_Store::create_layout( __( 'New comparison', 'devenzi-product-boxes' ) );
		if ( is_wp_error( $layout ) ) {
			wp_die( esc_html( $layout->get_error_message() ) );
		}
		wp_safe_redirect( self::studio_url( $layout['id'] ) );
		exit;
	}

	/** The comparison from the link, after nonce and rights are checked. */
	private static function layout_from_request( $action, $cap ) {
		$id = isset( $_GET['layout'] ) ? absint( $_GET['layout'] ) : 0;
		check_admin_referer( $action . '_' . $id );
		if ( ! $id || ! current_user_can( 'edit_posts' ) || ! current_user_can( $cap, $id ) || Devenzi_Showroom_Store::LAYOUT !== get_post_type( $id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'devenzi-product-boxes' ) );
		}
		return $id;
	}

	private static function action_url( $action, $id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . $action . '&layout=' . (int) $id ), $action . '_' . (int) $id );
	}

	public function copy_layout() {
		$from = self::layout_from_request( 'devenzi_showroom_copy', 'edit_post' );
		if ( ! current_user_can( 'publish_posts' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'devenzi-product-boxes' ) );
		}
		$copy = Devenzi_Showroom_Store::duplicate_layout( $from );
		if ( ! $copy || is_wp_error( $copy ) ) {
			wp_die( esc_html__( 'The comparison could not be copied.', 'devenzi-product-boxes' ) );
		}
		wp_safe_redirect( self::studio_url( $copy['id'] ) );
		exit;
	}

	public function trash_layout() {
		$id = self::layout_from_request( 'devenzi_showroom_trash', 'delete_post' );
		Devenzi_Showroom_Store::trash_layout( $id );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::APP . '&tab=comparisons&devenzi_showroom_trashed=' . $id ) );
		exit;
	}

	public function untrash_layout() {
		$id = self::layout_from_request( 'devenzi_showroom_untrash', 'delete_post' );
		Devenzi_Showroom_Store::restore_layout( $id );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::APP . '&tab=comparisons&devenzi_showroom_restored=' . $id ) );
		exit;
	}

	/** Deleted comparisons, to bring back after the "Undo" message is gone (WordPress empties the trash after 30 days). */
	private static function bin() {
		$bin = array_filter(
			Devenzi_Showroom_Store::trashed_layouts(),
			static function ( $l ) {
				return current_user_can( 'delete_post', $l['id'] );
			}
		);
		if ( ! $bin ) {
			return;
		}
		?>
		<details class="afs-lib-bin">
			<summary>
				<?php echo wp_kses( self::icon( 'trash' ), self::svg_kses() ); ?>
				<?php /* translators: %s: number of comparisons */ ?>
				<?php echo esc_html( sprintf( __( 'Recently deleted · %s', 'devenzi-product-boxes' ), number_format_i18n( count( $bin ) ) ) ); ?>
			</summary>
			<ul>
				<?php foreach ( $bin as $l ) : ?>
				<li>
					<span><?php echo esc_html( '' !== $l['name'] ? $l['name'] : __( 'Untitled comparison', 'devenzi-product-boxes' ) ); ?></span>
					<?php if ( $l['at'] ) : ?>
					<small><?php echo esc_html( wp_date( get_option( 'date_format' ), $l['at'] ) ); ?></small>
					<?php endif; ?>
					<a class="dz-btn dz-btn--s" href="<?php echo esc_url( self::action_url( 'devenzi_showroom_untrash', $l['id'] ) ); ?>"><?php echo wp_kses( self::icon( 'undo' ), self::svg_kses() ); ?><?php esc_html_e( 'Restore', 'devenzi-product-boxes' ); ?></a>
				</li>
				<?php endforeach; ?>
			</ul>
		</details>
		<?php
	}

	/** After deleting or restoring: a short message, with "Undo" after deleting. */
	private static function toast() {
		// phpcs:disable WordPress.Security.NonceVerification -- only decides which message to show.
		$trashed  = isset( $_GET['devenzi_showroom_trashed'] ) ? absint( $_GET['devenzi_showroom_trashed'] ) : 0;
		$restored = isset( $_GET['devenzi_showroom_restored'] ) ? absint( $_GET['devenzi_showroom_restored'] ) : 0;
		// phpcs:enable
		$post = get_post( $trashed ? $trashed : $restored );
		if ( ! $post || Devenzi_Showroom_Store::LAYOUT !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
			return '';
		}
		$name = '' !== $post->post_title ? $post->post_title : __( 'Untitled comparison', 'devenzi-product-boxes' );
		if ( $trashed && 'trash' === $post->post_status ) {
			$pages = Devenzi_Showroom_Store::layout_pages();
			$n     = isset( $pages[ $post->ID ] ) ? count( $pages[ $post->ID ] ) : 0;
			/* translators: %s: name of the comparison */
			$text = sprintf( __( '“%s” moved to the trash.', 'devenzi-product-boxes' ), $name );
			if ( $n ) {
				/* translators: %d: number of pages */
				$text .= ' ' . sprintf( _n( 'It was on %d page – it is missing there now.', 'It was on %d pages – it is missing there now.', $n, 'devenzi-product-boxes' ), $n );
			}
			$link = '<a href="' . esc_url( self::action_url( 'devenzi_showroom_untrash', $post->ID ) ) . '">' . esc_html__( 'Undo', 'devenzi-product-boxes' ) . '</a>';
		} elseif ( $restored && 'publish' === $post->post_status ) {
			/* translators: %s: name of the comparison */
			$text = sprintf( __( '“%s” is back.', 'devenzi-product-boxes' ), $name );
			$link = '';
		} else {
			return '';
		}
		return '<div class="dz-toast afs-toast" role="status"><span>' . esc_html( $text ) . '</span>' . $link . '</div>';
	}

	/** The example comparison from the first start, while it exists. */
	private static function example_url() {
		$l = Devenzi_Showroom_Store::list_layouts( 1 );
		return 1 === count( Devenzi_Showroom_Store::list_layouts( 2 ) ) && $l ? self::studio_url( $l[0]['id'] ) : '';
	}

	/**
	 * Content of a tab's header, or null for none.
	 *
	 * @param string $tab     Tab.
	 * @param array  $layouts Comparisons.
	 * @param string $new_url Link that makes a new comparison.
	 * @return array|null [ icon, title, line, state: [ label, ok|warn ], jumps: [ [ icon, title, line, jump|press|link, target ] ] ]
	 */
	private static function head_for( $tab, $layouts, $new_url ) {
		$app = admin_url( 'admin.php?page=' . self::APP );
		switch ( $tab ) {
			case 'comparisons':
				$pages  = Devenzi_Showroom_Store::layout_pages();
				$n      = count( $layouts );
				$nopage = count(
					array_filter(
						$layouts,
						static function ( $l ) use ( $pages ) {
							return empty( $pages[ $l['id'] ] );
						}
					)
				);
				return array(
					'table',
					__( 'Comparisons', 'devenzi-product-boxes' ),
					__( 'Tables, boxes and lists – each usable on many pages.', 'devenzi-product-boxes' ),
					$nopage
						/* translators: 1: number of comparisons, 2: how many of them are on no page */
						? array( sprintf( _n( '%1$d comparison · %2$d not on any page', '%1$d comparisons · %2$d not on any page', $n, 'devenzi-product-boxes' ), $n, $nopage ), 'warn' )
						/* translators: %d: number of comparisons */
						: array( sprintf( _n( '%d comparison, on a page', '%d comparisons, all on pages', $n, 'devenzi-product-boxes' ), $n ), 'ok' ),
					array_merge(
						array(
							array( 'plus', __( 'New comparison', 'devenzi-product-boxes' ), __( 'Starts with the look from your settings.', 'devenzi-product-boxes' ), 'link', $new_url ),
							array( 'table', __( 'All comparisons', 'devenzi-product-boxes' ), __( 'Format, products, clicks and pages at a glance.', 'devenzi-product-boxes' ), 'jump', '#afs-grid' ),
						),
						isset( self::pro_tabs()['opportunities'] ) ? array( array( 'link', __( 'Link opportunities', 'devenzi-product-boxes' ), __( 'Products your posts mention but do not link yet.', 'devenzi-product-boxes' ), 'link', $app . '&tab=opportunities' ) ) : array()
					),
				);
			case 'products':
				$n    = (int) wp_count_posts( Devenzi_Showroom_Store::PRODUCT )->publish;
				$dead = 0;
				foreach ( Devenzi_Showroom_Links::all_status() as $st ) {
					$dead += isset( $st['state'] ) && in_array( $st['state'], Devenzi_Showroom_Links::BROKEN, true ) ? 1 : 0;
				}
				$jumps = array(
					array( 'plus', __( 'New product', 'devenzi-product-boxes' ), __( 'Name first – the rest on its sheet.', 'devenzi-product-boxes' ), 'press', '.afs-lib-create' ),
					array( 'warn', __( 'Filters', 'devenzi-product-boxes' ), __( 'Find products without link, image or price.', 'devenzi-product-boxes' ), 'jump', '.afs-lib-side' ),
				);
				if ( isset( self::pro_tabs()['feeds'] ) ) {
					$jumps[] = array( 'rss', __( 'Feeds', 'devenzi-product-boxes' ), __( 'Prices and links from your networks and shops.', 'devenzi-product-boxes' ), 'link', $app . '&tab=feeds' );
				}
				return array(
					'package',
					__( 'Products', 'devenzi-product-boxes' ),
					__( 'Every product once – usable in all your comparisons.', 'devenzi-product-boxes' ),
					$dead
						/* translators: 1: number of products, 2: how many of them have a dead link */
						? array( sprintf( _n( '%1$d product · %2$d dead links', '%1$d products · %2$d dead links', $n, 'devenzi-product-boxes' ), $n, $dead ), 'warn' )
						/* translators: %d: number of products */
						: array( sprintf( _n( '%d product, all links work', '%d products, all links work', $n, 'devenzi-product-boxes' ), $n ), 'ok' ),
					$jumps,
				);
			case 'pro':
				$on = 'active' === (string) apply_filters( 'devenzi_showroom_pro', 'none' );
				return array(
					'zap',
					'Product Boxes Pro',
					__( 'What Pro adds, and how to try it.', 'devenzi-product-boxes' ),
					$on ? array( __( 'Active', 'devenzi-product-boxes' ), 'ok' ) : array( __( 'Not active', 'devenzi-product-boxes' ), '' ),
					array(),
				);
			case 'stats':
				$on    = (bool) Devenzi_Showroom_Settings::get( 'countClicks' );
				$sum   = $on ? (int) Devenzi_Showroom_Clicks::stats( 30 )['total'] : 0; // The same number as the page below.
				$jumps = array(
					array( 'chart', __( 'Over time', 'devenzi-product-boxes' ), __( 'Clicks per day, compared with before.', 'devenzi-product-boxes' ), 'jump', '.afs-st-kpis' ),
					array( 'pointer', __( 'Top lists', 'devenzi-product-boxes' ), __( 'Products, comparisons and pages by clicks.', 'devenzi-product-boxes' ), 'jump', '.afs-st-list' ),
				);
				if ( Devenzi_Showroom_Settings::can_manage() ) {
					$jumps[] = array( 'gear', __( 'Counting', 'devenzi-product-boxes' ), __( 'On, off, or only with consent.', 'devenzi-product-boxes' ), 'link', $app . '&tab=settings' );
				}
				return array(
					'chart',
					__( 'Statistics', 'devenzi-product-boxes' ),
					__( 'Which products and comparisons get clicked – without cookies.', 'devenzi-product-boxes' ),
					$on
						/* translators: %s: number of clicks */
						? array( sprintf( _n( '%s click in 30 days', '%s clicks in 30 days', $sum, 'devenzi-product-boxes' ), number_format_i18n( $sum ) ), 'ok' )
						: array( __( 'Counting is off', 'devenzi-product-boxes' ), 'warn' ),
					$jumps,
				);
			case 'privacy':
				$count   = (bool) Devenzi_Showroom_Settings::get( 'countClicks' );
				$consent = (bool) Devenzi_Showroom_Settings::get( 'clicksConsent' );
				return array(
					'shield',
					__( 'Privacy', 'devenzi-product-boxes' ),
					__( 'What comparisons load and send – and text for your policy.', 'devenzi-product-boxes' ),
					array( $count ? ( $consent ? __( 'Clicks counted only with consent', 'devenzi-product-boxes' ) : __( 'Clicks counted without cookies', 'devenzi-product-boxes' ) ) : __( 'No clicks counted', 'devenzi-product-boxes' ), 'ok' ),
					array(
						array( 'phone', __( 'On visitors’ screens', 'devenzi-product-boxes' ), __( 'What a page loads, and where it goes.', 'devenzi-product-boxes' ), 'jump', '#afs-privacy .afs-set-card:nth-of-type(1)' ),
						array( 'zap', __( 'From your server', 'devenzi-product-boxes' ), __( 'Background requests – nothing about your visitors.', 'devenzi-product-boxes' ), 'jump', '#afs-privacy .afs-set-card:nth-of-type(2)' ),
						array( 'copy', __( 'Copy the text', 'devenzi-product-boxes' ), __( 'Ready-made text for your privacy policy.', 'devenzi-product-boxes' ), 'press', '#afs-privacy .afs-set-card:nth-of-type(3) .dz-btn--primary' ),
					),
				);
			case 'settings':
				$tag = '' !== trim( (string) Devenzi_Showroom_Settings::get( 'amazonTag' ) );
				return array(
					'gear',
					__( 'Settings', 'devenzi-product-boxes' ),
					__( 'Amazon, links, ad notice and how new comparisons look.', 'devenzi-product-boxes' ),
					$tag ? array( __( 'Partner tag set', 'devenzi-product-boxes' ), 'ok' ) : array( __( 'No partner tag yet', 'devenzi-product-boxes' ), 'warn' ),
					array(
						array( 'shop', 'Amazon', __( 'Partner tag and marketplace.', 'devenzi-product-boxes' ), 'jump', '[data-devenzi-helfer-ort="showroom/einstellungen.amazon"]' ),
						array( 'shield', __( 'Ad notice', 'devenzi-product-boxes' ), __( 'The label the law and Amazon ask for.', 'devenzi-product-boxes' ), 'jump', '[data-devenzi-helfer-ort="showroom/einstellungen.kennzeichnung"]' ),
						array( 'plus-square', __( 'New comparisons', 'devenzi-product-boxes' ), __( 'The look every new comparison starts with.', 'devenzi-product-boxes' ), 'jump', '[data-devenzi-helfer-ort="showroom/einstellungen.neue-vergleiche"]' ),
					),
				);
		}
		/**
		 * The header of a tab Pro added: [ icon, title, line, [ state, tone ], jumps ], see tab_head().
		 *
		 * @param array|null $head Null.
		 * @param string     $tab  The tab.
		 * @param string     $app  URL of the app page.
		 */
		return apply_filters( 'devenzi_showroom_tab_head', null, $tab, $app );
	}

	/**
	 * Prints a tab header: icon, title, line, state chip and a few jump targets.
	 *
	 * @param array $h See head_for().
	 */
	private static function tab_head( $h ) {
		list( $icon, $title, $line, $state, $jumps ) = $h;
		echo '<div class="dz-tabhead"><span class="dz-tabhead-ic">' . wp_kses( self::icon( $icon ), self::svg_kses() ) . '</span>';
		echo '<div class="dz-tabhead-text"><h2>' . esc_html( $title ) . '</h2><p>' . esc_html( $line ) . '</p></div>';
		if ( $state ) {
			echo '<span class="dz-tabhead-state' . ( $state[1] ? ' is-' . esc_attr( $state[1] ) : '' ) . '" role="status"><i></i><span>' . esc_html( $state[0] ) . '</span></span>';
		}
		echo '<div class="dz-tabhead-jumps">';
		foreach ( $jumps as $j ) {
			if ( 'link' === $j[3] ) {
				echo '<a class="dz-jump" href="' . esc_url( $j[4] ) . '">';
			} else {
				echo '<button type="button" class="dz-jump" data-dz-' . esc_attr( $j[3] ) . '="' . esc_attr( $j[4] ) . '">';
			}
			echo '<span class="dz-jump-ic">' . wp_kses( self::icon( $j[0] ), self::svg_kses() ) . '</span><span class="dz-jump-text"><b>' . esc_html( $j[1] ) . '</b><small>' . esc_html( $j[2] ) . '</small></span>' . wp_kses( self::icon( 'arrow-right' ), self::svg_kses() );
			echo 'link' === $j[3] ? '</a>' : '</button>';
		}
		echo '</div></div>';
	}

	public static function studio_url( $id ) {
		return admin_url( 'admin.php?page=' . self::STUDIO . '&layout=' . (int) $id );
	}

	/* App page */

	public function app_page() {
		$layouts = Devenzi_Showroom_Store::list_layouts();
		$new_url = wp_nonce_url( admin_url( 'admin-post.php?action=devenzi_showroom_new' ), 'devenzi_showroom_new' );
		$formats = array(
			'table'    => array( 'table', __( 'Table', 'devenzi-product-boxes' ) ),
			'cards'    => array( 'cards', __( 'Cards', 'devenzi-product-boxes' ) ),
			'carousel' => array( 'cards', __( 'Carousel', 'devenzi-product-boxes' ) ),
			'podium'   => array( 'podium', __( 'Podium', 'devenzi-product-boxes' ) ),
			'box'      => array( 'box', __( 'Box', 'devenzi-product-boxes' ) ),
			'shop'     => array( 'shop', __( 'Shop', 'devenzi-product-boxes' ) ),
		);
		?>
		<div class="dz-app afs-app">
			<div class="dz-apphead">
				<span class="dz-apptile"><?php echo wp_kses( self::icon( 'table' ), self::svg_kses() ); ?></span>
				<div class="dz-apphead-text">
					<h1><?php esc_html_e( 'Product Boxes', 'devenzi-product-boxes' ); ?></h1>
					<p><?php esc_html_e( 'Comparison tables, product boxes and lists – designed right on the live preview.', 'devenzi-product-boxes' ); ?></p>
				</div>
				<?php // The helper may highlight this button; a link never creates a comparison by itself. ?>
				<a class="dz-new afs-new-btn" data-devenzi-helfer-ort="showroom/vergleich-neu" href="<?php echo esc_url( $new_url ); ?>"><span class="dz-new-plus"><?php echo wp_kses( self::icon( 'plus' ), self::svg_kses() ); ?></span><span class="dz-new-text"><?php esc_html_e( 'New comparison', 'devenzi-product-boxes' ); ?></span></a>
			</div>

			<?php ob_start(); ?>
				<a class="<?php echo 'overview' === self::tab() ? 'is-on' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::APP ) ); ?>">
					<?php echo wp_kses( self::icon( 'home' ), self::svg_kses() ); ?>
					<span class="dz-tab-l"><?php esc_html_e( 'Overview', 'devenzi-product-boxes' ); ?></span>
				</a>
				<a class="<?php echo 'comparisons' === self::tab() ? 'is-on' : ''; ?>" data-devenzi-helfer-ort="showroom/vergleiche" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::APP . '&tab=comparisons' ) ); ?>">
					<?php echo wp_kses( self::icon( 'table' ), self::svg_kses() ); ?>
					<span class="dz-tab-l"><?php esc_html_e( 'Comparisons', 'devenzi-product-boxes' ); ?></span>
					<b><?php echo esc_html( number_format_i18n( count( $layouts ) ) ); ?></b>
				</a>
				<a class="<?php echo 'products' === self::tab() ? 'is-on' : ''; ?>" data-devenzi-helfer-ort="showroom/produkte" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::APP . '&tab=products' ) ); ?>">
					<?php echo wp_kses( self::icon( 'package' ), self::svg_kses() ); ?>
					<span class="dz-tab-l"><?php esc_html_e( 'Products', 'devenzi-product-boxes' ); ?></span>
					<b><?php echo esc_html( number_format_i18n( (int) wp_count_posts( Devenzi_Showroom_Store::PRODUCT )->publish ) ); ?></b>
				</a>
				<?php foreach ( self::pro_tabs() as $pro_slug => $pro_tab ) : ?>
				<a class="<?php echo $pro_slug === self::tab() ? 'is-on' : ''; ?>"<?php echo empty( $pro_tab['ort'] ) ? '' : ' data-devenzi-helfer-ort="' . esc_attr( $pro_tab['ort'] ) . '"'; ?> href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::APP . '&tab=' . $pro_slug ) ); ?>">
					<?php echo wp_kses( self::icon( $pro_tab['icon'] ), self::svg_kses() ); ?>
					<span class="dz-tab-l"><?php echo esc_html( $pro_tab['label'] ); ?></span>
					<?php if ( isset( $pro_tab['count'] ) ) : ?>
						<?php // Rendered even at 0 so the tab can update the count. ?>
					<b<?php echo $pro_tab['count'] ? '' : ' hidden'; ?>><?php echo esc_html( number_format_i18n( (int) $pro_tab['count'] ) ); ?></b>
					<?php endif; ?>
				</a>
				<?php endforeach; ?>
				<a class="<?php echo 'stats' === self::tab() ? 'is-on' : ''; ?>" data-devenzi-helfer-ort="showroom/statistik" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::APP . '&tab=stats' ) ); ?>">
					<?php echo wp_kses( self::icon( 'chart' ), self::svg_kses() ); ?>
					<span class="dz-tab-l"><?php esc_html_e( 'Statistics', 'devenzi-product-boxes' ); ?></span>
				</a>
				<?php if ( Devenzi_Showroom_Settings::can_manage() ) : ?>
				<a class="<?php echo 'pro' === self::tab() ? 'is-on' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::APP . '&tab=pro' ) ); ?>">
					<?php echo wp_kses( self::icon( 'zap' ), self::svg_kses() ); ?>
					<span class="dz-tab-l"><?php esc_html_e( 'Pro', 'devenzi-product-boxes' ); ?></span>
				</a>
				<?php endif; ?>
				<?php if ( Devenzi_Showroom_Settings::can_manage() ) : ?>
				<?php // Separator before the settings tabs. ?>
				<span class="dz-tabs-sep" aria-hidden="true"></span>
				<a class="<?php echo 'privacy' === self::tab() ? 'is-on' : ''; ?>" data-devenzi-helfer-ort="showroom/datenschutz" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::APP . '&tab=privacy' ) ); ?>">
					<?php echo wp_kses( self::icon( 'shield' ), self::svg_kses() ); ?>
					<span class="dz-tab-l"><?php esc_html_e( 'Privacy', 'devenzi-product-boxes' ); ?></span>
				</a>
				<a class="<?php echo 'settings' === self::tab() ? 'is-on' : ''; ?>" data-devenzi-helfer-ort="showroom/einstellungen" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::APP . '&tab=settings' ) ); ?>">
					<?php echo wp_kses( self::icon( 'gear' ), self::svg_kses() ); ?>
					<span class="dz-tab-l"><?php esc_html_e( 'Settings', 'devenzi-product-boxes' ); ?></span>
				</a>
				<?php endif; ?>
			<?php $links = ob_get_clean(); ?>
			<?php // Sticky bar while scrolling; the wrapper takes no space. ?>
			<div class="dz-stickybar-wrap"><div class="dz-stickybar" data-dz-stickybar inert>
				<span class="dz-apptile"><?php echo wp_kses( self::icon( 'table' ), self::svg_kses() ); ?></span>
				<strong><?php esc_html_e( 'Product Boxes', 'devenzi-product-boxes' ); ?></strong>
				<nav class="dz-tabs" aria-label="<?php esc_attr_e( 'Sections', 'devenzi-product-boxes' ); ?>"><?php echo wp_kses( $links, self::svg_kses() ); ?></nav>
				<a class="dz-new" href="<?php echo esc_url( $new_url ); ?>"><span class="dz-new-plus"><?php echo wp_kses( self::icon( 'plus' ), self::svg_kses() ); ?></span><span class="dz-new-text"><?php esc_html_e( 'New comparison', 'devenzi-product-boxes' ); ?></span></a>
			</div></div>
			<?php $head = self::head_for( self::tab(), $layouts, $new_url ); ?>
			<?php // Tab bar and tab header share one box. ?>
			<div class="dz-headbox<?php echo $head ? ' has-head' : ''; ?>">
				<nav class="dz-tabs" aria-label="<?php esc_attr_e( 'Sections', 'devenzi-product-boxes' ); ?>" data-dz-tabbar><?php echo wp_kses( $links, self::svg_kses() ); ?></nav>
				<?php
				if ( $head ) {
					self::tab_head( $head );
				}
				?>
			</div>

			<?php if ( in_array( self::tab(), self::app_tabs(), true ) ) : ?>
			<div id="afs-<?php echo esc_attr( self::tab() ); ?>" class="afs-<?php echo esc_attr( self::tab() ); ?>">
				<div class="afs-set-loading"><i></i><i></i><i></i></div>
			</div>
		</div>
				<?php
				return;
			endif;
			?>

			<?php if ( 'pro' === self::tab() ) : ?>
				<?php Devenzi_Showroom_Upgrade::render(); ?>
		</div>
				<?php
				return;
			endif;
			?>

			<?php if ( 'overview' === self::tab() ) : ?>
				<?php Devenzi_Showroom_Overview::render( $layouts, $new_url ); ?>
			<?php echo wp_kses( self::toast(), self::svg_kses() ); ?>
		</div>
				<?php
				return;
			endif;
			?>

			<div class="afs-grid" id="afs-grid">
				<?php $clicks = Devenzi_Showroom_Clicks::recent( 'layout' ); ?>
				<?php $pages = Devenzi_Showroom_Store::layout_pages(); // From the index, no scan. ?>
				<?php foreach ( $layouts as $l ) : ?>
					<?php $on = isset( $pages[ $l['id'] ] ) ? $pages[ $l['id'] ] : array(); ?>
					<div class="afs-tile">
					<a class="afs-tile-link" href="<?php echo esc_url( self::studio_url( $l['id'] ) ); ?>">
						<span class="afs-tile-art afs-tile-art--<?php echo esc_attr( $l['format'] ); ?>" style="--afs-accent:<?php echo esc_attr( $l['style']['accent'] ); ?>">
							<span class="dz-chip-dark"><?php echo wp_kses( self::icon( $formats[ $l['format'] ][0] ), self::svg_kses() ); ?><?php echo esc_html( $formats[ $l['format'] ][1] ); ?></span>
							<?php if ( Devenzi_Showroom_Store::finder_live( $l ) ) : ?>
							<span class="dz-chip-dark afs-tile-finder"><?php esc_html_e( 'Finder', 'devenzi-product-boxes' ); ?></span>
							<?php endif; ?>
							<?php $live = Devenzi_Showroom_Store::is_live_list( $l ) ? Devenzi_Showroom_Live::status( $l['options']['amazon'] ) : null; ?>
							<?php if ( $live ) : ?>
							<span class="dz-chip-dark afs-tile-finder afs-tile-live"><?php esc_html_e( 'Amazon live', 'devenzi-product-boxes' ); ?></span>
							<?php endif; ?>
							<i></i><i></i><i></i>
						</span>
						<span class="afs-tile-body">
							<strong><?php echo esc_html( $l['name'] ); ?></strong>
							<span class="dz-traits">
								<span title="<?php esc_attr_e( 'Products in this comparison', 'devenzi-product-boxes' ); ?>"><?php echo wp_kses( self::icon( 'package' ), self::svg_kses() ); ?><?php echo esc_html( number_format_i18n( Devenzi_Showroom_Store::shown_count( $l ) ) ); ?></span>
								<span title="<?php esc_attr_e( 'Clicks on partner links in the last 30 days', 'devenzi-product-boxes' ); ?>"><?php echo wp_kses( self::icon( 'pointer' ), self::svg_kses() ); ?><?php echo esc_html( number_format_i18n( isset( $clicks[ $l['id'] ] ) ? $clicks[ $l['id'] ] : 0 ) ); ?></span>
								<?php /* translators: %d: number of pages */ ?>
								<span class="<?php echo $on ? '' : 'afs-tile-nopage'; ?>" title="<?php echo esc_attr( $on ? sprintf( _n( 'Shown on %d page', 'Shown on %d pages', count( $on ), 'devenzi-product-boxes' ), count( $on ) ) : __( 'Not on any page yet', 'devenzi-product-boxes' ) ); ?>"><?php echo wp_kses( self::icon( 'file' ), self::svg_kses() ); ?><?php echo esc_html( number_format_i18n( count( $on ) ) ); ?></span>
								<span title="<?php esc_attr_e( 'Last changed', 'devenzi-product-boxes' ); ?>"><?php echo wp_kses( self::icon( 'clock' ), self::svg_kses() ); ?><?php echo esc_html( human_time_diff( (int) $l['modified'] ) ); ?></span>
								<?php if ( $live && in_array( $live['state'], array( 'error', 'stale' ), true ) ) : ?>
								<span class="dz-chip-dark afs-tile-warn" title="<?php echo esc_attr( 'error' === $live['state'] ? $live['error'] : __( 'The Amazon products are too old to be shown – the next sync loads them again.', 'devenzi-product-boxes' ) ); ?>"><?php echo 'error' === $live['state'] ? esc_html__( 'Amazon error', 'devenzi-product-boxes' ) : esc_html__( 'Not up to date', 'devenzi-product-boxes' ); ?></span>
								<?php endif; ?>
							</span>
						</span>
					</a>
					<details class="afs-tile-menu">
						<?php /* translators: %s: name of the comparison */ ?>
						<summary title="<?php esc_attr_e( 'More', 'devenzi-product-boxes' ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'More for “%s”', 'devenzi-product-boxes' ), $l['name'] ) ); ?>"><?php echo wp_kses( self::icon( 'dots' ), self::svg_kses() ); ?></summary>
						<div class="afs-tile-pop">
							<?php if ( $on ) : ?>
							<span class="afs-tile-pop-h"><?php esc_html_e( 'Shown on', 'devenzi-product-boxes' ); ?></span>
								<?php foreach ( array_slice( $on, 0, 6 ) as $pg ) : ?>
									<?php $href = $pg['url'] ? $pg['url'] : $pg['edit']; ?>
									<?php if ( $href ) : ?>
							<a class="afs-tile-page" href="<?php echo esc_url( $href ); ?>"><?php echo wp_kses( self::icon( 'file' ), self::svg_kses() ); ?><span><?php echo esc_html( '' !== $pg['title'] ? $pg['title'] : __( '(no title)', 'devenzi-product-boxes' ) ); ?></span><?php echo 'publish' === $pg['status'] ? '' : '<small>' . esc_html( get_post_status_object( $pg['status'] ) ? get_post_status_object( $pg['status'] )->label : $pg['status'] ) . '</small>'; ?></a>
									<?php endif; ?>
								<?php endforeach; ?>
								<?php if ( count( $on ) > 6 ) : ?>
									<?php /* translators: %d: number of further pages */ ?>
							<span class="afs-tile-pop-more"><?php echo esc_html( sprintf( _n( 'and %d more page', 'and %d more pages', count( $on ) - 6, 'devenzi-product-boxes' ), count( $on ) - 6 ) ); ?></span>
								<?php endif; ?>
							<hr>
							<?php endif; ?>
							<?php if ( current_user_can( 'publish_posts' ) ) : ?>
							<a href="<?php echo esc_url( self::action_url( 'devenzi_showroom_copy', $l['id'] ) ); ?>"><?php echo wp_kses( self::icon( 'copy' ), self::svg_kses() ); ?><?php esc_html_e( 'Duplicate', 'devenzi-product-boxes' ); ?></a>
							<?php endif; ?>
							<?php if ( current_user_can( 'delete_post', $l['id'] ) ) : ?>
							<a class="is-danger" href="<?php echo esc_url( self::action_url( 'devenzi_showroom_trash', $l['id'] ) ); ?>"><?php echo wp_kses( self::icon( 'trash' ), self::svg_kses() ); ?><?php esc_html_e( 'Move to trash', 'devenzi-product-boxes' ); ?></a>
							<?php endif; ?>
						</div>
					</details>
					</div>
				<?php endforeach; ?>
				<?php if ( current_user_can( 'publish_posts' ) ) : ?>
				<a class="afs-tile afs-tile--new" href="<?php echo esc_url( $new_url ); ?>">
					<span class="dz-plus"><?php echo wp_kses( self::icon( 'plus' ), self::svg_kses() ); ?></span>
					<strong><?php esc_html_e( 'New comparison', 'devenzi-product-boxes' ); ?></strong>
				</a>
				<?php endif; ?>
			</div>
			<?php self::bin(); ?>
			<?php echo wp_kses( self::toast(), self::svg_kses() ); ?>
		</div>
		<?php
	}

	/* Studio document */

	public function studio_document() {
		$id = isset( $_GET['layout'] ) ? absint( $_GET['layout'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! current_user_can( 'edit_posts' ) || ( $id && ! current_user_can( 'edit_post', $id ) ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'devenzi-product-boxes' ) );
		}
		$layout = $id ? Devenzi_Showroom_Store::get_layout( $id ) : null;
		if ( ! $layout ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::APP . '&tab=comparisons' ) );
			exit;
		}

		$asset = include DEVENZI_SHOWROOM_DIR . 'build/studio.asset.php';
		wp_register_style( 'devenzi-showroom-ui', DEVENZI_SHOWROOM_URL . 'assets/css/ui.css', array(), DEVENZI_SHOWROOM_ASSET_VER );
		wp_register_style( 'devenzi-showroom-studio', DEVENZI_SHOWROOM_URL . 'assets/css/studio.css', array( 'devenzi-showroom-ui' ), DEVENZI_SHOWROOM_ASSET_VER );
		wp_register_script( 'devenzi-showroom-studio', DEVENZI_SHOWROOM_URL . 'build/studio.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'devenzi-showroom-studio', 'devenzi-product-boxes', DEVENZI_SHOWROOM_DIR . 'languages' );
		wp_localize_script(
			'devenzi-showroom-studio',
			'devenziShowroomStudio',
			array(
				'layout'       => $layout,
				'products'     => Devenzi_Showroom_Store::get_products(),
				'live'         => (object) Devenzi_Showroom_Sync::live_map(),
				'amazonReady'  => Devenzi_Showroom_Sync::ready(),
				'liveIndexes'  => Devenzi_Showroom_Live::indexes(),
				'frontendCss'  => DEVENZI_SHOWROOM_URL . 'assets/css/frontend.css?ver=' . DEVENZI_SHOWROOM_ASSET_VER,
				/**
				 * Scripts of the studio preview, in order (Pro adds its formats and the finder).
				 *
				 * @param string[] $urls The free frontend script.
				 */
				'frontendJs'   => array_values( (array) apply_filters( 'devenzi_showroom_frontend_js', array( DEVENZI_SHOWROOM_URL . 'assets/js/frontend.js?ver=' . DEVENZI_SHOWROOM_ASSET_VER ) ) ),
				'dashboardUrl' => admin_url( 'admin.php?page=' . self::APP . '&tab=comparisons' ),
				'locale'       => str_replace( '_', '-', determine_locale() ),
				'columnLabels' => array_combine( Devenzi_Showroom_Store::COLUMNS, array_map( array( 'Devenzi_Showroom_Render', 'column_label' ), Devenzi_Showroom_Store::COLUMNS ) ),
				'styles'       => Devenzi_Showroom_Styles::get(),
				'themeColours' => Devenzi_Showroom_Styles::theme_colours(),
				'clicks'       => (object) Devenzi_Showroom_Clicks::recent( 'product', $layout['id'] ),
				// Opened over the block editor: "back" closes the overlay instead of navigating.
				'embedded'     => ! empty( $_GET['embed'] ), // phpcs:ignore WordPress.Security.NonceVerification
				'feeds'        => self::feed_sheet(),
				'proUrl'       => self::pro_url(),
			)
		);

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $layout['name'] . ' – ' . __( 'Product Boxes', 'devenzi-product-boxes' ) ); ?></title>
		<?php wp_print_styles( array( 'devenzi-showroom-studio' ) ); ?>
</head>
<body class="dz-studio">
<div id="afs-studio"><div class="dz-boot"><span></span></div></div>
		<?php
		/**
		 * Script handles the studio prints before its own (so their hooks are there when it starts); Pro adds its tools here.
		 *
		 * @param string[] $handles None.
		 */
		wp_print_scripts( array_merge( (array) apply_filters( 'devenzi_showroom_studio_scripts', array() ), array( 'devenzi-showroom-studio' ) ) );
		?>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Inline line icons (24px grid, stroke 1.75). Same set as src/studio/icons.js.
	 */
	/** Tags and attributes of the admin markup echoed through wp_kses(): icons, tab links, messages. */
	public static function svg_kses() {
		$svg = array(
			'class'             => true,
			'viewbox'           => true,
			'fill'              => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linecap'    => true,
			'stroke-linejoin'   => true,
			'aria-hidden'       => true,
			'focusable'         => true,
			'xmlns'             => true,
			'width'             => true,
			'height'            => true,
		);
		$shape = array(
			'd'            => true,
			'x'            => true,
			'y'            => true,
			'x1'           => true,
			'y1'           => true,
			'x2'           => true,
			'y2'           => true,
			'cx'           => true,
			'cy'           => true,
			'r'            => true,
			'rx'           => true,
			'ry'           => true,
			'width'        => true,
			'height'       => true,
			'points'       => true,
			'fill'         => true,
			'stroke'       => true,
			'stroke-width' => true,
			'opacity'      => true,
			'transform'    => true,
		);
		return array(
			'svg'      => $svg,
			'g'        => $shape,
			'path'     => $shape,
			'rect'     => $shape,
			'circle'   => $shape,
			'ellipse'  => $shape,
			'line'     => $shape,
			'polyline' => $shape,
			'polygon'  => $shape,
			'a'        => array(
				'class'                   => true,
				'href'                    => true,
				'data-devenzi-helfer-ort' => true,
				'aria-current'            => true,
			),
			'span'     => array(
				'class'       => true,
				'aria-hidden' => true,
			),
			'b'        => array( 'hidden' => true ),
			'div'      => array(
				'class' => true,
				'role'  => true,
			),
		);
	}

	public static function icon( $name ) {
		$paths = array(
			'table'        => '<rect x="3" y="4" width="18" height="16" rx="3"/><path d="M3 10h18M9 10v10"/>',
			'cards'        => '<rect x="3" y="4" width="7.5" height="16" rx="2"/><rect x="13.5" y="4" width="7.5" height="16" rx="2"/>',
			'box'          => '<rect x="3" y="5" width="18" height="14" rx="3"/><rect x="6" y="8" width="5" height="8" rx="1.5"/><path d="M14 9h4M14 12h3M14 15h4"/>',
			'plus'         => '<path d="M12 5v14M5 12h14"/>',
			'plus-square'  => '<rect x="4" y="4" width="16" height="16" rx="3"/><path d="M12 8v8M8 12h8"/>',
			'arrow-right'  => '<path d="M5 12h14M13 6l6 6-6 6"/>',
			'home'         => '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h5v-6h4v6h5V10"/>',
			'bell'         => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 21h4"/>',
			'warn'         => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5v.1"/>',
			'bulb'         => '<path d="M9 18h6M10 21h4M12 3a6 6 0 0 0-3.5 10.9c.6.5 1 1.2 1 2.1h5c0-.9.4-1.6 1-2.1A6 6 0 0 0 12 3z"/>',
			'check'        => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
			'package'      => '<path d="M3.5 7.5 12 3l8.5 4.5L12 12 3.5 7.5Z"/><path d="M3.5 7.5v9L12 21l8.5-4.5v-9M12 12v9"/>',
			'brush'        => '<path d="M14.5 4.5 19.5 9.5 11 18l-5-5 8.5-8.5Z"/><path d="M6 13c-2 0-3 1.5-3 3.5V20h3.5C8.5 20 10 19 10 17"/>',
			'shield'       => '<path d="M12 3 5 6v6c0 4.5 3 7.5 7 9 4-1.5 7-4.5 7-9V6l-7-3Z"/><path d="m9 12 2 2 4-4"/>',
			'zap'          => '<path d="M13 3 5 13h6l-1 8 8-10h-6l1-8Z"/>',
			'phone'        => '<rect x="7" y="3" width="10" height="18" rx="2.5"/><path d="M11 18h2"/>',
			'dots'         => '<circle cx="6" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="18" cy="12" r="1.6"/>',
			'copy'         => '<rect x="8" y="8" width="12" height="12" rx="2.5"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>',
			'trash'        => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
			'undo'         => '<path d="M9 14 4 9l5-5M4 9h11a5 5 0 0 1 0 10h-3"/>',
			'clock'        => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
			'gear'         => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.6 1.6 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.6 1.6 0 0 0-1.8-.3 1.6 1.6 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.6 1.6 0 0 0-1-1.5 1.6 1.6 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.6 1.6 0 0 0 .3-1.8 1.6 1.6 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.6 1.6 0 0 0 1.5-1 1.6 1.6 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.6 1.6 0 0 0 1.8.3H9a1.6 1.6 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.6 1.6 0 0 0 1 1.5 1.6 1.6 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.6 1.6 0 0 0-.3 1.8V9a1.6 1.6 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.6 1.6 0 0 0-1.5 1Z"/>',
			'shop'         => '<path d="M4.5 8.5h15l-1.2 11.5H5.7L4.5 8.5Z"/><path d="M8.5 8.5V7a3.5 3.5 0 0 1 7 0v1.5"/>',
			'podium'       => '<path d="M9 10h6v10H9zM3 14h6v6H3zM15 16h6v4h-6zM12 3.5l1 2 2.2.3-1.6 1.5.4 2.2-2-1-2 1 .4-2.2-1.6-1.5 2.2-.3z"/>',
			'chart'        => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
			'file'         => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8l-5-5Z"/><path d="M14 3v5h5M9 13h6M9 17h4"/>',
			'pointer'      => '<path d="m5 3 14 7-6 1.8L11 18 5 3Z"/>',
			'link'         => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
			'rss'          => '<path d="M5 11a8 8 0 0 1 8 8M5 5a14 14 0 0 1 14 14"/><circle cx="6" cy="18" r="1.25"/>',
		);
		$inner = isset( $paths[ $name ] ) ? $paths[ $name ] : '';
		return '<svg class="dz-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>';
	}
}
