<?php
/**
 * Shared top-level "Lazybee" admin menu and its capabilities.
 *
 * @package Lazybee\Core
 * @since   2.17.0
 */

namespace Lazybee\Core;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Builds the shared "Lazybee" admin menu and grants access to it.
 *
 * Every family plugin adds its settings page as a submenu, gated by the
 * plugin's own capability. Administrators hold every registered capability
 * at runtime, keyed on the role and not on `manage_options`. The top-level
 * entry is gated by a synthetic capability that is granted at runtime to
 * anyone who may open at least one submenu.
 *
 * @since 2.17.0
 */
final class Menu {

	/**
	 * Version of this class from the time it was distributed as a single file.
	 *
	 * @since 2.17.0
	 * @var string
	 */
	const VERSION = '1.2.0';

	/**
	 * Slug of the top-level menu.
	 *
	 * @since 2.17.0
	 * @var string
	 */
	const SLUG = 'lazybee';

	/**
	 * Synthetic capability gating the top-level menu.
	 *
	 * Granted at runtime only and never stored on a role.
	 *
	 * @since 2.17.0
	 * @var string
	 */
	const TOP_LEVEL_CAPABILITY = 'lazybee_menu_access';

	/**
	 * Whether the top-level menu exists in this request.
	 *
	 * @since 2.17.0
	 * @var bool
	 */
	private static $top_level_created = false;

	/**
	 * Plugin capabilities registered in this request.
	 *
	 * @since 2.17.0
	 * @var string[]
	 */
	private static $capabilities = array();

	/**
	 * Registers the runtime capability grant.
	 *
	 * Called once when the library is loaded. The filter takes four arguments,
	 * because the fourth is the user whose role is checked.
	 *
	 * @since 2.17.0
	 */
	public static function boot() {

		if ( self::$booted ) {
			return;
		}

		self::$booted = true;

		add_filter( 'user_has_cap', array( __CLASS__, 'grant_family_access' ), 10, 4 );
	}

	/**
	 * Whether boot() has run.
	 *
	 * @since 2.17.0
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Registers a plugin capability with the family.
	 *
	 * @since 2.17.0
	 *
	 * @param string $capability Capability name.
	 */
	public static function register_capability( $capability ) {
		if ( ! in_array( $capability, self::$capabilities, true ) ) {
			self::$capabilities[] = $capability;
		}
	}

	/**
	 * Returns every plugin capability registered in this request.
	 *
	 * The synthetic top-level capability is not among them.
	 *
	 * @since 2.31.0
	 *
	 * @return string[] Capability names.
	 */
	public static function capabilities() {
		return self::$capabilities;
	}

	/**
	 * Filters a user's capabilities for the family.
	 *
	 * Administrators receive every registered capability and the top-level
	 * one. Other users keep a family capability stored on their role; a
	 * settings capability counts only where they also hold the minimum
	 * capability. A capability that does not count is dropped from the
	 * result, not from the role.
	 *
	 * @since 2.17.0
	 *
	 * @param bool[]   $allcaps Capabilities of the user, keyed by name.
	 * @param string[] $caps    Primitive capabilities being checked.
	 * @param array    $args    Arguments of the capability check.
	 * @param \WP_User $user    User being checked.
	 * @return bool[] Filtered capabilities.
	 */
	public static function grant_family_access( $allcaps, $caps, $args, $user ) {

		if ( self::is_administrator( $user ) ) {
			$allcaps[ self::TOP_LEVEL_CAPABILITY ] = true;
			foreach ( self::$capabilities as $capability ) {
				$allcaps[ $capability ] = true;
			}
			return $allcaps;
		}

		$minimum = ! empty( $allcaps[ self::minimum_capability() ] );

		foreach ( self::$capabilities as $capability ) {

			if ( empty( $allcaps[ $capability ] ) ) {
				continue;
			}

			if ( ! $minimum && self::is_settings_capability( $capability ) ) {
				unset( $allcaps[ $capability ] );
				continue;
			}

			$allcaps[ self::TOP_LEVEL_CAPABILITY ] = true;
		}

		return $allcaps;
	}

	/**
	 * Tells whether roles other than Administrator may hold family capabilities.
	 *
	 * They always may: a capability stored on a role counts, whether the
	 * site's role settings or a role editor put it there.
	 *
	 * @since 2.45.0
	 *
	 * @return bool Always true.
	 */
	public static function delegation_enabled() {
		return true;
	}

	/**
	 * Tells whether a capability opens a plugin's settings page.
	 *
	 * Further capabilities a plugin registers are not settings capabilities
	 * and are not tied to the minimum capability.
	 *
	 * @since 2.45.0
	 *
	 * @param string $capability Capability name.
	 * @return bool True for a registered plugin's settings capability.
	 */
	public static function is_settings_capability( $capability ) {

		foreach ( Registry::all() as $plugin ) {
			if ( isset( $plugin['capability'] ) && $plugin['capability'] === $capability ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns the WordPress capability a settings capability depends on.
	 *
	 * @since 2.45.0
	 *
	 * @return string Capability name. Default 'edit_others_posts'.
	 */
	public static function minimum_capability() {

		/**
		 * Filters the WordPress capability a user needs before a family settings capability counts.
		 *
		 * @since 2.45.0
		 *
		 * @param string $capability Capability name. Default 'edit_others_posts'.
		 */
		$capability = apply_filters( 'lazybee_minimum_capability', 'edit_others_posts' );

		return is_string( $capability ) && '' !== $capability ? $capability : 'edit_others_posts';
	}

	/**
	 * Tells whether a user has the Administrator role.
	 *
	 * The role is checked instead of `manage_options`, because a role may
	 * hold that capability for reasons unrelated to this plugin family.
	 *
	 * @since 2.17.0
	 *
	 * @param \WP_User|mixed $user User to check.
	 * @return bool True for a member of the administrator role.
	 */
	private static function is_administrator( $user ) {
		return $user instanceof \WP_User && in_array( 'administrator', (array) $user->roles, true );
	}

	/**
	 * Adds a plugin's settings page as a submenu of the shared menu.
	 *
	 * Creates the top-level menu first if it does not exist yet. The
	 * capability is optional so that a caller written against the older
	 * five-argument signature keeps working.
	 *
	 * @since 2.17.0
	 *
	 * @param string   $page_title Title of the page.
	 * @param string   $menu_title Label of the menu entry.
	 * @param string   $slug       Page slug.
	 * @param callable $callback   Callback rendering the page.
	 * @param int      $priority   Priority on admin_menu, which sets the submenu order.
	 * @param string   $capability Optional. Capability of the plugin. Default 'manage_options'.
	 */
	public static function add_page( $page_title, $menu_title, $slug, $callback, $priority, $capability = 'manage_options' ) {

		self::register_capability( $capability );

		add_action(
			'admin_menu',
			function () use ( $page_title, $menu_title, $slug, $callback, $capability ) {
				self::ensure_top_level_menu();
				add_submenu_page( self::SLUG, $page_title, $menu_title, $capability, $slug, $callback );
				// The first submenu added makes WordPress prepend a link to the
				// parent. Remove it, so the first real page stays first.
				remove_submenu_page( self::SLUG, self::SLUG );
			},
			$priority
		);
	}

	/**
	 * Creates the top-level menu once per request.
	 *
	 * @since 2.17.0
	 */
	public static function ensure_top_level_menu() {

		if ( self::$top_level_created || ! empty( $GLOBALS['admin_page_hooks'][ self::SLUG ] ) ) {
			self::$top_level_created = true;
			return;
		}

		add_menu_page(
			'Lazybee',
			'Lazybee',
			self::TOP_LEVEL_CAPABILITY,
			self::SLUG,
			'__return_null',
			self::icon(),
			85
		);

		// Remove the submenu item WordPress registers for the parent itself.
		// The top-level entry links to the first submenu, which must be a
		// real page.
		remove_submenu_page( self::SLUG, self::SLUG );

		self::$top_level_created = true;
	}

	/**
	 * Grants a capability to the Administrator role as a one-time default.
	 *
	 * Safe to call from an activation hook and again on admin_init. An option
	 * flag marks the grant as done, so a capability removed from the role
	 * later is not added again.
	 *
	 * @since 2.17.0
	 *
	 * @param string $capability Capability name.
	 */
	public static function ensure_capability( $capability ) {

		self::register_capability( $capability );

		$migrated_flag = 'lazybee_cap_default_' . $capability;

		if ( get_option( $migrated_flag ) ) {

			// A flag stored without autoload costs a query on every admin
			// request. Switch it to autoload once, where WordPress offers a
			// function for it; otherwise the flag keeps working as it is.
			if ( function_exists( 'wp_set_option_autoload' ) ) {
				$alloptions = wp_load_alloptions();

				if ( ! isset( $alloptions[ $migrated_flag ] ) ) {
					wp_set_option_autoload( $migrated_flag, true );
				}
			}

			return;
		}

		$role = get_role( 'administrator' );

		if ( $role && ! $role->has_cap( $capability ) ) {
			$role->add_cap( $capability );
		}

		// Autoloaded, because the flag is read on every admin request.
		update_option( $migrated_flag, '1', true );
	}

	/**
	 * Returns the menu icon as a base64-encoded SVG data URI.
	 *
	 * The fill colour matches the neutral icon colour of the admin menu,
	 * because WordPress does not dim an SVG icon set as a background image.
	 *
	 * @since 2.17.0
	 * @since 0.1.2 Shows the Lazybee bee mark.
	 *
	 * @return string Data URI.
	 */
	public static function icon() {

		static $icon = null;

		if ( null === $icon ) {
			$paths = array(
				'M23.097,109.35H23.097c0-1.793,1.454-3.247,3.247-3.247h21.271c1.793,0,3.247,1.454,3.247,3.247h0c0,1.793-1.454,3.247-3.247,3.247h-21.271C24.551,112.597,23.097,111.143,23.097,109.35Z',
				'M9.638,124.738H9.638c0-1.793,1.533-3.247,3.423-3.247h28.278c1.891,0,3.424,1.454,3.424,3.247h0c0,1.794-1.533,3.247-3.424,3.247H13.061C11.171,127.985,9.638,126.532,9.638,124.738Z',
				'M19.615,139.786H19.615c0-1.793,1.453-3.247,3.247-3.247h16.303c1.793,0,3.247,1.454,3.247,3.247h0c0,1.793-1.454,3.247-3.247,3.247h-16.303C21.068,143.033,19.615,141.579,19.615,139.786Z',
				'M167.899,87.667c-3.95-8.647-11.502-13.458-16.769-14.95-1.175-.332-2.411-.635-3.691-.904,2.132-9.635,9.205-12.338,10.784-12.826,3.677.773,6.373.557,8.236-.655,1.263-.822,2.066-2.055,2.385-3.664.314-1.581.011-3.133-.853-4.371-.693-.992-2.095-2.265-4.844-2.697-8.178-1.281-15.221,5.409-17.87,8.346-3.129,3.47-5.692,9.845-6.757,14.675-2.377-.133-4.805-.127-7.252.019-.149-2.168-.132-5.87.979-10.365,1.486-6.013,5.739-8.872,7.045-9.625,5.354.729,7.281-2.039,7.958-3.796.468-1.215.63-3.266-.451-5.047-.682-1.122-2.101-2.528-4.993-2.854-6.328-.709-13.2,5.026-17.059,14.29-2.503,6.007-3.33,12.811-2.298,18.535-1.559.314-3.105.686-4.628,1.113,2.234-12.298-.691-24.348-8.906-36.748-9.294-14.029-21.164-16.612-27.412-16.902-8.04-.372-15.518,2.479-19.517,7.443-4.926,6.117-4.047,12.729-3.405,17.557l.055.421c-13.365-3.677-24.269-1.118-33.319,7.811-4.018,3.964-5.837,10.093-4.99,16.813,1.194,9.466,7.311,18.063,16.783,23.587,11.578,6.752,21.522,8.471,29.923,8.877-7.739,8.78-14.024,22.018-8.833,33.889.057.129.617,1.333.617,1.333-.33,1.259-2.726,5.781-8.591,14.857-.682,1.056-.598,2.413.208,3.377.808.965,2.13,1.285,3.291.799,4.056-1.699,13.254-5.554,15.786-5.808,8.604,6.896,20.11,10.595,32.789,10.595q2.004,0,4.045-.124c22.809-1.386,48.661-20.914,60.136-45.422C172.344,102.723,170.489,93.336,167.899,87.667ZM69.336,32.771c6.985-6.691,18.031-6.078,27.366,3.044,7.476,7.305,14.784,19.978,12.771,38.712-.458,4.27-3.669,5.54-3.669,5.54-1.122.472-1.894-.266-2.507-1.317-5.173-8.865-13.204-16.692-25.552-23.753C66.202,48.396,62.352,39.463,69.336,32.771ZM38.095,82.413c-15.294-13.173-6.192-25.022-.174-28.594,6.776-4.022,21.159-4.325,39.152,9.061,15.436,11.482,22.144,20.688,20.635,22.428-2.146,2.475-9.606,6.694-21.446,7.524C64.411,93.662,48.177,91.097,38.095,82.413ZM113.423,149.445c-1.553,1.017-6.009,2.869-17.17,1.878-1.621-.144-3.135-.863-4.289-2.01-3.22-3.202-9.814-10.36-12.816-17.982-3.948-10.023-6.604-19.852-4.569-24.288.763-2.014,5.919-8.729,14.399-9.682.64-.071,1.205.418,1.202,1.062-.027,5.293-.031,15.911,5.16,26.315,5.398,10.824,12.064,18.124,18.156,23.53C113.862,148.593,113.833,149.177,113.423,149.445ZM143.772,131.388c-1.296,1.729-5.225,6.485-11.398,9.745-.925.488-2.031.475-2.93-.058-3.598-2.133-13.168-8.517-18.859-18.995-7.112-13.095-9.879-25.87-8.697-29.248,1.416-4.045,8.842-8.536,14.468-10.377.655-.215,1.286.439,1.195,1.122-.485,3.661-1.115,14.342,5.655,25.546,8.024,13.28,14.795,18.112,20.344,21.222C143.926,130.556,144.03,131.044,143.772,131.388ZM144.899,101.073c-2.17.691-4.846-1.627-5.976-5.177-1.131-3.55-.289-6.989,1.881-7.68s4.845,1.627,5.975,5.178C147.91,96.944,147.068,100.382,144.899,101.073ZM158.058,97.442c-1.979.524-4.278-1.677-5.136-4.916-.857-3.238.052-6.288,2.032-6.812,1.979-.524,4.278,1.676,5.136,4.915C160.947,93.868,160.038,96.918,158.058,97.442Z',
			);

			$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 180 180">';
			foreach ( $paths as $d ) {
				$svg .= '<path fill="#a7aaad" d="' . $d . '"/>';
			}
			$svg .= '</svg>';

			$icon = 'data:image/svg+xml;base64,' . base64_encode( $svg );
		}

		return $icon;
	}
}
