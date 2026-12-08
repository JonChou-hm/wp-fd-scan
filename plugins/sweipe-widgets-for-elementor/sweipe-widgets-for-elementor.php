<?php
/**
 * Plugin Name:       Sweipe Widgets for Elementor & Gutenberg
 * Plugin URI:        https://mobius.studio/sweipe-widgets/
 * Description:       Forty-three mobile-first Elementor widgets from the Sweipe theme, and the same components as Gutenberg blocks for the ones that need no page builder. Works with any theme.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Author:            Mobius Studio
 * Author URI:        https://mobius.studio/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sweipe-widgets-for-elementor
 *
 * This file is generated into the distributable by scripts/build-free-widgets.sh in the
 * sweipe-wp repository. The widget classes are the same source the Sweipe companion plugin
 * ships; only this bootstrap, the Elementor manager and the settings screen are specific
 * to the free build.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * The Sweipe companion plugin (sold with the theme) registers the same widgets under the
 * same names. When it is active this plugin has nothing to add, so it steps aside instead
 * of registering every widget twice. Plugins load in directory order, and "sweipe-plugin"
 * sorts before "sweipe-widgets", so the constant below is already defined by then.
 */
if ( defined( 'SWEIPE_PLUGIN_FILE' ) || class_exists( '\MobiusStudio\SweipePlugin\Plugin', false ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-info"><p>' . esc_html__( 'Sweipe Widgets for Elementor is not needed while the Sweipe companion plugin is active; the companion plugin already includes every widget. You can deactivate Sweipe Widgets.', 'sweipe-widgets-for-elementor' ) . '</p></div>';
		}
	);
	return;
}

define( 'SWEIPE_WIDGETS_FILE', __FILE__ );
define( 'SWEIPE_WIDGETS_VERSION', '1.0.0' );

/*
 * The shared widget source is written against the companion plugin's SWEIPE_PLUGIN_*
 * constants and MobiusStudio\SweipePlugin namespace; scripts/build-free-widgets.sh renames
 * both in this build to the names below. The two plugins must never share a PHP name:
 * WordPress activates a plugin by including it in a request where every active plugin has
 * already loaded, so activating the companion while this plugin ran used to boot it with
 * this plugin's folder and classes, a fatal error. What WordPress stores (widget names,
 * options, tables, hooks) stays shared, so pages carry over between the two.
 */
define( 'SWEIPE_WIDGETS_DIR', __DIR__ );
define( 'SWEIPE_WIDGETS_URL', plugin_dir_url( __FILE__ ) );

/*
 * PSR-4 for this build's namespace. No Composer: the free build ships only PHP that maps
 * one-to-one onto the plugin/ tree, so a ten-line loader is the whole dependency story.
 */
spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'MobiusStudio\\SweipeWidgets\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$relative = str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) );
		$file     = __DIR__ . '/plugin/' . $relative . '.php';
		if ( is_file( $file ) ) {
			require $file;
		}
	}
);

/**
 * Boot. The two halves have different needs: the Gutenberg blocks and the design tokens
 * register everywhere, while everything that extends Elementor waits for Elementor and
 * says so in the admin instead of registering half a widget category. (This build used
 * to carry a `Requires Plugins: elementor` header; the blocks made that a lie.)
 */
function sweipe_widgets_boot(): void {
	$elementor_active = (bool) did_action( 'elementor/loaded' );

	// Blocks are the half that does not need a page builder, and they read the tokens.
	\MobiusStudio\SweipeWidgets\Blocks\Blocks::register();
	add_action( 'wp_enqueue_scripts', 'sweipe_widgets_enqueue_tokens', 5 );

	if ( ! $elementor_active ) {
		add_action(
			'admin_notices',
			static function (): void {
				if ( ! current_user_can( 'activate_plugins' ) ) {
					return;
				}
				echo '<div class="notice notice-info"><p>' . esc_html__( 'The Sweipe Gutenberg blocks are ready. Install and activate Elementor to also use the forty-three widgets.', 'sweipe-widgets-for-elementor' ) . '</p></div>';
			}
		);
		return;
	}

	new \MobiusStudio\SweipeWidgets\Elementor\ElementorManager();
	\MobiusStudio\SweipeWidgets\Elementor\Services\FrontAjax::register();
	\MobiusStudio\SweipeWidgets\Forms\Module::instance();
	\MobiusStudio\SweipeWidgets\Restaurant\Reviews::register();
	\MobiusStudio\SweipeWidgets\Settings::register();

	add_action( 'init', 'sweipe_widgets_register_post_types', 5 );

	/*
	 * The Sweipe theme's meta boxes and template tags name the post types this plugin would
	 * register unprefixed; point those lists at this build's prefixed keys.
	 */
	add_filter(
		'sweipe_cpt_post_types',
		static function ( array $types ): array {
			return array_map(
				static fn( string $type ): string => in_array( $type, array( 'portfolio', 'testimonials' ), true ) ? 'sweipe_' . $type : $type,
				$types
			);
		}
	);
}
add_action( 'plugins_loaded', 'sweipe_widgets_boot', 20 );

