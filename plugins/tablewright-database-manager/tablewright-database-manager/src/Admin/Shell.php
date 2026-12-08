<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Admin;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Findings\Findings;
use Tablewright\DatabaseManager\ScanRun;

/** The frame around every Database Manager screen: menu pages, header card, stylesheet. */
final class Shell {
	public const DOCS = 'https://amazingplugins.com/plugins/tablewright-database-manager/';

	public const VENDOR = 'https://amazingplugins.com/';

	/** The table logo in one colour; WordPress recolours it to follow the admin colour scheme. */
	public const MENU_ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCI+PHBhdGggZmlsbD0iI2E3YWFhZCIgZmlsbC1ydWxlPSJldmVub2RkIiBkPSJNNSAyLjVoMTBBMyAzIDAgMCAxIDE4IDUuNXY5YTMgMyAwIDAgMS0zIDNINWEzIDMgMCAwIDEtMy0zdi05YTMgMyAwIDAgMSAzLTNaTTMuNiA4LjJ2Ni4zQTEuNCAxLjQgMCAwIDAgNSAxNS45aDIuNnYtNC44SDMuNlptNS42IDB2Mi45aDcuMlY4LjJabTAgNC41djMuMmg1LjhhMS40IDEuNCAwIDAgMCAxLjQtMS40di0xLjhaIi8+PHJlY3QgZmlsbD0iI2E3YWFhZCIgeD0iMTAuMyIgeT0iMTMuNiIgd2lkdGg9IjUiIGhlaWdodD0iMS40IiByeD0iLjUiLz48L3N2Zz4K';

	/** Page key => admin page slug. The first one is the top-level page. */
	public const PAGES = array(
		'overview' => AdminPage::SLUG,
		'cleanup'  => 'tablewright-dm-cleanup',
		'woo'      => 'tablewright-dm-woocommerce',
		'reports'  => 'tablewright-dm-reports',
		'tables'   => 'tablewright-dm-tables',
		'trash'    => 'tablewright-dm-trash',
		'settings' => 'tablewright-dm-settings',
	);

