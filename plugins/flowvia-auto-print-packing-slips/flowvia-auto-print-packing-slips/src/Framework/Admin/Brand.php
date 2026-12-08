<?php
/**
 * Flowvia branding for a plugin's admin screens: header with logo, version and
 * documentation/support links, brand colours, footer, and Plugins-screen links.
 *
 * Brand assets live in assets/framework/ (synced with the framework).
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Framework\Admin;

use Flowvia\AutoPrintPackingSlips\Framework\Plugin;

defined( 'ABSPATH' ) || exit;

final class Brand {

	private bool $active = false;

	public function __construct( private Plugin $plugin ) {}

	/** Global hooks (all admin screens). */
	public function register(): void {
		add_filter( 'plugin_row_meta', array( $this, 'row_meta' ), 10, 2 );
	}

	/** Called on the plugin's own screens: brand styles + footer. */
	public function activate(): void {
		if ( $this->active ) {
			return;
		}
		$this->active = true;
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'admin_body_class', static fn( string $classes ): string => $classes . ' flowvia-admin' );
		add_filter( 'admin_footer_text', array( $this, 'footer_text' ) );
		add_filter( 'update_footer', array( $this, 'footer_version' ), 20 );
	}

	public function enqueue(): void {
		$this->plugin->assets()->style( 'brand', 'assets/framework/brand.css' );
	}

	public function header( string $title ): void {
		$this->plugin->view()->display(
			'framework/header',
			array(
				'title'       => $title,
				'plugin_name' => $this->plugin->name(),
				'version'     => $this->plugin->version(),
				'logo_url'    => $this->plugin->url( 'assets/framework/logo.webp' ),
				'home_url'    => $this->plugin->home_url(),
				'docs_url'    => $this->plugin->docs_url(),
				'support_url' => $this->plugin->support_url(),
			)
		);
	}

	/** Footer HTML: the translated format is escaped, the links are built from escaped parts. */
	public function footer_text(): string {
		return sprintf(
			/* translators: 1: plugin name, 2: link to flowvia.dk, 3: documentation link, 4: support link */
			esc_html__( '%1$s by %2$s · %3$s · %4$s', 'flowvia-auto-print-packing-slips' ),
			esc_html( $this->plugin->name() ),
			'<a href="' . esc_url( $this->plugin->home_url() ) . '" target="_blank" rel="noopener noreferrer">flowvia</a>',
			'<a href="' . esc_url( $this->plugin->docs_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation', 'flowvia-auto-print-packing-slips' ) . '</a>',
			'<a href="' . esc_url( $this->plugin->support_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Support', 'flowvia-auto-print-packing-slips' ) . '</a>'
		);
	}

	public function footer_version(): string {
		/* translators: %s: version number */
		return esc_html( sprintf( __( 'Version %s', 'flowvia-auto-print-packing-slips' ), $this->plugin->version() ) );
	}

	/**
	 * Documentation / Support links under the plugin on the Plugins screen.
	 *
	 * @param string[] $links
	 * @return string[]
	 */
	public function row_meta( array $links, string $file ): array {
		if ( $file !== $this->plugin->basename() ) {
			return $links;
		}
		$links[] = '<a href="' . esc_url( $this->plugin->docs_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation', 'flowvia-auto-print-packing-slips' ) . '</a>';
		$links[] = '<a href="' . esc_url( $this->plugin->support_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Support', 'flowvia-auto-print-packing-slips' ) . '</a>';
		return $links;
	}
}
