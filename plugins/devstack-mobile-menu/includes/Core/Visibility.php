<?php
/**
 * DS Mobile Menu — Visibility Evaluator
 *
 * Reads global visibility rules from the database and evaluates them against
 * the current WordPress request context. The result can be overridden by
 * third-party code via the dsmm_visibility filter.
 *
 * Device visibility is handled by CSS media queries only — no user-agent
 * sniffing — keeping the approach reliable and privacy-friendly.
 *
 * @package DSMobileMenu\Core
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\Core;

defined( 'ABSPATH' ) || exit;

use DSMobileMenu\Contracts\VisibilityInterface;

/**
 * Visibility rule evaluator.
 *
 * @package DSMobileMenu\Core
 * @since   1.0.0
 */
class Visibility implements VisibilityInterface {

	/**
	 * Cached visibility rules from the database.
	 *
	 * @since 1.0.0
	 * @var   array<string, mixed>
	 */
	private array $rules;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->rules = (array) get_option( 'dsmm_visibility_rules', $this->get_defaults() );
	}

	/**
	 * {@inheritdoc}
	 *
	 * @since  1.0.0
	 * @return bool
	 */
	public function should_render(): bool {
		// Plugin-level kill switch.
		$general = (array) get_option( 'dsmm_general_settings', array() );
		if ( isset( $general['enable_plugin'] ) && ! (bool) $general['enable_plugin'] ) {
			return false;
		}

		$result = $this->evaluate();

		/**
		 * Filter the visibility decision.
		 *
		 * Return false to suppress the nav bar on the current request,
		 * regardless of the stored rules.
		 *
		 * @since 1.0.0
		 *
		 * @param bool                 $result Whether the nav bar should render.
		 * @param array<string, mixed> $rules  The stored visibility rules.
		 */
		return (bool) apply_filters( 'dsmm_visibility', $result, $this->rules );
	}

	/**
	 * Run all rule checks in order.
	 *
	 * @since  1.0.0
	 * @return bool
	 */
	private function evaluate(): bool {
		if ( ! $this->check_login_state() ) {
			return false;
		}

		if ( ! $this->check_user_roles() ) {
			return false;
		}

		if ( $this->is_hidden_on_current_page() ) {
			return false;
		}

		if ( is_404() && ! (bool) ( $this->rules['show_on_404'] ?? true ) ) {
			return false;
		}

		if ( is_search() && ! (bool) ( $this->rules['show_on_search'] ?? true ) ) {
			return false;
		}

		if ( is_archive() && ! (bool) ( $this->rules['show_on_archive'] ?? true ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Check whether the current login state satisfies the visibility rules.
	 *
	 * @since  1.0.0
	 * @return bool
	 */
	private function check_login_state(): bool {
		$show_logged_in  = (bool) ( $this->rules['show_logged_in']  ?? true );
		$show_logged_out = (bool) ( $this->rules['show_logged_out'] ?? true );

		return is_user_logged_in() ? $show_logged_in : $show_logged_out;
	}

	/**
	 * Check whether the current user's roles satisfy the visibility rules.
	 *
	 * An empty user_roles array means "visible to all roles".
	 *
	 * @since  1.0.0
	 * @return bool
	 */
	private function check_user_roles(): bool {
		$allowed_roles = (array) ( $this->rules['user_roles'] ?? array() );

		if ( empty( $allowed_roles ) ) {
			return true;
		}

		if ( ! is_user_logged_in() ) {
			return true; // Role filter only applies to logged-in users.
		}

		$user = wp_get_current_user();

		foreach ( $allowed_roles as $role ) {
			if ( in_array( $role, (array) $user->roles, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check whether the current page is on the explicit hide list.
	 *
	 * @since  1.0.0
	 * @return bool True if the menu should be hidden on this page.
	 */
	private function is_hidden_on_current_page(): bool {
		$hide_on_pages = (array) ( $this->rules['hide_on_pages'] ?? array() );

		if ( empty( $hide_on_pages ) ) {
			return false;
		}

		$queried_id = (int) get_queried_object_id();

		return in_array( $queried_id, array_map( 'intval', $hide_on_pages ), true );
	}

	// ---------------------------------------------------------------------------
	// Accessors used by StyleGenerator for CSS breakpoints
	// ---------------------------------------------------------------------------

	/**
	 * Get the configured device breakpoints.
	 *
	 * @since  1.0.0
	 * @return array{desktop: int, tablet: int}
	 */
	public function get_breakpoints(): array {
		return array(
			'desktop' => (int) ( $this->rules['desktop_breakpoint'] ?? 1024 ),
			'tablet'  => (int) ( $this->rules['tablet_breakpoint']  ?? 768 ),
		);
	}

	/**
	 * Whether the menu should be hidden on desktop viewports.
	 *
	 * @since  1.0.0
	 * @return bool
	 */
	public function hide_on_desktop(): bool {
		return (bool) ( $this->rules['hide_on_desktop'] ?? true );
	}

	/**
	 * Whether the menu should be hidden on tablet viewports.
	 *
	 * @since  1.0.0
	 * @return bool
	 */
	public function hide_on_tablet(): bool {
		return (bool) ( $this->rules['hide_on_tablet'] ?? false );
	}

	// ---------------------------------------------------------------------------
	// Defaults
	// ---------------------------------------------------------------------------

	/**
	 * Return the default visibility rules used when no option exists.
	 *
	 * @since  1.0.0
	 * @return array<string, mixed>
	 */
	private function get_defaults(): array {
		return array(
			'hide_on_desktop'    => true,
			'hide_on_tablet'     => false,
			'hide_on_mobile'     => false,
			'show_logged_in'     => true,
			'show_logged_out'    => true,
			'user_roles'         => array(),
			'hide_on_pages'      => array(),
			'show_on_404'        => true,
			'show_on_search'     => true,
			'show_on_archive'    => true,
			'desktop_breakpoint' => 1024,
			'tablet_breakpoint'  => 768,
		);
	}
}