	public static function register(): void {
		add_filter( 'admin_body_class', array( self::class, 'bodyClass' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'all_admin_notices', array( self::class, 'header' ), 1000 );
	}

	/** @return array<string,string> page key => title */
	public static function titles(): array {
		return array(
			'overview' => __( 'Overview', 'tablewright-database-manager' ),
			'cleanup'  => __( 'Clean up', 'tablewright-database-manager' ),
			'woo'      => __( 'WooCommerce', 'tablewright-database-manager' ),
			'reports'  => __( 'Reports', 'tablewright-database-manager' ),
			'tables'   => __( 'Tables', 'tablewright-database-manager' ),
			'trash'    => __( 'Trash', 'tablewright-database-manager' ),
			'settings' => __( 'Settings', 'tablewright-database-manager' ),
		);
	}

	public static function menu(): void {
		// The first time after an update there is no stored total yet: count once, so the badge shows straight away.
		if ( false === get_option( Findings::COUNT, false ) && ScanRun::report() ) {
			Findings::all();
		}
		$badge = self::badge( Findings::total() );
		add_menu_page( __( 'Tablewright Database Manager', 'tablewright-database-manager' ), __( 'Tablewright', 'tablewright-database-manager' ) . $badge, 'manage_options', AdminPage::SLUG, array( AdminPage::class, 'render' ), self::MENU_ICON, 80 );
		foreach ( self::titles() as $key => $title ) {
			$hook = add_submenu_page( AdminPage::SLUG, $title, $title . ( 'overview' === $key ? $badge : '' ), 'manage_options', self::PAGES[ $key ], array( AdminPage::class, 'render' ) );
			if ( is_string( $hook ) ) {
				add_action( 'load-' . $hook, array( self::class, 'onlyOwnAddress' ) );
			}
		}
	}

	/** The same count bubble WordPress uses for updates and comments. Empty when there is nothing to show. */
	public static function badge( int $count ): string {
		if ( $count < 1 ) {
			return '';
		}
		/* translators: %s: number of findings */
		$label = sprintf( _n( '%s finding', '%s findings', $count, 'tablewright-database-manager' ), number_format_i18n( $count ) );
		return ' <span class="awaiting-mod count-' . (int) $count . '"><span class="pending-count" aria-hidden="true">' . esc_html( number_format_i18n( $count ) ) . '</span><span class="screen-reader-text">' . esc_html( $label ) . '</span></span>';
	}

	/** WordPress also serves a plugin page under any other parent (tools.php?page=…). Only the menu's own address counts. */
	public static function onlyOwnAddress(): void {
		if ( 'admin.php' !== ( $GLOBALS['pagenow'] ?? '' ) ) {
			wp_die( esc_html__( 'Open Tablewright from the admin menu.', 'tablewright-database-manager' ), '', array( 'response' => 404 ) );
		}
	}

	public static function url( string $key = 'overview' ): string {
		return admin_url( 'admin.php?page=' . ( self::PAGES[ $key ] ?? AdminPage::SLUG ) );
	}

	/** The page key for the request, or '' when this isn't a Database Manager screen. */
	public static function current(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin screen slug.
		$slug = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$key  = array_search( $slug, self::PAGES, true );
		return is_string( $key ) ? $key : '';
	}

	/** True for a screen id of any Database Manager page, whatever the translated menu prefix is. */
	public static function isScreen( string $screenId ): bool {
		foreach ( self::PAGES as $slug ) {
			if ( str_ends_with( $screenId, '_page_' . $slug ) ) {
				return true;
			}
		}
		return false;
	}

	public static function bodyClass( string $classes ): string {
		return '' !== self::current() ? $classes . ' tablewright-app' : $classes;
	}

	public static function assets(): void {
		if ( '' === self::current() ) {
			return;
		}
		wp_enqueue_style( 'tablewright-dm-admin', plugins_url( 'assets/admin.css', TABLEWRIGHT_DM_FILE ), array(), TABLEWRIGHT_DM_VERSION );
		if ( 'overview' === self::current() ) {
			wp_enqueue_script( 'tablewright-dm-scan', plugins_url( 'assets/admin-scan.js', TABLEWRIGHT_DM_FILE ), array(), TABLEWRIGHT_DM_VERSION, true );
			wp_enqueue_script( 'tablewright-dm-findings', plugins_url( 'assets/admin-findings.js', TABLEWRIGHT_DM_FILE ), array(), TABLEWRIGHT_DM_VERSION, true );
			wp_localize_script(
				'tablewright-dm-scan',
				'tablewrightScan',
				array(
					'ajax'     => admin_url( 'admin-ajax.php' ),
					'steps'    => ScanRun::steps(),
					'scanning' => __( 'Scanning', 'tablewright-database-manager' ),
					'progress' => __( 'Scan progress', 'tablewright-database-manager' ),
					'stop'     => __( 'Stop', 'tablewright-database-manager' ),
					'stopped'  => __( 'Stopped. The scan keeps its place, so Continue scan picks up from here.', 'tablewright-database-manager' ),
					'error'    => __( 'The scan is going slowly here. Switching to the plain scan, which takes longer steps.', 'tablewright-database-manager' ),
				)
			);
		}
	}

	public static function header(): void {
		if ( '' === self::current() ) {
			return;
		}
		// WordPress moves notices to just after this marker, which keeps them above the header card.
		echo '<hr class="wp-header-end">';
		echo '<div class="tablewright-brand"><div class="tablewright-brand-mark">';
		echo '<img src="' . esc_url( plugins_url( 'assets/icon.svg', TABLEWRIGHT_DM_FILE ) ) . '" alt="" width="44" height="44">';
		echo '<div class="tablewright-brand-title"><p class="tablewright-brand-name">' . esc_html__( 'Tablewright', 'tablewright-database-manager' ) . ' <span class="tablewright-brand-version">' . esc_html( TABLEWRIGHT_DM_VERSION ) . '</span></p>';
		echo '<p class="tablewright-brand-sub"><span class="tablewright-brand-product">' . esc_html__( 'Database Manager', 'tablewright-database-manager' ) . '</span> ';
		$logo = '<img src="' . esc_url( plugins_url( 'assets/amazingplugins.jpg', TABLEWRIGHT_DM_FILE ) ) . '" alt="" width="20" height="20">';
		/* translators: %s: company name with its logo, shown as a link */
		$by = sprintf( esc_html__( 'by %s', 'tablewright-database-manager' ), '<a href="' . esc_url( self::VENDOR ) . '" target="_blank" rel="noopener noreferrer">' . $logo . 'AmazingPlugins<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'tablewright-database-manager' ) . '</span></a>' );
		echo '<span class="tablewright-by">' . $by . '</span></p></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts above.
		echo '<p class="tablewright-brand-links"><a href="' . esc_url( self::DOCS ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Docs', 'tablewright-database-manager' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'tablewright-database-manager' ) . '</span></a></p></div>';
	}
}