/**
 * The Testimonials and Portfolio widgets read two post types the companion plugin
 * registers from its Post Types screen. Here they are always on, unless the site has
 * written the shared `sweipe_post_types` option to switch one off.
 */
function sweipe_widgets_register_post_types(): void {
	add_filter(
		'sweipe_post_type_default_enabled',
		static function ( bool $enabled, string $post_type ): bool {
			return in_array( $post_type, array( 'portfolio', 'testimonials' ), true ) ? true : $enabled;
		},
		10,
		2
	);

	\MobiusStudio\SweipeWidgets\PostTypes\TaxonomyArchiveQuery::register();

	$types = array(
		'portfolio'    => \MobiusStudio\SweipeWidgets\PostTypes\Portfolio::class,
		'testimonials' => \MobiusStudio\SweipeWidgets\PostTypes\Testimonials::class,
	);
	foreach ( $types as $id => $class ) {
		if ( \MobiusStudio\SweipeWidgets\PostTypes\PostTypeSettings::is_enabled( $id ) ) {
			( new $class() )->register();
		}
	}
}

/**
 * The widgets are styled through `--sweipe-*` design tokens. The Sweipe theme family
 * declares them; on any other theme this sheet supplies the same defaults so a widget
 * looks finished out of the box. It is a copy of the theme's variables.css, made at
 * build time, and it sits in the `base` cascade layer so the widget CSS and the active
 * theme's own rules both win over it.
 *
 * Two widgets also render components the theme normally owns: the chip (Chips, Reviews)
 * and the bottom sheet the "Write a review" button opens. On other themes their styles
 * and the sheet's script ship from here, under the same handles the theme uses, so a
 * site that later switches to Sweipe loads each of them once.
 */
function sweipe_widgets_enqueue_tokens(): void {
	if ( in_array( get_template(), array( 'sweipe', 'flatmobile', 'braisr' ), true ) ) {
		return;
	}
	wp_enqueue_style( 'sweipe-widgets-tokens', SWEIPE_WIDGETS_URL . 'assets/css/tokens.css', array(), SWEIPE_WIDGETS_VERSION );
	wp_enqueue_style( 'sweipe-widgets-components', SWEIPE_WIDGETS_URL . 'assets/css/components.css', array( 'sweipe-widgets-tokens' ), SWEIPE_WIDGETS_VERSION );

	if ( ! wp_script_is( 'sweipe-sheet', 'registered' ) ) {
		$sheet = \MobiusStudio\SweipeWidgets\Services\AssetService::script_path( 'assets/js/sheet.js' );
		wp_register_script( 'sweipe-sheet', SWEIPE_WIDGETS_URL . $sheet, array(), SWEIPE_WIDGETS_VERSION, true );
		wp_localize_script(
			'sweipe-sheet',
			'sweipeSheetL10n',
			array(
				'title' => __( 'Options', 'sweipe-widgets-for-elementor' ),
				'close' => __( 'Close', 'sweipe-widgets-for-elementor' ),
			)
		);
	}
	wp_enqueue_script( 'sweipe-sheet' );
}

register_activation_hook(
	__FILE__,
	static function (): void {
		\MobiusStudio\SweipeWidgets\Forms\Submissions\Database\Migration::run();
		sweipe_widgets_register_post_types();
		flush_rewrite_rules();
	}
);
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );
