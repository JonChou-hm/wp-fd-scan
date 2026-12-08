<?php
/**
 * Duplicate Menu module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\DuplicateMenu;

use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Built after installing and reading the source of Duplicate Menu
 * (https://wordpress.org/plugins/duplicate-menu/) at the user's request
 * -- a single-tier plugin with no Pro counterpart, so this is a Free-only
 * module. Creates a full copy of an existing nav menu (items, order, and
 * parent/child structure) under a new name, so a menu can be safely
 * experimented on without losing the working version.
 */
final class Module implements ModuleInterface {

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'duplicate_menu';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		( new AdminPage() )->register();
	}
}
