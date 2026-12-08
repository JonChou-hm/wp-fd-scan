<?php
/**
 * Custom capabilities.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Adds and removes the plugin's capabilities on the roles set in config.
 */
final class Capabilities {

	public const EDIT_DOCUMENTS  = 'hosturia_builder_edit_documents';
	public const EDIT_TEMPLATES  = 'hosturia_builder_edit_templates';
	public const MANAGE_SETTINGS = 'hosturia_builder_manage_settings';

	/**
	 * Grant the capabilities to their default roles.
	 */
	public function add(): void {
		foreach ( $this->map() as $capability => $roles ) {
			foreach ( $roles as $role_name ) {
				$role = get_role( $role_name );
				if ( null !== $role ) {
					$role->add_cap( $capability );
				}
			}
		}
	}

	/**
	 * Remove the capabilities from every role.
	 */
	public function remove(): void {
		$capabilities = array_keys( $this->map() );

		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( $capabilities as $capability ) {
				$role->remove_cap( $capability );
			}
		}
	}

	/**
	 * Capability => roles map from config.
	 *
	 * @return array<string, string[]>
	 */
	private function map(): array {
		return (array) Config::get( 'capabilities', array() );
	}
}
