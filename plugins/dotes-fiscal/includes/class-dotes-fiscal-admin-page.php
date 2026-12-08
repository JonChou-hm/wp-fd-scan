<?php
/**
 * Plugin page shell shared with the other Dotes plugins: menu with one
 * submenu per tab, header with the status, tab navigation and save bar.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin page of Dotes Fiscal.
 */
class Dotes_Fiscal_Admin_Page {

	const SLUG = 'dotes-fiscal';
	const HOOK = 'toplevel_page_dotes-fiscal';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_menu', array( __CLASS__, 'remove_duplicate_submenu' ), 999 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( DOTES_FISCAL_PLUGIN_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Tabs of the page. "form" tabs live inside the settings form (options.php)
	 * and get the save bar; the content of each tab is printed by the
	 * "dotes_fiscal_admin_tab_content_{slug}" action.
	 *
	 * @return array<string,array{label:string,emoji:string,form?:bool}>
	 */
	public static function get_tabs() {
		$tabs = array(
			'diagnostic'  => array(
				'label' => __( 'Ready for NF-e?', 'dotes-fiscal' ),
				'emoji' => '✅',
			),
			'catalog'     => array(
				'label' => __( 'Products', 'dotes-fiscal' ),
				'emoji' => '📦',
			),
			'certificate' => array(
				'label' => __( 'Certificate', 'dotes-fiscal' ),
				'emoji' => '🔐',
			),
			'settings'    => array(
				'label' => __( 'Settings', 'dotes-fiscal' ),
				'emoji' => '⚙️',
				'form'  => true,
			),
			'nfe'         => array(
				'label' => __( 'Dotes NF-e', 'dotes-fiscal' ),
				'emoji' => '🧾',
			),
			'support'     => array(
				'label' => __( 'Support', 'dotes-fiscal' ),
				'emoji' => '🆘',
			),
		);

		/**
		 * Filters the tabs of the plugin page (slug => label, emoji, form).
		 *
		 * @param array $tabs Tabs.
		 */
		return (array) apply_filters( 'dotes_fiscal_admin_tabs', $tabs );
	}

	/**
	 * Label of a tab with its emoji.
	 *
	 * @param array $tab Tab.
	 * @return string
	 */
	private static function tab_label( $tab ) {
		return ( ! empty( $tab['emoji'] ) ? $tab['emoji'] . ' ' : '' ) . (string) $tab['label'];
	}

	/**
	 * Menu: the plugin page and one submenu per tab ("dotes-fiscal#tab-x").
	 */
	public static function add_menu() {
		$capability = dotes_fiscal_capability();

		add_menu_page(
			__( 'Dotes Fiscal', 'dotes-fiscal' ),
			__( 'Dotes Fiscal', 'dotes-fiscal' ),
			$capability,
			self::SLUG,
			array( __CLASS__, 'render_page' ),
			'dashicons-media-spreadsheet',
			56
		);

		foreach ( self::get_tabs() as $slug => $tab ) {
			add_submenu_page(
				self::SLUG,
				$tab['label'],
				self::tab_label( $tab ),
				$capability,
				self::SLUG . '#tab-' . sanitize_key( $slug ),
				array( __CLASS__, 'render_page' )
			);
		}
	}

