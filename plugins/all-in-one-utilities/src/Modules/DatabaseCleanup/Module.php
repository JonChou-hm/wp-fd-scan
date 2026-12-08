<?php
/**
 * Database Cleanup module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\DatabaseCleanup;

use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A "Database Cleanup" submenu for on-demand maintenance -- revisions,
 * drafts, trashed content, spam, orphaned metadata, expired transients,
 * and table optimization. A tool, not a configurable behavior, so unlike
 * most modules it has no Settings tab: it always appears, and every
 * action is admin-triggered, never automatic or scheduled.
 */
final class Module implements ModuleInterface {

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'database_cleanup';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		( new AdminPage() )->register();
	}
}
