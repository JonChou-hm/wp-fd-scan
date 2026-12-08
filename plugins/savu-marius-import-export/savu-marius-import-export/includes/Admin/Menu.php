<?php
/**
 * Meniul propriu „Import Export” (nivel 1, cu iconiță) și încărcarea aplicației React (PRD §4).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Admin;

use SavuMarius\ImportExport\Install\Migration;
use SavuMarius\ImportExport\Plugin;
use SavuMarius\ImportExport\Rest\Controller;

defined( 'ABSPATH' ) || exit;

/**
 * Meniu propriu de nivel 1, „Import Export”, cu un singur item (fără submeniuri) și tab-urile Import nou / Export /
 * Istoric / Șabloane / Setări / Ajutor (`admin.php?page=smie-import-export&tab=…`). Meniul e propriu, nu sub WooCommerce,
 * pentru că plugin-ul va importa / exporta și pagini, articole, recenzii, categorii (decizia lui Marius, 2026-11-27).
 * Tab-urile montează aceeași aplicație; „Ajutor” e generată în PHP, din aceleași texte ca tab-urile „Ajutor” ale WordPress.
 */
class Menu {

	/**
	 * Slug-ul paginii.
	 */
	const SLUG = 'smie-import-export';

	/**
	 * Poziția în meniu: după WooCommerce (55.5), Produse (55.6/56) și Statistici (56).
	 */
	const POSITION = 57;

	/**
	 * Parametrul din URL cu tab-ul curent.
	 */
	const TAB = 'tab';

	/**
	 * Hook-ul paginii, pentru încărcarea scripturilor doar acolo.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Înregistrează hook-urile.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Tab-urile: ruta => [titlu, ruta]. Primul e tab-ul implicit.
	 *
	 * @return array
	 */
	public static function pages() {
		return array(
			'import'    => array( __( 'New import', 'savu-marius-import-export' ), 'import' ),
			'export'    => array( __( 'Export products', 'savu-marius-import-export' ), 'export' ),
			'history'   => array( __( 'History', 'savu-marius-import-export' ), 'history' ),
			'templates' => array( __( 'Templates', 'savu-marius-import-export' ), 'templates' ),
			'settings'  => array( __( 'Settings', 'savu-marius-import-export' ), 'settings' ),
			'help'      => array( __( 'Help', 'savu-marius-import-export' ), 'help' ),
		);
	}

