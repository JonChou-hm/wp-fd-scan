<?php
/**
 * Admin UI chrome for the plugin page: the TopoSEO restyle stylesheet + fonts,
 * and a small inline-SVG icon helper (Lucide-style stroke icons) used across the
 * tabs. Everything here loads only on the plugin's own admin page.
 *
 * @package toposeo-importer-for-substack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Assets (plugin page only) ---------- */

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		// The settings page and the Import wizard both use the restyle.
		if ( ! in_array( $hook, array( 'toplevel_page_toposeo-importer-for-substack', 'toposeo-importer-for-substack_page_toposub-import' ), true ) ) {
			return;
		}
		// Styles only — fonts use the system stack in the CSS; no external assets are loaded.
		wp_enqueue_style( 'toposub-admin', TOPOSUB_PLUGIN_URL . 'assets/toposeo-admin.css', array(), TOPOSUB_VERSION );
		// Paint the content area cream behind the plugin pages.
		wp_add_inline_style( 'toposub-admin', 'body.toplevel_page_toposeo-importer-for-substack #wpcontent,body.toposeo-importer-for-substack_page_toposub-import #wpcontent{background:#f3ebdb}body.toplevel_page_toposeo-importer-for-substack #wpbody-content,body.toposeo-importer-for-substack_page_toposub-import #wpbody-content{padding-bottom:0}' );
		// Category Setup tab (main settings page): add/remove filing rules, smart-match toggle.
		if ( 'toplevel_page_toposeo-importer-for-substack' === $hook ) {
			wp_enqueue_script( 'toposub-admin', TOPOSUB_PLUGIN_URL . 'assets/admin.js', array(), TOPOSUB_VERSION, true );
		}
	}
);

/* ---------- Shared brand strip ---------- */

if ( ! function_exists( 'toposub_brand_strip' ) ) {
	/**
	 * The dark-green TopoSEO brand strip shared by the settings page and the import
	 * wizard.
	 */
	function toposub_brand_strip() {
		$help = (string) apply_filters( 'toposub_help_url', 'https://toposeo.com' );
		?>
		<div class="tsi-brand">
			<span class="tsi-brand-home">
				<img src="<?php echo esc_url( TOPOSUB_PLUGIN_URL . 'assets/topologo.png' ); ?>" alt="" width="28" height="28">
				<span class="tsi-wordmark"><?php esc_html_e( 'TopoSEO', 'toposeo-importer-for-substack' ); ?></span>
				<span class="tsi-badge"><?php esc_html_e( 'Importer for Substack', 'toposeo-importer-for-substack' ); ?></span>
			</span>
			<a class="tsi-help" href="<?php echo esc_url( $help ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Help & docs', 'toposeo-importer-for-substack' ); ?></a>
		</div>
		<?php
	}
}

/* ---------- Inline icon helper ---------- */

if ( ! function_exists( 'toposub_icon' ) ) {
	/**
	 * Return an inline stroke SVG icon (24×24 viewBox, Lucide-style). The markup is
	 * static and safe to echo directly.
	 *
	 * @param string $name  Icon name.
	 * @param int    $size  Pixel size.
	 * @param string $extra Extra attributes for the <svg> (e.g. style, stroke).
	 * @return string SVG markup, or '' for an unknown name.
	 */
	function toposub_icon( $name, $size = 18, $extra = '' ) {
		$paths = array(
			'check'       => '<path d="M20 6 9 17l-5-5"/>',
			'arrow-right' => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
			'arrow-left'  => '<path d="M19 12H5"/><path d="m12 19-7-7 7-7"/>',
			'upload'      => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M17 8l-5-5-5 5"/><path d="M12 3v12"/>',
			'download'    => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M7 10l5 5 5-5"/><path d="M12 15V3"/>',
			'lock'        => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
			'info'        => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
			'trash'       => '<path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
			'refresh'     => '<path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/>',
			'copy'        => '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
			'play'        => '<polygon points="6 3 20 12 6 21 6 3"/>',
			'chevron'     => '<path d="m9 18 6-6-6-6"/>',
		);
		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}
		return sprintf(
			'<svg viewBox="0 0 24 24" width="%1$d" height="%1$d" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" %2$s>%3$s</svg>',
			(int) $size,
			$extra, // Caller-controlled static attributes.
			$paths[ $name ]
		);
	}
}
