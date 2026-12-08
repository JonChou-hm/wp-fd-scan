<?php
/**
 * Role Manager Class
 *
 * Manages user roles and capabilities for plugin access control.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */

namespace WPBitsBlockStudio;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Role Manager class.
 */
class Role_Manager {

	use Traits\Singleton;

	/**
	 * Custom capability names.
	 *
	 * @var array
	 */
	private $capabilities = array(
		'manage_blocks' => 'wpbs_manage_blocks',
	);

	/**
	 * Legacy capability names to remove from roles.
	 *
	 * @var array
	 */
	private $legacy_capabilities = array(
		'wpbs_view_blocks',
		'wpbs_create_blocks',
		'wpbs_edit_blocks',
		'wpbs_delete_blocks',
		'wpbs_export_blocks',
		'wpbs_manage_settings',
	);

	/**
	 * Default role mappings.
	 *
	 * @var array
	 */
	private $default_role_mappings = array(
		'administrator' => array(
			'manage_blocks' => true,
		),
	);

	/**
	 * Initialize the class.
	 */
	protected function init() {
		add_action( 'init', array( $this, 'register_capabilities' ) );
	}

	/**
	 * Register custom capabilities.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_capabilities() {
		$this->remove_legacy_capabilities();

		// Get role mappings from settings.
		$role_mappings = $this->get_role_mappings();

		// Apply capabilities to roles.
		foreach ( $role_mappings as $role_slug => $capabilities ) {
			$role = \get_role( $role_slug );

			if ( ! $role ) {
				continue;
			}

			// Add or remove each capability based on settings.
			foreach ( $this->capabilities as $key => $cap_name ) {
				$has_cap = isset( $capabilities[ $key ] ) && $capabilities[ $key ];

				if ( $has_cap ) {
					$role->add_cap( $cap_name );
				} else {
					$role->remove_cap( $cap_name );
				}
			}
		}
	}

	/**
	 * Get role mappings from settings.
	 *
	 * @since 1.0.0
	 * @return array Role mappings.
	 */
	public function get_role_mappings() {
		$settings = \get_option( 'wpbs_role_settings', array() );

		if ( empty( $settings ) ) {
			return $this->default_role_mappings;
		}

		return $settings;
	}

	/**
	 * Update role mappings.
	 *
	 * @since 1.0.0
	 * @param array $role_mappings New role mappings.
	 * @return bool True on success, false on failure.
	 */
	public function update_role_mappings( $role_mappings ) {
		// Sanitize role mappings.
		$sanitized = array();

		foreach ( $role_mappings as $role_slug => $capabilities ) {
			$role_slug = \sanitize_key( $role_slug );

			// Verify role exists.
			if ( ! \get_role( $role_slug ) ) {
				continue;
			}

			$sanitized[ $role_slug ] = array();

			foreach ( $this->capabilities as $key => $cap_name ) {
				$sanitized[ $role_slug ][ $key ] = isset( $capabilities[ $key ] ) && (bool) $capabilities[ $key ];
			}
		}

		// Update option.
		$result = \update_option( 'wpbs_role_settings', $sanitized );

		// Re-register capabilities.
		$this->register_capabilities();

		return $result;
	}

	/**
	 * Check if current user can perform an action.
	 *
	 * @since 1.0.0
	 * @param string $action Action to check.
	 * @return bool True if user has permission.
	 */
	public function current_user_can( $action ) {
		// Administrators always have full access.
		if ( \current_user_can( 'manage_options' ) ) {
			return true;
		}

		// Check custom capability.
		if ( isset( $this->capabilities[ $action ] ) ) {
			return \current_user_can( $this->capabilities[ $action ] );
		}

		return false;
	}

	/**
	 * Get all available WordPress roles.
	 *
	 * @since 1.0.0
	 * @return array Array of role data.
	 */
	public function get_available_roles() {
		if ( ! function_exists( 'wp_roles' ) ) {
			return array();
		}

		$wp_roles_obj = \wp_roles();
		$roles        = array();

		foreach ( $wp_roles_obj->roles as $role_slug => $role_data ) {
			$roles[] = array(
				'slug' => $role_slug,
				'name' => \translate_user_role( $role_data['name'] ),
			);
		}

		return $roles;
	}

	/**
	 * Get capability definitions.
	 *
	 * @since 1.0.0
	 * @return array Capability definitions with labels and descriptions.
	 */
	public function get_capability_definitions() {
		return array(
			'manage_blocks' => array(
				'label'       => \__( 'Manage Blocks', 'wpbits-block-studio' ),
				'description' => \__( 'Create, edit, delete, export, and manage WPBitsBlockStudio settings.', 'wpbits-block-studio' ),
			),
		);
	}

	/**
	 * Reset role mappings to defaults.
	 *
	 * @since 1.0.0
	 * @return bool True on success.
	 */
	public function reset_to_defaults() {
		\delete_option( 'wpbs_role_settings' );
		$this->register_capabilities();
		return true;
	}

	/**
	 * Remove all custom capabilities on plugin deactivation.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function remove_all_capabilities() {
		$this->remove_capabilities( array_merge( $this->capabilities, $this->legacy_capabilities ) );
	}

	/**
	 * Remove legacy custom capabilities from all roles.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function remove_legacy_capabilities() {
		$this->remove_capabilities( $this->legacy_capabilities );
	}

	/**
	 * Remove capabilities from all roles.
	 *
	 * @since 1.0.0
	 * @param array $capabilities Capability names.
	 * @return void
	 */
	private function remove_capabilities( $capabilities ) {
		if ( ! function_exists( 'wp_roles' ) ) {
			return;
		}

		$wp_roles_obj = \wp_roles();

		foreach ( $wp_roles_obj->roles as $role_slug => $role_data ) {
			$role = \get_role( $role_slug );

			if ( ! $role ) {
				continue;
			}

			foreach ( $capabilities as $cap_name ) {
				$role->remove_cap( $cap_name );
			}
		}
	}
}
