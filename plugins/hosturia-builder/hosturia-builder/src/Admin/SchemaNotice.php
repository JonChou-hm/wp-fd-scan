<?php
/**
 * Notice shown when the plugin's database tables are missing.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Admin;

use Hosturia\Builder\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Tells administrators why the builder is off when its tables could not be
 * created, instead of failing later. The creation is tried again by
 * SchemaManager; the notice disappears once it worked.
 */
final class SchemaNotice {

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
	}

	/**
	 * Print the notice for users who manage the plugin.
	 */
	public function render(): void {
		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) && ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		wp_admin_notice(
			__( 'Hosturia Builder could not create its database tables, so its features are turned off. Please ask your hosting provider to allow the database user of this site to create tables. The plugin tries again automatically every few minutes.', 'hosturia-builder' ),
			array( 'type' => 'error' )
		);
	}
}
