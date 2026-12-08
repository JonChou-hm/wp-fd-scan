<?php
/**
 * Setup Wizard page (docs/redevelopment/PLAN.md Phase 11, §8; appendix C §7): hidden admin page
 * `admin.php?page=ssp-setup`, inside the normal admin chrome with "Smart Swatches" highlighted.
 * resources/js/admin/wizard (bundle `admin/wizard`) is the wizard itself.
 *
 * - `&fresh=1` (Help menu "Run Setup Wizard", Get Started "Run the Setup Wizard") starts a new run;
 *   without it the wizard reopens where "Exit setup" left it, with the answers given so far.
 * - Activation: a fresh install that has not finished the wizard goes to it; everything else opens
 *   the settings screen.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Admin;

use ShapedPlugin\SmartSwatches\Core\Assets;
use ShapedPlugin\SmartSwatches\Core\Capabilities;
use ShapedPlugin\SmartSwatches\Domain\Onboarding;
use ShapedPlugin\SmartSwatches\Rest\SettingsController;
use ShapedPlugin\SmartSwatches\Settings\InstallProfile;
use ShapedPlugin\SmartSwatches\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Setup Wizard page.
 */
final class SetupWizardPage {

	/**
	 * Page slug.
	 */
	const SLUG = 'ssp-setup';

	/**
	 * Nonce action of the "fresh run" link.
	 */
	const FRESH_NONCE = 'ssw_wizard_fresh';

	/**
	 * Register hooks.
	 */
	public static function init() {
		// After Menu::register() (98), which creates the parent menu.
		add_action( 'admin_menu', array( __CLASS__, 'register' ), 99 );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
	}

	/**
	 * The page URL.
	 *
	 * @param bool $fresh Start a new run.
	 * @return string
	 */
	public static function url( $fresh = false ) {
		$url = admin_url( 'admin.php?page=' . self::SLUG );
		// A fresh run clears the wizard's answers: only from a link this site made for this user.
		return $fresh ? add_query_arg(
			array(
				'fresh'    => 1,
				'_wpnonce' => wp_create_nonce( self::FRESH_NONCE ),
			),
			$url
		) : $url;
	}

	/**
	 * A page of the Smart Swatches menu (so WordPress highlights it), without a menu entry.
	 */
	public static function register() {
		$hook = add_submenu_page(
			Menu::SLUG,
			__( 'Smart Swatches Setup', 'smart-swatches' ),
			__( 'Smart Swatches Setup', 'smart-swatches' ),
			Capabilities::ui(),
			self::SLUG,
			array( __CLASS__, 'render' )
		);
		if ( $hook ) {
			add_action( "load-{$hook}", array( __CLASS__, 'load' ) );
		}
		// No submenu: the entry (and the parent's copy WordPress adds with it) leave the list once
		// the current page's parent is known.
		add_action( 'admin_head', array( __CLASS__, 'hide_menu_entry' ) );
	}

	/**
	 * `admin_head`: remove the wizard's submenu entry.
	 */
	public static function hide_menu_entry() {
		remove_submenu_page( Menu::SLUG, self::SLUG );
		remove_submenu_page( Menu::SLUG, Menu::SLUG );
	}

	/**
	 * Before output: title, fresh run, assets, menu highlight.
	 */
	public static function load() {
		// Hidden pages have no menu entry to take their title from (WordPress would print notices).
		$GLOBALS['title'] = __( 'Smart Swatches Setup', 'smart-swatches' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the admin page title.
		// A new run: asked for, or the last run ended on its Done step (a run started after that and
		// left half-way resumes as usual).
		$state = Onboarding::get();
		// `fresh` restarts only with the nonce of self::url( true ): a bare or forged link resumes the run.
		$asked = isset( $_GET['fresh'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below.
		$fresh = $asked && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), self::FRESH_NONCE );
		if ( $fresh || ( $state['done'] && Onboarding::step_index( 'done' ) === $state['step'] ) ) {
			Onboarding::restart();
		}
		if ( $asked ) {
			wp_safe_redirect( self::url() );
			exit;
		}
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		// A focused page, as WooCommerce's own setup: other plugins' notices wait for the next screen.
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
	}

	/**
	 * The wizard bundle, with the first request preloaded.
	 */
	public static function enqueue() {
		$handle = Assets::enqueue(
			'admin/wizard',
			array(
				'version' => SMART_SWATCHES_VERSION,
				'exitUrl' => admin_url( 'admin.php?page=' . Menu::SLUG . '#tab=general' ),
			)
		);
		if ( ! $handle ) {
			return;
		}
		$preload = rest_preload_api_request( array(), '/' . SettingsController::REST_NAMESPACE . '/wizard' );
		wp_add_inline_script(
			'wp-api-fetch',
			sprintf( 'wp.apiFetch.use( wp.apiFetch.createPreloadingMiddleware( %s ) );', wp_json_encode( $preload, JSON_HEX_TAG ) ),
			'after'
		);
	}

	/**
	 * Mount point.
	 */
	public static function render() {
		echo '<div id="ssw-wizard" class="ssw-admin ssw-wz-page">';
		echo '<noscript><div class="notice notice-error"><p>' . esc_html__( 'The setup wizard needs JavaScript. Everything it does can also be set in Smart Swatches › Settings and Products › Attributes.', 'smart-swatches' ) . '</p></div></noscript>';
		echo '</div>';
	}

	/**
	 * `admin_body_class`.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && false !== strpos( $screen->id, self::SLUG ) ? $classes . ' ssw-admin-page ssw-wizard-screen' : $classes;
	}

	/**
	 * Where activation sends the admin: the wizard for a fresh install that has not finished it,
	 * else null (1.x's own redirect).
	 *
	 * @return string|null
	 */
	public static function activation_target() {
		if ( InstallProfile::FRESH !== ( new Repository() )->profile() || Onboarding::get()['done'] ) {
			return null;
		}
		return self::url();
	}
}