	/**
	 * URL-ul unui tab.
	 *
	 * @param string $route Ruta.
	 * @return string
	 */
	public static function url( $route = 'import' ) {
		$args = array( 'page' => self::SLUG );
		if ( 'import' !== $route ) {
			$args[ self::TAB ] = $route;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Tab-urile, pentru bara de navigare (aplicația React și pagina „Ajutor”).
	 *
	 * @return array[] Fiecare: route, title, url.
	 */
	public static function tabs() {
		$tabs = array();
		foreach ( self::pages() as $route => $page ) {
			$tabs[] = array(
				'route' => $route,
				'title' => $page[0],
				'url'   => self::url( $route ),
			);
		}
		return $tabs;
	}

	/**
	 * Bara de tab-uri în HTML (pagina „Ajutor”, generată în PHP).
	 *
	 * @param string $current Ruta curentă.
	 * @return string
	 */
	public static function tabs_html( $current ) {
		$html = '<nav class="nav-tab-wrapper smie-nav" aria-label="' . esc_attr__( 'Import Export', 'savu-marius-import-export' ) . '">';
		foreach ( self::tabs() as $tab ) {
			$active = $tab['route'] === $current;
			$html  .= '<a href="' . esc_url( $tab['url'] ) . '" class="nav-tab' . ( $active ? ' nav-tab-active' : '' ) . '"' . ( $active ? ' aria-current="page"' : '' ) . '>' . esc_html( $tab['title'] ) . '</a>';
		}
		return $html . '</nav>';
	}

	/**
	 * Iconița meniului (SVG; culoarea o pune WordPress, prin svg-painter): un cadru cu o săgeată care iese (export)
	 * și una care intră (import).
	 *
	 * @return string
	 */
	public static function icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" fill-rule="evenodd" d="M5 2h10a3 3 0 0 1 3 3v10a3 3 0 0 1-3 3H5a3 3 0 0 1-3-3V5a3 3 0 0 1 3-3zm0 1.6A1.4 1.4 0 0 0 3.6 5v10A1.4 1.4 0 0 0 5 16.4h10a1.4 1.4 0 0 0 1.4-1.4V5A1.4 1.4 0 0 0 15 3.6H5zM7.5 5l2.7 3.4H8.2v6.1H6.8V8.4H4.8L7.5 5zm5 10l-2.7-3.4h2V5.5h1.4v6.1h2L12.5 15z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- iconiță SVG.
	}

	/**
	 * Adaugă meniul (un singur item de nivel 1; tab-urile sunt în pagină).
	 */
	public function add_menu() {
		$this->hook = (string) add_menu_page(
			__( 'Import Export', 'savu-marius-import-export' ),
			__( 'Import Export', 'savu-marius-import-export' ),
			Controller::CAP,
			self::SLUG,
			array( $this, 'render' ),
			self::icon(),
			self::POSITION
		);
		if ( '' !== $this->hook ) {
			add_action( "load-{$this->hook}", array( $this, 'add_help' ) );
		}
	}

	/**
	 * Tab-urile „Ajutor” ale WordPress pentru pagina curentă.
	 */
	public function add_help() {
		$route = self::current_route();
		if ( 'help' !== $route ) {
			Help::add( $route );
		}
	}

	/**
	 * Ruta curentă (tab-ul din URL).
	 *
	 * @return string
	 */
	public static function current_route() {
		$tab   = isset( $_GET[ self::TAB ] ) ? sanitize_key( wp_unslash( $_GET[ self::TAB ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- doar navigare.
		$pages = self::pages();
		return isset( $pages[ $tab ] ) ? $tab : 'import';
	}

	/**
	 * Containerul aplicației React.
	 */
	public function render() {
		if ( ! current_user_can( Controller::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to import products.', 'savu-marius-import-export' ) );
		}
		if ( 'help' === self::current_route() ) {
			echo '<div class="wrap">' . Help::page() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Help::page() escapează tot textul.
			return;
		}
		printf(
			'<div class="wrap"><div id="smie-app" data-route="%s"><noscript>%s</noscript></div></div>',
			esc_attr( self::current_route() ),
			esc_html__( 'This page requires JavaScript.', 'savu-marius-import-export' )
		);
	}

	/**
	 * Scripturile și stilurile aplicației, doar pe pagina plugin-ului.
	 *
	 * @param string $hook Hook-ul paginii curente.
	 */
	public function enqueue( $hook ) {
		if ( '' === $this->hook || $hook !== $this->hook ) {
			return;
		}
		$asset_file = Plugin::path( 'build/index.asset.php' );
		if ( ! is_file( $asset_file ) ) {
			add_action( 'admin_notices', array( $this, 'notice_missing_build' ) );
			return;
		}
		$asset = include $asset_file;

		wp_enqueue_script( 'smie-app', Plugin::url( 'build/index.js' ), $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'smie-app', 'savu-marius-import-export' );
		wp_add_inline_script(
			'smie-app',
			'window.smie = ' . wp_json_encode(
				array(
					'version'       => Plugin::VERSION,
					'namespace'     => Controller::NAMESPACE,
					'route'         => self::current_route(),
					'page'          => self::SLUG,
					'tabs'          => self::tabs(),
					'adminUrl'      => admin_url( 'admin.php' ),
					'maxUpload'     => (int) wp_max_upload_size(),
					'zip'           => class_exists( 'ZipArchive' ),
					'locale'        => get_user_locale(),
					// Pentru descărcările directe (jurnalul CSV): link cu nonce-ul REST, deschis de browser.
					'restUrl'       => esc_url_raw( rest_url() ),
					'restNonce'     => wp_create_nonce( 'wp_rest' ),
					// Fișierele .json de șabloane exportate de versiunea veche a plugin-ului.
					'legacyFormats' => Migration::legacy_template_formats(),
				)
			) . ';',
			'before'
		);
		wp_enqueue_style( 'wp-components' );
		if ( is_file( Plugin::path( 'build/style-index.css' ) ) ) {
			wp_enqueue_style( 'smie-app', Plugin::url( 'build/style-index.css' ), array( 'wp-components' ), $asset['version'] );
		}
	}

	/**
	 * Mesaj dacă interfața nu a fost compilată (doar pe pagina plugin-ului).
	 */
	public function notice_missing_build() {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'The plugin interface is not built yet. Run “npm install && npm run build” in the plugin folder.', 'savu-marius-import-export' ) . '</p></div>';
	}
}