	/**
	 * Removes the automatic submenu that repeats the top-level item.
	 */
	public static function remove_duplicate_submenu() {
		remove_submenu_page( self::SLUG, self::SLUG );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( dotes_fiscal_page_url() ) . '">' . esc_html__( 'Settings', 'dotes-fiscal' ) . '</a>' );
		return $links;
	}

	/**
	 * Dotes header: logo, plugin name, version and status of the store.
	 */
	public static function render_header() {
		$totals = Dotes_Fiscal_Diagnostic::totals();
		?>
		<header class="dotes-header">
			<a class="dotes-header__brand" href="https://dotes.com.br/" target="_blank" rel="noopener">
				<img src="<?php echo esc_url( DOTES_FISCAL_PLUGIN_URL . 'assets/images/dotes-logo.svg' ); ?>" alt="<?php esc_attr_e( 'Dotes', 'dotes-fiscal' ); ?>" width="96" height="31">
			</a>
			<span class="dotes-header__divider" aria-hidden="true"></span>
			<div class="dotes-header__title">
				<h1><?php esc_html_e( 'Dotes Fiscal', 'dotes-fiscal' ); ?></h1>
				<p><?php esc_html_e( 'Fiscal data of the catalog and the A1 certificate, ready for any NF-e issuer', 'dotes-fiscal' ); ?></p>
			</div>
			<div class="dotes-header__meta">
				<span class="dotes-header__version">v<?php echo esc_html( DOTES_FISCAL_VERSION ); ?></span>
				<?php if ( $totals['red'] > 0 ) : ?>
					<a class="dotes-header__status is-warning dotes-tab-link" href="#tab-diagnostic">
						<?php
						/* translators: %d: number of items. */
						echo esc_html( sprintf( _n( '%d item to fix', '%d items to fix', $totals['red'], 'dotes-fiscal' ), $totals['red'] ) );
						?>
					</a>
				<?php elseif ( $totals['yellow'] > 0 ) : ?>
					<a class="dotes-header__status is-off dotes-tab-link" href="#tab-diagnostic">
						<?php
						/* translators: %d: number of items. */
						echo esc_html( sprintf( _n( '%d item to review', '%d items to review', $totals['yellow'], 'dotes-fiscal' ), $totals['yellow'] ) );
						?>
					</a>
				<?php else : ?>
					<span class="dotes-header__status is-ok"><?php esc_html_e( 'Store ready for NF-e', 'dotes-fiscal' ); ?></span>
				<?php endif; ?>
			</div>
		</header>
		<?php
	}

	/**
	 * Sticky save bar of the settings form.
	 */
	public static function render_save_bar() {
		?>
		<div class="dotes-savebar">
			<span class="dotes-savebar__hint" aria-live="polite"></span>
			<button type="submit" class="button button-primary">
				<span class="dashicons dashicons-saved" aria-hidden="true"></span>
				<?php esc_html_e( 'Save settings', 'dotes-fiscal' ); ?>
			</button>
		</div>
		<?php
	}

	/**
	 * Opens a card with an icon.
	 *
	 * @param string $title Title.
	 * @param string $icon  Dashicon class.
	 * @param string $intro Text under the title.
	 * @param string $id    HTML ID.
	 */
	public static function open_section( $title, $icon, $intro = '', $id = '' ) {
		echo '<div class="dotes-fiscal-section"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>';
		echo '<h3><span class="dashicons ' . esc_attr( $icon ) . '" aria-hidden="true"></span>' . esc_html( $title ) . '</h3>';
		if ( '' !== $intro ) {
			echo '<p class="dotes-fiscal-section__intro">' . esc_html( $intro ) . '</p>';
		}
	}

	/**
	 * Closes a card.
	 */
	public static function close_section() {
		echo '</div>';
	}

	/**
	 * Plugin page.
	 */
	public static function render_page() {
		if ( ! current_user_can( dotes_fiscal_capability() ) ) {
			return;
		}
		include DOTES_FISCAL_PLUGIN_PATH . 'templates/admin-page.php';
	}

	/**
	 * Styles and scripts of the page.
	 *
	 * @param string $hook Admin page.
	 */
	public static function enqueue( $hook ) {
		if ( self::HOOK !== $hook ) {
			return;
		}
		$url  = DOTES_FISCAL_PLUGIN_URL . 'assets/';
		$ver  = DOTES_FISCAL_VERSION;
		$lang = DOTES_FISCAL_PLUGIN_PATH . 'languages';

		wp_enqueue_style( 'dotes-fiscal-admin-ui', $url . 'css/admin-ui.css', array(), $ver );
		wp_enqueue_style( 'dotes-fiscal-admin', $url . 'css/admin.css', array( 'dotes-fiscal-admin-ui' ), $ver );
		wp_enqueue_style( 'dotes-fiscal-admin-support', $url . 'css/admin-support.css', array( 'dotes-fiscal-admin' ), $ver );

		wp_enqueue_script( 'dotes-fiscal-admin-page', $url . 'js/admin-page.js', array( 'jquery', 'wp-i18n' ), $ver, true );
		wp_enqueue_script( 'dotes-fiscal-admin-tools', $url . 'js/admin-tools.js', array( 'jquery', 'wp-i18n' ), $ver, true );
		wp_localize_script(
			'dotes-fiscal-admin-tools',
			'dotesFiscalTools',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'dotes_fiscal_catalog' ),
			)
		);
		wp_set_script_translations( 'dotes-fiscal-admin-page', 'dotes-fiscal', $lang );
		wp_set_script_translations( 'dotes-fiscal-admin-tools', 'dotes-fiscal', $lang );

		dotes_support_enqueue( 'dotes-fiscal-admin-support', 'dotes-fiscal-admin-tools' ); // "Pro support" sub-tab.
	}
}
